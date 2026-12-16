<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\Output\OutputInterface;
use Tomaj\NetteApi\Pagination\OffsetPagination;
use Tomaj\NetteApi\Pagination\PaginatedOutput;
use Tomaj\NetteApi\Pagination\PaginatedResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * A list with params() and outputs() of the pagination helpers
 */
final class ListedHandler extends BaseHandler
{
    public function __construct(private readonly ApiLink $apiLink)
    {
        parent::__construct();
    }

    public function params(): array
    {
        return OffsetPagination::params(defaultLimit: 2, maxLimit: 5);
    }

    /**
     * @return array<OutputInterface>
     */
    public function outputs(): array
    {
        $item = ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]];
        return [PaginatedOutput::offset($item)];
    }

    public function handle(array $params): ResponseInterface
    {
        $page = OffsetPagination::fromParams($params, 2, 5);
        return PaginatedResponse::offset([['id' => 1]], $page, 7, $this->paginationLinks($this->apiLink, ['q' => 'ada']));
    }
}
