<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

use League\Fractal\Manager;
use League\Fractal\ScopeFactoryInterface;
use Nette\Application\LinkGenerator;
use Nette\Application\UI\InvalidLinkException;
use Nette\InvalidStateException;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\Pagination\PaginationLinks;
use Tomaj\NetteApi\Response\ResponseInterface;

abstract class BaseHandler implements ApiHandlerInterface
{
    private ?Manager $fractal = null;

    /**
     * @var EndpointInterface|null
     */
    private ?EndpointInterface $endpoint = null;

    protected ?LinkGenerator $linkGenerator = null;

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
