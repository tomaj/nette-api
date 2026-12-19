<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability\OpenTelemetry;

use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\Context\ContextInterface;
use OpenTelemetry\Context\ScopeInterface;
use Tomaj\NetteApi\Observability\RequestSpanInterface;

/**
 * @internal made by OpenTelemetryTracer
 */
final class OpenTelemetrySpan implements RequestSpanInterface
{
    private readonly ContextInterface $context;

    /** The request span is the active one while the request runs, so the spans the handler makes are its children */
    private readonly ScopeInterface $scope;

    /** @var array<string, SpanInterface> the running step spans */
    private array $steps = [];

    public function __construct(
        private readonly TracerInterface $tracer,
        private readonly SpanInterface $span,
        ContextInterface $parent,
    ) {
        $this->context = $span->storeInContext($parent);
        $this->scope = $this->context->activate();
    }

    #[\Override]
    public function route(string $method, string $route): void
    {
        $this->span->updateName('HTTP ' . $method . ' ' . $route);
        $this->span->setAttribute('http.route', $route);
    }

    /**
     * @param non-empty-string $name
     */
    #[\Override]
    public function startStep(string $name): void
    {
        $this->steps[$name] = $this->tracer->spanBuilder($name)->setParent($this->context)->startSpan();
    }

    #[\Override]
    public function endStep(string $name): void
    {
        $this->steps[$name]->end();
        unset($this->steps[$name]);
    }

    #[\Override]
    public function end(int $status, ?\Throwable $error): void
    {
        foreach ($this->steps as $name => $step) {
            $step->end();
            unset($this->steps[$name]);
        }

        $this->span->setAttribute('http.response.status_code', $status);
        if ($status >= 500) {
            if ($error !== null) {
                $this->span->recordException($error);
            }
            $this->span->setStatus(StatusCode::STATUS_ERROR);
        }
        $this->scope->detach();
        $this->span->end();
    }
}
