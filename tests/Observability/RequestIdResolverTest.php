<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Observability\RequestIdResolver;
use Tomaj\NetteApi\Testing\FrozenClock;

/**
 * Issue #204: an ID is accepted only in a form that is safe in a header and a log line, else a UUIDv7 is made
 */
final class RequestIdResolverTest extends TestCase
{
    private const string UUID7 = '~^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$~D';

    private const string TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string TRACEPARENT = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';

    /**
     * @return iterable<string, array{string}>
     */
    public static function validIds(): iterable
    {
        yield 'a uuid' => ['018f3b6e-7d1a-7c3e-9a2b-4d5e6f708192'];
        yield 'a short word' => ['a'];
        yield 'the longest' => [str_repeat('a', 128)];
        yield 'all allowed characters' => ['Az09._:=-'];
        yield 'an aws trace root' => ['Root=1-5759e988-bd862e3fe1be46a994272793'];
    }

    #[DataProvider('validIds')]
    public function testAValidIdOfTheClientIsKept(string $id): void
    {
        $resolver = new RequestIdResolver();

        $this->assertSame($id, $resolver->resolve(new ServerRequest('GET', '/', ['X-Request-Id' => $id])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'too long' => [str_repeat('a', 129)];
        yield 'a space' => ['abc def'];
        yield 'a slash' => ['abc/def'];
        yield 'a comma' => ['abc,def'];
        yield 'non ascii' => ['žluťoučký'];
        yield 'a quote' => ['a"b'];
    }

    #[DataProvider('invalidIds')]
    public function testAnInvalidIdIsReplacedByAUuid(string $id): void
    {
        $resolver = new RequestIdResolver();

        $resolved = $resolver->resolve(new ServerRequest('GET', '/', ['X-Request-Id' => $id]));

        $this->assertMatchesRegularExpression(self::UUID7, $resolved);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unrepresentable(): iterable
    {
        yield 'a line break after it' => ["abc\n"];
        yield 'a header injection' => ["abc\r\nSet-Cookie: x=1"];
        yield 'a null byte' => ["a\0b"];
    }

    /**
     * A PSR-7 implementation refuses these values, but another one, or a server that passes them, may not
     */
    #[DataProvider('unrepresentable')]
    public function testAHeaderWithControlCharactersIsNotAnId(string $value): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturnCallback(static fn (string $name): string => $name === 'X-Request-Id' ? $value : '');

        $this->assertMatchesRegularExpression(self::UUID7, new RequestIdResolver()->resolve($request));
    }

    public function testATraceparentWithALineBreakIsNotUsed(): void
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturnCallback(static fn (string $name): string => $name === 'traceparent' ? self::TRACEPARENT . "\n" : '');

        $this->assertMatchesRegularExpression(self::UUID7, new RequestIdResolver()->resolve($request));
    }

    public function testNoHeaderGivesAUuid(): void
    {
        $this->assertMatchesRegularExpression(self::UUID7, new RequestIdResolver()->resolve(new ServerRequest('GET', '/')));
    }

    public function testAnEmptyHeaderGivesAUuid(): void
    {
        $this->assertMatchesRegularExpression(self::UUID7, new RequestIdResolver()->resolve(new ServerRequest('GET', '/', ['X-Request-Id' => ''])));
    }

    public function testTwoHeadersOfTheSameNameAreNotAnId(): void
    {
        $request = new ServerRequest('GET', '/', ['X-Request-Id' => ['first-id', 'second-id']]);

        $this->assertMatchesRegularExpression(self::UUID7, new RequestIdResolver()->resolve($request));
    }

    public function testTheTraceIdOfATraceparentIsTheId(): void
    {
        $request = new ServerRequest('GET', '/', ['traceparent' => self::TRACEPARENT]);

        $this->assertSame(self::TRACE_ID, new RequestIdResolver()->resolve($request));
    }

    public function testTheRequestIdHeaderWinsOverTheTraceparent(): void
    {
        $request = new ServerRequest('GET', '/', ['X-Request-Id' => 'client-id', 'traceparent' => self::TRACEPARENT]);

        $this->assertSame('client-id', new RequestIdResolver()->resolve($request));
    }

    public function testAnInvalidRequestIdFallsBackToTheTraceparent(): void
    {
        $request = new ServerRequest('GET', '/', ['X-Request-Id' => 'not valid!', 'traceparent' => self::TRACEPARENT]);

        $this->assertSame(self::TRACE_ID, new RequestIdResolver()->resolve($request));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTraceparents(): iterable
    {
        yield 'a trace id of zeros' => ['00-00000000000000000000000000000000-00f067aa0ba902b7-01'];
        yield 'a parent id of zeros' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-0000000000000000-01'];
        yield 'the version ff' => ['ff-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'];
        yield 'upper case' => ['00-4BF92F3577B34DA6A3CE929D0E0E4736-00F067AA0BA902B7-01'];
        yield 'a short trace id' => ['00-4bf92f3577b34da6a3ce929d0e0e47-00f067aa0ba902b7-01'];
        yield 'a short parent id' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902-01'];
        yield 'a missing field' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7'];
        yield 'an extra field' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01-extra'];
        yield 'text before' => ['x00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'];
        yield 'not hex' => ['00-zbf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'];
        yield 'no digits in flags' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-zz'];
        yield 'not hex version' => ['zz-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'];
    }

    #[DataProvider('invalidTraceparents')]
    public function testAnInvalidTraceparentIsNotUsed(string $traceparent): void
    {
        $resolved = new RequestIdResolver()->resolve(new ServerRequest('GET', '/', ['traceparent' => $traceparent]));

        $this->assertMatchesRegularExpression(self::UUID7, $resolved);
    }

    public function testAnotherHeaderNameIsRead(): void
    {
        $resolver = new RequestIdResolver('X-Correlation-Id');
        $request = new ServerRequest('GET', '/', ['X-Request-Id' => 'ignored', 'X-Correlation-Id' => 'wanted']);

        $this->assertSame('wanted', $resolver->resolve($request));
        $this->assertSame('X-Correlation-Id', $resolver->header());
    }

    public function testTheDefaultHeaderIsXRequestId(): void
    {
        $this->assertSame('X-Request-Id', new RequestIdResolver()->header());
    }

    public function testAUuidHoldsTheTimeTheVersionTheVariantAndTheRandomBytes(): void
    {
        // 2026-01-01 00:00:00.123456 UTC is 1767225600123 ms = 0x019b76daa87b
        $clock = new FrozenClock('2026-01-01 00:00:00.123456 UTC');
        $resolver = new RequestIdResolver(clock: $clock, random: static fn (int $length): string => str_repeat("\xff", $length));

        $this->assertSame('019b76da-a87b-7fff-bfff-ffffffffffff', $resolver->generate());

        $zeros = new RequestIdResolver(clock: $clock, random: static fn (int $length): string => str_repeat("\x00", $length));
        $this->assertSame('019b76da-a87b-7000-8000-000000000000', $zeros->generate());
    }

    public function testAskedForTenRandomBytes(): void
    {
        $asked = null;
        $resolver = new RequestIdResolver(random: static function (int $length) use (&$asked): string {
            $asked = $length;
            return random_bytes($length);
        });

        $resolver->generate();

        $this->assertSame(10, $asked);
    }

    public function testUuidsAreOrderedByTime(): void
    {
        $clock = new FrozenClock('2026-01-01 00:00:00 UTC');
        $resolver = new RequestIdResolver(clock: $clock);

        $first = $resolver->generate();
        $clock->advance(1);
        $second = $resolver->generate();

        $this->assertLessThan($second, $first);
        $this->assertNotSame($first, new RequestIdResolver(clock: $clock)->generate());
    }
}
