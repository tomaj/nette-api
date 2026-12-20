<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use Tomaj\NetteApi\Observability\MetricsCollectorInterface;
use Tomaj\NetteApi\Observability\RequestMetrics;

final class BrokenCollector implements MetricsCollectorInterface
{
    #[\Override]
    public function record(RequestMetrics $metrics): void
    {
        throw new \RuntimeException('The metrics backend is unreachable');
    }
}
