<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Link\ApiLink;

/**
 * Makes the URL of another page of the endpoint through ApiLink
 */
final readonly class PaginationLinks
{
    /**
     * @param array<string, mixed> $query the other query params of the request, for example filters, kept in every link
     */
    public function __construct(
        private ApiLink $apiLink,
        private EndpointInterface $endpoint,
        private array $query = [],
    ) {
    }

    /**
     * @param array<string, mixed> $pagination the pagination params of the page, they replace the same names of the query
     */
    public function url(array $pagination): string
    {
        return $this->apiLink->link($this->endpoint, array_merge($this->query, $pagination));
    }
}
