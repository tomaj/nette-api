<?php

declare(strict_types=1);

namespace Tomaj\NetteApi;

use Nette\DI\Container;
use Nette\DI\MissingServiceException;
use Nette\Http\Response;
use Psr\Http\Server\MiddlewareInterface;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Handlers\CorsPreflightHandler;
use Tomaj\NetteApi\Handlers\CorsPreflightHandlerInterface;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Input\DtoMetadataRegistry;
use Tomaj\NetteApi\Input\EndpointTemplate;
use Tomaj\NetteApi\Params\PathValues;
use Tomaj\NetteApi\RateLimit\AutowiredRateLimit;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitInterface;

class ApiDecider
{
    /** @var list<ApiHolder> */
    private array $apis = [];

    private ?ApiHandlerInterface $globalPreflightHandler = null;

    /** @var array<array-key, list<MiddlewareInterface>> */
    private array $versionMiddlewares = [];

    public function __construct(
        private readonly Container $container,
    ) {
    }

    /**
     * Get api handler that match input method, version, package and apiAction.
     * If decider cannot find handler for given handler, returns defaults.
     *
     * An endpoint with {name} segments is found here only by its literal URL, for example by the API console;
     * a request with the values in the path is matched by matchPath().
     *
     * @param string   $apiAction
     *
     * @return Api
     */
    public function getApi(string $method, string $version, string $package, ?string $apiAction = null): Api
    {
        $method = strtoupper($method);
        $apiAction = $apiAction === '' ? null : $apiAction;
        PathValues::reset();

        foreach ($this->apis as $api) {
            $identifier = $api->getEndpoint();
            if ($method === $identifier->getMethod() && $identifier->getVersion() === $version && $identifier->getPackage() === $package && $identifier->getApiAction() === $apiAction) {
                $endpointIdentifier = new EndpointIdentifier($method, $version, $package, $apiAction);
                $handler = $this->getHandler($api);
                $handler->setEndpointIdentifier($endpointIdentifier);
                return new Api($api->getEndpoint(), $handler, $api->getAuthorization(), $api->getRateLimit(), $api->getMiddlewares(), $api->getDeprecation(), $api->getIdempotency());
            }

            if ($method === 'OPTIONS' && $this->globalPreflightHandler && $identifier->getVersion() === $version && $identifier->getPackage() === $package && $identifier->getApiAction() === $apiAction) {
                return new Api(new EndpointIdentifier('OPTIONS', $version, $package, $apiAction), $this->globalPreflightHandler, new NoAuthorization());
            }
        }

        return new Api(new EndpointIdentifier($method, $version, $package, $apiAction), new DefaultHandler(), new NoAuthorization());
    }

    /**
     * Finds an endpoint whose URL has {name} segments, for example users/{id}/detail, and stores the matched values
     * for the path params. Takes the values the router parsed: $params are the segments after the action
     * (the <params> of the route). Null when no template matches.
     */
    public function matchPath(string $method, string $version, string $package, ?string $apiAction, ?string $params = null): ?Api
    {
        $method = strtoupper($method);
        $apiAction = $apiAction === '' ? null : $apiAction;
        $path = implode('/', array_filter([$package, $apiAction, $params], static fn (?string $part): bool => $part !== null && $part !== ''));
        $matched = $this->matchTemplate($method, $version, $path);
        if ($matched !== null) {
            [$api, $captured] = $matched;
            PathValues::set($captured);
            $handler = $this->getHandler($api);
            $handler->setEndpointIdentifier($api->getEndpoint());
            return new Api($api->getEndpoint(), $handler, $api->getAuthorization(), $api->getRateLimit(), $api->getMiddlewares(), $api->getDeprecation(), $api->getIdempotency());
        }

        if ($method === 'OPTIONS' && $this->globalPreflightHandler && $this->matchTemplate('', $version, $path) !== null) {
            return new Api(new EndpointIdentifier('OPTIONS', $version, $package, $apiAction), $this->globalPreflightHandler, new NoAuthorization());
        }

        return null;
    }

    public function enableGlobalPreflight(?CorsPreflightHandlerInterface $corsHandler = null): void
    {
        if (!$corsHandler && !$this->globalPreflightHandler) {
            $corsHandler = new CorsPreflightHandler(new Response());
        }

        if ($corsHandler) {
            $this->globalPreflightHandler = $corsHandler;
        }
    }

    /**
     * Register new api handler
     *
     * @param RateLimiterInterface|RateLimitInterface|null $rateLimit a RateLimitInterface (deprecated) still works through LegacyRateLimitAdapter.
     *        Left out, the autowired RateLimitInterface service is used like in 3.x; null means no rate limit.
     * @param list<MiddlewareInterface> $middlewares PSR-15 middlewares run only for this endpoint, after the global and the version ones
     * @param Deprecation|null $deprecation the announced end of the endpoint, sent in the Deprecation, Sunset and Link headers of every response
     * @param IdempotencyPolicy|null $idempotency answers a repeated request with the same Idempotency-Key header with the response
     *        of the first one; ApiPresenter needs an IdempotencyStorageInterface for it. Null ignores the header.
     * @throws \LogicException when it is left out and the container has more autowired RateLimitInterface services,
     *         or when the URL has a malformed {name} segment or can match the same request as another URL template
     */
    public function addApi(EndpointInterface $endpointIdentifier, ApiHandlerInterface|string $handler, ApiAuthorizationInterface $apiAuthorization, RateLimiterInterface|RateLimitInterface|null $rateLimit = new AutowiredRateLimit(), array $middlewares = [], ?Deprecation $deprecation = null, ?IdempotencyPolicy $idempotency = null): self
    {
        if ($rateLimit instanceof AutowiredRateLimit) {
            // Nette DI does not autowire a union type, without this a limiter of 3.x would be dropped silently
            try {
                $rateLimit = $this->container->getByType(RateLimitInterface::class, false);
            } catch (MissingServiceException $e) {
                throw new \LogicException(sprintf(
                    'ApiDecider::addApi() for %s %s got no rate limit, so it looks for the autowired RateLimitInterface service like 3.x, but the container has more of them: %s. Pass the limiter as the 4th argument (null for no rate limit), or set autowired: false on all of them but one.',
                    $endpointIdentifier->getMethod(),
                    $endpointIdentifier->getUrl(),
                    implode(', ', $this->container->findByType(RateLimitInterface::class)),
                ), previous: $e);
            }
        }
        $url = $endpointIdentifier->getUrl();
        if (str_contains($url, '{')) {
            EndpointTemplate::assertSyntax($url, sprintf('%s %s', $endpointIdentifier->getMethod(), $url));
            foreach ($this->apis as $api) {
                if ($api->getEndpoint()->getMethod() === $endpointIdentifier->getMethod()) {
                    EndpointTemplate::assertDisjoint([$endpointIdentifier->getMethod() => [$api->getEndpoint()->getUrl(), $url]]);
                }
            }
        }
        $this->apis[] = new ApiHolder($endpointIdentifier, $handler, $apiAuthorization, $rateLimit, $middlewares, $deprecation, $idempotency);
        return $this;
    }

    /**
     * Adds a PSR-15 middleware for every endpoint of one API version, after the global middlewares
     * and before the middlewares of the endpoint. Version is written as in the endpoint, without the "v": '1', '2.1'.
     */
    public function addVersionMiddleware(string|int $version, MiddlewareInterface $middleware): self
    {
        $this->versionMiddlewares[$version][] = $middleware;
        return $this;
    }

    /**
     * @return list<MiddlewareInterface>
     */
    public function getVersionMiddlewares(string $version): array
    {
        return $this->versionMiddlewares[$version] ?? [];
    }

    /**
     * Get all registered apis
     *
     * @return Api[]
     */
    public function getApis(): array
    {
        $apis = [];
        foreach ($this->apis as $api) {
            $handler = $this->getHandler($api);
            $apis[] = new Api($api->getEndpoint(), $handler, $api->getAuthorization(), $api->getRateLimit(), $api->getMiddlewares(), $api->getDeprecation(), $api->getIdempotency());
        }

        return $apis;
    }

    /**
     * The endpoints of all registered apis, without creating the handlers
     *
     * @return list<EndpointInterface>
     */
    public function getEndpoints(): array
    {
        return array_map(static fn (ApiHolder $api): EndpointInterface => $api->getEndpoint(), $this->apis);
    }

    /**
     * The authorizations of all registered apis, without creating the handlers
     *
     * @return list<ApiAuthorizationInterface>
     */
    public function getAuthorizations(): array
    {
        return array_map(static fn (ApiHolder $api): ApiAuthorizationInterface => $api->getAuthorization(), $this->apis);
    }

    private function getHandler(ApiHolder $api): ApiHandlerInterface
    {
        $handler = $api->getHandler();
        if (is_string($handler)) {
            if (str_starts_with($handler, '@')) {
                /**
                 * @var ApiHandlerInterface $resolved
                 */
                $resolved = $this->container->getByName(substr($handler, 1));
            } else {
                /**
                 * @var ApiHandlerInterface $resolved
                 * @var class-string<object> $handler
                 */
                $resolved = $this->container->getByType($handler);
            }
            $handler = $resolved;
        }

        if ($handler instanceof TypedHandler) {
            // from the compiled metadata, without building every param and its OpenAPI schema; the presenter checks
            // a plain handler with the params it reads anyway, so params() runs once per request
            EndpointTemplate::assert($api->getEndpoint()->getUrl(), DtoMetadataRegistry::forHandler($handler::class)->pathNames(), $handler::class);
        }
        return $handler;
    }

    /**
     * @return array{0: ApiHolder, 1: array<string, string>}|null
     */
    private function matchTemplate(string $method, string $version, string $path): ?array
    {
        foreach ($this->apis as $api) {
            $identifier = $api->getEndpoint();
            if (($method !== '' && $method !== $identifier->getMethod()) || $identifier->getVersion() !== $version || !str_contains($identifier->getUrl(), '{')) {
                continue;
            }
            // addApi() refuses two templates that can match one request, so the first match is the only one
            $captured = EndpointTemplate::match(sprintf('%s/%s', $identifier->getPackage(), $identifier->getApiAction() ?? ''), $path);
            if ($captured !== null) {
                return [$api, $captured];
            }
        }

        return null;
    }
}
