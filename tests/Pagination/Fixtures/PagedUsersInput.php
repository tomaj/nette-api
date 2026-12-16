<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination\Fixtures;

use Tomaj\NetteApi\Input\Query;

final readonly class PagedUsersInput
{
    public function __construct(
        #[Query]
        public ?string $page = null,
        #[Query]
        public ?string $limit = null,
        #[Query]
        public ?string $cursor = null,
    ) {
    }
}
