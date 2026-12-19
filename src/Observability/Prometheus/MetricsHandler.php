<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability\Prometheus;

use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers a Prometheus scrape with everything in the registry. api: observability: metrics: endpoint: registers it with
 * an authorization, which is required there because the numbers show how the API is used.
 */
final class MetricsHandler extends BaseHandler
{
    public function __construct(private readonly CollectorRegistry $registry)
    {
        parent::__construct();
    }

    #[\Override]
    public function description(): string
    {
        return 'Metrics of the API in the Prometheus text format';
    }

    /**
     * @return string[]
     */
    #[\Override]
    public function tags(): array
    {
        return ['metrics'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new MetricsResponse(200, new RenderTextFormat()->render($this->registry->getMetricFamilySamples()));
    }
}
