<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Pagination\InvalidPaginationException;
use Tomaj\NetteApi\Pagination\OffsetPagination;

final class OffsetPaginationTest extends TestCase
{
    public function testWithoutValuesTheDefaultsApply(): void
    {
        $pagination = OffsetPagination::fromParams([], defaultLimit: 20, maxLimit: 100);

        $this->assertSame(1, $pagination->page);
        $this->assertSame(20, $pagination->limit);
        $this->assertSame(0, $pagination->offset());
    }

    public function testValuesFromTheQueryAreStringsOfDigits(): void
    {
        $pagination = OffsetPagination::fromParams(['page' => '3', 'limit' => '25']);

        $this->assertSame(3, $pagination->page);
        $this->assertSame(25, $pagination->limit);
        $this->assertSame(50, $pagination->offset());
    }

    public function testIntegersAndTheBoundsAreAccepted(): void
    {
        $this->assertSame(100, OffsetPagination::fromValues(1, 100, 20, 100)->limit);
        $this->assertSame(1, OffsetPagination::fromValues(1, 1, 20, 100)->limit);
        $this->assertSame(intdiv(PHP_INT_MAX, 100), OffsetPagination::fromValues(intdiv(PHP_INT_MAX, 100), 1, 20, 100)->page);
    }

    /**
     * @return \Iterator<string, array{array<string, mixed>, string, string}>
     */
    public static function badValues(): \Iterator
    {
        yield 'page zero' => [['page' => '0'], 'page', 'page must be a whole number from 1.'];
        yield 'negative page' => [['page' => '-1'], 'page', 'page must be a whole number from 1.'];
        yield 'page not a number' => [['page' => 'abc'], 'page', 'page must be a whole number from 1.'];
        yield 'page with a fraction' => [['page' => '1.5'], 'page', 'page must be a whole number from 1.'];
        yield 'empty page' => [['page' => ''], 'page', 'page must be a whole number from 1.'];
        yield 'page as a list' => [['page' => ['1']], 'page', 'page must be a whole number from 1.'];
        yield 'page of many digits' => [['page' => '9999999999999999999'], 'page', 'page must be a whole number from 1.'];
        yield 'page too high to count the offset' => [['page' => (string) (intdiv(PHP_INT_MAX, 100) + 1)], 'page', 'page must be at most ' . intdiv(PHP_INT_MAX, 100) . '.'];
        yield 'limit zero' => [['limit' => '0'], 'limit', 'limit must be a whole number from 1.'];
        yield 'limit over the max' => [['limit' => '101'], 'limit', 'limit must be at most 100.'];
        yield 'limit as a float' => [['limit' => 20.0], 'limit', 'limit must be a whole number from 1.'];
        yield 'limit with a sign' => [['limit' => '+5'], 'limit', 'limit must be a whole number from 1.'];
        yield 'limit with a new line' => [['limit' => "5\n"], 'limit', 'limit must be a whole number from 1.'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('badValues')]
    public function testAValueOutOfBoundsIsRefusedWithItsParam(array $params, string $param, string $message): void
    {
        try {
            OffsetPagination::fromParams($params, 20, 100);
            $this->fail('The value was accepted.');
        } catch (InvalidPaginationException $exception) {
            $this->assertSame($param, $exception->getParam());
            $this->assertSame($message, $exception->getMessage());
        }
    }

    public function testTheLimitsOfTheDeclaredParamsMatchTheOnesFromParamsChecks(): void
    {
        [$page, $limit] = OffsetPagination::params(defaultLimit: 15, maxLimit: 50);

        $this->assertSame('page', $page->getKey());
        $this->assertSame(1, $page->getDefault());
        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'default' => 1], $page->getOpenApiSchema());
        $this->assertSame('limit', $limit->getKey());
        $this->assertSame(15, $limit->getDefault());
        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 15], $limit->getOpenApiSchema());
        $this->assertFalse($page->isRequired());
        $this->assertFalse($limit->isRequired());
    }

    public function testTheParamsHaveTheDefaultLimitsWithoutArguments(): void
    {
        $limit = OffsetPagination::params()[1];

        $this->assertSame(20, $limit->getDefault());
        $this->assertSame(100, $limit->getOpenApiSchema()['maximum']);
    }

    public function testThePagesAreRoundedUpAndThereIsAlwaysOne(): void
    {
        $pagination = new OffsetPagination(1, 20);

        $this->assertSame(7, $pagination->pages(134));
        $this->assertSame(6, $pagination->pages(120));
        $this->assertSame(1, $pagination->pages(0));
        $this->assertSame(1, $pagination->pages(1));
    }

    /**
     * @return \Iterator<string, array{int, int}>
     */
    public static function badLimits(): \Iterator
    {
        yield 'default zero' => [0, 100];
        yield 'default negative' => [-1, 100];
        yield 'max under default' => [20, 19];
    }

    #[DataProvider('badLimits')]
    public function testLimitsThatCannotWorkAreRefused(int $defaultLimit, int $maxLimit): void
    {
        $this->expectException(\InvalidArgumentException::class);
        OffsetPagination::params($defaultLimit, $maxLimit);
    }

    public function testMaxEqualToTheDefaultIsAllowed(): void
    {
        $this->assertSame(10, OffsetPagination::fromParams([], 10, 10)->limit);
    }

    public function testTheLimitsAreCheckedBeforeTheValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The max limit 5 cannot be lower than the default limit 10.');
        OffsetPagination::fromValues(null, null, 10, 5);
    }
}
