<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Tomaj\NetteApi\Observability\RequestSpanInterface;

/**
 * Writes down what Observation told the span, in order
 */
final class RecordingSpan implements RequestSpanInterface
{
    /** @var list<string> */
    public array $events = [];

    #[\Override]
    public function route(string $method, string $route): void
    {
        $this->events[] = 'route ' . $method . ' ' . $route;
    }

    #[\Override]
    public function startStep(string $name): void
    {
        $this->events[] = 'start ' . $name;
    }

    #[\Override]
    public function endStep(string $name): void
    {
        $this->events[] = 'end ' . $name;
    }

    #[\Override]
    public function end(int $status, ?\Throwable $error): void
    {
        $this->events[] = 'end ' . $status . ' ' . ($error?->getMessage() ?? 'none');
    }
}
