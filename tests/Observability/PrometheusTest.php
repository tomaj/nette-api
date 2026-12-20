<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Prometheus\Storage\InMemory;
use Prometheus\MetricFamilySamples;
use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Prometheus\CollectorRegistry;
use Tomaj\NetteApi\Observability\Prometheus\MetricsResponse;
use Tomaj\NetteApi\Observability\Prometheus\PrometheusMetricsCollector;
use Tomaj\NetteApi\Observability\RequestMetrics;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Observability\Fixtures\Observed;
use Tomaj\NetteApi\Testing\ApiTester;
use Tracy\Debugger;

/**
 * Issue #204: the Prometheus adapter counts requests, and the metrics endpoint answers only with its token
 */
#[RequiresMethod(CollectorRegistry::class, 'getMetricFamilySamples')]
final class PrometheusTest extends TestCase
{
    use LogDirectory {
        setUp as private logSetUp;
        tearDown as private logTearDown;
    }

    private const string REGISTRY = 'registry: Prometheus\CollectorRegistry(Prometheus\Storage\InMemory(), false)';

    protected function setUp(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->logSetUp();
    }

    protected function tearDown(): void
    {
        $this->logTearDown();
    }

    private function container(string $metrics = "endpoint: {authorization: metrics}"): Container
    {
        return Observed::container(
            self::REGISTRY,
            "authorizations: {metrics: Tomaj\\NetteApi\\Authorization\\BearerTokenAuthorization(Tomaj\\NetteApi\\Misc\\StaticTokenRepository({scrape-token: '*'}))}\n"
            . "observability: {metrics: {collector: prometheus, registry: @registry, $metrics}}",
        );
    }

    public function testRequestsAreCountedAndTimed(): void
    {
        $container = $this->container();
        $api = ApiTester::fromContainer($container);
        $api->get('/backend/v1/echo?status=ok')->send()->assertOk();
        $api->get('/backend/v1/echo?status=ok')->send()->assertOk();
        $api->get('/backend/v1/echo')->send()->assertStatus(400);
        $api->get('/backend/v1/anything-else')->send()->assertStatus(404);
        $api->get('/backend/v1/fail')->send()->assertStatus(500);

        $body = $api->get('/backend/v1/metrics')->withToken('scrape-token')->send()->assertOk()->body();

        $this->assertStringContainsString('nette_api_http_requests_total{method="GET",route="v1/echo",status="200"} 2', $body);
        $this->assertStringContainsString('nette_api_http_requests_total{method="GET",route="v1/echo",status="400"} 1', $body);
        $this->assertStringContainsString('nette_api_http_requests_total{method="GET",route="unmatched",status="404"} 1', $body);
        $this->assertStringContainsString('nette_api_http_requests_total{method="GET",route="v1/fail",status="500"} 1', $body);
        $this->assertStringContainsString('nette_api_http_request_duration_seconds_count{method="GET",route="v1/echo"} 3', $body);
        $this->assertStringContainsString('nette_api_http_request_duration_seconds_bucket{method="GET",route="v1/echo",le="+Inf"} 3', $body);
        $this->assertStringContainsString('nette_api_http_request_step_duration_seconds_count{step="handler"} 4', $body);
        $this->assertStringContainsString('nette_api_http_request_step_duration_seconds_count{step="authorization"}', $body);
        $this->assertStringContainsString('# TYPE nette_api_http_requests_total counter', $body);
    }

    public function testTheEndpointNeedsTheToken(): void
    {
        $api = ApiTester::fromContainer($this->container());

        $api->get('/backend/v1/metrics')->send()->assertStatus(401);
        $api->get('/backend/v1/metrics')->withToken('wrong')->send()->assertStatus(401);
        $api->get('/backend/v1/metrics')->withToken('scrape-token')->send()->assertOk();
    }

    public function testTheEndpointSendsThePrometheusMediaType(): void
    {
        $response = ApiTester::fromContainer($this->container())->get('/backend/v1/metrics')->withToken('scrape-token')->send();

        $response->assertHeader('Content-Type', 'text/plain; version=0.0.4');
    }

    public function testTheEndpointCanHaveAnotherAddress(): void
    {
        $container = $this->container('namespace: shop, endpoint: {authorization: metrics, version: 2, package: ops, action: prom}');
        $api = ApiTester::fromContainer($container);
        $api->get('/backend/v1/echo?status=ok')->send();

        $body = $api->get('/backend/v2/ops/prom')->withToken('scrape-token')->send()->assertOk()->body();

        $this->assertStringContainsString('shop_http_requests_total{method="GET",route="v1/echo",status="200"} 1', $body);
        $api->get('/backend/v1/metrics')->send()->assertStatus(404);
    }

    public function testWithoutAnEndpointNothingIsServed(): void
    {
        $container = Observed::container(self::REGISTRY, 'observability: {metrics: {collector: prometheus, registry: @registry}}');

        ApiTester::fromContainer($container)->get('/backend/v1/metrics')->send()->assertStatus(404);
    }

    public function testTheCollectorWritesToTheRegistry(): void
    {
        $registry = new CollectorRegistry(new InMemory(), false);
        new PrometheusMetricsCollector($registry)->record(new RequestMetrics('POST', 'v2/orders', 201, 0.03, 'id-1', ['handler' => 0.02]));

        $names = array_map(static fn (MetricFamilySamples $family): string => $family->getName(), $registry->getMetricFamilySamples());

        $this->assertSame(['nette_api_http_requests_total', 'nette_api_http_request_duration_seconds', 'nette_api_http_request_step_duration_seconds'], $names);
    }

    public function testTheEndpointReadsTheRegistryOfTheConfigurationEvenWhenItIsNotAutowired(): void
    {
        $container = Observed::container(
            "registry:\n    factory: Prometheus\\CollectorRegistry(Prometheus\\Storage\\InMemory(), false)\n    autowired: false",
            "authorizations: {metrics: Tomaj\\NetteApi\\Authorization\\BearerTokenAuthorization(Tomaj\\NetteApi\\Misc\\StaticTokenRepository({scrape-token: '*'}))}\n"
            . "observability: {metrics: {collector: prometheus, registry: @registry, endpoint: {authorization: metrics}}}",
        );
        $api = ApiTester::fromContainer($container);
        $api->get('/backend/v1/echo?status=ok')->send();

        $body = $api->get('/backend/v1/metrics')->withToken('scrape-token')->send()->assertOk()->body();

        $this->assertStringContainsString('nette_api_http_requests_total{method="GET",route="v1/echo",status="200"} 1', $body);
    }

    public function testTheLabelsAreStrings(): void
    {
        $registry = new CollectorRegistry(new InMemory(), false);
        new PrometheusMetricsCollector($registry)->record(new RequestMetrics('GET', 'v1/users', 200, 0.01, 'id-1', ['7' => 0.01]));

        $labels = [];
        foreach ($registry->getMetricFamilySamples() as $family) {
            foreach ($family->getSamples() as $sample) {
                $labels[$family->getName()] = $sample->getLabelValues();
            }
        }

        $this->assertSame(['GET', 'v1/users', '200'], $labels['nette_api_http_requests_total']);
        $this->assertSame(['7'], $labels['nette_api_http_request_step_duration_seconds']);
    }

    public function testTheResponseNamesThePrometheusMediaType(): void
    {
        $this->assertSame('text/plain; version=0.0.4', new MetricsResponse(200, '')->getContentType());
    }

    public function testTheRegistryIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.observability.metrics.registry is missing');

        ContainerFactory::compile("api:\n    observability: {metrics: {collector: prometheus}}");
    }

    public function testAnEndpointNeedsAnAuthorization(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('is missing. endpoint is a map with the authorization that protects it');

        ContainerFactory::compile("services:\n    registry: Prometheus\\CollectorRegistry(Prometheus\\Storage\\InMemory())\napi:\n    observability: {metrics: {collector: prometheus, registry: @registry, endpoint: {package: metrics}}}");
    }
}
