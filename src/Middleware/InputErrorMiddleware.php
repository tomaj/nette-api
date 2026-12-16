<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Params\ParamsProcessor;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Answers invalid input (400) before the request log, as 3.x does: a request that never reached the handler is not logged.
 * The 415 and the 500 of an exception while the params are read are logged, ApiRequestHandler answers them.
 *
 * @internal
 */
final readonly class InputErrorMiddleware implements MiddlewareInterface
{
    public function __construct(private ErrorHandlerInterface $errorHandler)
    {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $input = $request->getAttribute(RequestAttributes::PARAMS_INPUT);
        if ($input instanceof ParamsProcessor && $input->isError()) {
            return HttpBridge::of($request)->response($this->errorHandler->handleInputParams($input->getErrors()));
        }

        return $handler->handle($request);
    }
}
