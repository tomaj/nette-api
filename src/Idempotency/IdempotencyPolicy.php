<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency;

use Tomaj\NetteApi\RateLimit\Interval;

/**
 * How an endpoint answers a request with the Idempotency-Key header. An endpoint without a policy ignores the header.
 *
 *     new IdempotencyPolicy()                                  the response is kept for 24 hours, the header is optional
 *     new IdempotencyPolicy(ttl: '1 hour', required: true)     a request without the header is answered with 400
 */
final readonly class IdempotencyPolicy
{
    /** the request header with the key of the client */
    public const string HEADER = 'Idempotency-Key';

    /** the response header a kept response is sent again with, its value is true */
    public const string REPLAYED_HEADER = 'Idempotent-Replayed';

    /** bytes of the longest key; a longer one is refused with 400 */
    public const int MAX_KEY_LENGTH = 255;

    public const string DEFAULT_TTL = '24 hours';

    public const string DEFAULT_LOCK_TTL = '5 minutes';

    /** seconds the response of the first request is kept and sent again */
    public int $ttl;

    /** seconds a request that never finished (a killed process) holds the key, then the key is free again */
    public int $lockTtl;

    /**
     * @param int|string $ttl seconds or a text like '24 hours'
     * @param bool $required whether a request without the header is refused with 400
     * @param int|string $lockTtl seconds or a text like '5 minutes', longer than the slowest request of the endpoint:
     *                            a request that outlives its lock lets its repetition run the handler again
     * @throws \InvalidArgumentException when ttl or lockTtl is not an interval
     */
    public function __construct(
        int|string $ttl = self::DEFAULT_TTL,
        public bool $required = false,
        int|string $lockTtl = self::DEFAULT_LOCK_TTL,
    ) {
        $this->ttl = Interval::toSeconds($ttl, 'the idempotency ttl');
        $this->lockTtl = Interval::toSeconds($lockTtl, 'the idempotency lockTtl');
    }
}
