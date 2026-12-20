<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use Nette\DI\Container;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Observability\CurrentRequestId;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Observability\Fixtures\Observed;
use Tomaj\NetteApi\Test\Observability\Fixtures\RecordingLogger;
use Tomaj\NetteApi\Testing\ApiTester;
use Tomaj\NetteApi\Testing\TestResponse;
use Tracy\Debugger;

/**
 * Issue #204: the request ID is in the response header, the logger, the Problem Details and the Tracy log
 */
final class RequestIdTest extends TestCase
{
    use LogDirectory {
        setUp as private logSetUp;
        tearDown as private logTearDown;
    }

    private const string UUID7 = '~^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$~D';

    private Container $container;

    protected function setUp(): void
    {
        $this->container = Observed::container('- Tomaj\NetteApi\Test\Observability\Fixtures\RecordingLogger');
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->logSetUp();
    }

    protected function tearDown(): void
    {
        $this->logTearDown();
    }

    private function logger(): RecordingLogger
    {
        $logger = $this->container->getByType(RecordingLogger::class);
        $this->assertInstanceOf(RecordingLogger::class, $logger);
        return $logger;
    }

    private function send(string $path, ?string $header = null, string $name = 'X-Request-Id'): TestResponse
    {
        $request = ApiTester::fromContainer($this->container)->get($path);
        return ($header === null ? $request : $request->withHeader($name, $header))->send();
    }

    public function testAValidIdOfTheClientIsSentBackAndLogged(): void
    {
        $response = $this->send('/backend/v1/echo?status=ok', 'client-id-42');

        $response->assertOk()->assertHeader('X-Request-Id', 'client-id-42');
        $this->assertSame([['code' => 200, 'requestId' => 'client-id-42']], $this->logger()->calls);
    }

    public function testAnInvalidIdIsReplacedEverywhere(): void
    {
        $response = $this->send('/backend/v1/echo?status=ok', 'not valid <script>');

        $id = $response->header('X-Request-Id');
        $this->assertMatchesRegularExpression(self::UUID7, (string) $id);
        $this->assertSame([['code' => 200, 'requestId' => $id]], $this->logger()->calls);
    }

    public function testTheTraceIdOfATraceparentIsTheId(): void
    {
        $response = $this->send('/backend/v1/echo?status=ok', '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01', 'traceparent');

        $response->assertHeader('X-Request-Id', '4bf92f3577b34da6a3ce929d0e0e4736');
        $this->assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $this->logger()->calls[0]['requestId']);
    }

    public function testARequestWithoutAnIdGetsAUuid(): void
    {
        $first = $this->send('/backend/v1/echo?status=ok')->header('X-Request-Id');
        $second = $this->send('/backend/v1/echo?status=ok')->header('X-Request-Id');

        $this->assertMatchesRegularExpression(self::UUID7, (string) $first);
        $this->assertNotSame($first, $second);
    }

    public function testAnErrorOfTheHandlerHasTheIdInTheProblemDetailsAndTheLog(): void
    {
        $response = $this->send('/backend/v1/fail', 'trouble-7');

        $response->assertProblem(500)->assertHeader('X-Request-Id', 'trouble-7');
        $this->assertSame('trouble-7', $response->json()['requestId'] ?? null);
        $this->assertStringContainsString('[request trouble-7] RuntimeException: The database is down', $this->logged('exception'));
    }

    public function testAClientErrorHasTheIdInTheProblemDetails(): void
    {
        $response = $this->send('/backend/v1/echo');

        $response->assertProblem(400);
        $this->assertSame($response->header('X-Request-Id'), $response->json()['requestId'] ?? null);
    }

    public function testAnUnknownEndpointHasTheIdToo(): void
    {
        $response = $this->send('/backend/v1/nothing', 'lost-1');

        $response->assertProblem(404)->assertHeader('X-Request-Id', 'lost-1');
        $this->assertSame('lost-1', $response->json()['requestId'] ?? null);
    }

    public function testTheIdIsForgottenAfterTheRequest(): void
    {
        $this->send('/backend/v1/echo?status=ok', 'gone-soon');

        $this->assertNull(CurrentRequestId::get());
    }

    public function testTheIdIsForgottenAfterAFailedRequestToo(): void
    {
        $container = Observed::container(api: "middlewares: [Tomaj\\NetteApi\\Test\\Observability\\Fixtures\\ThrowingMiddleware]");

        try {
            ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->withHeader('X-Request-Id', 'gone-soon')->send();
            $this->fail('The middleware should have thrown');
        } catch (\RuntimeException) {
            $this->assertNull(CurrentRequestId::get());
        }
    }

    public function testAnotherHeaderCanCarryTheId(): void
    {
        $container = Observed::container(api: "observability: {requestId: {header: X-Correlation-Id}}");

        $response = ApiTester::fromContainer($container)->get('/backend/v1/echo?status=ok')->withHeader('X-Correlation-Id', 'corr-9')->send();

        $response->assertHeader('X-Correlation-Id', 'corr-9');
        $this->assertNull($response->header('X-Request-Id'));
    }
}
