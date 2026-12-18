<?php

declare(strict_types=1);

namespace Tomaj\NetteApi;

use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Psr\Http\Server\MiddlewareInterface;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\RateLimit\LegacyRateLimitAdapter;
use Tomaj\NetteApi\RateLimit\NoRateLimit;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitInterface;

final readonly class Api
{
    private RateLimiterInterface $rateLimit;

    public function __construct(
        private EndpointInterface $endpoint,
        private ApiHandlerInterface $handler,
        private ApiAuthorizationInterface $authorization,
        RateLimiterInterface|RateLimitInterface|null $rateLimit = null,
        /** @var list<MiddlewareInterface> PSR-15 middlewares of this endpoint only */
        private array $middlewares = [],
        private ?Deprecation $deprecation = null,
        private ?IdempotencyPolicy $idempotency = null,
    ) {
        $this->rateLimit = $rateLimit === null ? new NoRateLimit() : LegacyRateLimitAdapter::wrap($rateLimit);
    }

    public function getEndpoint(): EndpointInterface
    {
        return $this->endpoint;
    }

    public function getHandler(): ApiHandlerInterface
    {
        return $this->handler;
    }

    public function getAuthorization(): ApiAuthorizationInterface
    {
        return $this->authorization;
    }

    /**
     * The rate limit of the endpoint; a RateLimitInterface of 3.x is wrapped in LegacyRateLimitAdapter
     */
    public function getRateLimit(): RateLimiterInterface
    {
        return $this->rateLimit;
    }

    /**
     * The announced end of the endpoint, null when it is not announced
     */
    public function getDeprecation(): ?Deprecation
    {
        return $this->deprecation;
    }

    /**
     * @return list<MiddlewareInterface>
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * How the endpoint answers the Idempotency-Key header, null when it ignores the header
     */
    public function getIdempotency(): ?IdempotencyPolicy
    {
        return $this->idempotency;
    }
}
