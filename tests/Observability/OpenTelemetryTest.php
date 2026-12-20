<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SDK\Trace\ImmutableSpan;
use Nyholm\Psr7\ServerRequest;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Observability\OpenTelemetry\OpenTelemetryTracer;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Observability\Fixtures\Observed;
use Tomaj\NetteApi\Testing\ApiTester;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Issue #204: one server span for a request, a child span for each step, the parent from traceparent
 */
#[RequiresMethod(InMemoryExporter::class, 'getSpans')]
final class OpenTelemetryTest extends TestCase
{
    use LogDirectory {
        setUp as private logSetUp;
        tearDown as private logTearDown;
    }

    private const string TRACEPARENT = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';

    private const array STEPS = ['deprecation', 'rate_limit', 'params', 'authorization', 'rate_limit', 'idempotency', 'conditional_request', 'handler', 'output'];

    private Container $container;

    protected function setUp(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->logSetUp();
        $this->container = Observed::container(
            "exporter: OpenTelemetry\\SDK\\Trace\\SpanExporter\\InMemoryExporter\n"
            . "provider: OpenTelemetry\\SDK\\Trace\\TracerProvider(OpenTelemetry\\SDK\\Trace\\SpanProcessor\\SimpleSpanProcessor(@exporter))",
            'observability: {tracing: {tracer: opentelemetry, provider: @provider}}',
            '- {method: GET, version: 1, package: probe, handler: Tomaj\\NetteApi\\Test\\Observability\\Fixtures\\SpanProbeHandler, authorization: false}',
        );
    }

    protected function tearDown(): void
    {
        $this->logTearDown();
    }

    /**
     * @return list<ImmutableSpan>
     */
    private function spans(): array
    {
        $exporter = $this->container->getService('exporter');
        $this->assertInstanceOf(InMemoryExporter::class, $exporter);
        $spans = $exporter->getSpans();
        $this->assertContainsOnlyInstancesOf(ImmutableSpan::class, $spans);
        /** @var list<ImmutableSpan> $spans */
        return $spans;
    }

    private function request(string $path, ?string $traceparent = null): void
    {
        $request = ApiTester::fromContainer($this->container)->get($path)->withHeader('X-Request-Id', 'otel-1');
        ($traceparent === null ? $request : $request->withHeader('traceparent', $traceparent))->send();
    }

    /**
     * @param list<ImmutableSpan> $spans
     */
    private function server(array $spans): ImmutableSpan
    {
        $servers = array_values(array_filter($spans, static fn (ImmutableSpan $span): bool => $span->getKind() === SpanKind::KIND_SERVER));
        $this->assertCount(1, $servers, 'one span for the request');
        return $servers[0];
    }

    public function testARequestIsOneSpanWithAChildForEachStep(): void
    {
        $this->request('/backend/v1/echo?status=ok');

        $spans = $this->spans();
        $server = $this->server($spans);
        $children = array_values(array_filter($spans, static fn (ImmutableSpan $span): bool => $span !== $server));

        $this->assertSame('HTTP GET v1/echo', $server->getName());
        usort($children, static fn (ImmutableSpan $a, ImmutableSpan $b): int => $a->getStartEpochNanos() <=> $b->getStartEpochNanos());
        $this->assertSame(self::STEPS, array_map(static fn (ImmutableSpan $span): string => $span->getName(), $children));
        for ($i = 1; $i < count($children); ++$i) {
            $this->assertLessThanOrEqual($children[$i]->getStartEpochNanos(), $children[$i - 1]->getEndEpochNanos(), 'the steps do not overlap');
        }
        foreach ($children as $child) {
            $this->assertSame($server->getSpanId(), $child->getParentSpanId());
            $this->assertSame($server->getTraceId(), $child->getTraceId());
            $this->assertSame(SpanKind::KIND_INTERNAL, $child->getKind());
        }
        $this->assertSame($spans[array_key_last($spans)], $server, 'the span of the request ends last');
    }

    public function testTheProviderOfTheConfigurationIsUsedEvenWhenItIsNotAutowired(): void
    {
        $container = Observed::container(
            "exporter: OpenTelemetry\\SDK\\Trace\\SpanExporter\\InMemoryExporter\n"
            . "provider:\n"
            . "    factory: OpenTelemetry\\SDK\\Trace\\TracerProvider(OpenTelemetry\\SDK\\Trace\\SpanProcessor\\SimpleSpanProcessor(@exporter))\n"
            . "    autowired: false",
            'observability: {tracing: {tracer: opentelemetry, provider: @provider}}',
        );

        ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->send()->assertOk();

        $exporter = $container->getService('exporter');
        $this->assertInstanceOf(InMemoryExporter::class, $exporter);
        $this->assertNotSame([], $exporter->getSpans());
    }

    public function testATracestateOfTheCallerContinues(): void
    {
        ApiTester::fromContainer($this->container)->get('/backend/v1/echo?status=ok')
            ->withHeader('traceparent', self::TRACEPARENT)
            ->withHeader('tracestate', 'vendor=value')
            ->send();

        $this->assertSame('value', $this->server($this->spans())->getContext()->getTraceState()?->get('vendor'));
    }

    public function testASpanThatEndsEndsItsRunningSteps(): void
    {
        $exporter = new InMemoryExporter();
        $tracer = OpenTelemetryTracer::create(new TracerProvider(new SimpleSpanProcessor($exporter)));
        $span = $tracer->start(new ServerRequest('GET', 'https://api.example.com/backend/v1/echo'), 'id-1');

        $span->startStep('handler');
        $span->end(200, null);

        $this->assertSame(['handler', 'HTTP GET'], array_map(static fn (ImmutableSpan $span): string => $span->getName(), $exporter->getSpans()));
    }

    /**
     * A client chooses its HTTP method, so a name that is not one of the standard methods must not become a span name or an attribute value
     */
    #[DataProvider('methods')]
    public function testAnInventedMethodIsNotAnAttributeValue(string $sent, string $recorded): void
    {
        $exporter = new InMemoryExporter();
        $tracer = OpenTelemetryTracer::create(new TracerProvider(new SimpleSpanProcessor($exporter)));

        $tracer->start(new ServerRequest($sent, 'https://api.example.com/backend/v1/echo'), 'id-1')->end(200, null);

        $span = $this->server($exporter->getSpans());
        $this->assertSame('HTTP ' . $recorded, $span->getName());
        $this->assertSame($recorded, $span->getAttributes()->toArray()['http.request.method']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function methods(): iterable
    {
        yield 'standard' => ['PATCH', 'PATCH'];
        yield 'invented' => ['SCAN12345', '_OTHER'];
        yield 'webdav' => ['PROPFIND', '_OTHER'];
    }

    public function testTheRequestSpanHasTheAttributesOfTheRequest(): void
    {
        $this->request('/backend/v1/echo?status=ok');

        $attributes = $this->server($this->spans())->getAttributes()->toArray();

        $this->assertSame('GET', $attributes['http.request.method']);
        $this->assertSame('v1/echo', $attributes['http.route']);
        $this->assertSame(200, $attributes['http.response.status_code']);
        $this->assertSame('otel-1', $attributes['nette_api.request_id']);
        $this->assertSame('/backend/v1/echo', $attributes['url.path']);
        $this->assertSame(StatusCode::STATUS_UNSET, $this->server($this->spans())->getStatus()->getCode());
    }

    public function testTheParentComesFromTheTraceparentHeader(): void
    {
        $this->request('/backend/v1/echo?status=ok', self::TRACEPARENT);

        $server = $this->server($this->spans());

        $this->assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $server->getTraceId());
        $this->assertSame('00f067aa0ba902b7', $server->getParentSpanId());
    }

    public function testWithoutATraceparentTheRequestStartsATrace(): void
    {
        $this->request('/backend/v1/echo?status=ok');

        $server = $this->server($this->spans());

        $this->assertSame('0000000000000000', $server->getParentSpanId());
        $this->assertMatchesRegularExpression('~^[0-9a-f]{32}$~D', $server->getTraceId());
    }

    public function testAServerErrorMarksTheSpanAndKeepsTheException(): void
    {
        $this->request('/backend/v1/fail');

        $server = $this->server($this->spans());

        $this->assertSame(StatusCode::STATUS_ERROR, $server->getStatus()->getCode());
        $this->assertSame(500, $server->getAttributes()->toArray()['http.response.status_code']);
        $events = $server->getEvents();
        $this->assertCount(1, $events);
        $this->assertSame('exception', $events[0]->getName());
        $this->assertSame('The database is down', $events[0]->getAttributes()->toArray()['exception.message']);
    }

    public function testAClientErrorIsNotAnErrorOfTheServer(): void
    {
        $this->request('/backend/v1/echo');

        $server = $this->server($this->spans());

        $this->assertSame(400, $server->getAttributes()->toArray()['http.response.status_code']);
        $this->assertSame(StatusCode::STATUS_UNSET, $server->getStatus()->getCode());
        $this->assertCount(0, $server->getEvents());
    }

    public function testAnUnknownUrlHasNoRoute(): void
    {
        $this->request('/backend/v1/nothing-here');

        $server = $this->server($this->spans());

        $this->assertSame('HTTP GET', $server->getName());
        $this->assertArrayNotHasKey('http.route', $server->getAttributes()->toArray());
        $this->assertSame(404, $server->getAttributes()->toArray()['http.response.status_code']);
    }

    public function testTheSpanOfTheRequestIsTheCurrentOneInTheHandler(): void
    {
        $response = ApiTester::fromContainer($this->container)->get('/backend/v1/probe')->send();

        $this->assertSame($this->server($this->spans())->getSpanId(), $response->json()['spanId'] ?? null);
        $this->assertFalse(Span::getCurrent()->getContext()->isValid(), 'the span is not current after the request');
    }

    public function testATracerThatFailsToStartDoesNotChangeTheResponse(): void
    {
        $container = Observed::container('tracer: Tomaj\NetteApi\Test\Observability\Fixtures\BrokenTracer(true)', 'observability: {tracing: {tracer: @tracer}}');

        ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->send()->assertOk();

        $this->assertStringContainsString('The collector of traces is unreachable', $this->logged('exception') . $this->logged('error'));
    }

    public function testASpanThatFailsDoesNotChangeTheResponse(): void
    {
        $container = Observed::container('tracer: Tomaj\NetteApi\Test\Observability\Fixtures\BrokenTracer', 'observability: {tracing: {tracer: @tracer}}');
        // Tracy's own logger renders every exception as a page of its own, and rendering the one of a failing route()
        // corrupts the heap of PHP 8.4 with Xdebug in develop mode (the CI mode), so the entries are only collected here
        $logger = new class implements ILogger {
            /** @var list<string> */
            public array $messages = [];

            #[\Override]
            public function log(mixed $value, string $level = self::INFO): mixed
            {
                $this->messages[] = $value instanceof \Throwable ? $value->getMessage() : (string) $value;
                return null;
            }
        };
        Debugger::setLogger($logger);

        ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->send()->assertOk();

        $log = implode("\n", $logger->messages);
        $this->assertStringContainsString('The span refused the route', $log);
        $this->assertStringContainsString('The span refused a step', $log);
        $this->assertStringContainsString('The span refused to end', $log);
    }

    public function testTheTracerOfTheGlobalProviderIsTheDefault(): void
    {
        $container = ContainerFactory::create("api:\n    observability: {tracing: {tracer: opentelemetry}}");

        $this->assertInstanceOf(OpenTelemetryTracer::class, $container->getService('api.observability.tracer'));
    }

    public function testAProviderNeedsTheOpenTelemetryTracer(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.observability.tracing.provider is a setting of the opentelemetry tracer');

        ContainerFactory::compile("services:\n    tracer: Tomaj\\NetteApi\\Test\\Observability\\Fixtures\\BrokenTracer\n    provider: OpenTelemetry\\SDK\\Trace\\TracerProvider\napi:\n    observability: {tracing: {tracer: @tracer, provider: @provider}}");
    }

    public function testAProviderWithoutATracerIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.observability.tracing.provider is set, but api.observability.tracing.tracer is not');

        ContainerFactory::compile("services:\n    provider: OpenTelemetry\\SDK\\Trace\\TracerProvider\napi:\n    observability: {tracing: {provider: @provider}}");
    }
}
