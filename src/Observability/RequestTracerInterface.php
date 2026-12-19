<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Starts the span of a request. An exception of the tracer is logged and never changes the response.
 */
interface RequestTracerInterface
{
    public function start(ServerRequestInterface $request, string $requestId): RequestSpanInterface;
}
