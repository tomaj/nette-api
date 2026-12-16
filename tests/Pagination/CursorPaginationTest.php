<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Pagination\CursorPagination;
use Tomaj\NetteApi\Pagination\InvalidPaginationException;

final class CursorPaginationTest extends TestCase
{
    private const string SECRET = 'a-secret-of-32-characters-or-more';

    public function testWithoutACursorItIsTheFirstPage(): void
    {
        $pagination = CursorPagination::fromParams([], self::SECRET);

        $this->assertNull($pagination->cursor);
        $this->assertSame(20, $pagination->limit);
    }

    public function testAnEmptyCursorIsTheFirstPage(): void
    {
        $this->assertNull(CursorPagination::fromParams(['cursor' => ''], self::SECRET)->cursor);
    }

    /**
     * @return \Iterator<string, array{mixed}>
     */
    public static function values(): \Iterator
    {
        yield 'an id' => [42];
        yield 'a string with a slash and unicode' => ['a/b ž'];
        yield 'a pair of a date and an id' => [['2026-01-01T10:00:00+00:00', 7]];
        yield 'zero' => [0];
        yield 'false' => [false];
    }

    #[DataProvider('values')]
    public function testACursorItSignedIsReadBack(mixed $value): void
    {
        $pagination = CursorPagination::fromParams([], self::SECRET);
        $cursor = $pagination->encode($value);

        $read = CursorPagination::fromParams(['cursor' => $cursor, 'limit' => '5'], self::SECRET, defaultLimit: 20, maxLimit: 100);

        $this->assertSame($value, $read->cursor);
        $this->assertSame(5, $read->limit);
    }

    public function testTheCursorIsAPayloadAndASignatureInBase64Url(): void
    {
        $cursor = CursorPagination::fromParams([], self::SECRET)->encode('id?>=~ 1');

        $this->assertMatchesRegularExpression('~^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}$~D', $cursor);
        [$payload] = explode('.', $cursor);
        $this->assertSame('"id?>=~ 1"', base64_decode(strtr($payload, '-_', '+/'), true));
    }

    public function testTheSignatureIsHmacSha256OfThePayload(): void
    {
        $cursor = CursorPagination::fromParams([], self::SECRET)->encode(5);

        [$payload, $signature] = explode('.', $cursor);
        $this->assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, self::SECRET, true)), '+/', '-_'), '='), $signature);
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function tampered(): \Iterator
    {
        yield 'another payload with the old signature' => ['payload'];
        yield 'a changed signature' => ['signature'];
        yield 'without a signature' => ['unsigned'];
        yield 'with an empty signature' => ['empty signature'];
        yield 'with a third part' => ['third part'];
        yield 'plain json' => ['plain'];
        yield 'a payload and the signature of another secret' => ['other secret'];
        yield 'longer than a cursor can be' => ['long'];
    }

    #[DataProvider('tampered')]
    public function testACursorThatWasChangedIsRefused(string $change): void
    {
        $cursor = CursorPagination::fromParams([], self::SECRET)->encode(42);
        [$payload, $signature] = explode('.', $cursor);
        $changed = match ($change) {
            'payload' => rtrim(strtr(base64_encode('43'), '+/', '-_'), '=') . '.' . $signature,
            'signature' => substr($cursor, 0, -1) . (str_ends_with($cursor, 'A') ? 'B' : 'A'),
            'unsigned' => $payload,
            'empty signature' => $payload . '.',
            'third part' => $cursor . '.x',
            'plain' => '42',
            'other secret' => $payload . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, 'another-secret-with-32-characters', true)), '+/', '-_'), '='),
            'long' => str_repeat('a', 2049),
        };

        try {
            CursorPagination::fromParams(['cursor' => $changed], self::SECRET);
            $this->fail('The cursor was accepted.');
        } catch (InvalidPaginationException $exception) {
            $this->assertSame('cursor', $exception->getParam());
            $this->assertSame('cursor is not valid.', $exception->getMessage());
        }
    }

    public function testACursorOfAnotherSecretIsRefused(): void
    {
        $cursor = CursorPagination::fromParams([], 'another-secret-with-32-characters')->encode(42);

        $this->expectException(InvalidPaginationException::class);
        CursorPagination::fromParams(['cursor' => $cursor], self::SECRET);
    }

    public function testACursorThatIsNotAStringIsRefused(): void
    {
        $this->expectException(InvalidPaginationException::class);
        CursorPagination::fromParams(['cursor' => ['a']], self::SECRET);
    }

    public function testASignedValueThatIsNotJsonIsRefused(): void
    {
        $payload = rtrim(strtr(base64_encode('{not json'), '+/', '-_'), '=');
        $cursor = $payload . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, self::SECRET, true)), '+/', '-_'), '=');

        $this->expectException(InvalidPaginationException::class);
        CursorPagination::fromParams(['cursor' => $cursor], self::SECRET);
    }

    public function testASignedValueThatIsNotBase64IsRefused(): void
    {
        $payload = '!!!';
        $cursor = $payload . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, self::SECRET, true)), '+/', '-_'), '=');

        $this->expectException(InvalidPaginationException::class);
        CursorPagination::fromParams(['cursor' => $cursor], self::SECRET);
    }

    public function testTheLimitFollowsTheSameBoundsAsTheOffsetOne(): void
    {
        $this->assertSame(100, CursorPagination::fromParams(['limit' => '100'], self::SECRET)->limit);

        $this->expectException(InvalidPaginationException::class);
        $this->expectExceptionMessage('limit must be at most 100.');
        CursorPagination::fromParams(['limit' => '101'], self::SECRET);
    }

    public function testWithoutASecretNothingIsSigned(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('the secret is empty');
        CursorPagination::fromParams([], '');
    }

    public function testTheParamsDescribeTheCursorAndTheLimit(): void
    {
        [$cursor, $limit] = CursorPagination::params(defaultLimit: 10, maxLimit: 30);

        $this->assertSame('cursor', $cursor->getKey());
        $this->assertNull($cursor->getDefault());
        $this->assertSame(['type' => 'string', 'maxLength' => 2048], $cursor->getOpenApiSchema());
        $this->assertSame('limit', $limit->getKey());
        $this->assertSame(10, $limit->getDefault());
        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'default' => 10], $limit->getOpenApiSchema());
    }

    public function testTheParamsHaveTheDefaultLimitsWithoutArguments(): void
    {
        $limit = CursorPagination::params()[1];

        $this->assertSame(20, $limit->getDefault());
        $this->assertSame(100, $limit->getOpenApiSchema()['maximum']);
    }

    public function testTheLimitsAreCheckedBeforeTheValues(): void
    {
        // a limit of 7 is over the max of 5 as a value, but the settings themselves are wrong and are named first
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The max limit 5 cannot be lower than the default limit 10.');
        CursorPagination::fromValues(null, 7, self::SECRET, 10, 5);
    }

    public function testLimitsThatCannotWorkAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CursorPagination::params(50, 10);
    }

    public function testACursorOfTheLongestLengthIsSignedAndReadBack(): void
    {
        $pagination = new CursorPagination(null, 20, self::SECRET);
        $cursor = $pagination->encode(str_repeat('a', 1501));

        $this->assertSame(2048, strlen($cursor));
        $this->assertSame(str_repeat('a', 1501), CursorPagination::fromParams(['cursor' => $cursor], self::SECRET)->cursor);
    }

    public function testACursorThatWouldBeLongerThanARequestMayCarryIsNotSigned(): void
    {
        $pagination = new CursorPagination(null, 20, self::SECRET);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('at most 2048 characters, got 2050');
        $pagination->encode(str_repeat('a', 1502));
    }

    public function testAValueNestedFifteenLevelsDeepIsSignedAndReadBack(): void
    {
        $pagination = new CursorPagination(null, 20, self::SECRET);
        $value = self::nested(15);

        $this->assertSame($value, CursorPagination::fromParams(['cursor' => $pagination->encode($value)], self::SECRET)->cursor);
    }

    public function testAValueNestedDeeperThanTheyAreReadIsNotSigned(): void
    {
        $pagination = new CursorPagination(null, 20, self::SECRET);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('nest arrays at most 15 levels deep');
        $pagination->encode(self::nested(16));
    }

    public function testAValueThatIsNotValidJsonIsNotSignedAndTheReasonIsSaid(): void
    {
        $pagination = new CursorPagination(null, 20, self::SECRET);

        try {
            $pagination->encode("\xB1\x31");
            $this->fail('The value was signed.');
        } catch (\LogicException $exception) {
            $this->assertSame('A cursor must be a JSON value: Malformed UTF-8 characters, possibly incorrectly encoded.', $exception->getMessage());
            $this->assertSame(0, $exception->getCode());
            $this->assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    /**
     * @return array<int, mixed>
     */
    private static function nested(int $levels): array
    {
        $value = [1];
        for ($i = 1; $i < $levels; $i++) {
            $value = [$value];
        }
        return $value;
    }
}
