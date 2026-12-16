<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\ParamInterface;

/**
 * Page and limit of a request, for a list that is cut by an offset
 */
final readonly class OffsetPagination
{
    public const string PAGE = 'page';

    public const string LIMIT = 'limit';

    public const int DEFAULT_LIMIT = 20;

    public const int MAX_LIMIT = 100;

    /**
     * @param int $page counted from 1
     * @param int $limit
     */
    public function __construct(public int $page, public int $limit)
    {
    }

    /**
     * The page and limit params, spread them into params() of a handler
     *
     * @return list<ParamInterface>
     */
    public static function params(int $defaultLimit = self::DEFAULT_LIMIT, int $maxLimit = self::MAX_LIMIT): array
    {
        PaginationLimits::check($defaultLimit, $maxLimit);

        // no value type: a value that is not a number must reach fromParams() to be refused, an INTEGER param would turn it into null
        return [
            (new GetInputParam(self::PAGE))
                ->setDefault(1)
                ->setDescription('Page number, counted from 1')
                ->setOpenApiSchema(['type' => 'integer', 'minimum' => 1, 'default' => 1]),
            (new GetInputParam(self::LIMIT))
                ->setDefault($defaultLimit)
                ->setDescription('Items per page')
                ->setOpenApiSchema(['type' => 'integer', 'minimum' => 1, 'maximum' => $maxLimit, 'default' => $defaultLimit]),
        ];
    }

    /**
     * @param array<string, mixed> $params the params of handle()
     * @throws InvalidPaginationException a page or a limit out of bounds, answered with 400
     */
    public static function fromParams(array $params, int $defaultLimit = self::DEFAULT_LIMIT, int $maxLimit = self::MAX_LIMIT): self
    {
        return self::fromValues($params[self::PAGE] ?? null, $params[self::LIMIT] ?? null, $defaultLimit, $maxLimit);
    }

    /**
     * For a typed input DTO: pass its page and limit properties. null is the default.
     *
     * @throws InvalidPaginationException a page or a limit out of bounds, answered with 400
     */
    public static function fromValues(mixed $page, mixed $limit, int $defaultLimit = self::DEFAULT_LIMIT, int $maxLimit = self::MAX_LIMIT): self
    {
        PaginationLimits::check($defaultLimit, $maxLimit);

        return new self(
            PaginationLimits::integer(self::PAGE, $page, 1, self::maxPage($maxLimit)),
            PaginationLimits::integer(self::LIMIT, $limit, $defaultLimit, $maxLimit),
        );
    }

    /**
     * The number of items to skip
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    public function pages(int $total): int
    {
        return max(1, (int) ceil($total / $this->limit));
    }

    /**
     * The last page that keeps offset() within an integer
     */
    private static function maxPage(int $maxLimit): int
    {
        return intdiv(PHP_INT_MAX, $maxLimit);
    }
}
