<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;

final class InMemoryIdempotencyStorageTest extends IdempotencyStorageTestCase
{
    private MovableClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new MovableClock();
    }

    #[\Override]
    protected function storage(): IdempotencyStorageInterface
    {
        return new InMemoryIdempotencyStorage($this->clock);
    }

    #[\Override]
    protected function advance(float $seconds): void
    {
        $this->clock->advance($seconds);
    }

    /**
     * @return array<string, mixed>
     */
    private static function records(InMemoryIdempotencyStorage $storage): array
    {
        return new \ReflectionProperty(InMemoryIdempotencyStorage::class, 'records')->getValue($storage);
    }

    public function testAKeyIsFreeExactlyWhenItsTimeIsOver(): void
    {
        $storage = new InMemoryIdempotencyStorage($this->clock);
        $storage->acquire('key', 'fingerprint', 'token', 10);

        $this->clock->advance(9.999);
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 10));
        $this->clock->advance(0.001);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token-2', 10), 'at the end of its time the key is free');
    }

    public function testTheTtlOfAResponseCountsFromItsSave(): void
    {
        $storage = new InMemoryIdempotencyStorage($this->clock);
        $response = new StoredResponse(200, [], 'kept');
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $this->clock->advance(30.0);
        $storage->save('key', 'token', $response, 100);

        $this->clock->advance(99.0);
        $this->assertEquals(new IdempotencyRecord('fingerprint', $response), $storage->acquire('key', 'fingerprint', 'token-2', 60));
        $this->clock->advance(1.0);
        $this->assertNull($storage->acquire('key', 'fingerprint', 'token-2', 60));
    }

    public function testWithoutAClockItUsesTheTimeOfTheSystem(): void
    {
        $storage = new InMemoryIdempotencyStorage();
        $storage->acquire('key', 'fingerprint', 'token', 3600);

        $expires = self::records($storage)['key']['expires'];
        $this->assertEqualsWithDelta(microtime(true) + 3600, $expires, 5.0);
    }

    public function testClearForgetsAllKeys(): void
    {
        $storage = new InMemoryIdempotencyStorage($this->clock);
        $storage->acquire('one', 'fingerprint', 'token', 60);
        $storage->acquire('two', 'fingerprint', 'token', 60);

        $storage->clear();

        $this->assertSame([], self::records($storage));
        $this->assertNull($storage->acquire('one', 'fingerprint', 'token', 60));
    }

    /**
     * A long-running worker: the expired keys are removed when the storage holds 1000 keys, and then when it doubled
     */
    public function testExpiredKeysArePrunedSoAWorkerDoesNotGrowWithoutABound(): void
    {
        $storage = new InMemoryIdempotencyStorage($this->clock);
        for ($i = 0; $i < 600; $i++) {
            $storage->acquire('short-' . $i, 'fingerprint', 'token', 10);
        }
        $this->clock->advance(10.0);
        for ($i = 0; $i < 399; $i++) {
            $storage->acquire('long-' . $i, 'fingerprint', 'token', 1000);
        }
        $this->assertCount(999, self::records($storage), 'nothing is removed below 1000 keys');

        $storage->acquire('long-399', 'fingerprint', 'token', 1000);
        $this->assertCount(400, self::records($storage), 'the 1000th key removes the 600 expired ones');
        $this->assertSame(['long-0', 'long-399'], [array_key_first(self::records($storage)), array_key_last(self::records($storage))]);

        for ($i = 400; $i < 999; $i++) {
            $storage->acquire('long-' . $i, 'fingerprint', 'token', 1000);
        }
        $this->clock->advance(1000.0);
        $storage->acquire('last', 'fingerprint', 'token', 1000);
        $this->assertCount(1, self::records($storage), 'the next prune comes at 1000 keys again, not below');

        for ($i = 0; $i < 999; $i++) {
            $storage->acquire('live-' . $i, 'fingerprint', 'token', 1000);
        }
        $this->assertCount(1000, self::records($storage), 'all 1000 keys are live, none is removed');
        $this->clock->advance(1000.0);
        for ($i = 0; $i < 999; $i++) {
            $storage->acquire('more-' . $i, 'fingerprint', 'token', 1000);
        }
        $this->assertCount(1999, self::records($storage), 'after a prune that kept 1000 keys the next one comes at 2000');
        $storage->acquire('at-2000', 'fingerprint', 'token', 1000);
        $this->assertCount(1000, self::records($storage), 'the 2000th key removes the 1000 expired ones');
    }
}
