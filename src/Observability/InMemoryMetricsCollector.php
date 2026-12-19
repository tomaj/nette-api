<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * Keeps the records in an array, for tests of an application
 */
final class InMemoryMetricsCollector implements MetricsCollectorInterface
{
    /** @var list<RequestMetrics> */
    public private(set) array $records = [];

    #[\Override]
    public function record(RequestMetrics $metrics): void
    {
        $this->records[] = $metrics;
    }
}
