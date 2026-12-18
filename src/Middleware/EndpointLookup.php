<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Finds the endpoint of the request, adds it to the request and runs the deprecation step, which can
 * answer 410, then the middlewares of the project (global, of the version of the endpoint, of the endpoint) and then the stages of the API in their fixed order.
 *
 * @internal
 */
final readonly class EndpointLookup implements RequestHandlerInterface
{
    /**
     * @param \Closure(ServerRequestInterface): Api $lookup
     * @param list<MiddlewareInterface> $globalMiddlewares
     * @param \Closure(string): list<MiddlewareInterface> $versionMiddlewares
     * @param list<MiddlewareInterface> $stages rate limit, params, authorization, rate limit again, input errors, log, idempotency, conditional request
     * @param MiddlewareInterface $deprecation runs before the middlewares of the project, so every response of a deprecated endpoint has the headers
     */
    public function __construct(
        private \Closure $lookup,
        private array $globalMiddlewares,
        private \Closure $versionMiddlewares,
        private array $stages,
        private MiddlewareInterface $deprecation,
        private RequestHandlerInterface $end,
    ) {
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $api = ($this->lookup)($request);
        $endpoint = $api->getEndpoint();

        $request = $request
            ->withAttribute(RequestAttributes::API, $api)
            ->withAttribute(RequestAttributes::ENDPOINT, $endpoint)
            ->withAttribute(RequestAttributes::HANDLER, $api->getHandler());

        $own = [
            ...$this->globalMiddlewares,
            ...($this->versionMiddlewares)($endpoint->getVersion()),
            ...$api->getMiddlewares(),
        ];
        // with no middleware of the project to read the response, the library renders it to PSR-7 only if a stage of its own has to
        HttpBridge::of($request)->passThrough($own === []);

        $middlewares = [$this->deprecation, ...$own, ...$this->stages];

        return new Dispatcher($middlewares, $this->end)->handle($request);
    }
}
