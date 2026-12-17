<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Tomaj\NetteApi\RateLimit\Algorithm\RateLimitAlgorithmInterface;
use Tomaj\NetteApi\RateLimit\Storage\InMemoryStorage;
use Tomaj\NetteApi\RateLimit\Storage\RateLimitStorageInterface;
use Tomaj\NetteApi\RateLimit\Storage\StorageResult;

/**
 * The counters of the rate limiters in memory, so no test sees the requests of another one and nothing is left on disk:
 *
 *     api:
 *         rateLimiting: {storage: Tomaj\NetteApi\Testing\InMemoryRateLimitStorage}
 */
final readonly class InMemoryRateLimitStorage implements RateLimitStorageInterface
{
    private InMemoryStorage $storage;

    public function __construct()
    {
        $this->storage = new InMemoryStorage();
    }

    #[\Override]
    public function consume(RateLimitAlgorithmInterface $algorithm, string $key, int $limit, int $interval, int $cost, float $now): StorageResult
    {
        return $this->storage->consume($algorithm, $key, $limit, $interval, $cost, $now);
    }

    /**
     * Forget all counters
     */
    public function clear(): void
    {
        $this->storage->clear();
    }
}
