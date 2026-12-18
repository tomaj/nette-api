<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Output;

use Tomaj\NetteApi\Caching\CacheControl;

/**
 * What AbstractOutput::documentCaching() declares
 *
 * @internal
 */
final readonly class CachingHeaders
{
    public function __construct(
        public bool $etag,
        public bool $lastModified,
        public ?CacheControl $cacheControl,
    ) {
    }
}
