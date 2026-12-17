<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use Psr\Clock\ClockInterface;

/**
 * A clock that a test moves forward, so an expiry is tested without waiting
 */
final class MovableClock implements ClockInterface
{
    public function __construct(private float $now = 1_800_000_000.0)
    {
    }

    public function advance(float $seconds): void
    {
        $this->now += $seconds;
    }

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        $now = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $this->now));
        assert($now instanceof \DateTimeImmutable);
        return $now;
    }
}
