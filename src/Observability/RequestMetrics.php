<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * What a MetricsCollectorInterface learns about one finished request
 */
final readonly class RequestMetrics
{
    /** The route of a request that matched no endpoint, so a scanner cannot make a label of every path it tries */
    public const string UNMATCHED = 'unmatched';

    /**
     * @param string $route the URL template of the endpoint like "v1/users/{id}", never the path of the request; UNMATCHED for no endpoint
     * @param float $duration seconds from the start of ApiPresenter to the response
     * @param array<string, float> $steps seconds spent in each step of the pipeline (rate_limit, params, authorization, handler, ...), those that ran
     */
    public function __construct(
        public string $method,
        public string $route,
        public int $status,
        public float $duration,
        public string $requestId,
        public array $steps = [],
    ) {
    }
}
