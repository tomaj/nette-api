<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Answers an exception of a middleware that runs after it as RFC 9457 Problem Details (application/problem+json, status 500).
 * Register it before the others. Without it, such an exception reaches Nette like any error of the application.
 * The errors of the handlers of this library are answered by api.errors, not here.
 */
final readonly class ProblemDetailsMiddleware implements MiddlewareInterface
{
    private ProblemDetailsErrorHandler $errors;

    public function __construct(ConfiguratorInterface $outputConfigurator, ?string $typeBaseUri = null)
    {
        $this->errors = new ProblemDetailsErrorHandler($outputConfigurator, $typeBaseUri);
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $throwable) {
            $params = $request->getAttribute(RequestAttributes::PARAMS);
            return HttpBridge::of($request)->response($this->errors->handle($throwable, is_array($params) ? $params : []));
        }
    }
}
