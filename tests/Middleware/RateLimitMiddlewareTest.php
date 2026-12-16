<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Tomaj\NetteApi\Response\ResponseInterface;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Middleware\RateLimitMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\RateLimit\RateLimitContext;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResult;
use Tomaj\NetteApi\RateLimit\RateLimitStage;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;

/**
 * The rate limit as a middleware: the headers of draft-ietf-httpapi-ratelimit-headers, 429 with Retry-After,
 * and a limiter that fails is answered like a failing handler.
 */
final class RateLimitMiddlewareTest extends TestCase
{
    use LogDirectory;

    /**
     * @param list<RateLimitResult>|\Throwable $results
     */
    private function limiter(array|\Throwable $results): RateLimiterInterface
    {
        return new class ($results) implements RateLimiterInterface {
            public ?RateLimitContext $context = null;

            /**
             * @param list<RateLimitResult>|\Throwable $results
             */
            public function __construct(private readonly array|\Throwable $results)
            {
            }

            public function consume(RateLimitContext $context, int $cost = 1): array
            {
                $this->context = $context;
                return $this->results instanceof \Throwable ? throw $this->results : $this->results;
            }
        };
    }

    private function api(): Api
    {
        $handler = new class extends BaseHandler {
            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }
        };
        return new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), $handler, new NoAuthorization());
    }

    private function middleware(RateLimiterInterface $limiter, RateLimitStage $stage = RateLimitStage::BeforeAuthorization): RateLimitMiddleware
    {
        return new RateLimitMiddleware(new DefaultErrorHandler(new StaticConfigurator(true)), $limiter, $stage);
    }

    public function testAnAcceptedRequestGetsThePolicyAndTheStateOfEveryLimiter(): void
    {
        $limiter = $this->limiter([
            new RateLimitResult(true, 10, 9, 60, 55, null, 'minute'),
            new RateLimitResult(true, 100, 0, 0, null, null, "da\"y\x01"),
        ]);

        $response = $this->middleware($limiter)->process(Support::request()->withAttribute(RequestAttributes::API, $this->api()), Support::handler());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['"minute";q=10;w=60', '"da\"y";q=100'], $response->getHeader('RateLimit-Policy'));
        $this->assertSame(['"minute";r=9;t=55', '"da\"y";r=0'], $response->getHeader('RateLimit'));
        $this->assertSame([], $response->getHeader('Retry-After'));
        $this->assertSame(['RateLimit-Policy', 'RateLimit', 'X-Own'], array_keys($response->getHeaders()));
    }

    public function testARejectedRequestIsAnswered429WithTheLongestRetryAfterWithoutRunningTheHandler(): void
    {
        $limiter = $this->limiter([
            new RateLimitResult(false, 5, 0, 60, 30, 30, 'short'),
            new RateLimitResult(false, 50, 0, 3600, 900, 900, 'long'),
            new RateLimitResult(true, 500, 400, 86400, null, null, 'day'),
        ]);
        $handler = Support::handler();

        $response = $this->middleware($limiter)->process(Support::request()->withAttribute(RequestAttributes::API, $this->api()), $handler);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame(['900'], $response->getHeader('Retry-After'));
        $this->assertCount(3, $response->getHeader('RateLimit-Policy'));
        $this->assertNull($handler->seen);
        $this->assertSame([], $response->getHeader('X-Own'));
        $this->assertStringContainsString('Retry after 900 seconds', (string) $response->getBody());
    }

    public function testNegativeNumbersOfAnOwnLimiterAreSentAsZero(): void
    {
        $limiter = $this->limiter([new RateLimitResult(false, -1, -2, 60, -3, -4, 'own')]);

        $response = $this->middleware($limiter)->process(Support::request()->withAttribute(RequestAttributes::API, $this->api()), Support::handler());

        $this->assertSame(['"own";q=0;w=60'], $response->getHeader('RateLimit-Policy'));
        $this->assertSame(['"own";r=0;t=0'], $response->getHeader('RateLimit'));
        $this->assertSame(['0'], $response->getHeader('Retry-After'));
    }

    public function testARejectionWithoutRetryAfterSendsNone(): void
    {
        $limiter = $this->limiter([new RateLimitResult(false, 5, 0, 60, null, null, 'own')]);

        $response = $this->middleware($limiter)->process(Support::request()->withAttribute(RequestAttributes::API, $this->api()), Support::handler());

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame([], $response->getHeader('Retry-After'));
    }

    public function testALimiterThatFailsIsAnsweredLikeAFailingHandler(): void
    {
        $handler = Support::handler();

        $response = $this->middleware($this->limiter(new \RuntimeException('redis down')))
            ->process(Support::request()->withAttribute(RequestAttributes::API, $this->api()), $handler);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertNull($handler->seen);
    }

    public function testTheLimiterGetsTheStageTheAddressAndOnlyAfterTheAuthorizationTheIdentity(): void
    {
        $request = Support::request()
            ->withAttribute(RequestAttributes::API, $this->api())
            ->withAttribute(RequestAttributes::IDENTITY, 'tom')
            ->withAttribute(RequestAttributes::IP, static fn (): string => '203.0.113.9');
        $before = $this->limiter([]);
        $after = $this->limiter([]);

        $this->middleware($before)->process($request, Support::handler());
        $this->middleware($after, RateLimitStage::AfterAuthorization)->process($request, Support::handler());

        $this->assertSame(RateLimitStage::BeforeAuthorization, $before->context?->stage);
        $this->assertNull($before->context->identity);
        $this->assertSame(RateLimitStage::AfterAuthorization, $after->context?->stage);
        $this->assertSame('tom', $after->context->identity);
        $this->assertSame('203.0.113.9', $after->context->ip());
    }

    public function testWithoutALimiterTheRequestPassesUntouched(): void
    {
        $api = $this->api();
        $middleware = new RateLimitMiddleware(new DefaultErrorHandler(new StaticConfigurator(true)));

        $response = $middleware->process(Support::request()->withAttribute(RequestAttributes::API, $api), Support::handler());

        $this->assertSame(['X-Own'], array_keys($response->getHeaders()));
    }

    public function testRunningBeforeTheEndpointLookupIsAMistakeOfTheProject(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('after the endpoint lookup');

        $this->middleware($this->limiter([]))->process(Support::request(), Support::handler());
    }
}
