<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\Redis\PhpRedisClient;

#[RequiresPhpExtension('redis')]
final class PhpRedisIdempotencyStorageTest extends RedisIdempotencyTestCase
{
    /**
     * Declared as object, a return type \Redis would be a fatal error while loading the class without the extension,
     * before RequiresPhpExtension can skip the test
     *
     * @return \Redis
     */
    #[\Override]
    protected function client(): object
    {
        try {
            $redis = new \Redis();
            $redis->connect(self::host(), self::port(), 1.0);
            return $redis;
        } catch (\RedisException $e) {
            $this->markTestSkipped('Redis is not reachable: ' . $e->getMessage());
        }
    }

    #[\Override]
    protected function clientType(): string
    {
        return 'phpredis';
    }

    public function testAWrappedClientWorksToo(): void
    {
        $storage = new RedisIdempotencyStorage(new PhpRedisClient($this->client()), $this->prefix);

        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60));
    }

    /**
     * @return iterable<string, array{int, mixed}>
     */
    public static function clientOptions(): iterable
    {
        yield 'prefix' => [\Redis::OPT_PREFIX, null];
        yield 'php serializer' => [\Redis::OPT_SERIALIZER, \Redis::SERIALIZER_PHP];
        yield 'json serializer' => [\Redis::OPT_SERIALIZER, \Redis::SERIALIZER_JSON];
        yield 'literal replies' => [\Redis::OPT_REPLY_LITERAL, true];
    }

    /**
     * A client the application also uses for its cache has a prefix or a serializer: the kept response is the same
     */
    #[DataProvider('clientOptions')]
    public function testTheOptionsOfTheClientDoNotChangeTheKeptResponse(int $option, mixed $value): void
    {
        $client = $this->client();
        // the prefix of the client goes first, so the keys still start with the prefix of the test
        $this->assertTrue($client->setOption($option, $value ?? $this->prefix));
        $storage = new RedisIdempotencyStorage($client, $value === null ? 'own:' : $this->prefix);
        // a body and a fingerprint that a serializer of the client would read as a value
        $response = new StoredResponse(200, ['Content-Type' => ['application/json']], 'i:1;');

        $this->assertNull($storage->acquire('key', '{"a":1}', 'token', 60));
        $this->assertEquals(new IdempotencyRecord('{"a":1}'), $storage->acquire('key', '{"a":1}', 'token-2', 60));
        $storage->save('key', 'token', $response, 60);
        $this->assertEquals(new IdempotencyRecord('{"a":1}', $response), $storage->acquire('key', '{"a":1}', 'token-2', 60));
    }

    public function testRedisClusterIsAccepted(): void
    {
        $cluster = new \ReflectionClass(\RedisCluster::class)->newInstanceWithoutConstructor();
        $this->assertInstanceOf(RedisIdempotencyStorage::class, new RedisIdempotencyStorage($cluster));
    }
}
