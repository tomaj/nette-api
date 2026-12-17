<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseInterface;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Http\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Response\JsonApiResponse;

/**
 * The pipeline of ApiPresenter keeps the order it had in 3.x: CORS, endpoint lookup, rate limit before the authorization,
 * params, authorization, rate limit after it, input errors, handler, output check, log. The middlewares of the project
 * run after the endpoint lookup: global, version, endpoint (issue 209).
 */
final class PipelineOrderTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    protected function setUp(): void
    {
        $this->setUpLogDirectory();
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->tearDownLogDirectory();
    }

    public function testAnAnsweredRequestGoesThroughEveryStageInOrder(): void
    {
        $pipeline = new Pipeline(identity: 'tom');

        $response = $pipeline->run();

        $this->assertSame(200, $response->getCode());
        $this->assertSame([
            'global 1 in', 'global 2 in', 'version 1 in', 'endpoint in',
            'rate limit BeforeAuthorization',
            'params',
            'authorization',
            'rate limit AfterAuthorization of tom',
            'handler',
            'output',
            'log 200',
            'endpoint out 200', 'version 1 out 200', 'global 2 out 200', 'global 1 out 200',
        ], $pipeline->events);
    }

    public function testTheMiddlewaresOfAnotherVersionAndAnEndpointWithoutOnesRunOnlyTheirOwn(): void
    {
        $pipeline = new Pipeline();

        $pipeline->run('2');

        $this->assertSame(['global 1 in', 'global 2 in', 'version 2 in'], array_slice($pipeline->events, 0, 3));
        $this->assertNotContains('endpoint in', $pipeline->events);
        $this->assertNotContains('version 1 in', $pipeline->events);
    }

    public function testAnUnknownEndpointRunsTheGlobalAndTheVersionMiddlewaresAndIsNotFound(): void
    {
        $pipeline = new Pipeline();

        $response = $pipeline->run('1', 'users', 'unknown');

        $this->assertSame(404, $response->getCode());
        $this->assertSame(['global 1 in', 'global 2 in', 'version 1 in'], array_slice($pipeline->events, 0, 3));
        $this->assertNotContains('endpoint in', $pipeline->events);
        $this->assertNotContains('handler', $pipeline->events);
    }

    public function testAnUnauthorizedRequestStopsBeforeTheSecondRateLimitTheHandlerAndTheLog(): void
    {
        $pipeline = new Pipeline(authorized: false);

        $response = $pipeline->run();

        $this->assertSame(401, $response->getCode());
        $this->assertSame([
            'global 1 in', 'global 2 in', 'version 1 in', 'endpoint in',
            'rate limit BeforeAuthorization',
            'params',
            'authorization',
            'endpoint out 401', 'version 1 out 401', 'global 2 out 401', 'global 1 out 401',
        ], $pipeline->events);
    }

    /**
     * 3.x does not log the 400 of invalid input, a request that never reached the handler (docs/guide/logging.md).
     */
    public function testInvalidInputIsAnsweredAfterTheAuthorizationAndBothRateLimitsAndIsNotLogged(): void
    {
        $pipeline = new Pipeline();

        $response = $pipeline->run(get: []);

        $this->assertSame(400, $response->getCode());
        $this->assertSame([
            'global 1 in', 'global 2 in', 'version 1 in', 'endpoint in',
            'rate limit BeforeAuthorization',
            'params',
            'authorization',
            'rate limit AfterAuthorization',
            'endpoint out 400', 'version 1 out 400', 'global 2 out 400', 'global 1 out 400',
        ], $pipeline->events);
    }

    public function testAnInvalidOutputIsAnsweredAndLoggedAfterTheOutputCheck(): void
    {
        $pipeline = new Pipeline(validOutput: false);

        $response = $pipeline->run();

        $this->assertSame(500, $response->getCode());
        $this->assertSame(['handler', 'output', 'log 500'], array_slice($pipeline->events, 8, 3));
    }

    public function testWithoutALoggerNothingIsLogged(): void
    {
        $pipeline = new Pipeline(withLogger: false);

        $pipeline->run();

        $this->assertNotContains('log 200', $pipeline->events);
        $this->assertSame('handler', $pipeline->events[8]);
    }

    public function testAMiddlewareThatAnswersItselfSkipsTheStagesAfterIt(): void
    {
        $pipeline = new Pipeline();
        $pipeline->presenter->addMiddleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new \Nyholm\Psr7\Response(503, ['Retry-After' => '10'], '{"down":true}');
            }
        });

        $response = $pipeline->run();

        $this->assertSame(503, $response->getCode());
        $this->assertSame(503, $pipeline->presenter->response->getCode());
        $this->assertSame(['global 1 in', 'global 2 in', 'global 2 out 503', 'global 1 out 503'], $pipeline->events);
        $this->assertNotInstanceOf(JsonApiResponse::class, $response);
        $this->assertInstanceOf(HttpResponse::class, $pipeline->presenter->response);
        ob_start();
        $response->send(new Request(new UrlScript('http://localhost/')), $pipeline->presenter->response);
        $this->assertSame('{"down":true}', ob_get_clean());
    }

    /**
     * Without a Nette HTTP request service the presenter reads the PHP globals; globals that Nette cannot read still
     * give the middlewares a request, with the method of the application request.
     */
    public function testUnreadableGlobalsGiveTheMiddlewaresTheMethodOfTheApplicationRequest(): void
    {
        $methods = new \ArrayObject();
        $pipeline = new Pipeline();
        $pipeline->presenter->addMiddleware(new readonly class ($methods) implements MiddlewareInterface {
            /**
             * @param \ArrayObject<int, string> $methods
             */
            public function __construct(private \ArrayObject $methods)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->methods[] = $request->getMethod();
                return $handler->handle($request);
            }
        });
        $_SERVER['REQUEST_URI'] = ['not', 'a', 'string'];

        try {
            $pipeline->run(method: 'POST');
        } finally {
            unset($_SERVER['REQUEST_URI']);
        }

        $this->assertSame(['POST'], $methods->getArrayCopy());
    }
}
