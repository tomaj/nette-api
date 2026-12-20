<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Composer\Autoload\ClassLoader;
use Nette\DI\InvalidConfigurationException;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use PHPUnit\Framework\TestCase;
use Prometheus\CollectorRegistry;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tomaj\NetteApi\Test\Observability\Fixtures\Observed;
use Tomaj\NetteApi\Testing\ApiTester;
use Tracy\Debugger;

/**
 * Issue #204: promphp/prometheus_client_php and open-telemetry/api are only suggested. Each test runs in its own
 * process, where the autoloader finds neither of them.
 */
final class WithoutPackagesTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (spl_autoload_functions() as $autoload) {
            if (is_array($autoload) && $autoload[0] instanceof ClassLoader) {
                spl_autoload_unregister($autoload);
                spl_autoload_register(static function (string $class) use ($autoload): void {
                    if (!str_starts_with($class, 'Prometheus\\') && !str_starts_with($class, 'OpenTelemetry\\')) {
                        $autoload($class);
                    }
                });
            }
        }
        $this->assertFalse(class_exists(CollectorRegistry::class), 'Prometheus was loaded before the test');
        $this->assertFalse(interface_exists(TracerProviderInterface::class), 'OpenTelemetry was loaded before the test');
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
    }

    public function testRequestsWorkAndCarryAnIdWithoutThePackages(): void
    {
        $container = Observed::container('collector: Tomaj\NetteApi\Observability\InMemoryMetricsCollector', 'observability: {metrics: {collector: @collector}}');

        $response = ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->withHeader('X-Request-Id', 'plain-1')->send();

        $response->assertOk()->assertHeader('X-Request-Id', 'plain-1');
    }

    public function testWithoutObservabilityKeysNothingNeedsThePackages(): void
    {
        $response = ApiTester::fromContainer(Observed::container())->get('/backend/v1/echo?status=ok')->send();

        $response->assertOk();
        $this->assertNotNull($response->header('X-Request-Id'));
    }

    public function testPrometheusThatIsNotInstalledIsNamed(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("needs promphp/prometheus_client_php. Run 'composer require promphp/prometheus_client_php'");

        ContainerFactory::compile("api:\n    observability: {metrics: {collector: prometheus, registry: App\\Registry}}");
    }

    public function testOpenTelemetryThatIsNotInstalledIsNamed(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("needs open-telemetry/api. Run 'composer require open-telemetry/api'");

        ContainerFactory::compile("api:\n    observability: {tracing: {tracer: opentelemetry}}");
    }
}
