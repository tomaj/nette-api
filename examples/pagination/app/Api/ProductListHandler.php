<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Offset pagination: page and limit, the total and a link to every page
 */
#[Get(1, 'products')]
final class ProductListHandler extends BaseHandler
{
    private const int TOTAL = 23;

    public function __construct(private readonly PaginationConfig $pagination, private readonly ApiLink $apiLink)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'List products page by page';
    }

    public function params(): array
    {
        // page and limit, with the default and the max limit from api.pagination
        return $this->pagination->offsetParams();
    }

    public function outputs(): array
    {
        // the wrapper with data, meta and links around the schema of one item, checked after handle() unless APP_ENV is production
        return [
            $this->pagination->offsetOutput([
                'type' => 'object',
                'required' => ['id', 'name'],
                'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
            ]),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        // a page or a limit out of bounds throws, and ApiPresenter answers 400
        $page = $this->pagination->offsetFromParams($params);

        $items = [];
        for ($id = $page->offset() + 1; $id <= min(self::TOTAL, $page->offset() + $page->limit); $id++) {
            $items[] = ['id' => $id, 'name' => "Product $id"];
        }

        // links in the body and in the Link header, made by ApiLink from the URL of this endpoint
        return $this->pagination->offsetResponse($items, $page, self::TOTAL, $this->paginationLinks($this->apiLink));
    }
}
