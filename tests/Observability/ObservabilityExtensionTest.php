<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\EndpointInterface;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use OpenTelemetry\API\Globals;
use Prometheus\CollectorRegistry;
use ReflectionProperty;
use Tomaj\NetteApi\Observability\InMemoryMetricsCollector;
use Tomaj\NetteApi\Observability\MetricsCollectorInterface;
use Tomaj\NetteApi\Observability\RequestTracerInterface;
use Tomaj\NetteApi\Observability\RequestIdResolver;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Test\DI\ContainerFactory;

/**
 * Issue #204: the api: observability: keys, and the errors that say how to fix them
 */
final class ObservabilityExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'a header that is not a name' => ['observability: {requestId: {header: "X Request Id"}}', 'api.observability.requestId.header'];
        yield 'a colon in the header' => ['observability: {requestId: {header: "X-Request-Id:"}}', 'is not an HTTP header name'];
        yield 'a typo in a key' => ['observability: {metric: {collector: x}}', 'Allowed keys in api.observability: requestId, metrics, tracing.'];
        yield 'a typo in the metrics' => ['observability: {metrics: {colector: x}}', 'Allowed keys in api.observability.metrics: collector, registry, namespace, endpoint.'];
        yield 'a typo in the endpoint' => ['observability: {metrics: {collector: @c, endpoint: {authorisation: x}}}', 'Allowed keys in api.observability.metrics.endpoint: authorization, version, package, action.'];
        yield 'a registry without a collector' => ['observability: {metrics: {registry: @r}}', 'api.observability.metrics.registry is set, but api.observability.metrics.collector is not, so nothing collects metrics. Add the collector, for example metrics: {collector: prometheus, registry: @prometheusRegistry}, or remove it.'];
        yield 'a namespace without a collector' => ['observability: {metrics: {namespace: shop}}', 'api.observability.metrics.namespace is set, but api.observability.metrics.collector is not, so nothing collects metrics. Add the collector, for example metrics: {collector: prometheus, registry: @prometheusRegistry}, or remove it.'];
        yield 'two settings without a collector' => ['observability: {metrics: {namespace: shop, registry: @r}}', 'api.observability.metrics.registry, api.observability.metrics.namespace are set, but api.observability.metrics.collector is not, so nothing collects metrics. Add the collector, for example metrics: {collector: prometheus, registry: @prometheusRegistry}, or remove them.'];
        yield 'a prometheus setting for another collector' => ['observability: {metrics: {collector: @c, namespace: shop}}', "api.observability.metrics.namespace is set, but it is a setting of the prometheus collector and the collector is '@c'. Use collector: prometheus, or remove it."];
        yield 'two prometheus settings for another collector' => ['observability: {metrics: {collector: @c, namespace: shop, registry: @r}}', "api.observability.metrics.registry, api.observability.metrics.namespace are set, but they are settings of the prometheus collector and the collector is '@c'. Use collector: prometheus, or remove them."];
        yield 'a collector that is not a collector' => ['observability: {metrics: {collector: stdClass}}', 'must implement Tomaj\NetteApi\Observability\MetricsCollectorInterface'];
        yield 'a tracer that is not a tracer' => ['observability: {tracing: {tracer: stdClass}}', 'must implement Tomaj\NetteApi\Observability\RequestTracerInterface'];
        yield 'a missing tracer class' => ['observability: {tracing: {tracer: App\NoSuchTracer}}', "Class 'App\NoSuchTracer' in api.observability.tracing.tracer does not exist"];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeIsExplained(string $neon, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        ContainerFactory::compile("services:\n    c: Tomaj\\NetteApi\\Observability\\InMemoryMetricsCollector\n    r: stdClass\napi:\n    $neon");
    }

    public function testTheCollectorAndTheTracerOfTheExtensionAreNotAutowired(): void
    {
        $container = ContainerFactory::create("services:\n    collector: Tomaj\\NetteApi\\Observability\\InMemoryMetricsCollector\n    tracer: Tomaj\\NetteApi\\Test\\Observability\\Fixtures\\BrokenTracer(false)\napi:\n    observability: {metrics: {collector: @collector}, tracing: {tracer: @tracer}}");

        // the services of the project are the only ones to find by type, so a project with its own collector is not ambiguous
        $this->assertSame($container->getService('collector'), $container->getByType(MetricsCollectorInterface::class));
        $this->assertSame($container->getService('tracer'), $container->getByType(RequestTracerInterface::class));
    }

    public function testACollectorGivenAsAClassIsNotAutowired(): void
    {
        $container = ContainerFactory::create("api:\n    observability: {metrics: {collector: Tomaj\\NetteApi\\Observability\\InMemoryMetricsCollector}}");

        $this->assertNull($container->getByType(MetricsCollectorInterface::class, false));
    }

    #[RequiresMethod(CollectorRegistry::class, 'getMetricFamilySamples')]
    public function testARegistryGivenAsAClassIsNotAutowired(): void
    {
        $container = ContainerFactory::create("api:\n    observability: {metrics: {collector: prometheus, registry: Prometheus\\CollectorRegistry(Prometheus\\Storage\\InMemory(), false)}}");

        $this->assertNull($container->getByType(CollectorRegistry::class, false));
    }

    #[RequiresMethod(CollectorRegistry::class, 'getMetricFamilySamples')]
    public function testThePrometheusServicesAreNotAutowired(): void
    {
        $container = ContainerFactory::create("services:\n    registry: Prometheus\\CollectorRegistry(Prometheus\\Storage\\InMemory())\napi:\n    observability: {metrics: {collector: prometheus, registry: @registry}}");

        $this->assertSame($container->getService('registry'), $container->getByType(CollectorRegistry::class));
        $this->assertNull($container->getByType(MetricsCollectorInterface::class, false));
    }

    #[RequiresMethod(Globals::class, 'tracerProvider')]
    public function testTheTracerOfTheExtensionIsNotAutowired(): void
    {
        $container = ContainerFactory::create("api:\n    observability: {tracing: {tracer: opentelemetry}}");

        $this->assertNull($container->getByType(RequestTracerInterface::class, false));
    }

    public function testTheDefaultHeaderIsLeftToThePresenter(): void
    {
        $presenter = ContainerFactory::create('api:')->getService('api.presenter');

        $this->assertNull($this->property($presenter, 'requestIds'));
        $this->assertNull($this->property($presenter, 'metrics'));
        $this->assertNull($this->property($presenter, 'tracer'));
    }

    public function testAnotherHeaderIsGivenToThePresenter(): void
    {
        $presenter = ContainerFactory::create("api:\n    observability: {requestId: {header: X-Correlation-Id}}")->getService('api.presenter');

        $resolver = $this->property($presenter, 'requestIds');
        $this->assertInstanceOf(RequestIdResolver::class, $resolver);
        $this->assertSame('X-Correlation-Id', $resolver->header());
    }

    public function testACollectorOfTheProjectIsGivenToThePresenter(): void
    {
        $container = ContainerFactory::create("services:\n    collector: Tomaj\\NetteApi\\Observability\\InMemoryMetricsCollector\napi:\n    observability: {metrics: {collector: @collector}}");

        $this->assertInstanceOf(InMemoryMetricsCollector::class, $this->property($container->getService('api.presenter'), 'metrics'));
    }

    #[RequiresMethod(CollectorRegistry::class, 'getMetricFamilySamples')]
    public function testTheEndpointShowsInTheListOfEndpoints(): void
    {
        $container = ContainerFactory::create("services:\n    registry: Prometheus\\CollectorRegistry(Prometheus\\Storage\\InMemory())\n    token: Tomaj\\NetteApi\\Authorization\\BearerTokenAuthorization(Tomaj\\NetteApi\\Misc\\StaticTokenRepository({t: '*'}))\napi:\n    observability: {metrics: {collector: prometheus, registry: @registry, endpoint: {authorization: @token, package: ops}}}");

        $decider = $container->getService('api.decider');
        $this->assertInstanceOf(ApiDecider::class, $decider);
        $urls = array_map(static fn (EndpointInterface $endpoint): string => $endpoint->getMethod() . ' ' . $endpoint->getUrl(), $decider->getEndpoints());
        $this->assertSame(['GET v1/ops/'], $urls);
    }

    private function property(object $presenter, string $name): mixed
    {
        $this->assertInstanceOf(ApiPresenter::class, $presenter);
        return new ReflectionProperty($presenter, $name)->getValue($presenter);
    }
}
