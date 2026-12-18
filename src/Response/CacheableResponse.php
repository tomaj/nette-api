<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use DateTimeImmutable;
use DateTimeInterface;
use Nette\Http\IResponse;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Caching\ETag;
use Tomaj\NetteApi\Caching\HttpDate;

/**
 * Implements CacheableResponseInterface; send() of the response calls sendCachingHeaders()
 */
trait CacheableResponse
{
    private ?string $etag = null;

    private bool $autoETag = false;

    private bool $weakETag = false;

    private ?DateTimeImmutable $lastModified = null;

    private ?CacheControl $cacheControl = null;

    public function withETag(?string $etag = null, bool $weak = false): static
    {
        $response = clone $this;
        $response->etag = $etag === null ? null : ETag::of($etag, $weak);
        $response->autoETag = $etag === null;
        $response->weakETag = $weak;
        return $response;
    }

    public function withLastModified(DateTimeInterface $lastModified): static
    {
        $response = clone $this;
        $response->lastModified = DateTimeImmutable::createFromInterface($lastModified);
        return $response;
    }

    public function withCacheControl(CacheControl $cacheControl): static
    {
        $response = clone $this;
        $response->cacheControl = $cacheControl;
        return $response;
    }

    public function getETag(): ?string
    {
        return $this->etag;
    }

    public function getLastModified(): ?DateTimeImmutable
    {
        return $this->lastModified;
    }

    public function getCacheControl(): ?CacheControl
    {
        return $this->cacheControl;
    }

    public function hasValidators(): bool
    {
        return $this->autoETag || $this->etag !== null || $this->lastModified !== null;
    }

    /**
     * @param string|null $body the encoded body an automatic ETag is made of
     */
    private function sendCachingHeaders(IResponse $httpResponse, ?string $body = null): void
    {
        if ($this->autoETag && $body !== null) {
            $httpResponse->setHeader('ETag', ETag::ofBody($body, $this->weakETag));
        } elseif ($this->etag !== null) {
            $httpResponse->setHeader('ETag', $this->etag);
        }
        if ($this->lastModified !== null) {
            $httpResponse->setHeader('Last-Modified', HttpDate::format($this->lastModified));
        }
        if ($this->cacheControl !== null) {
            // PHP sessions send Pragma and Expires that would contradict it
            $httpResponse->deleteHeader('Pragma');
            $httpResponse->deleteHeader('Expires');
            $httpResponse->setHeader('Cache-Control', (string) $this->cacheControl);
        }
    }
}
