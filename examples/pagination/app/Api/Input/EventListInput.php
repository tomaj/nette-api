<?php

declare(strict_types=1);

namespace App\Api\Input;

use Tomaj\NetteApi\Input\Query;
use Tomaj\NetteApi\Validation\Range;

final readonly class EventListInput
{
    public function __construct(
        #[Query(description: 'Opaque cursor from the next or prev link of the previous page, leave it out for the first page')]
        public ?string $cursor = null,
        // the max limit comes from api.pagination, so only the lower bound is declared here
        #[Query(description: 'Items per page')]
        #[Range(min: 1)]
        public ?int $limit = null,
    ) {
    }
}
