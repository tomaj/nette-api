<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency\Storage;

use Predis\ClientInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageException;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\Redis\PhpRedisClient;
use Tomaj\NetteApi\RateLimit\Redis\PredisClient;
use Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface;

/**
 * Keys in Redis, one hash per key. Every step is one Lua script, so of two requests with the same key only one runs the handler,
 * also on many application servers sharing one Redis. It takes the same clients as the rate limit RedisStorage:
 *
 *     new RedisIdempotencyStorage($redis)                          // \Redis, \RedisCluster or Predis\ClientInterface
 *     new RedisIdempotencyStorage(new PhpRedisClient($redis))      // or an own RedisClientInterface
 */
final readonly class RedisIdempotencyStorage implements IdempotencyStorageInterface
{
    public const string PREFIX = 'nette-api:idempotency:';

    /** 1 when the key was free and is held now, otherwise the fingerprint alone (the first request runs) or with the status, the headers and the body */
    private const string ACQUIRE = <<<'LUA'
        local kept = redis.call('HMGET', KEYS[1], 'fingerprint', 'status', 'headers', 'body')
        if kept[1] then
            if kept[2] then
                return kept
            end
            return {kept[1]}
        end
        redis.call('HSET', KEYS[1], 'fingerprint', ARGV[1], 'token', ARGV[2])
        redis.call('EXPIRE', KEYS[1], ARGV[3])
        return 1
        LUA;

    private const string SAVE = <<<'LUA'
        if redis.call('HGET', KEYS[1], 'token') ~= ARGV[1] then
            return 0
        end
        redis.call('HSET', KEYS[1], 'status', ARGV[2], 'headers', ARGV[3], 'body', ARGV[4])
        redis.call('HDEL', KEYS[1], 'token')
        redis.call('EXPIRE', KEYS[1], ARGV[5])
        return 1
        LUA;

    private const string RELEASE = <<<'LUA'
        if redis.call('HGET', KEYS[1], 'token') == ARGV[1] then
            return redis.call('DEL', KEYS[1])
        end
        return 0
        LUA;

    private RedisClientInterface $client;

    /**
     * @param object $client \Redis or \RedisCluster (ext-redis), \Predis\ClientInterface (predis/predis) or own RedisClientInterface
     */
    public function __construct(object $client, private string $prefix = self::PREFIX)
    {
        $this->client = match (true) {
            $client instanceof RedisClientInterface => $client,
            $client instanceof \Redis, $client instanceof \RedisCluster => new PhpRedisClient($client),
            $client instanceof ClientInterface => new PredisClient($client),
            default => throw new \InvalidArgumentException(sprintf(
                'RedisIdempotencyStorage got %s, but it needs a Redis client: \Redis or \RedisCluster from the redis extension, Predis\ClientInterface from predis/predis, or your own %s.',
                $client::class,
                RedisClientInterface::class,
            )),
        };
    }

    #[\Override]
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
    {
        $result = $this->run(self::ACQUIRE, $key, [$fingerprint, $token, (string) $lockTtl]);
        if ($result === 1) {
            return null;
        }

        $kept = is_array($result) ? array_values($result) : [];
        $keptFingerprint = $kept[0] ?? null;
        if (is_string($keptFingerprint) && count($kept) === 1) {
            return new IdempotencyRecord($keptFingerprint);
        }

        [$status, $headers, $body] = [$kept[1] ?? null, $kept[2] ?? null, $kept[3] ?? null];
        $headers = is_string($headers) ? json_decode($headers, true) : null;
        if (!is_string($keptFingerprint) || !is_numeric($status) || !is_string($body) || !self::isHeaderMap($headers)) {
            throw new IdempotencyStorageException(sprintf(
                "Redis returned an unexpected result for the idempotency key '%s': %s. Check that the client returns the replies of EVAL unchanged, for example an own RedisClientInterface or a proxy in front of Redis, and that nothing else writes keys with the prefix '%s'.",
                $this->prefix . $key,
                var_export($result, true),
                $this->prefix,
            ));
        }

        return new IdempotencyRecord($keptFingerprint, new StoredResponse((int) $status, $headers, $body));
    }

    #[\Override]
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void
    {
        // a header value is bytes for HTTP and JSON is UTF-8: a byte that is not UTF-8 is replaced, the response is still kept
        $headers = json_encode($response->headers, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $this->run(self::SAVE, $key, [$token, (string) $response->status, $headers, $response->body, (string) $ttl]);
    }

    #[\Override]
    public function release(string $key, string $token): void
    {
        $this->run(self::RELEASE, $key, [$token]);
    }

    /**
     * @param list<string> $arguments
     */
    private function run(string $script, string $key, array $arguments): mixed
    {
        try {
            return $this->client->evaluate($script, [$this->prefix . $key], $arguments);
        } catch (\Exception $e) {
            throw new IdempotencyStorageException(sprintf("The idempotency key '%s' cannot be read or written in Redis: %s", $this->prefix . $key, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @phpstan-assert-if-true array<string, list<string>> $headers
     */
    private static function isHeaderMap(mixed $headers): bool
    {
        return is_array($headers) && array_all(
            $headers,
            static fn (mixed $values): bool => is_array($values) && array_is_list($values) && array_all($values, static fn (mixed $value): bool => is_string($value)),
        );
    }
}
