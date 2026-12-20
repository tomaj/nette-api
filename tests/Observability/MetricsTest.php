<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Tomaj\NetteApi\Observability\RequestMetrics;
use Nette\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Observability\InMemoryMetricsCollector;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Observability\Fixtures\Observed;
use Tomaj\NetteApi\Testing\ApiTester;
use Tracy\Debugger;

/**
 * Issue #204: a collector gets one record for every answered request, with a route that is a template and never a path
 */
final class MetricsTest extends TestCase
{
    use LogDirectory {
        setUp as private logSetUp;
        tearDown as private logTearDown;
    }

    private const array STEPS = ['deprecation', 'rate_limit', 'params', 'authorization', 'idempotency', 'conditional_request', 'handler', 'output'];

    private Container $container;

    protected function setUp(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->logSetUp();
        $this->container = Observed::container('collector: Tomaj\NetteApi\Observability\InMemoryMetricsCollector', 'observability: {metrics: {collector: @collector}}');
    }

    protected function tearDown(): void
    {
        $this->logTearDown();
    }

    private function collector(): InMemoryMetricsCollector
    {
        $collector = $this->container->getService('collector');
        $this->assertInstanceOf(InMemoryMetricsCollector::class, $collector);
        return $collector;
    }

    private function get(string $path): void
    {
        ApiTester::fromContainer($this->container)->get($path)->withHeader('X-Request-Id', 'metrics-1')->send();
    }

    public function testAnAnsweredRequestIsRecorded(): void
    {
        $this->get('/backend/v1/echo?status=ok');

        $records = $this->collector()->records;
        $this->assertCount(1, $records);
        $this->assertSame('GET', $records[0]->method);
        $this->assertSame('v1/echo', $records[0]->route);
        $this->assertSame(200, $records[0]->status);
        $this->assertSame('metrics-1', $records[0]->requestId);
        $this->assertGreaterThan(0.0, $records[0]->duration);
        $this->assertLessThan(10.0, $records[0]->duration);
    }

    public function testMetricsWithoutATracerLogNothing(): void
    {
        ApiTester::fromContainer($this->container)->get('/backend/v1/echo?status=ok')->send()->assertOk();

        $this->assertSame('', $this->logged('exception'));
        $this->assertSame('', $this->logged('error'));
    }

    public function testTheStepsOfTheRequestAreTimed(): void
    {
        $this->get('/backend/v1/echo?status=ok');

        $steps = $this->collector()->records[0]->steps;
        $this->assertEqualsCanonicalizing(self::STEPS, array_keys($steps));
        foreach ($steps as $seconds) {
            $this->assertGreaterThanOrEqual(0.0, $seconds);
        }
        $this->assertLessThanOrEqual($this->collector()->records[0]->duration, array_sum($steps));
    }

    public function testTheRouteIsTheUrlTemplate(): void
    {
        $this->get('/backend/v1/users/5');
        $this->get('/backend/v1/users/6');

        $this->assertSame(['v1/users/{id}', 'v1/users/{id}'], array_map(static fn (RequestMetrics $record): string => $record->route, $this->collector()->records));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function methods(): iterable
    {
        foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE', 'CONNECT'] as $method) {
            yield $method => [$method, $method];
        }
        yield 'a word of a scanner' => ['SCAN12345', '_OTHER'];
        yield 'a method of WebDAV' => ['PROPFIND', '_OTHER'];
    }

    #[DataProvider('methods')]
    public function testOnlyKnownMethodsAreLabels(string $sent, string $recorded): void
    {
        ApiTester::fromContainer($this->container)->request($sent, '/backend/v1/echo?status=ok')->send();

        $this->assertSame($recorded, $this->collector()->records[0]->method);
    }

    public function testAnUnknownUrlHasNoRoute(): void
    {
        $this->get('/backend/v1/nothing-here');

        $record = $this->collector()->records[0];
        $this->assertSame('unmatched', $record->route);
        $this->assertSame(404, $record->status);
    }

    public function testClientAndServerErrorsAreRecorded(): void
    {
        $this->get('/backend/v1/echo');
        $this->get('/backend/v1/fail');

        $this->assertSame([400, 500], array_map(static fn (RequestMetrics $record): int => $record->status, $this->collector()->records));
        $this->assertSame(['v1/echo', 'v1/fail'], array_map(static fn (RequestMetrics $record): string => $record->route, $this->collector()->records));
    }

    public function testAnExceptionThatReachesNetteIsRecordedAs500(): void
    {
        $container = Observed::container(
            'collector: Tomaj\NetteApi\Observability\InMemoryMetricsCollector',
            "observability: {metrics: {collector: @collector}}\nmiddlewares: [Tomaj\\NetteApi\\Test\\Observability\\Fixtures\\ThrowingMiddleware]",
        );

        try {
            ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->send();
            $this->fail('The middleware should have thrown');
        } catch (\RuntimeException) {
            $collector = $container->getService('collector');
            $this->assertInstanceOf(InMemoryMetricsCollector::class, $collector);
            $this->assertSame([500], array_map(static fn (RequestMetrics $record): int => $record->status, $collector->records));
        }
    }

    public function testACollectorThatFailsDoesNotChangeTheResponse(): void
    {
        $container = Observed::container(
            'collector: Tomaj\NetteApi\Test\Observability\Fixtures\BrokenCollector',
            'observability: {metrics: {collector: @collector}}',
        );

        ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->withHeader('X-Request-Id', 'broken-1')->send()->assertOk();

        $this->assertStringContainsString('The metrics backend is unreachable', $this->logged('exception') . $this->logged('error'));
        // the collector is called after the pipeline, where the ID still has to be set
        $this->assertStringContainsString('[request broken-1] RuntimeException: The metrics backend is unreachable', $this->logged('exception') . $this->logged('error'));
    }
}
