<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use Predis\Client;
use Predis\Connection\ConnectionException;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;
use Tomaj\NetteApi\RateLimit\Redis\PredisClient;

final class PredisIdempotencyStorageTest extends RedisIdempotencyTestCase
{
    #[\Override]
    protected function client(): Client
    {
        $client = new Client(['host' => self::host(), 'port' => self::port(), 'timeout' => 1.0]);
        try {
            $client->connect();
        } catch (ConnectionException $e) {
            $this->markTestSkipped('Redis is not reachable: ' . $e->getMessage());
        }
        return $client;
    }

    #[\Override]
    protected function clientType(): string
    {
        return 'predis';
    }

    public function testAWrappedClientWorksToo(): void
    {
        $storage = new RedisIdempotencyStorage(new PredisClient($this->client()), $this->prefix);

        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60));
    }
}
