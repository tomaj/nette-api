<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing;

use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Exception\InvalidTokenException;
use Tomaj\NetteApi\RateLimit\Algorithm\FixedWindow;
use Tomaj\NetteApi\Testing\FakeTokenRepository;
use Tomaj\NetteApi\Testing\FrozenClock;
use Tomaj\NetteApi\Testing\InMemoryRateLimitStorage;

/**
 * Issue #199: fakes for the tokens, the rate limit storage and the clock
 */
final class FakesTest extends TestCase
{
    public function testClockMovesOnlyWhenMoved(): void
    {
        $clock = new FrozenClock(new \DateTime('2026-03-01 10:00:00 UTC'));
        $start = $clock->now();
        $this->assertSame('2026-03-01T10:00:00+00:00', $start->format(\DATE_ATOM));
        $this->assertSame($start, $clock->now());

        $clock->advance(90);
        $this->assertSame('2026-03-01T10:01:30+00:00', $clock->now()->format(\DATE_ATOM));

        $clock->advance(-30);
        $this->assertSame('2026-03-01T10:01:00+00:00', $clock->now()->format(\DATE_ATOM));

        $clock->advance('1 day');
        $this->assertSame('2026-03-02T10:01:00+00:00', $clock->now()->format(\DATE_ATOM));

        $clock->set('2027-01-01 00:00:00 UTC');
        $this->assertSame('2027-01-01T00:00:00+00:00', $clock->now()->format(\DATE_ATOM));
    }

    public function testClearedStorageForgetsTheRequests(): void
    {
        $storage = new InMemoryRateLimitStorage();
        $consume = fn(): bool => $storage->consume(new FixedWindow(), 'key', 1, 60, 1, 1000.0)->accepted;

        $this->assertTrue($consume());
        $this->assertFalse($consume());

        $storage->clear();
        $this->assertTrue($consume());
    }

    public function testTokensAreWhatTheTestSaysTheyAre(): void
    {
        $identity = new SimpleIdentity(5, ['admin']);
        $tokens = new FakeTokenRepository()->add('secret', $identity)->add('office', ipRestrictions: '10.0.0.7')->reject('old', 'The token expired');

        $this->assertTrue($tokens->validToken('secret'));
        $this->assertSame('*', $tokens->ipRestrictions('secret'));
        $this->assertSame($identity, $tokens->resolveIdentity('secret'));
        $this->assertSame('10.0.0.7', $tokens->ipRestrictions('office'));
        $this->assertNull($tokens->resolveIdentity('office'));
        $this->assertFalse($tokens->validToken('unknown'));
        $this->assertNull($tokens->ipRestrictions('unknown'));
        $this->assertNull($tokens->resolveIdentity('unknown'));
        $this->assertSame('*', $tokens->ipRestrictions('old'));

        $this->expectException(InvalidTokenException::class);
        $this->expectExceptionMessage('The token expired');
        $tokens->validToken('old');
    }
}
