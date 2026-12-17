<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency\Storage;

use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Psr\Clock\ClockInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageException;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\SystemClock;

/**
 * Keys in any Nette\Caching\Storage (FileStorage, SQLiteStorage, ...).
 *
 * Nette cache cannot write a value only when it is missing, so a key is read and written in two steps. The steps run under
 * a file lock: parallel requests on one server wait for each other and only one of them runs the handler. Servers that share
 * one cache (Memcached, ...) do not share the lock files, there use RedisIdempotencyStorage.
 *
 * A lock that cannot be taken refuses the request (IdempotencyStorageException), it never lets it run without the lock.
 * So does a write the cache did not keep: every write is read back.
 *
 * @phpstan-type Kept array{fingerprint: string, token: string|null, response: array{int, array<string, list<string>>, string}|null, expires: float}
 */
final readonly class NetteCacheIdempotencyStorage implements IdempotencyStorageInterface
{
    public const string NAMESPACE = 'Tomaj.NetteApi.Idempotency';

    /** the number of lock files, keys share them, so the files do not grow with the keys */
    public const int LOCKS = 64;

    /** seconds to wait for the lock of a key held by another request */
    public const float LOCK_TIMEOUT = 3.0;

    /** a lock file deleted again and again (a temp cleaner in a loop) would retry without end */
    private const int LOCK_ATTEMPTS = 3;

    private Cache $cache;

    /**
     * @param string $lockDirectory the directory of the lock files, writable only by the application: who can write there can hold a lock for ever
     * @param float $lockTimeout seconds to wait for a lock held by another request
     */
    public function __construct(
        Storage $storage,
        private string $lockDirectory,
        string $namespace = self::NAMESPACE,
        private float $lockTimeout = self::LOCK_TIMEOUT,
        private ClockInterface $clock = new SystemClock(),
    ) {
        $this->cache = new Cache($storage, $namespace);
    }

    #[\Override]
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
    {
        return $this->locked($key, function () use ($key, $fingerprint, $token, $lockTtl): ?IdempotencyRecord {
            $now = $this->now();
            $kept = $this->load($key, $now);
            if ($kept !== null) {
                return new IdempotencyRecord($kept['fingerprint'], $kept['response'] === null ? null : new StoredResponse(...$kept['response']));
            }

            $this->write($key, ['fingerprint' => $fingerprint, 'token' => $token, 'response' => null, 'expires' => $now + $lockTtl], $lockTtl);
            return null;
        });
    }

    #[\Override]
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void
    {
        $this->locked($key, function () use ($key, $token, $response, $ttl): void {
            $now = $this->now();
            $kept = $this->load($key, $now);
            if ($kept === null || $kept['token'] !== $token) {
                return;
            }

            $this->write($key, [
                'fingerprint' => $kept['fingerprint'],
                'token' => null,
                'response' => [$response->status, $response->headers, $response->body],
                'expires' => $now + $ttl,
            ], $ttl);
        });
    }

    #[\Override]
    public function release(string $key, string $token): void
    {
        $this->locked($key, function () use ($key, $token): void {
            /** @var Kept|null $kept only this class writes to the namespace */
            $kept = $this->cache->load($key);
            if ($kept !== null && $kept['token'] === $token) {
                $this->cache->remove($key);
            }
        });
    }

    /**
     * Runs the reads and writes of one key under its lock; an error of the cache storage is an IdempotencyStorageException
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    private function locked(string $key, \Closure $operation): mixed
    {
        $lock = $this->lock($key);
        try {
            return $operation();
        } catch (\Exception $e) {
            throw new IdempotencyStorageException(sprintf("The idempotency key '%s' cannot be read or written in the cache storage: %s", $key, $e->getMessage()), 0, $e);
        } finally {
            fclose($lock);
        }
    }

    /**
     * @return Kept|null
     */
    private function load(string $key, float $now): ?array
    {
        /** @var Kept|null $kept only this class writes to the namespace */
        $kept = $this->cache->load($key);
        return $kept !== null && $kept['expires'] > $now ? $kept : null;
    }

    /**
     * @param Kept $kept
     */
    private function write(string $key, array $kept, int $ttl): void
    {
        // the cache only removes the key some time after it expired, 'expires' decides to the second;
        // an absolute time: Nette reads a number above one year as a timestamp, not as seconds
        $this->cache->save($key, $kept, [Cache::Expire => time() + $ttl]);

        // a cache storage may drop a write without an error (FileStorage on a full disk or in a directory it cannot write to,
        // a failed set of Memcached, DevNullStorage); unnoticed, every repetition of the request would run the handler again.
        // The record written has its own token: the token of the request, or null once the response is kept
        /** @var Kept|null $read only this class writes to the namespace */
        $read = $this->cache->load($key);
        if ($read === null || $read['token'] !== $kept['token']) {
            throw new \RuntimeException('the storage did not keep what was written to it. Check that the disk is not full and that the application can write to the cache directory, or use another idempotency storage');
        }
    }

    /**
     * @return resource the locked file, closing it frees the lock
     */
    private function lock(string $key, int $attempt = 1)
    {
        $file = $this->lockDirectory . '/' . (crc32($key) % self::LOCKS) . '.lock';
        if (!is_dir($this->lockDirectory)) {
            @mkdir($this->lockDirectory, 0777, true); // @ - another request may create it at the same time
        }
        // @ - the failure is reported by the exception; a file of another user of the application (a web server and a cron
        // with umask 022) cannot be opened for writing, but flock() works on a file opened for reading
        $handle = @fopen($file, 'c') ?: @fopen($file, 'r');
        if ($handle === false) {
            throw new IdempotencyStorageException(sprintf("The idempotency lock file '%s' cannot be opened. Make its directory writable for the application, or use another idempotency storage.", $file));
        }
        if (!self::wait($handle, $this->lockTimeout)) {
            fclose($handle);
            throw new IdempotencyStorageException(sprintf("The idempotency lock '%s' was not free within %s seconds. Check for hanging requests and the speed of the cache storage, and that the file system can lock files (NFS needs lockd).", $file, $this->lockTimeout));
        }
        clearstatcache(true, $file);
        if (@fileinode($file) !== ((fstat($handle) ?: [])['ino'] ?? null)) {
            // the file was deleted (a temp cleaner, a deploy) and other requests lock a new one
            fclose($handle);
            return $attempt < self::LOCK_ATTEMPTS
                ? $this->lock($key, $attempt + 1)
                : throw new IdempotencyStorageException(sprintf("The idempotency lock file '%s' is replaced again and again while requests lock it. Keep the lock directory out of the cleanup of temporary files.", $file));
        }

        return $handle;
    }

    /**
     * Polls the lock every millisecond, flock() itself cannot wait for a limited time.
     *
     * @infection-ignore-all the poll interval and the comparison with the deadline only change the timing by a millisecond
     * @param resource $handle
     * @return bool false when another request held the lock for the whole timeout or the file system cannot lock
     */
    private static function wait($handle, float $timeout): bool
    {
        $deadline = microtime(true) + $timeout;
        while (!flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
            if ($wouldBlock !== 1 || microtime(true) >= $deadline) {
                return false;
            }
            usleep(1000);
        }

        return true;
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
