<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;

/**
 * Issue #201: how long an endpoint keeps a response and whether it asks for the Idempotency-Key header
 */
final class IdempotencyPolicyTest extends TestCase
{
    public function testWithoutArgumentsAResponseIsKeptForADayAndTheHeaderIsOptional(): void
    {
        $policy = new IdempotencyPolicy();

        $this->assertSame(86400, $policy->ttl);
        $this->assertFalse($policy->required);
        $this->assertSame(300, $policy->lockTtl);
    }

    public function testTimesAreSecondsOrATextWithAUnit(): void
    {
        $policy = new IdempotencyPolicy('7 days', true, 45);

        $this->assertSame(604800, $policy->ttl);
        $this->assertTrue($policy->required);
        $this->assertSame(45, $policy->lockTtl);
        $this->assertSame(120, new IdempotencyPolicy(lockTtl: '2 minutes')->lockTtl);
    }

    public function testTheNamesOfTheHeadersAndTheLongestKey(): void
    {
        $this->assertSame('Idempotency-Key', IdempotencyPolicy::HEADER);
        $this->assertSame('Idempotent-Replayed', IdempotencyPolicy::REPLAYED_HEADER);
        $this->assertSame(255, IdempotencyPolicy::MAX_KEY_LENGTH);
    }

    /**
     * @return iterable<string, array{int|string, int|string, string}>
     */
    public static function wrongTimes(): iterable
    {
        yield 'a ttl that is not an interval' => ['tomorrow', 300, "the idempotency ttl: 'tomorrow' is not an interval."];
        yield 'a ttl of no seconds' => [0, 300, "the idempotency ttl: '0' is shorter than 1 second."];
        yield 'a lockTtl that is not an interval' => [60, 'a while', "the idempotency lockTtl: 'a while' is not an interval."];
        yield 'a lockTtl of no seconds' => [60, '0 minutes', "the idempotency lockTtl: '0 minutes' is shorter than 1 second."];
    }

    #[DataProvider('wrongTimes')]
    public function testAWrongTimeIsRefused(int|string $ttl, int|string $lockTtl, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new IdempotencyPolicy($ttl, false, $lockTtl);
    }
}
