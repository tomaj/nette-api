<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Middlewares\ResponseTime;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface as ApiResponse;

/**
 * Issue 209: a handler that implements PsrHandlerInterface gets the request with the endpoint, handler, params and identity,
 * and a middleware of the PSR-15 ecosystem (middlewares/response-time) works in the pipeline unchanged.
 */
final class PsrHandlerTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    private function psrHandler(): BaseHandler&PsrHandlerInterface
    {
        return new class extends BaseHandler implements PsrHandlerInterface {
            public ?ServerRequestInterface $seen = null;

            public function params(): array
            {
                return [new GetInputParam('n')->setRequired()];
            }

            public function handle(array $params): ApiResponse
            {
                throw new \LogicException('handlePsr() answers');
            }

            public function handlePsr(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen = $request;
                return new Response(201, ['Content-Type' => 'text/plain', 'X-Psr' => 'handler'], 'from psr');
            }
        };
    }

    public function testAPsrHandlerGetsTheEndpointTheHandlerTheParamsAndTheIdentityAndAnswersWithPsr7(): void
    {
        $pipeline = new Pipeline(identity: 'tom');
        $handler = $this->psrHandler();
        $pipeline->decider->addApi(new EndpointIdentifier('GET', '3', 'users', 'psr'), $handler, new class implements ApiAuthorizationInterface, AuthorizationIdentityInterface {
            public function authorized(): bool
            {
                return true;
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }

            public function getIdentity(): ?string
            {
                return 'tom';
            }
        }, null);

        $response = $pipeline->run('3', 'users', 'psr', ['n' => '7']);

        $this->assertInstanceOf(PsrApiResponse::class, $response);
        $this->assertSame(201, $response->getCode());
        $this->assertSame('from psr', (string) $response->getPsrResponse()->getBody());
        $request = $handler->seen;
        $this->assertNotNull($request);
        $api = $request->getAttribute(RequestAttributes::API);
        $this->assertInstanceOf(Api::class, $api);
        $this->assertSame('v3/users/psr', $request->getAttribute(RequestAttributes::ENDPOINT)->getUrl());
        $this->assertSame($handler, $request->getAttribute(RequestAttributes::HANDLER));
        $this->assertSame(['n' => '7'], $request->getAttribute(RequestAttributes::PARAMS));
        $this->assertSame('tom', $request->getAttribute(RequestAttributes::IDENTITY));
    }

    public function testAMiddlewareOfTheEcosystemWorksInThePipeline(): void
    {
        $pipeline = new Pipeline();
        $seen = new \ArrayObject();
        $pipeline->presenter->addMiddleware(new readonly class ($seen) implements MiddlewareInterface {
            /**
             * @param \ArrayObject<int, string> $seen
             */
            public function __construct(private \ArrayObject $seen)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $response = $handler->handle($request);
                $this->seen[] = $response->getHeaderLine('X-Response-Time');
                return $response;
            }
        });
        $pipeline->presenter->addMiddleware(new ResponseTime());

        $response = $pipeline->run();

        $this->assertSame(200, $response->getCode());
        $this->assertCount(1, $seen);
        $this->assertMatchesRegularExpression('~^\d+(\.\d+)?ms$~', $seen[0]);
    }
}
