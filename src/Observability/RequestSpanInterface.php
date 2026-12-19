<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * The trace span of one request, with a child span for each step of the pipeline. Steps never overlap.
 */
interface RequestSpanInterface
{
    /**
     * @param string $route the URL template of the endpoint, never the path of the request
     */
    public function route(string $method, string $route): void;

    /**
     * @param non-empty-string $name
     */
    public function startStep(string $name): void;

    public function endStep(string $name): void;

    /**
     * Ends the span of the request; $error is the exception the pipeline answered with 500, or null
     */
    public function end(int $status, ?\Throwable $error): void;
}
