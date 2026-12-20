<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Observability\RequestSpanInterface;
use Tomaj\NetteApi\Observability\RequestTracerInterface;

/**
 * Fails to start a span, or hands out a span whose every call fails
 */
final readonly class BrokenTracer implements RequestTracerInterface, RequestSpanInterface
{
    public function __construct(private bool $failToStart = false)
    {
    }

    #[\Override]
    public function start(ServerRequestInterface $request, string $requestId): RequestSpanInterface
    {
        if ($this->failToStart) {
            throw new \RuntimeException('The collector of traces is unreachable');
        }
        return $this;
    }

    #[\Override]
    public function route(string $method, string $route): void
    {
        throw new \RuntimeException('The span refused the route');
    }

    #[\Override]
    public function startStep(string $name): void
    {
        throw new \RuntimeException('The span refused a step');
    }

    #[\Override]
    public function endStep(string $name): void
    {
        throw new \RuntimeException('The span refused the end of a step');
    }

    #[\Override]
    public function end(int $status, ?\Throwable $error): void
    {
        throw new \RuntimeException('The span refused to end');
    }
}
