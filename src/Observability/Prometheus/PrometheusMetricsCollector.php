<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability\Prometheus;

use Prometheus\CollectorRegistry;
use Tomaj\NetteApi\Observability\MetricsCollectorInterface;
use Tomaj\NetteApi\Observability\RequestMetrics;

/**
 * Counts requests and measures their duration and the duration of each step in a promphp/prometheus_client_php registry:
 *
 *   {namespace}_http_requests_total{method, route, status}
 *   {namespace}_http_request_duration_seconds{method, route}
 *   {namespace}_http_request_step_duration_seconds{step}
 *
 * The route is the URL template of the endpoint, so the labels stay few. Needs promphp/prometheus_client_php.
 */
final readonly class PrometheusMetricsCollector implements MetricsCollectorInterface
{
    public const string DEFAULT_NAMESPACE = 'nette_api';

    /** @var list<float> seconds, from 5 ms to 10 s */
    public const array BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0];

    public function __construct(
        private CollectorRegistry $registry,
        private string $namespace = self::DEFAULT_NAMESPACE,
    ) {
    }

    #[\Override]
    public function record(RequestMetrics $metrics): void
    {
        $this->registry
            ->getOrRegisterCounter($this->namespace, 'http_requests_total', 'Requests answered by the API', ['method', 'route', 'status'])
            ->inc([$metrics->method, $metrics->route, (string) $metrics->status]);
        $this->registry
            ->getOrRegisterHistogram($this->namespace, 'http_request_duration_seconds', 'Seconds from the start of the request to its response', ['method', 'route'], self::BUCKETS)
            ->observe($metrics->duration, [$metrics->method, $metrics->route]);

        $steps = $this->registry->getOrRegisterHistogram(
            $this->namespace,
            'http_request_step_duration_seconds',
            'Seconds a request spent in a step of the pipeline',
            ['step'],
            self::BUCKETS,
        );
        foreach ($metrics->steps as $step => $seconds) {
            $steps->observe($seconds, [(string) $step]);
        }
    }
}
