<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\RateLimit\Storage;

use Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface;

/**
 * Runs the script of an algorithm and removes the TTL of its key in the same EVAL, so Redis never expires the counters of a test.
 *
 * The tests count by a simulated clock, Redis expires a key by its own clock. A run stalled longer than the TTL
 * (a loaded machine, a few seconds for the short intervals) would find a fresh counter that the simulated time still counts.
 * A script that sets a TTL of 0 or less still deletes its key at once, as without this client.
 */
final readonly class NonExpiringRedisClient implements RedisClientInterface
{
    public function __construct(private RedisClientInterface $client)
    {
    }

    #[\Override]
    public function evaluate(string $script, array $keys, array $arguments): mixed
    {
        // one script: Redis runs it atomically, so the key cannot expire between the EXPIRE of the algorithm and PERSIST
        return $this->client->evaluate("local result = (function()\n" . $script . "\nend)()\nredis.call('PERSIST', KEYS[1])\nreturn result", $keys, $arguments);
    }
}
