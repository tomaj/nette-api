<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Presenters;

use Nette\Application\Request;
use Nette\DI\Container;
use Nette\Http\Response as HttpResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Handlers\AlwaysOkHandler;
use Tomaj\NetteApi\Misc\IpDetector;
use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\Pagination\OffsetPagination;
use Tomaj\NetteApi\Pagination\PaginatedResponse;
use Tomaj\NetteApi\Pagination\PaginationLinks;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\RateLimit\FixedWindowLimiter;
use Tomaj\NetteApi\RateLimit\Key\IpKey;
use Tomaj\NetteApi\RateLimit\Storage\InMemoryStorage;
use Tomaj\NetteApi\Response\ProblemDetailsResponse;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\RateLimit\LimiterTest;

/**
 * The headers of a deprecated endpoint through the real presenter, as the client gets them (issue 203).
 * Nette sends headers with header(); in CLI they are only observable through xdebug_get_headers().
 */
#[RequiresFunction('xdebug_get_headers')]
final class ApiPresenterDeprecationTest extends TestCase
{
    private const array HEADERS = [
        'Deprecation: @1793491200',
        'Sunset: Wed, 30 Jun 2027 00:00:00 GMT',
        'Link: <https://api.example.com/docs/migrate-v2>; rel="deprecation"',
        'Link: </v2/users>; rel="successor-version"',
    ];

    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    /**
     * @param list<MiddlewareInterface> $middlewares
     */
    private function presenter(bool $token = false, ?FixedWindowLimiter $limiter = null, bool $problemDetails = false, bool $deprecated = true, ?AlwaysOkHandler $handler = null, array $middlewares = []): ApiPresenter
    {
        $apiDecider = new ApiDecider(new Container());
        $authorization = $token ? new BearerTokenAuthorization(new StaticTokenRepository(['secret' => '*']), new IpDetector()) : new NoAuthorization();
        $deprecation = $deprecated ? new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users') : null;
        $apiDecider->addApi(new EndpointIdentifier('GET', '1', 'test', 'api'), $handler ?? new AlwaysOkHandler(), $authorization, $limiter, $middlewares, $deprecation);

        $presenter = new ApiPresenter();
        $presenter->apiDecider = $apiDecider;
        $presenter->response = new HttpResponse();
        $presenter->context = new class extends Container {
            public function getByType(string $type, bool $throw = true): ?object
            {
                return $type === IpDetectorInterface::class ? new IpDetector() : null;
            }
        };
        $presenter->outputConfigurator = new StaticConfigurator(false);
        $presenter->errorHandler = $problemDetails ? new ProblemDetailsErrorHandler($presenter->outputConfigurator) : new DefaultErrorHandler($presenter->outputConfigurator);
        return $presenter;
    }

    /**
     * @return array{\Nette\Application\Response, list<string>} the response and the headers of the deprecation
     */
    private function call(ApiPresenter $presenter, string $action = 'api'): array
    {
        $before = count(xdebug_get_headers());
        $result = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'test', 'apiAction' => $action]));
        $headers = array_values(array_filter(
            array_slice(xdebug_get_headers(), $before),
            static fn(string $header): bool => preg_match('~^(Deprecation|Sunset|Link):~i', $header) === 1,
        ));
        return [$result, $headers];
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

    public function testASuccessfulResponseHasTheHeaders(): void
    {
        [$result, $headers] = $this->call($this->presenter());

        $this->assertSame(200, $result->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testAnEndpointWithoutADeprecationHasNone(): void
    {
        [$result, $headers] = $this->call($this->presenter(deprecated: false));

        $this->assertSame(200, $result->getCode());
        $this->assertSame([], $headers);
    }

    public function testAnUnauthorizedResponseHasTheHeaders(): void
    {
        [$result, $headers] = $this->call($this->presenter(token: true));

        $this->assertSame(401, $result->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testATooManyRequestsResponseHasTheHeaders(): void
    {
        $presenter = $this->presenter(limiter: new FixedWindowLimiter('perIp', 1, 60, new IpKey(), new InMemoryStorage(), LimiterTest::clock(30.0)));
        $this->call($presenter);

        [$result, $headers] = $this->call($presenter);

        $this->assertSame(429, $result->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testTheHeadersAreSentWhenAMiddlewareOfTheProjectAnswersFirst(): void
    {
        $presenter = $this->presenter();
        $presenter->addMiddleware(new readonly class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new \Nyholm\Psr7\Response(503);
            }
        });

        [$result, $headers] = $this->call($presenter);

        $this->assertSame(503, $result->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testAfterTheSunsetDateTheEndpointStillAnswersUnlessGoneIsOn(): void
    {
        $presenter = $this->presenter();
        $presenter->setGoneAfterSunset(false, $this->clock('2027-07-01T00:00:00+00:00'));

        [$result, $headers] = $this->call($presenter);

        $this->assertSame(200, $result->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testAfterTheSunsetDateTheEndpointAnswers410WhenGoneIsOn(): void
    {
        $presenter = $this->presenter();
        $presenter->setGoneAfterSunset(true, $this->clock('2027-07-01T00:00:00+00:00'));

        [$result, $headers] = $this->call($presenter);

        $this->assertSame(410, $result->getCode());
        $this->assertSame(410, $presenter->response->getCode());
        $this->assertSame(self::HEADERS, $headers);
    }

    public function testTheGoneAnswerFollowsTheErrorFormat(): void
    {
        $presenter = $this->presenter(problemDetails: true);
        $presenter->setGoneAfterSunset(true, $this->clock('2027-07-01T00:00:00+00:00'));

        [$result] = $this->call($presenter);

        $this->assertInstanceOf(ProblemDetailsResponse::class, $result);
        $this->assertSame(410, $result->getCode());
    }

    public function testGoneBeforeTheSunsetDateAnswersNormally(): void
    {
        $presenter = $this->presenter();
        $presenter->setGoneAfterSunset(true, $this->clock('2027-06-29T23:59:59+00:00'));

        [$result] = $this->call($presenter);

        $this->assertSame(200, $result->getCode());
    }

    /**
     * The paginated response writes its own Link when the application sends it, after the presenter has sent the headers of the deprecation
     */
    #[DataProvider('pipelines')]
    public function testAPaginatedResponseKeepsTheLinksOfTheDeprecation(bool $projectMiddleware): void
    {
        $middlewares = $projectMiddleware ? [new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        }] : [];
        $handler = new class extends AlwaysOkHandler {
            public function handle(array $params): \Tomaj\NetteApi\Response\ResponseInterface
            {
                $links = new PaginationLinks(ApiFixtures::apiLink(), new EndpointIdentifier('GET', '1', 'users'));
                return PaginatedResponse::offset([], new OffsetPagination(1, 20), 0, $links);
            }
        };
        $presenter = $this->presenter(handler: $handler, middlewares: $middlewares);
        $before = count(xdebug_get_headers());

        $result = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'test', 'apiAction' => 'api']));
        ob_start();
        $result->send(ApiFixtures::request(), $presenter->response);
        ob_end_clean();

        $links = preg_grep('~^Link:~i', array_slice(xdebug_get_headers(), $before));
        $this->assertSame([
            self::HEADERS[2],
            self::HEADERS[3],
            'Link: <https://example.com/api/v1/users?page=1&limit=20>; rel="first", <https://example.com/api/v1/users?page=1&limit=20>; rel="last"',
        ], array_values((array) $links));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function pipelines(): iterable
    {
        yield 'no middleware of the project' => [false];
        yield 'a middleware of the project' => [true];
    }

    public function testAnUnknownEndpointHasNoHeaders(): void
    {
        [$result, $headers] = $this->call($this->presenter(), 'unknown');

        $this->assertSame(404, $result->getCode());
        $this->assertSame([], $headers);
    }
}
