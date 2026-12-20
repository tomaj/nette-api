<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Tracy;

use Composer\Autoload\ClassLoader;
use Nette\Application\Request;
use Nette\DI\Container;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Misc\SafeLog;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tracy\Debugger;

/**
 * Issue 207: tracy/tracy is only suggested, so the API works without it and logs to error_log. Each test runs in its
 * own process, where the autoloader is made to find no Tracy class.
 */
final class WithoutTracyTest extends TestCase
{
    private string $log;

    protected function setUp(): void
    {
        foreach (spl_autoload_functions() as $autoload) {
            if (is_array($autoload) && $autoload[0] instanceof ClassLoader) {
                spl_autoload_unregister($autoload);
                spl_autoload_register(static function (string $class) use ($autoload): void {
                    if (!str_starts_with($class, 'Tracy\\')) {
                        $autoload($class);
                    }
                });
            }
        }
        $this->assertFalse(class_exists(Debugger::class), 'Tracy was loaded before the test');
        $this->log = (string) tempnam(sys_get_temp_dir(), 'nette-api-log');
    }

    protected function tearDown(): void
    {
        unlink($this->log);
    }

    public function testAHandlerErrorGoesToErrorLog(): void
    {
        $this->logToFile();
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', '1', 'users'), new ClosureHandler(static function (): never {
            throw new RuntimeException('database is down');
        }), new NoAuthorization());
        $configurator = new DebuggerConfigurator();
        $presenter = new ApiPresenter();
        $presenter->apiDecider = $decider;
        $presenter->response = new HttpResponse();
        $presenter->context = new class extends Container {
            public function getByType(string $type, bool $throw = true): ?object
            {
                return new HttpRequest(new UrlScript('http://localhost/api'));
            }

            public function findByType(string $type): array
            {
                return [];
            }
        };
        $presenter->outputConfigurator = $configurator;
        $presenter->errorHandler = new DefaultErrorHandler($configurator);

        $response = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame(500, $response->getCode());
        // no error details, as in production
        $this->assertSame(['status' => 'error', 'message' => 'Internal server error'], $response->getPayload());
        $this->assertFalse($configurator->validateSchema());
        $log = (string) file_get_contents($this->log);
        $this->assertMatchesRegularExpression('~exception: \[request [0-9a-f-]{36}\] RuntimeException: database is down~', $log);
    }

    public function testBothErrorHandlersLogTheOutputErrors(): void
    {
        $this->logToFile();
        $configurator = new DebuggerConfigurator();

        new DefaultErrorHandler($configurator)->handleSchema(['first is missing'], []);
        new ProblemDetailsErrorHandler($configurator)->handleSchema(['second is missing'], []);
        new ProblemDetailsErrorHandler($configurator)->handleAuthorizationException(new RuntimeException('third'), []);

        $log = (string) file_get_contents($this->log);
        $this->assertStringContainsString("error: array (\n  0 => 'first is missing',\n)", $log);
        $this->assertStringContainsString("error: array (\n  0 => 'second is missing',\n)", $log);
        $this->assertStringContainsString('exception: RuntimeException: third', $log);
    }

    public function testAWarningGoesToErrorLogAsItIs(): void
    {
        $this->logToFile();
        SafeLog::write('the storage is full', SafeLog::WARNING);

        $this->assertStringContainsString('warning: the storage is full', (string) file_get_contents($this->log));
    }

    public function testAMessageIsLoggedWholeAfterTheNulByteOfAnAnonymousClass(): void
    {
        $this->logToFile();
        $authorization = new class {
        };

        SafeLog::tracy(new RuntimeException($authorization::class . ' gives no identity'), SafeLog::EXCEPTION);

        $this->assertStringContainsString(' gives no identity', (string) file_get_contents($this->log));
    }

    public function testThePanelIsNotRegisteredEvenWhenAskedFor(): void
    {
        $code = ContainerFactory::compile("api:\n    debug:\n        panel: true");

        $this->assertStringNotContainsString('setDebugPanel', $code);
    }

    /**
     * Called from the test itself: PHPUnit 12 points error_log at its own capture file after setUp().
     */
    private function logToFile(): void
    {
        ini_set('error_log', $this->log);
    }
}
