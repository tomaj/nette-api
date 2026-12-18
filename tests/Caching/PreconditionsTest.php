<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Caching;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Caching\ETag;
use Tomaj\NetteApi\Caching\HttpDate;
use Tomaj\NetteApi\Caching\Preconditions;
use Tomaj\NetteApi\Test\Middleware\Support;

/**
 * Issue 202: If-None-Match and If-Modified-Since answer 304 to GET and HEAD, If-Match answers 412, with the strong and
 * weak comparison and the order of RFC 9110 (8.8.3.2 and 13.2.2).
 */
final class PreconditionsTest extends TestCase
{
    public function testAnETagIsWrittenStrongOrWeak(): void
    {
        $this->assertSame('"v42"', ETag::of('v42'));
        $this->assertSame('W/"v42"', ETag::of('v42', weak: true));
        $this->assertSame('""', ETag::of(''));
        $this->assertSame('"a!#~' . "\xC3\xA1" . '"', ETag::of("a!#~\xC3\xA1"));
    }

    public function testAnETagOfABodyIsItsSha256(): void
    {
        // sha256 of the three letters, from FIPS 180-2
        $this->assertSame('"ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"', ETag::ofBody('abc'));
        $this->assertSame('W/"ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"', ETag::ofBody('abc', weak: true));
    }

    #[DataProvider('notTags')]
    public function testAValueAHeaderCannotHoldBetweenQuotesIsRefused(string $value, string $shown): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("'" . $shown . "' cannot be an ETag");

        ETag::of($value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notTags(): iterable
    {
        yield 'space' => ['a b', 'a b'];
        yield 'quoted already' => ['"v1"', '"v1"'];
        yield 'header injection' => ["v1\r\nX: 1", 'v1\r\nX: 1'];
        yield 'line end' => ["v1\n", 'v1\n'];
        yield 'delete' => ["v1\x7F", 'v1\177'];
    }

    #[DataProvider('cases')]
    public function testAnswer(?int $expected, string $method, array $headers, ?string $etag, ?string $lastModified = null, bool $exists = true): void
    {
        $preconditions = Preconditions::of(Support::request($headers, $method));

        $this->assertSame($expected, $preconditions->evaluate($etag, $lastModified === null ? null : new DateTimeImmutable($lastModified), $exists));
    }

    /**
     * @return iterable<string, array<int, mixed>>
     */
    public static function cases(): iterable
    {
        $changed = '2026-01-15T10:00:00+00:00';
        $same = 'Thu, 15 Jan 2026 10:00:00 GMT';
        $before = 'Thu, 15 Jan 2026 09:59:59 GMT';
        $after = 'Thu, 15 Jan 2026 10:00:01 GMT';

        yield 'no conditional header' => [null, 'GET', [], '"v1"', $changed];

        yield 'If-None-Match of the version' => [304, 'GET', ['If-None-Match' => '"v1"'], '"v1"'];
        yield 'If-None-Match on HEAD' => [304, 'HEAD', ['If-None-Match' => '"v1"'], '"v1"'];
        yield 'method in lower case' => [304, 'get', ['If-None-Match' => '"v1"'], '"v1"'];
        yield 'If-None-Match of another version' => [null, 'GET', ['If-None-Match' => '"v0"'], '"v1"'];
        yield 'If-None-Match weak against strong' => [304, 'GET', ['If-None-Match' => 'W/"v1"'], '"v1"'];
        yield 'If-None-Match strong against weak' => [304, 'GET', ['If-None-Match' => '"v1"'], 'W/"v1"'];
        yield 'If-None-Match in a list' => [304, 'GET', ['If-None-Match' => '"v0", "v1", "v2"'], '"v1"'];
        yield 'If-None-Match any' => [304, 'GET', ['If-None-Match' => ' * '], '"v1"'];
        yield 'If-None-Match any of a resource without ETag' => [304, 'GET', ['If-None-Match' => '*'], null];
        yield 'If-None-Match of a resource without ETag' => [null, 'GET', ['If-None-Match' => '"v1"'], null];
        yield 'If-None-Match without quotes' => [null, 'GET', ['If-None-Match' => 'v1'], '"v1"'];
        yield 'If-None-Match of the version on a write' => [412, 'PUT', ['If-None-Match' => '"v1"'], '"v1"'];
        yield 'create only: nothing there yet' => [null, 'PUT', ['If-None-Match' => '*'], null, null, false];
        yield 'create only: exists' => [412, 'PUT', ['If-None-Match' => '*'], '"v1"'];

        yield 'If-Match of the version' => [null, 'PUT', ['If-Match' => '"v1"'], '"v1"'];
        yield 'If-Match in a list' => [null, 'DELETE', ['If-Match' => '"v0", "v1"'], '"v1"'];
        yield 'If-Match of another version' => [412, 'PUT', ['If-Match' => '"v0"'], '"v1"'];
        yield 'If-Match weak against strong' => [412, 'PUT', ['If-Match' => 'W/"v1"'], '"v1"'];
        yield 'If-Match of a weak ETag' => [412, 'PUT', ['If-Match' => 'W/"v1"'], 'W/"v1"'];
        yield 'If-Match of a resource without ETag' => [412, 'PUT', ['If-Match' => '"v1"'], null];
        yield 'If-Match any' => [null, 'PUT', ['If-Match' => '*'], '"v1"'];
        yield 'If-Match any of nothing' => [412, 'PUT', ['If-Match' => '*'], null, null, false];
        yield 'If-Match that fails on a read' => [412, 'GET', ['If-Match' => '"v0"', 'If-None-Match' => '"v1"'], '"v1"'];
        yield 'If-Match that holds, then If-None-Match' => [304, 'GET', ['If-Match' => '"v1"', 'If-None-Match' => '"v1"'], '"v1"'];

        yield 'not modified since the same second' => [304, 'GET', ['If-Modified-Since' => $same], null, $changed];
        yield 'not modified since later' => [304, 'HEAD', ['If-Modified-Since' => $after], null, $changed];
        yield 'modified since' => [null, 'GET', ['If-Modified-Since' => $before], null, $changed];
        yield 'If-Modified-Since without a change date' => [null, 'GET', ['If-Modified-Since' => $same], '"v1"'];
        yield 'If-Modified-Since that is no date' => [null, 'GET', ['If-Modified-Since' => 'yesterday'], null, $changed];
        yield 'If-Modified-Since on a write' => [null, 'PUT', ['If-Modified-Since' => $after], null, $changed];
        yield 'If-None-Match wins over If-Modified-Since' => [null, 'GET', ['If-None-Match' => '"v0"', 'If-Modified-Since' => $after], '"v1"', $changed];
    }

    public function testADateIsWrittenInGmt(): void
    {
        $this->assertSame('Thu, 15 Jan 2026 10:00:00 GMT', HttpDate::format(new DateTimeImmutable('2026-01-15T11:00:00+01:00')));
    }

    #[DataProvider('dates')]
    public function testTheThreeFormsOfAnHttpDateAreRead(string $text): void
    {
        // the example date of RFC 9110, 5.6.7
        $this->assertSame(784111777, HttpDate::parse($text)?->getTimestamp());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dates(): iterable
    {
        yield 'IMF-fixdate' => ['Sun, 06 Nov 1994 08:49:37 GMT'];
        yield 'rfc850' => ['Sunday, 06-Nov-94 08:49:37 GMT'];
        yield 'asctime' => ['Sun Nov  6 08:49:37 1994'];
    }

    public function testATextThatIsNoHttpDateIsNotRead(): void
    {
        $this->assertNull(HttpDate::parse(''));
        $this->assertNull(HttpDate::parse('1994-11-06T08:49:37Z'));
        $this->assertNull(HttpDate::parse('Sun, 06 Nov 1994 08:49:37 CET'));
    }
}
