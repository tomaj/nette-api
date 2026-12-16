<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use InvalidArgumentException;
use LogicException;
use Tomaj\NetteApi\Params\ParamInterface;

/**
 * The api: pagination: settings, registered as a service. Its methods are the static helpers of OffsetPagination,
 * CursorPagination, PaginatedResponse and PaginatedOutput with these settings filled in.
 */
final readonly class PaginationConfig
{
    private const int MIN_SECRET_LENGTH = 16;

    public function __construct(
        public int $defaultLimit = OffsetPagination::DEFAULT_LIMIT,
        public int $maxLimit = OffsetPagination::MAX_LIMIT,
        public ?string $cursorSecret = null,
        public PaginationKeys $keys = new PaginationKeys(),
    ) {
        PaginationLimits::check($defaultLimit, $maxLimit);
        if ($cursorSecret !== null && strlen($cursorSecret) < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException(sprintf('The cursor secret must have at least %d characters, so that nobody can guess it.', self::MIN_SECRET_LENGTH));
        }
    }

    /**
     * @return list<ParamInterface>
     */
    public function offsetParams(): array
    {
        return OffsetPagination::params($this->defaultLimit, $this->maxLimit);
    }

    /**
     * @return list<ParamInterface>
     */
    public function cursorParams(): array
    {
        return CursorPagination::params($this->defaultLimit, $this->maxLimit);
    }

    /**
     * @param array<string, mixed> $params the params of handle()
     * @throws InvalidPaginationException
     */
    public function offsetFromParams(array $params): OffsetPagination
    {
        return OffsetPagination::fromParams($params, $this->defaultLimit, $this->maxLimit);
    }

    /**
     * @throws InvalidPaginationException
     */
    public function offsetFromValues(mixed $page, mixed $limit): OffsetPagination
    {
        return OffsetPagination::fromValues($page, $limit, $this->defaultLimit, $this->maxLimit);
    }

    /**
     * @param array<string, mixed> $params the params of handle()
     * @throws InvalidPaginationException
     */
    public function cursorFromParams(array $params): CursorPagination
    {
        return CursorPagination::fromParams($params, $this->secret(), $this->defaultLimit, $this->maxLimit);
    }

    /**
     * @throws InvalidPaginationException
     */
    public function cursorFromValues(mixed $cursor, mixed $limit): CursorPagination
    {
        return CursorPagination::fromValues($cursor, $limit, $this->secret(), $this->defaultLimit, $this->maxLimit);
    }

    /**
     * @param list<mixed> $items
     */
    public function offsetResponse(array $items, OffsetPagination $pagination, int $total, ?PaginationLinks $links = null): PaginatedResponse
    {
        return PaginatedResponse::offset($items, $pagination, $total, $links, $this->keys);
    }

    /**
     * @param list<mixed> $items
     */
    public function cursorResponse(array $items, CursorPagination $pagination, mixed $nextCursor = null, mixed $prevCursor = null, ?PaginationLinks $links = null): PaginatedResponse
    {
        return PaginatedResponse::cursor($items, $pagination, $nextCursor, $prevCursor, $links, $this->keys);
    }

    /**
     * @param array<string, mixed>|string $itemSchema
     */
    public function offsetOutput(array|string $itemSchema): PaginatedOutput
    {
        return PaginatedOutput::offset($itemSchema, $this->keys);
    }

    /**
     * @param array<string, mixed>|string $itemSchema
     */
    public function cursorOutput(array|string $itemSchema): PaginatedOutput
    {
        return PaginatedOutput::cursor($itemSchema, $this->keys);
    }

    private function secret(): string
    {
        return $this->cursorSecret ?? throw new LogicException('Cursors are signed with a secret, set api.pagination.cursorSecret, for example cursorSecret: %env.API_CURSOR_SECRET%.');
    }
}
