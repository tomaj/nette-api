<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Caching;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Caching\CacheControl;

/**
 * Issue 202: a CacheControl builder, for example CacheControl::private()->maxAge(60)->mustRevalidate()
 */
final class CacheControlTest extends TestCase
{
    public function testDirectivesAreSentInTheOrderTheyWereAdded(): void
    {
        $this->assertSame('private, max-age=60, must-revalidate', (string) CacheControl::private()->maxAge(60)->mustRevalidate());
        $this->assertSame(
            'public, s-maxage=300, stale-while-revalidate=30, stale-if-error=86400, proxy-revalidate, no-transform, immutable',
            (string) CacheControl::public()->sharedMaxAge(300)->staleWhileRevalidate(30)->staleIfError(86400)->proxyRevalidate()->noTransform()->immutable(),
        );
        $this->assertSame('no-cache, no-store', (string) CacheControl::create()->noCache()->noStore());
    }

    public function testADirectiveAddedAgainReplacesTheEarlierOneAndTheOriginalObjectStaysAsItWas(): void
    {
        $short = CacheControl::private()->maxAge(0);
        $long = $short->maxAge(60);

        $this->assertSame('private, max-age=0', (string) $short);
        $this->assertSame('private, max-age=60', (string) $long);
    }

    #[DataProvider('negative')]
    public function testANegativeNumberOfSecondsIsRefused(string $method, string $directive): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($directive . ' is a number of seconds from 0, -1 given.');

        CacheControl::create()->$method(-1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function negative(): iterable
    {
        yield 'max-age' => ['maxAge', 'max-age'];
        yield 's-maxage' => ['sharedMaxAge', 's-maxage'];
        yield 'stale-while-revalidate' => ['staleWhileRevalidate', 'stale-while-revalidate'];
        yield 'stale-if-error' => ['staleIfError', 'stale-if-error'];
    }

    #[DataProvider('texts')]
    public function testATextFromTheConfigurationIsReadAsDirectives(string $text, string $sent): void
    {
        $this->assertSame($sent, (string) CacheControl::fromString($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'one directive' => ['no-store', 'no-store'];
        yield 'three directives' => ['no-cache, public, no-transform', 'no-cache, public, no-transform'];
        yield 'spaces around' => ["  private ,\tmax-age=60  ", 'private, max-age=60'];
        yield 'quoted value' => ['private, no-cache="Set-Cookie, Authorization"', 'private, no-cache="Set-Cookie, Authorization"'];
        yield 'the later of two wins, whatever its case' => ['max-age=1, Max-Age=2', 'Max-Age=2'];
    }

    #[DataProvider('notCacheControl')]
    public function testATextThatIsNotAListOfDirectivesIsRefused(string $text, string $shown): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'" . $shown . "' is not a Cache-Control value.");

        CacheControl::fromString($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notCacheControl(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'missing comma' => ['private max-age=60', 'private max-age=60'];
        yield 'trailing comma' => ['no-store,', 'no-store,'];
        yield 'value without a name' => ['=60', '=60'];
        yield 'header injection' => ["no-store\r\nX-Injected: 1", 'no-store\r\nX-Injected: 1'];
        yield 'line end' => ["no-store\n", 'no-store\n'];
    }
}
