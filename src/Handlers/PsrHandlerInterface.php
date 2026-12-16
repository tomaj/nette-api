<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Optional: a handler that wants the PSR-7 request and answers with a PSR-7 response.
 *
 * Implement it next to ApiHandlerInterface (BaseHandler, TypedHandler). ApiPresenter then calls handlePsr() instead of handle().
 * The request is the one the middlewares passed on, with the attributes of RequestAttributes: endpoint, handler, params and identity.
 * params() still describes and validates the input. The output of a PSR-7 response is not checked against outputs().
 */
interface PsrHandlerInterface
{
    public function handlePsr(ServerRequestInterface $request): ResponseInterface;
}
