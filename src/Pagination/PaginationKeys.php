<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use InvalidArgumentException;

/**
 * The names of the three top-level keys of a paginated response
 */
final readonly class PaginationKeys
{
    public function __construct(
        public string $data = 'data',
        public string $meta = 'meta',
        public string $links = 'links',
    ) {
        if ($data === '' || $meta === '' || $links === '') {
            throw new InvalidArgumentException('A key of a paginated response cannot be empty.');
        }
        if (count(array_unique([$data, $meta, $links])) !== 3) {
            throw new InvalidArgumentException(sprintf("The keys of a paginated response must differ, got data '%s', meta '%s' and links '%s'.", $data, $meta, $links));
        }
    }
}
