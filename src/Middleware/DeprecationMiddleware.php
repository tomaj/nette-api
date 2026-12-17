<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Nette\Http\IResponse;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\GoneResponse;
use Tomaj\NetteApi\Psr\Headers;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\RateLimit\SystemClock;

/**
 * Adds the Deprecation (RFC 9745), Sunset (RFC 8594) and Link headers of an endpoint that has a Deprecation to every response
 * of it: the ones of the handler and the errors of the library (401, 429, 400). With $gone it answers 410 from the sunset date on,
 * before the other middlewares, the authorization and the handler run.
 *
 * ApiPresenter runs it right after the endpoint lookup, so the responses of the middlewares of the project get the headers too.
 */
final readonly class DeprecationMiddleware implements MiddlewareInterface
{
    private ClockInterface $clock;

    public function __construct(
        private ErrorHandlerInterface $errorHandler,
        private bool $gone = false,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        $deprecation = $api instanceof Api ? $api->getDeprecation() : null;
        if ($deprecation === null) {
            return $handler->handle($request);
        }

        $response = $this->gone && $deprecation->isSunset($this->clock->now())
            ? HttpBridge::of($request)->response(GoneResponse::of($this->errorHandler, $api->getEndpoint()), IResponse::S410_Gone)
            : $handler->handle($request);

        return Headers::prepend($response, $deprecation->headers());
    }
}
