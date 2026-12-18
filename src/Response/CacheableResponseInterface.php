<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use DateTimeImmutable;
use DateTimeInterface;
use Tomaj\NetteApi\Caching\CacheControl;

/**
 * A response with cache validators and Cache-Control. The with* methods return a changed copy.
 */
interface CacheableResponseInterface extends ResponseInterface
{
    /**
     * @param string|null $etag the version of the data without quotes, for example 'v42'; null makes one from the body
     * @param bool $weak W/"...": the same content, but not byte for byte; If-Match never matches a weak ETag
     */
    public function withETag(?string $etag = null, bool $weak = false): static;

    public function withLastModified(DateTimeInterface $lastModified): static;

    public function withCacheControl(CacheControl $cacheControl): static;

    /** as written in the header, null when not set or made from the body while sending */
    public function getETag(): ?string;

    public function getLastModified(): ?DateTimeImmutable;

    public function getCacheControl(): ?CacheControl;

    /** an ETag or Last-Modified will be sent, so conditional requests are evaluated */
    public function hasValidators(): bool;
}
