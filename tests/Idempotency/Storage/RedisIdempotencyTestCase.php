<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use Predis\Client;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\Redis\PredisClient;
use Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface;

/**
 * The storage in a real Redis (issue #201), the one in REDIS_HOST / REDIS_PORT (127.0.0.1:6379 by default), skipped when
 * it is not reachable. Every test uses its own key prefix and removes its keys.
 */
abstract class RedisIdempotencyTestCase extends IdempotencyStorageTestCase
{
    protected string $prefix;

    #[\Override]
    protected function setUp(): void
    {
        $this->prefix = 'nette-api-test:' . bin2hex(random_bytes(6)) . ':';
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $predis = new Client(['host' => self::host(), 'port' => self::port(), 'timeout' => 1.0]);
            foreach ($predis->keys($this->prefix . '*') as $key) {
                $predis->del($key);
            }
        } catch (\Exception) {
            // Redis is not reachable, the test was skipped
        }
    }

    /**
     * The client of the test class, the test is skipped when Redis is not reachable
     */
    abstract protected function client(): object;

    /**
     * The name the worker of ParallelRequests knows the client by
     */
    abstract protected function clientType(): string;

    #[\Override]
    protected function storage(): IdempotencyStorageInterface
    {
        return new RedisIdempotencyStorage($this->client(), $this->prefix);
    }

    #[\Override]
    protected function advance(float $seconds): void
    {
        usleep((int) ($seconds * 1_000_000));
    }

    protected static function host(): string
    {
        return getenv('REDIS_HOST') ?: '127.0.0.1';
    }

    protected static function port(): int
    {
        return (int) (getenv('REDIS_PORT') ?: 6379);
    }

    /**
     * Reads Redis beside the storage
     */
    private function redis(): RedisClientInterface
    {
        return new PredisClient(new Client(['host' => self::host(), 'port' => self::port(), 'timeout' => 1.0]));
    }

    /**
     * @return list<string>
     */
    private function fields(string $key): array
    {
        $fields = $this->redis()->evaluate("return redis.call('HKEYS', KEYS[1])", [$key], []);
        $this->assertIsArray($fields);
        sort($fields);
        return array_values($fields);
    }

    public function testAKeyIsOneHashThatExpiresWithItsLockAndThenWithItsResponse(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 300);

        $redis = $this->redis();
        $name = $this->prefix . 'key';
        $this->assertSame([$name], $redis->evaluate("return redis.call('KEYS', ARGV[1])", [], [$this->prefix . '*']), 'one key, the prefix and the key given to the storage');
        $this->assertSame(['fingerprint', 'token'], $this->fields($name));
        $ttl = $redis->evaluate("return redis.call('TTL', KEYS[1])", [$name], []);
        $this->assertGreaterThan(297, $ttl);
        $this->assertLessThanOrEqual(300, $ttl);

        $storage->save('key', 'token', new StoredResponse(201, ['X-One' => ['1']], 'body'), 86400);
        $this->assertSame(['body', 'fingerprint', 'headers', 'status'], $this->fields($name), 'the token is gone, nobody holds the key any more');
        $this->assertSame(['201', '{"X-One":["1"]}', 'body'], $redis->evaluate("return redis.call('HMGET', KEYS[1], 'status', 'headers', 'body')", [$name], []));
        $ttl = $redis->evaluate("return redis.call('TTL', KEYS[1])", [$name], []);
        $this->assertGreaterThan(86397, $ttl);
        $this->assertLessThanOrEqual(86400, $ttl);

        $storage->acquire('released', 'fingerprint', 'token', 300);
        $storage->release('released', 'token');
        $this->assertSame([$name], $redis->evaluate("return redis.call('KEYS', ARGV[1])", [], [$this->prefix . '*']), 'a released key is deleted');
    }

    public function testTheDefaultPrefixNamesTheLibrary(): void
    {
        $this->assertSame('nette-api:idempotency:', RedisIdempotencyStorage::PREFIX);
        $client = $this->client();
        $key = 'test-' . bin2hex(random_bytes(6));
        $storage = new RedisIdempotencyStorage($client);
        try {
            $this->assertNull($storage->acquire($key, 'fingerprint', 'token', 5));
            $this->assertSame(['fingerprint', 'token'], $this->fields('nette-api:idempotency:' . $key));
        } finally {
            $storage->release($key, 'token');
        }
    }

    public function testAHeaderValueThatIsNotUtf8DoesNotLoseTheResponse(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $storage->save('key', 'token', new StoredResponse(200, ['X-Name' => ["caf\xe9"]], "body \xe9"), 60);

        $kept = $storage->acquire('key', 'fingerprint', 'token-2', 60);

        $this->assertEquals(new IdempotencyRecord('fingerprint', new StoredResponse(200, ['X-Name' => ["caf\u{fffd}"]], "body \xe9")), $kept, 'the byte of the header is replaced, the body is kept as it was');
    }

    /**
     * 8 processes try to take the same 25 keys at the same moment: the Lua script gives every key to exactly one of them
     */
    public function testParallelRequestsTakeAKeyOnlyOnce(): void
    {
        $this->client();
        $this->assertSame(ParallelRequests::KEYS, ParallelRequests::run($this->clientType(), self::host() . ':' . self::port(), $this->prefix));
    }
}
