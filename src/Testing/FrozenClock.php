<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Psr\Clock\ClockInterface;

/**
 * A clock that moves only when a test moves it, for the rate limiters:
 *
 *     services:
 *         clock: Tomaj\NetteApi\Testing\FrozenClock
 *     api:
 *         rateLimiting: {clock: @clock}
 */
final class FrozenClock implements ClockInterface
{
    private \DateTimeImmutable $now;

    public function __construct(\DateTimeInterface|string $now = 'now')
    {
        $this->now = self::immutable($now);
    }

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function set(\DateTimeInterface|string $now): void
    {
        $this->now = self::immutable($now);
    }

    /**
     * @param int|string $by seconds or a step like '1 minute'
     */
    public function advance(int|string $by): void
    {
        $this->now = $this->now->modify(is_int($by) ? sprintf('%+d seconds', $by) : $by);
    }

    private static function immutable(\DateTimeInterface|string $time): \DateTimeImmutable
    {
        return is_string($time) ? new \DateTimeImmutable($time) : \DateTimeImmutable::createFromInterface($time);
    }
}
