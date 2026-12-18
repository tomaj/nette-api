<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Output;

use Tomaj\NetteApi\Caching\CacheControl;

abstract class AbstractOutput implements OutputInterface
{
    /** @var array<string, mixed> */
    protected array $examples = [];

    private ?CachingHeaders $cachingHeaders = null;

    public function __construct(protected int $code, protected string $description = '')
    {
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Says in the OpenAPI spec which caching headers this response has; the handler sends them, see withETag().
     * On a GET it also documents 304, on another method with an ETag 412.
     */
    public function documentCaching(bool $etag = true, bool $lastModified = false, ?CacheControl $cacheControl = null): static
    {
        $this->cachingHeaders = new CachingHeaders($etag, $lastModified, $cacheControl);
        return $this;
    }

    /** @internal for the OpenAPI spec */
    public function getCachingHeaders(): ?CachingHeaders
    {
        return $this->cachingHeaders;
    }

    /**
     * @param string $name Example name
     * @param mixed $example Example
     */
    public function addExample(string $name, mixed $example): self
    {
        $this->examples[$name] = $example;
        return $this;
    }

    /**
     * Returns first example
     */
    public function getExample(): mixed
    {
        if (empty($this->examples)) {
            return null;
        }

        return reset($this->examples);
    }

    /**
     * Returns all examples
     * @return array<string, mixed>
     */
    public function getExamples(): array
    {
        return $this->examples;
    }
}
