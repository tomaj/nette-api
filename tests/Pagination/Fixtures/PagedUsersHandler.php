<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination\Fixtures;

use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Offset pagination from the properties of a typed input DTO
 */
final class PagedUsersHandler extends TypedHandler
{
    public function __construct(private readonly PaginationConfig $pagination)
    {
        parent::__construct();
    }

    public function handleDto(PagedUsersInput $input): ResponseInterface
    {
        $page = $this->pagination->offsetFromValues($input->page, $input->limit);
        return $this->pagination->offsetResponse([['id' => $page->offset() + 1]], $page, 50);
    }
}
