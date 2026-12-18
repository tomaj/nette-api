<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Caching;

use InvalidArgumentException;

/**
 * The api: caching: settings, for ApiPresenter::setCaching() and the OpenAPI spec. Both are off by default.
 */
final readonly class CachingConfig
{
    public ?CacheControl $defaultCacheControl;

    /**
     * @param string|null $defaultCacheControl Cache-Control of every successful response whose endpoint sets none, for example 'no-store'
     * @param bool $autoETag every 200 answer to GET and HEAD without an ETag gets one made of its body
     * @throws InvalidArgumentException when $defaultCacheControl is not a Cache-Control value
     */
    public function __construct(?string $defaultCacheControl = null, public bool $autoETag = false)
    {
        $this->defaultCacheControl = $defaultCacheControl === null ? null : CacheControl::fromString($defaultCacheControl);
    }
}
