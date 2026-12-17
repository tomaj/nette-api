<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Server\MiddlewareInterface;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Middleware\AuthorizationMiddleware;
use Tomaj\NetteApi\Middleware\DeprecationMiddleware;
use Tomaj\NetteApi\Middleware\Dispatcher;
use Tomaj\NetteApi\Middleware\RateLimitMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\RateLimit\RateLimitContext;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResult;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;

/**
 * Deprecation, Sunset and Link on every response of a deprecated endpoint (issue 203), also on the ones the library answers
 * before the handler (401, 429), and 410 from the sunset date on only when it is turned on.
 */
final class DeprecationMiddlewareTest extends TestCase
{
    use LogDirectory;

    private const array HEADERS = [
        'Deprecation' => ['@1793491200'],
        'Sunset' => ['Wed, 30 Jun 2027 00:00:00 GMT'],
        'Link' => ['<https://api.example.com/docs/migrate-v2>; rel="deprecation"', '</v2/users>; rel="successor-version"'],
    ];

    private function deprecation(?string $sunset = '2027-06-30'): Deprecation
    {
        return new Deprecation('2026-11-01', $sunset, 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');
    }

    private function api(?Deprecation $deprecation, ?ApiAuthorizationInterface $authorization = null, bool $deprecatedFlag = false): Api
    {
        $handler = new class ($deprecatedFlag) extends BaseHandler {
            public function __construct(private readonly bool $deprecatedFlag)
            {
                parent::__construct();
            }

            public function deprecated(): bool
            {
                return $this->deprecatedFlag;
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }
        };
        return new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), $handler, $authorization ?? new NoAuthorization(), null, [], $deprecation);
    }

    private function clock(string $now): ClockInterface
    {
        return new readonly class (new \DateTimeImmutable($now)) implements ClockInterface {
            public function __construct(private \DateTimeImmutable $now)
            {
            }

            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };
    }

    private function middleware(bool $gone = false, string $now = '2026-12-01T00:00:00+00:00', ?ErrorHandlerInterface $errors = null): DeprecationMiddleware
    {
        return new DeprecationMiddleware($errors ?? new DefaultErrorHandler(new StaticConfigurator(true)), $gone, $this->clock($now));
    }

    private function request(?Api $api): ServerRequestInterface
    {
        return Support::request()->withAttribute(RequestAttributes::API, $api);
    }

    public function testEveryResponseOfADeprecatedEndpointGetsTheHeaders(): void
    {
        $handler = Support::handler();

        $response = $this->middleware()->process($this->request($this->api($this->deprecation())), $handler);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::HEADERS + ['X-Own' => ['yes']], $response->getHeaders());
    }

    public function testALinkHeaderOfTheHandlerStaysAfterTheOnesOfTheDeprecation(): void
    {
        $handler = Support::handler(new Response(200, ['Link' => ['<https://api.example.com/users?page=2>; rel="next"']]));

        $response = $this->middleware()->process($this->request($this->api($this->deprecation())), $handler);

        $this->assertSame([...self::HEADERS['Link'], '<https://api.example.com/users?page=2>; rel="next"'], $response->getHeader('Link'));
    }

    public function testAnEndpointWithoutADeprecationSendsNothingAndIsNotChanged(): void
    {
        foreach ([$this->api(null), $this->api(null, deprecatedFlag: true), null] as $api) {
            $response = $this->middleware(true, '2099-01-01T00:00:00+00:00')->process($this->request($api), Support::handler());

            $this->assertSame(['X-Own' => ['yes']], $response->getHeaders());
        }
    }

    public function testASunsetEndpointIsAnsweredNormallyUntilGoneIsTurnedOn(): void
    {
        $handler = Support::handler();

        $response = $this->middleware(false, '2027-07-01T00:00:00+00:00')->process($this->request($this->api($this->deprecation())), $handler);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(ServerRequestInterface::class, $handler->seen);
        $this->assertSame(self::HEADERS['Sunset'], $response->getHeader('Sunset'));
    }

    public function testFromTheSunsetMomentOnTheEndpointAnswers410WithTheHeadersAndDoesNotRun(): void
    {
        foreach (['2027-06-30T00:00:00+00:00', '2027-07-01T00:00:00+00:00'] as $now) {
            $handler = Support::handler();

            $response = $this->middleware(true, $now)->process($this->request($this->api($this->deprecation())), $handler);

            $this->assertSame(410, $response->getStatusCode(), $now);
            $this->assertNull($handler->seen, 'the handler and the other stages do not run');
            $this->assertSame(self::HEADERS, array_intersect_key($response->getHeaders(), self::HEADERS));
            $this->assertSame('{"status":"error","message":"This api endpoint is gone"}', (string) $response->getBody());
        }
    }

    public function testBeforeTheSunsetMomentOrWithoutASunsetDateItAnswersNormallyEvenWhenGoneIsOn(): void
    {
        foreach ([['2027-06-29T23:59:59+00:00', '2027-06-30'], ['2099-01-01T00:00:00+00:00', null]] as [$now, $sunset]) {
            $response = $this->middleware(true, $now)->process($this->request($this->api($this->deprecation($sunset))), Support::handler());

            $this->assertSame(200, $response->getStatusCode(), $now);
        }
    }

    public function testTheClockOfTheSystemIsUsedByDefault(): void
    {
        $api = $this->api(new Deprecation('2000-01-01', '2001-01-01'));

        $gone = new DeprecationMiddleware(new DefaultErrorHandler(new StaticConfigurator(true)), true)->process($this->request($api), Support::handler());
        $this->assertSame(410, $gone->getStatusCode());

        $api = $this->api(new Deprecation('2000-01-01', '2999-01-01'));
        $open = new DeprecationMiddleware(new DefaultErrorHandler(new StaticConfigurator(true)), true)->process($this->request($api), Support::handler());
        $this->assertSame(200, $open->getStatusCode());
    }

    public function testTheErrorsOfTheLibraryBeforeTheHandlerGetTheHeaders(): void
    {
        $denied = new readonly class implements ApiAuthorizationInterface {
            public function authorized(): bool
            {
                return false;
            }

            public function getErrorMessage(): ?string
            {
                return 'denied';
            }
        };
        $limiter = new readonly class implements RateLimiterInterface {
            public function consume(RateLimitContext $context, int $cost = 1): array
            {
                return [new RateLimitResult(false, 10, 0, 60, 30, 30, 'minute')];
            }
        };
        $errors = new DefaultErrorHandler(new StaticConfigurator(true));
        $handler = Support::handler();

        $unauthorized = $this->dispatch($this->api($this->deprecation(), $denied), [new AuthorizationMiddleware($errors)], $handler);
        $this->assertSame(401, $unauthorized->getStatusCode());
        $this->assertSame(self::HEADERS, array_intersect_key($unauthorized->getHeaders(), self::HEADERS));

        $limited = $this->dispatch($this->api($this->deprecation()), [new RateLimitMiddleware($errors, $limiter)], $handler);
        $this->assertSame(429, $limited->getStatusCode());
        $this->assertSame(self::HEADERS, array_intersect_key($limited->getHeaders(), self::HEADERS));
        $this->assertSame(['30'], $limited->getHeader('Retry-After'));
        $this->assertNull($handler->seen);
    }

    /**
     * @param list<MiddlewareInterface> $stages
     */
    private function dispatch(Api $api, array $stages, RequestHandlerInterface $end): \Psr\Http\Message\ResponseInterface
    {
        return new Dispatcher([$this->middleware(), ...$stages], $end)->handle($this->request($api));
    }
}
