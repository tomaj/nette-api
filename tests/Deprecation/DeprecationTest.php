<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Deprecation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Deprecation\Deprecation;

/**
 * The header values of RFC 9745 (Deprecation: a structured-field date) and RFC 8594 (Sunset: an HTTP date), and the
 * checks that refuse a value no client could read.
 */
final class DeprecationTest extends TestCase
{
    public function testTheHeadersOfTheExampleOfTheIssue(): void
    {
        $deprecation = new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');

        $this->assertSame([
            'Deprecation' => ['@1793491200'],
            'Sunset' => ['Wed, 30 Jun 2027 00:00:00 GMT'],
            'Link' => ['<https://api.example.com/docs/migrate-v2>; rel="deprecation"', '</v2/users>; rel="successor-version"'],
        ], $deprecation->headers());
    }

    public function testOnlyTheDeprecationHeaderIsSentForADateAlone(): void
    {
        $this->assertSame(
            ['Deprecation' => ['@1793491200'], 'Sunset' => [], 'Link' => []],
            new Deprecation('2026-11-01')->headers(),
        );
    }

    public function testADateWithAnOffsetIsSentInUtc(): void
    {
        $deprecation = new Deprecation('2026-11-01T12:00:00+02:00', '2027-06-30T01:30:00+02:00');

        $this->assertSame('@1793527200', $deprecation->headers()['Deprecation'][0], '2026-11-01 10:00:00 UTC');
        $this->assertSame('Tue, 29 Jun 2027 23:30:00 GMT', $deprecation->headers()['Sunset'][0]);
    }

    public function testADateObjectIsKept(): void
    {
        $deprecation = new Deprecation(new \DateTimeImmutable('2026-11-01T00:00:00+00:00'), new \DateTime('2027-06-30T00:00:00Z'));

        $this->assertSame(1793491200, $deprecation->since->getTimestamp());
        $this->assertSame('Wed, 30 Jun 2027 00:00:00 GMT', $deprecation->headers()['Sunset'][0]);
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function replacements(): iterable
    {
        yield 'a method and a path' => ['GET /v2/users', '/v2/users'];
        yield 'a path' => ['/v2/users', '/v2/users'];
        yield 'an absolute URL' => ['https://api.example.com/v2/users', 'https://api.example.com/v2/users'];
        yield 'a method and an absolute URL' => ['POST http://localhost/v2/users', 'http://localhost/v2/users'];
        yield 'a scheme in capitals (RFC 3986 reads it the same)' => ['HTTPS://api.example.com/v2/users', 'HTTPS://api.example.com/v2/users'];
    }

    #[DataProvider('replacements')]
    public function testTheReplacementIsALinkTarget(string $replacement, string $target): void
    {
        $this->assertSame(sprintf('<%s>; rel="successor-version"', $target), new Deprecation('2026-11-01', replacement: $replacement)->headers()['Link'][0]);
    }

    public function testALinkMayWriteItsSchemeInCapitals(): void
    {
        $this->assertSame(
            '<HTTPS://api.example.com/docs>; rel="deprecation"',
            new Deprecation('2026-11-01', link: 'HTTPS://api.example.com/docs')->headers()['Link'][0],
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'since is not a date' => [['since' => 'soon'], "The since 'soon' is not a date. Write it as 2027-06-30 (midnight UTC) or 2027-06-30T12:00:00+02:00."];
        yield 'a day that does not exist' => [['since' => '2026-02-31'], "The since '2026-02-31' is not a date."];
        yield 'a date with a trailing text' => [['since' => '2026-11-01 later'], "The since '2026-11-01 later' is not a date."];
        yield 'sunset is not a date' => [['since' => '2026-11-01', 'sunset' => '30.6.2027'], "The sunset '30.6.2027' is not a date."];
        yield 'sunset before since' => [['since' => '2026-11-01', 'sunset' => '2026-10-31'], "The sunset '2026-10-31T00:00:00+00:00' is before since '2026-11-01T00:00:00+00:00'."];
        yield 'a link without a scheme' => [['since' => '2026-11-01', 'link' => 'example.com/migrate'], "The link 'example.com/migrate' is not an absolute http(s) URL"];
        yield 'a link with a space' => [['since' => '2026-11-01', 'link' => 'https://example.com/a b'], "The link 'https://example.com/a b' is not an absolute http(s) URL"];
        yield 'a link that closes the target' => [['since' => '2026-11-01', 'link' => 'https://example.com/>; rel="x"'], 'is not an absolute http(s) URL'];
        yield 'a replacement that is not a path' => [['since' => '2026-11-01', 'replacement' => 'v2/users'], "The replacement 'v2/users' is neither a path nor an absolute http(s) URL"];
        yield 'a replacement with a quote' => [['since' => '2026-11-01', 'replacement' => '/v2/"users'], 'is neither a path nor an absolute http(s) URL'];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[DataProvider('invalid')]
    public function testAValueNoClientCouldReadIsRefused(array $arguments, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new Deprecation(...$arguments);
    }

    public function testSunsetAtTheSameMomentAsSinceIsAllowed(): void
    {
        $this->assertSame(1793491200, new Deprecation('2026-11-01', '2026-11-01')->sunset?->getTimestamp());
    }

    public function testTheEndpointIsSunsetFromTheSunsetMomentOn(): void
    {
        $deprecation = new Deprecation('2026-11-01', '2027-06-30');

        $this->assertFalse($deprecation->isSunset(new \DateTimeImmutable('2027-06-29T23:59:59+00:00')));
        $this->assertTrue($deprecation->isSunset(new \DateTimeImmutable('2027-06-30T00:00:00+00:00')));
        $this->assertTrue($deprecation->isSunset(new \DateTimeImmutable('2030-01-01')));
        $this->assertFalse(new Deprecation('2026-11-01')->isSunset(new \DateTimeImmutable('2030-01-01')), 'no sunset date, no end');
    }

    public function testTheArgumentsGiveTheSameDeprecationBack(): void
    {
        $deprecation = new Deprecation('2026-11-01T12:00:00+02:00', '2027-06-30', 'https://api.example.com/docs', 'GET /v2/users');

        $this->assertSame(
            ['2026-11-01T12:00:00+02:00', '2027-06-30T00:00:00+00:00', 'https://api.example.com/docs', 'GET /v2/users'],
            $deprecation->arguments(),
        );
        $this->assertEquals($deprecation, new Deprecation(...$deprecation->arguments()));
        $this->assertSame(['2026-11-01T00:00:00+00:00', null, null, null], new Deprecation('2026-11-01')->arguments());
    }

    public function testTheSentenceForPeople(): void
    {
        $this->assertSame(
            'Deprecated since 2026-11-01. Stops working on 2027-06-30. Use GET /v2/users instead. Migration guide: https://api.example.com/docs',
            new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs', 'GET /v2/users')->describe(),
        );
        $this->assertSame('Deprecated since 2026-11-01.', new Deprecation('2026-11-01')->describe());
        $this->assertSame(
            'Deprecated since 2026-11-01 10:00:00 UTC. Stops working on 2027-06-30.',
            new Deprecation('2026-11-01T12:00:00+02:00', '2027-06-30')->describe(),
        );
    }
}
