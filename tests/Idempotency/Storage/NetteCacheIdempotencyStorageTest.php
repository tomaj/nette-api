<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use Nette\Caching\Cache;
use Nette\Caching\Storages\FileStorage;
use Nette\Caching\Storages\MemoryStorage;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageException;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\NetteCacheIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\Test\RateLimit\Storage\InodeChangingFileSystem;

/**
 * The storage in Nette cache (issue #201): the shared expectations with the FileStorage, and the file lock that makes
 * the two steps of acquire() one step for the requests of one server. A lock that cannot be taken refuses the request,
 * and so does a write the cache did not keep.
 */
final class NetteCacheIdempotencyStorageTest extends IdempotencyStorageTestCase
{
    private MovableClock $clock;

    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new MovableClock((float) time());
        $this->directory = sys_get_temp_dir() . '/nette-api-idempotency-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        exec('chmod -R u+rwx ' . escapeshellarg($this->directory) . ' && rm -rf ' . escapeshellarg($this->directory));
    }

    #[\Override]
    protected function storage(): IdempotencyStorageInterface
    {
        return new NetteCacheIdempotencyStorage(new FileStorage($this->directory), $this->locks(), clock: $this->clock);
    }

    #[\Override]
    protected function advance(float $seconds): void
    {
        $this->clock->advance($seconds);
    }

    private function locks(): string
    {
        return $this->directory . '/nested/locks';
    }

    private function lockFile(string $key): string
    {
        return $this->locks() . '/' . (crc32($key) % 64) . '.lock';
    }

    private static function lockIsFree(string $file): bool
    {
        $handle = fopen($file, 'c');
        self::assertIsResource($handle);
        $free = flock($handle, LOCK_EX | LOCK_NB);
        fclose($handle);
        return $free;
    }

    /**
     * A cache storage that notes for every read, write and remove whether the lock file of the key was free
     *
     * @return MemoryStorage&object{calls: list<array{string, bool}>, dependencies: array<string, array<mixed>>}
     */
    private function watchingCache(string $lockFile): MemoryStorage
    {
        return new class ($lockFile) extends MemoryStorage {
            /** @var list<array{string, bool}> */
            public array $calls = [];

            /** @var array<string, array<mixed>> */
            public array $dependencies = [];

            public function __construct(private readonly string $lockFile)
            {
            }

            private function note(string $operation): void
            {
                $handle = fopen($this->lockFile, 'c');
                assert(is_resource($handle));
                $this->calls[] = [$operation, flock($handle, LOCK_EX | LOCK_NB)];
                fclose($handle);
            }

            public function read(string $key): mixed
            {
                $this->note('read');
                return parent::read($key);
            }

            public function write(string $key, $data, array $dependencies): void
            {
                $this->note('write');
                $this->dependencies[$key] = $dependencies;
                parent::write($key, $data, $dependencies);
            }

            public function remove(string $key): void
            {
                $this->note('remove');
                parent::remove($key);
            }
        };
    }

    public function testEveryStepReadsAndWritesUnderTheLockOfTheKeyAndFreesIt(): void
    {
        $this->assertSame(64, NetteCacheIdempotencyStorage::LOCKS);
        $file = $this->lockFile('key');
        $cache = $this->watchingCache($file);
        $storage = new NetteCacheIdempotencyStorage($cache, $this->locks(), clock: $this->clock);

        $storage->acquire('key', 'fingerprint', 'token', 60);
        $this->assertSame([['read', false], ['write', false], ['read', false]], $cache->calls, 'the write is read back under the same lock');
        $this->assertTrue(self::lockIsFree($file), 'the lock is free after acquire()');
        $this->assertSame(['.', '..', basename($file)], scandir($this->locks()), 'the directory of the locks is created with its parents');

        $cache->calls = [];
        $storage->acquire('key', 'fingerprint', 'token-2', 60);
        $this->assertSame([['read', false]], $cache->calls, 'a held key is only read');
        $this->assertTrue(self::lockIsFree($file));

        $cache->calls = [];
        $storage->save('key', 'token', new StoredResponse(200, [], 'body'), 3600);
        $this->assertSame([['read', false], ['write', false], ['read', false]], $cache->calls);
        $this->assertTrue(self::lockIsFree($file), 'the lock is free after save()');

        $cache->calls = [];
        $storage->acquire('held', 'fingerprint', 'token', 60);
        $held = $this->lockFile('held');
        $watched = $this->watchingCache($held);
        $releasing = new NetteCacheIdempotencyStorage($watched, $this->locks(), clock: $this->clock);
        $releasing->acquire('held', 'fingerprint', 'token', 60);
        $watched->calls = [];
        $releasing->release('held', 'token');
        $this->assertSame([['read', false], ['remove', false]], $watched->calls);
        $this->assertTrue(self::lockIsFree($held), 'the lock is free after release()');
    }

    public function testKeysAreKeptInItsNamespaceForTheirTime(): void
    {
        $cache = $this->watchingCache($this->lockFile('key'));
        $storage = new NetteCacheIdempotencyStorage($cache, $this->locks());
        $storage->acquire('key', 'fingerprint', 'token', 300);

        $keys = array_keys($cache->dependencies);
        $this->assertCount(1, $keys);
        $this->assertSame('Tomaj.NetteApi.Idempotency', NetteCacheIdempotencyStorage::NAMESPACE);
        $this->assertStringStartsWith("Tomaj.NetteApi.Idempotency\x00", $keys[0]);
        $this->assertEqualsWithDelta(300, $cache->dependencies[$keys[0]][Cache::Expire], 2, 'the cache keeps the key for the seconds of its lockTtl');

        $storage->save('key', 'token', new StoredResponse(200, [], 'body'), 40_000_000);
        $this->assertEqualsWithDelta(40_000_000, $cache->dependencies[$keys[0]][Cache::Expire], 2, 'a ttl above one year is not read by Nette as a timestamp in the past');

        $own = $this->watchingCache($this->lockFile('key'));
        new NetteCacheIdempotencyStorage($own, $this->locks(), 'Own')->acquire('key', 'fingerprint', 'token', 300);
        $this->assertStringStartsWith("Own\x00", array_keys($own->dependencies)[0]);
    }

    public function testWithoutAClockAKeyExpiresByTheTimeOfTheSystem(): void
    {
        $storage = new NetteCacheIdempotencyStorage(new MemoryStorage(), $this->locks());
        $storage->acquire('key', 'fingerprint', 'token', 1);

        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 1));
        usleep(1_050_000);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token-2', 1));
    }

    public function testALockHeldForTheWholeTimeoutRefusesTheRequest(): void
    {
        $storage = new NetteCacheIdempotencyStorage(new MemoryStorage(), $this->locks(), lockTimeout: 0.05, clock: $this->clock);
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $file = $this->lockFile('key');
        $holder = fopen($file, 'c');
        $this->assertIsResource($holder);
        $this->assertTrue(flock($holder, LOCK_EX));

        foreach (
            [
            'acquire' => static fn (): ?IdempotencyRecord => $storage->acquire('key', 'fingerprint', 'token-2', 60),
            'save' => static fn () => $storage->save('key', 'token', new StoredResponse(200, [], 'body'), 60),
            'release' => static fn () => $storage->release('key', 'token'),
            ] as $name => $operation
        ) {
            $start = microtime(true);
            try {
                $operation();
                $this->fail($name . ': a timeout expected');
            } catch (IdempotencyStorageException $e) {
                $elapsed = microtime(true) - $start;
                $this->assertSame("The idempotency lock '$file' was not free within 0.05 seconds. Check for hanging requests and the speed of the cache storage, and that the file system can lock files (NFS needs lockd).", $e->getMessage());
                $this->assertGreaterThanOrEqual(0.05, $elapsed, $name);
                $this->assertLessThan(1.0, $elapsed, $name);
            }
        }

        flock($holder, LOCK_UN);
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60), 'the lock works again after it is released and nothing was written without it');
        $this->assertEqualsWithDelta(3.0, NetteCacheIdempotencyStorage::LOCK_TIMEOUT, PHP_FLOAT_EPSILON);
        $this->assertSame(NetteCacheIdempotencyStorage::LOCK_TIMEOUT, new \ReflectionProperty(NetteCacheIdempotencyStorage::class, 'lockTimeout')->getValue(new NetteCacheIdempotencyStorage(new MemoryStorage(), $this->locks())));
    }

    public function testItWaitsForTheLockOfAnotherProcess(): void
    {
        mkdir($this->locks(), 0700, true);
        $file = $this->lockFile('key');
        $process = proc_open([PHP_BINARY, '-r', '$h = fopen($argv[1], "c"); flock($h, LOCK_EX); echo "locked\n"; usleep(300000);', $file], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $this->assertSame("locked\n", fgets($pipes[1]));
        $start = microtime(true);

        $storage = new NetteCacheIdempotencyStorage(new MemoryStorage(), $this->locks());
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60));

        $this->assertGreaterThan(0.1, microtime(true) - $start, 'it waited for the other process');
        proc_close($process);
    }

    public function testALockFileThatCannotBeOpenedRefusesTheRequest(): void
    {
        $cache = new MemoryStorage();
        $file = '/proc/nette-api/' . (crc32('key') % 64) . '.lock';
        try {
            new NetteCacheIdempotencyStorage($cache, '/proc/nette-api')->acquire('key', 'fingerprint', 'token', 60);
            $this->fail('an error expected');
        } catch (IdempotencyStorageException $e) {
            $this->assertSame("The idempotency lock file '$file' cannot be opened. Make its directory writable for the application, or use another idempotency storage.", $e->getMessage());
        }
        $this->assertNull(new NetteCacheIdempotencyStorage($cache, $this->locks())->acquire('key', 'fingerprint', 'token', 60), 'nothing was written without the lock');
    }

    /**
     * A web server and a cron of two users with umask 022: the file of the other user cannot be written, but it locks
     */
    public function testAReadOnlyLockFileOfAnotherUserStillLocks(): void
    {
        mkdir($this->locks(), 0777, true);
        $file = $this->lockFile('key');
        touch($file);
        chmod($file, 0444);
        $this->assertFalse(@fopen($file, 'c'), 'it cannot be opened for writing');
        $holder = fopen($file, 'r');
        $this->assertIsResource($holder);
        $this->assertTrue(flock($holder, LOCK_EX));
        $storage = new NetteCacheIdempotencyStorage(new MemoryStorage(), $this->locks(), lockTimeout: 0.05);

        try {
            $storage->acquire('key', 'fingerprint', 'token', 60);
            $this->fail('the lock of the other request is respected');
        } catch (IdempotencyStorageException $e) {
            $this->assertStringStartsWith("The idempotency lock '$file' was not free within", $e->getMessage());
        }
        flock($holder, LOCK_UN);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60));
    }

    public function testADeletedLockFileIsCreatedAgain(): void
    {
        $file = $this->lockFile('key');
        $cache = $this->watchingCache($file);
        $storage = new NetteCacheIdempotencyStorage($cache, $this->locks(), clock: $this->clock);
        $storage->acquire('key', 'fingerprint', 'token', 60);

        unlink($file);
        $storage->acquire('key', 'fingerprint', 'token-2', 60);
        exec('rm -rf ' . escapeshellarg($this->locks()));
        $storage->release('key', 'token');

        $this->assertSame([['read', false], ['write', false], ['read', false], ['read', false], ['read', false], ['remove', false]], $cache->calls, 'the new file is locked');
        $this->assertFileExists($file);
    }

    /**
     * A lock file replaced on every attempt (a temp cleaner in a loop) must not make lock() call itself without end,
     * and the request must not run without the lock
     */
    public function testALockFileReplacedOnEveryAttemptRefusesTheRequestAfterThreeAttempts(): void
    {
        stream_wrapper_register(InodeChangingFileSystem::PROTOCOL, InodeChangingFileSystem::class);
        try {
            InodeChangingFileSystem::$opens = 0;
            $cache = new MemoryStorage();
            $directory = InodeChangingFileSystem::PROTOCOL . '://locks';
            $file = $directory . '/' . (crc32('key') % 64) . '.lock';
            try {
                new NetteCacheIdempotencyStorage($cache, $directory)->acquire('key', 'fingerprint', 'token', 60);
                $this->fail('an error expected');
            } catch (IdempotencyStorageException $e) {
                $this->assertSame("The idempotency lock file '$file' is replaced again and again while requests lock it. Keep the lock directory out of the cleanup of temporary files.", $e->getMessage());
            }
            $this->assertSame(3, InodeChangingFileSystem::$opens);
            $this->assertNull(new NetteCacheIdempotencyStorage($cache, $this->locks())->acquire('key', 'fingerprint', 'token', 60), 'nothing was written without the lock');
        } finally {
            stream_wrapper_unregister(InodeChangingFileSystem::PROTOCOL);
        }
    }

    public function testAFileSystemThatCannotLockRefusesTheRequestWithoutWaiting(): void
    {
        $wait = \Closure::bind(static fn ($handle, float $timeout): bool => NetteCacheIdempotencyStorage::wait($handle, $timeout), null, NetteCacheIdempotencyStorage::class);
        $memory = fopen('php://memory', 'r+'); // flock() is not supported, like on NFS without lockd
        $start = microtime(true);
        $this->assertFalse($wait($memory, 1.0));
        $this->assertLessThan(0.5, microtime(true) - $start, 'it does not wait for the timeout');

        mkdir($this->locks(), 0700, true);
        $first = fopen($this->locks() . '/x.lock', 'c');
        $second = fopen($this->locks() . '/x.lock', 'c');
        $this->assertTrue($wait($first, 0.01));
        $this->assertFalse($wait($second, 0.01), 'held by another request');
        fclose($first);
        $this->assertTrue($wait($second, 0.01));
    }

    public function testAnErrorOfTheCacheIsAStorageExceptionAndFreesTheLock(): void
    {
        $file = $this->lockFile('key');
        $broken = new class extends MemoryStorage {
            public function read(string $key): mixed
            {
                throw new \RuntimeException('disk full');
            }
        };
        $storage = new NetteCacheIdempotencyStorage($broken, $this->locks());

        foreach (
            [
            'acquire' => static fn (): ?IdempotencyRecord => $storage->acquire('key', 'fingerprint', 'token', 60),
            'save' => static fn () => $storage->save('key', 'token', new StoredResponse(200, [], 'body'), 60),
            'release' => static fn () => $storage->release('key', 'token'),
            ] as $name => $operation
        ) {
            try {
                $operation();
                $this->fail($name . ': an error expected');
            } catch (IdempotencyStorageException $e) {
                $this->assertSame("The idempotency key 'key' cannot be read or written in the cache storage: disk full", $e->getMessage(), $name);
                $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
                $this->assertSame(0, $e->getCode());
                $this->assertTrue(self::lockIsFree($file), $name . ': an error frees the lock');
            }
        }
    }

    /**
     * Issue #201, "idempotency fails closed": Nette's FileStorage returns from write() without an error when it cannot open
     * the file. A key that is not kept must not let the request run, or every repetition would run the handler again.
     */
    public function testAFileStorageThatCannotWriteRefusesTheRequest(): void
    {
        $cacheDirectory = $this->directory . '/cache';
        mkdir($cacheDirectory);
        $storage = new NetteCacheIdempotencyStorage(new FileStorage($cacheDirectory), $this->locks(), clock: $this->clock);

        chmod($cacheDirectory, 0500);
        try {
            @$storage->acquire('key', 'fingerprint', 'token', 60); // @ - FileStorage warns about the file it cannot open
            $this->fail('the key is not held, so the request must not run');
        } catch (IdempotencyStorageException $e) {
            $this->assertSame(self::notKept('key'), $e->getMessage());
            $this->assertTrue(self::lockIsFree($this->lockFile('key')), 'the error frees the lock');
        }

        chmod($cacheDirectory, 0700);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60), 'the refused request took no key');
    }

    /**
     * Issue #201: a storage that ignores a failed write, like MemcachedStorage after a failed set, keeps what it had.
     * The response that was not kept is reported, so the middleware logs it; the first request still holds its key.
     */
    public function testAResponseTheCacheDidNotKeepIsReported(): void
    {
        $cache = new class extends MemoryStorage {
            public bool $failing = false;

            public function write(string $key, $data, array $dependencies): void
            {
                if (!$this->failing) {
                    parent::write($key, $data, $dependencies);
                }
            }
        };
        $storage = new NetteCacheIdempotencyStorage($cache, $this->locks(), clock: $this->clock);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60));

        $cache->failing = true;
        try {
            $storage->save('key', 'token', new StoredResponse(201, [], 'body'), 3600);
            $this->fail('the response is not kept');
        } catch (IdempotencyStorageException $e) {
            $this->assertSame(self::notKept('key'), $e->getMessage());
        }

        $cache->failing = false;
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60), 'the first request still holds its key');
    }

    private static function notKept(string $key): string
    {
        return "The idempotency key '$key' cannot be read or written in the cache storage: the storage did not keep what was written to it. Check that the disk is not full and that the application can write to the cache directory, or use another idempotency storage";
    }

    /**
     * 8 processes try to take the same 25 keys at the same moment: the file lock gives every key to exactly one of them
     */
    public function testParallelRequestsOfOneServerTakeAKeyOnlyOnce(): void
    {
        $this->assertSame(ParallelRequests::KEYS, ParallelRequests::run('file', $this->directory, 'Parallel'));
    }
}
