<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination\Fixtures;

use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Cursor pagination from the properties of a typed input DTO
 */
final class PagedUsersCursorHandler extends TypedHandler
{
    public function __construct(private readonly PaginationConfig $pagination)
    {
        parent::__construct();
    }

    public function handleDto(PagedUsersInput $input): ResponseInterface
    {
        $cursor = $this->pagination->cursorFromValues($input->cursor, $input->limit);
        $after = is_int($cursor->cursor) ? $cursor->cursor : 0;
        return $this->pagination->cursorResponse([['id' => $after + 1]], $cursor, nextCursor: $after + 1);
    }
}
