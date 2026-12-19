<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability\OpenTelemetry;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Observability\RequestSpanInterface;
use Tomaj\NetteApi\Observability\RequestTracerInterface;

/**
 * One OpenTelemetry server span for each request, a child of the span of the traceparent header when the request has
 * one, and one child span for each step of the pipeline. The spans are exported by the SDK of the application.
 * Needs open-telemetry/api; without the SDK the API does nothing.
 */
final readonly class OpenTelemetryTracer implements RequestTracerInterface
{
    public const string INSTRUMENTATION_NAME = 'tomaj/nette-api';

    public function __construct(private TracerInterface $tracer)
    {
    }

    /**
     * The tracer of $provider, or of the provider the SDK of the application registers globally (OTEL_* environment variables)
     */
    public static function create(?TracerProviderInterface $provider = null): self
    {
        return new self(($provider ?? Globals::tracerProvider())->getTracer(self::INSTRUMENTATION_NAME));
    }

    #[\Override]
    public function start(ServerRequestInterface $request, string $requestId): RequestSpanInterface
    {
        $carrier = array_filter([
            'traceparent' => $request->getHeaderLine('traceparent'),
            'tracestate' => $request->getHeaderLine('tracestate'),
        ], static fn (string $value): bool => $value !== '');
        $parent = TraceContextPropagator::getInstance()->extract($carrier);

        $span = $this->tracer->spanBuilder('HTTP ' . $request->getMethod())
            ->setParent($parent)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setAttribute('http.request.method', $request->getMethod())
            ->setAttribute('url.path', $request->getUri()->getPath())
            ->setAttribute('nette_api.request_id', $requestId)
            ->startSpan();

        return new OpenTelemetrySpan($this->tracer, $span, $parent);
    }
}
