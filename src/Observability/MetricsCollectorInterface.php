<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * Receives one record for every request ApiPresenter has answered, including 4xx, 5xx and unknown URLs. An exception
 * of the collector is logged and never changes the response.
 */
interface MetricsCollectorInterface
{
    public function record(RequestMetrics $metrics): void;
}
