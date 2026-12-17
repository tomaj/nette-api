<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Caching;

use DateTimeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The conditional headers of one request, evaluated in the order of RFC 9110, 13.2.2.
 * If-Unmodified-Since and If-Range are not read.
 *
 * @internal
 */
final readonly class Preconditions
{
    public const int NOT_MODIFIED = 304;

    public const int FAILED = 412;

    public function __construct(
        private string $method,
        private string $ifMatch = '',
        private string $ifNoneMatch = '',
        private string $ifModifiedSince = '',
    ) {
    }

    public static function of(ServerRequestInterface $request): self
    {
        return new self(
            strtoupper($request->getMethod()),
            trim($request->getHeaderLine('If-Match')),
            trim($request->getHeaderLine('If-None-Match')),
            trim($request->getHeaderLine('If-Modified-Since')),
        );
    }

    /** GET and HEAD */
    public function isRead(): bool
    {
        return $this->method === 'GET' || $this->method === 'HEAD';
    }

    /**
     * @param string|null $etag as written in the ETag header, null when the current representation has none
     * @param bool $exists whether there is a current representation, which "*" asks for
     * @return int|null 304, 412, or null when the request is to be answered as usual
     */
    public function evaluate(?string $etag, ?DateTimeInterface $lastModified = null, bool $exists = true): ?int
    {
        if ($this->ifMatch !== '' && !$this->matches($this->ifMatch, $etag, $exists, strong: true)) {
            return self::FAILED;
        }
        if ($this->ifNoneMatch !== '') {
            if (!$this->matches($this->ifNoneMatch, $etag, $exists, strong: false)) {
                return null;
            }
            return $this->isRead() ? self::NOT_MODIFIED : self::FAILED;
        }
        $since = $this->isRead() ? HttpDate::parse($this->ifModifiedSince) : null;
        if ($since !== null && $lastModified !== null && $lastModified->getTimestamp() <= $since->getTimestamp()) {
            return self::NOT_MODIFIED;
        }

        return null;
    }

    private function matches(string $header, ?string $etag, bool $exists, bool $strong): bool
    {
        if ($header === '*') {
            return $exists;
        }

        return $etag !== null && ETag::isListed($etag, $header, $strong);
    }
}
