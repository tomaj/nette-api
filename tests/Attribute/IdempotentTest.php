<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Attribute;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Attribute\Idempotent;

/**
 * Issue #201: #[Idempotent] on a handler class
 */
final class IdempotentTest extends TestCase
{
    public function testWhatTheAttributeLeavesOutComesFromTheConfiguration(): void
    {
        $this->assertSame(['ttl' => null, 'required' => null], new Idempotent()->idempotency);
        $this->assertSame(['ttl' => '1 hour', 'required' => true], new Idempotent(ttl: '1 hour', required: true)->idempotency);
        $this->assertSame(['ttl' => 90, 'required' => false], new Idempotent(true, 90, false)->idempotency);
    }

    public function testFalseTurnsItOff(): void
    {
        $this->assertFalse(new Idempotent(false)->idempotency);
    }

    /**
     * @return iterable<string, array{int|string|null, bool|null}>
     */
    public static function options(): iterable
    {
        yield 'a ttl' => [60, null];
        yield 'required' => [null, true];
        yield 'not required' => [null, false];
    }

    #[DataProvider('options')]
    public function testFalseWithOptionsIsRefused(int|string|null $ttl, ?bool $required): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("#[Idempotent(false)] turns the idempotency off, so its ttl and required would be ignored. Use either #[Idempotent(false)] or #[Idempotent(ttl: '1 hour', required: true)].");
        new Idempotent(false, $ttl, $required);
    }

    public function testItIsAClassAttributeUsedOnce(): void
    {
        $attribute = new \ReflectionClass(Idempotent::class)->getAttributes(\Attribute::class)[0]->newInstance();

        $this->assertSame(\Attribute::TARGET_CLASS, $attribute->flags);
    }
}
