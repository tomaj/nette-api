<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency\Storage;

use Psr\Clock\ClockInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\SystemClock;

/**
 * Keys in a PHP array, they live only for one PHP process (one request in PHP-FPM).
 * For tests and long-running workers; in a web application use NetteCacheIdempotencyStorage or RedisIdempotencyStorage.
 */
final class InMemoryIdempotencyStorage implements IdempotencyStorageInterface
{
    private const int PRUNE_AT = 1000;

    /** @var array<string, array{fingerprint: string, token: string|null, response: StoredResponse|null, expires: float}> */
    private array $records = [];

    /** the number of keys at which the expired ones are removed, so a long-running worker does not grow without a bound */
    private int $pruneAt = self::PRUNE_AT;

    public function __construct(private readonly ClockInterface $clock = new SystemClock())
    {
    }

    #[\Override]
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
    {
        $now = $this->now();
        $record = $this->live($key, $now);
        if ($record !== null) {
            return new IdempotencyRecord($record['fingerprint'], $record['response']);
        }

        $this->records[$key] = ['fingerprint' => $fingerprint, 'token' => $token, 'response' => null, 'expires' => $now + $lockTtl];
        if (count($this->records) >= $this->pruneAt) {
            $this->records = array_filter($this->records, static fn (array $kept): bool => $kept['expires'] > $now);
            $this->pruneAt = max(self::PRUNE_AT, 2 * count($this->records));
        }
        return null;
    }

    #[\Override]
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void
    {
        $now = $this->now();
        $record = $this->live($key, $now);
        if ($record === null || $record['token'] !== $token) {
            return;
        }

        $this->records[$key] = ['fingerprint' => $record['fingerprint'], 'token' => null, 'response' => $response, 'expires' => $now + $ttl];
    }

    #[\Override]
    public function release(string $key, string $token): void
    {
        if (($this->records[$key]['token'] ?? null) === $token) {
            unset($this->records[$key]);
        }
    }

    /**
     * Forget all keys, for example between tests
     */
    public function clear(): void
    {
        $this->records = [];
    }

    /**
     * @return array{fingerprint: string, token: string|null, response: StoredResponse|null, expires: float}|null
     */
    private function live(string $key, float $now): ?array
    {
        $record = $this->records[$key] ?? null;
        return $record !== null && $record['expires'] > $now ? $record : null;
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
