<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

use DateTimeInterface;
use League\Fractal\Manager;
use League\Fractal\ScopeFactoryInterface;
use Nette\Application\LinkGenerator;
use Nette\Application\UI\InvalidLinkException;
use Nette\InvalidStateException;
use Nette\Security\IIdentity;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Caching\ETag;
use Tomaj\NetteApi\Caching\Preconditions;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\Pagination\PaginationLinks;
use Tomaj\NetteApi\Response\NotModifiedResponse;
use Tomaj\NetteApi\Response\PreconditionFailedResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

abstract class BaseHandler implements ApiHandlerInterface
{
    private ?Manager $fractal = null;

    /**
     * @var EndpointInterface|null
     */
    private ?EndpointInterface $endpoint = null;

    protected ?LinkGenerator $linkGenerator = null;

    private ?IIdentity $securityIdentity = null;
    private ?Preconditions $preconditions = null;

    public function __construct(?ScopeFactoryInterface $scopeFactory = null)
    {
        $this->fractal = new Manager($scopeFactory);
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function summary(): string
    {
        return '';
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function description(): string
    {
        return '';
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function params(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     * @return string[]
     */
    #[\Override]
    public function tags(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function deprecated(): bool
    {
        return false;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function outputs(): array
    {
        return [];
    }

    protected function getFractal(): Manager
    {
        if (!$this->fractal) {
            throw new InvalidStateException("Fractal manager isn't initialized. Did you call parent::__construct() in your handler constructor?");
        }

        return $this->fractal;
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    final public function setEndpointIdentifier(EndpointInterface $endpoint): void
    {
        $this->endpoint = $endpoint;
    }

    final public function getEndpoint(): ?EndpointInterface
    {
        return $this->endpoint;
    }

    /**
     * Called by the pipeline before every handle(), also with null, so one request never sees the caller of another.
     *
     * @internal
     */
    final public function setSecurityIdentity(?IIdentity $identity): void
    {
        $this->securityIdentity = $identity;
    }

    /**
     * The Nette Security identity of the caller that the authorization of the endpoint found, for example for a check
     * of who owns a record. Null when the authorization has none: no authorization, Basic, a token without an identity resolver.
     */
    final public function getSecurityIdentity(): ?IIdentity
    {
        return $this->securityIdentity;
    }

    /**
     * @internal ApiPresenter passes the conditional headers of each request before handle()
     */
    final public function setPreconditions(Preconditions $preconditions): void
    {
        $this->preconditions = $preconditions;
    }

    /**
     * For GET and HEAD: the 304 to return when the client has this version already, so handle() does not build the body.
     * Null when the body has to be sent. Give the response you build otherwise the same validators.
     *
     *     if ($notModified = $this->notModified(etag: $user->version)) {
     *         return $notModified;
     *     }
     *
     * @param string|null $etag the version of the data without quotes, as for withETag()
     * @param CacheControl|null $cacheControl the one the full response has
     */
    final protected function notModified(?string $etag = null, ?DateTimeInterface $lastModified = null, bool $weak = false, ?CacheControl $cacheControl = null): ?NotModifiedResponse
    {
        if ($this->preconditions === null || !$this->preconditions->isRead() || ($etag === null && $lastModified === null)) {
            return null;
        }
        $header = $etag === null ? null : ETag::of($etag, $weak);
        if ($this->preconditions->evaluate($header, $lastModified) !== Preconditions::NOT_MODIFIED) {
            return null;
        }

        $response = new NotModifiedResponse();
        if ($etag !== null) {
            $response = $response->withETag($etag, $weak);
        }
        if ($lastModified !== null) {
            $response = $response->withLastModified($lastModified);
        }

        return $cacheControl === null ? $response : $response->withCacheControl($cacheControl);
    }

    /**
     * Optimistic locking: call it before changing data, and return the 412 it gives when the If-Match of the request
     * does not name the current version, or its If-None-Match does. Null when the change can go on, also for a request
     * without these headers.
     *
     *     if ($failed = $this->preconditionFailed(etag: $user->version)) {
     *         return $failed;
     *     }
     *
     * The check and the write are two steps: guard the write too, for example UPDATE ... WHERE version = ?.
     *
     * @param string|null $etag the current version without quotes, null when the resource does not exist
     */
    final protected function preconditionFailed(?string $etag): ?PreconditionFailedResponse
    {
        if ($this->preconditions === null) {
            return null;
        }
        $header = $etag === null ? null : ETag::of($etag);

        return $this->preconditions->evaluate($header, exists: $etag !== null) === Preconditions::FAILED ? new PreconditionFailedResponse() : null;
    }

    /**
     * Set link generator to handler
     *
     *
     */
    final public function setupLinkGenerator(LinkGenerator $linkGenerator): self
    {
        $this->linkGenerator = $linkGenerator;
        return $this;
    }

    /**
     * Create link to actual handler endpoint, a {name} segment of a URL template is filled from $params[name]
     *
     * @param array<string,mixed> $params
     *
     * @throws InvalidLinkException if handler doesn't have linkgenerator or endpoint
     */
    final public function createLink(array $params = []): string
    {
        if (!$this->linkGenerator) {
            throw new InvalidStateException('You have setupLinkGenerator for this handler if you want to generate link in this handler');
        }

        if (!$this->endpoint) {
            throw new InvalidStateException('You have setEndpoint() for this handler if you want to generate link in this handler');
        }

        return new ApiLink($this->linkGenerator)->link($this->endpoint, $params);
    }

    /**
     * The links to the other pages of this endpoint for a PaginatedResponse
     *
     * @param array<string,mixed> $query the other query params of the request, for example filters, kept in every link
     *
     * @throws InvalidStateException if the handler has no endpoint
     */
    final protected function paginationLinks(ApiLink $apiLink, array $query = []): PaginationLinks
    {
        if (!$this->endpoint) {
            throw new InvalidStateException('The handler has no endpoint yet, paginationLinks() works in handle() of a registered handler.');
        }

        return new PaginationLinks($apiLink, $this->endpoint, $query);
    }

    /**
     * {@inheritdoc}
     * @param array<string,mixed> $params
     */
    #[\Override]
    abstract public function handle(array $params): ResponseInterface;
}
