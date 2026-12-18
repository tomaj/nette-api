<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\RateLimit\Redis;

/**
 * The one Redis command RedisStorage (rate limits) and RedisIdempotencyStorage (idempotency keys) need.
 * Implementations: PhpRedisClient (ext-redis) and PredisClient (predis/predis).
 */
interface RedisClientInterface
{
    /**
     * Runs a Lua script with EVAL
     *
     * @param list<string> $keys
     * @param list<string> $arguments
     * @throws \Exception when Redis is not available: a request then passes its rate limit, and a request with an Idempotency-Key
     *                    is answered with 500 without running its handler; in a rate limit a \LogicException or an \Error is a bug and answers 500
     */
    public function evaluate(string $script, array $keys, array $arguments): mixed;
}
