<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing;

use Tomaj\NetteApi\Test\Testing\Fixtures\ArticleHandler;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Tomaj\NetteApi\Test\Testing\Fixtures\FixedResponseHandler;
use Nette\Http\Request as HttpRequest;
use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tomaj\NetteApi\Test\Testing\Fixtures\BaseApiCase;
use Tomaj\NetteApi\Testing\ApiTester;
use Tomaj\NetteApi\Testing\ApiTesting;
use Tomaj\NetteApi\Testing\FakeTokenRepository;
use Tomaj\NetteApi\Testing\FrozenClock;
use Tracy\Debugger;

/**
 * Issue #199: the tester works from the DI container of an application, with its router and settings
 */
final class ApiTesterContainerTest extends TestCase
{
    use ApiTesting;

    private Container $container;

    protected function createApi(): Container
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $fixtures = 'Tomaj\NetteApi\Test\Testing\Fixtures';
        $this->container = ContainerFactory::create(<<<NEON
            services:
                router: $fixtures\RouterFactory::create
                tokens: Tomaj\NetteApi\Testing\FakeTokenRepository
                clock: Tomaj\NetteApi\Testing\FrozenClock('2026-01-01 00:00:00 UTC')
            api:
                cors: {mode: '*'}
                security: {identityResolver: @tokens}
                authorizations:
                    bearer: Tomaj\NetteApi\Authorization\BearerTokenAuthorization
                    basic: Tomaj\NetteApi\Authorization\BasicAuthentication([ada: lovelace])
                rateLimiting: {storage: Tomaj\NetteApi\Testing\InMemoryRateLimitStorage, clock: @clock}
                endpoints:
                    - {method: GET, version: 1, package: article, handler: $fixtures\ArticleHandler, authorization: bearer}
                    - {method: GET, version: 1, package: basic, handler: $fixtures\ArticleHandler, authorization: basic}
                    - {method: GET, version: 1, package: limited, handler: $fixtures\ArticleHandler, rateLimit: {algorithm: fixedWindow, limit: 1, interval: 1 minute, key: ip}}
            NEON, application: true);

        return $this->container;
    }

    public function testEndpointOfTheApplicationThroughItsRouter(): void
    {
        $this->tokens()->add('secret', new SimpleIdentity(5, ['editor']));

        $this->api()->get('/backend/v1/article?id=1')->withToken('secret')->send()
            ->assertOk()
            ->assertJsonPath('user', '5:editor')
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertMatchesOpenApi();
    }

    public function testEndpointAfterItsSunsetAnswersWithTheProblemDetailsOfTheApplication(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                router: Tomaj\NetteApi\Test\Testing\Fixtures\RouterFactory::create
            api:
                errors: {format: problemDetails}
                deprecation: {gone: true}
                endpoints:
                    - {method: GET, version: 1, package: old, handler: Tomaj\NetteApi\Handlers\EchoHandler, authorization: false, deprecation: {since: '2020-01-01', sunset: '2021-01-01'}}
            NEON, application: true);

        ApiTester::fromContainer($container)->get('/backend/v1/old?status=ok')->send()
            ->assertProblem(410)
            ->assertHeader('Sunset', 'Fri, 01 Jan 2021 00:00:00 GMT');
    }

    public function testRefusedAndUnknownRequests(): void
    {
        $this->tokens()->reject('old', 'The token expired');

        $this->api()->get('/backend/v1/article?id=1')->withToken('old')->send()->assertStatus(401)->assertJsonPath('message', 'The token expired');
        $this->api()->get('/backend/v1/nothing')->send()->assertStatus(404);
    }

    public function testRateLimitWithTheClockAndStorageOfTheApplication(): void
    {
        $request = $this->api()->get('/backend/v1/limited?id=1');

        $request->send()->assertOk();
        $request->send()->assertRateLimited(60);
        $clock = $this->container->getByType(FrozenClock::class);
        $clock->advance(60);
        $request->send()->assertOk();
    }

    public function testServiceThatReadsTheRequestSeesEveryRequestAlsoOfASecondTester(): void
    {
        $request = $this->api()->get('/backend/v1/basic?id=1');
        $request->withBasicAuth('ada', 'lovelace')->send()->assertOk();
        $request->send()->assertStatus(401);

        $second = ApiTester::fromContainer($this->container);
        $second->get('/backend/v1/basic?id=1')->withBasicAuth('ada', 'lovelace')->send()->assertOk();
        $this->assertSame($this->api()->getHttpRequest(), $second->getHttpRequest());
        $this->assertSame($second->getHttpRequest(), $this->container->getByType(IRequest::class));
    }

    public function testRequestServiceThatWasAlreadyUsedIsTakenOver(): void
    {
        $container = $this->createApi();
        $before = $container->getByType(IRequest::class);

        $api = ApiTester::fromContainer($container);

        $this->assertNotSame($before, $container->getByType(IRequest::class));
        $this->assertSame($api->getHttpRequest(), $container->getByType(IRequest::class));
    }

    public function testContainerWithoutARequestServiceGetsOne(): void
    {
        $container = new Container();

        $api = ApiTester::fromContainer($container);

        $this->assertSame($api->getHttpRequest(), $container->getService('http.request'));
    }

    public function testReplacedRequestServiceIsNotCreatedFirst(): void
    {
        $container = new Container();
        $container->addService('http.request', function (): HttpRequest {
            $this->fail('the request of the application was read from the globals of the test runner');
        });

        $api = ApiTester::fromContainer($container);

        $this->assertSame($api->getHttpRequest(), $container->getService('http.request'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function specsOfTheApplication(): iterable
    {
        yield 'documents another media type' => [
            '{"paths": {"/endpoint": {"get": {"responses": {"200": {"content": {"text/plain": {}}}}}}}}',
            'The OpenAPI spec documents this response as text/plain, not application/json.',
        ];
        yield 'documents no operation' => ['{"paths": {}}', 'The OpenAPI spec documents no operation for this request.'];
        yield 'documents the status before the default' => [
            '{"paths": {"/endpoint": {"get": {"responses": {"200": {"content": {"text/plain": {}}}, "default": {"content": {"application/json": {}}}}}}}}',
            'The OpenAPI spec documents this response as text/plain, not application/json.',
        ];
        yield 'documents no response of this status' => [
            '{"paths": {"/endpoint": {"get": {"responses": {"404": {}}}}}}',
            'The OpenAPI spec documents no response 200, only 404.',
        ];
    }

    #[DataProvider('specsOfTheApplication')]
    public function testSpecOfTheApplicationIsTheOneTheResponseIsComparedWith(string $spec, string $message): void
    {
        $container = ContainerFactory::create(<<<NEON
            services:
                - Tomaj\NetteApi\ApiDecider
                - Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
                - Tomaj\NetteApi\Error\DefaultErrorHandler
                - Tomaj\NetteApi\Test\Testing\Fixtures\StubSpecBuilder('$spec')
            NEON);
        $container->getByType(ApiDecider::class)->addApi(new EndpointIdentifier('GET', 1, 'article'), new ArticleHandler(), new NoAuthorization());
        $response = ApiTester::fromContainer($container)->get('/v1/article?id=1')->send();

        try {
            $response->assertMatchesOpenApi();
            $this->fail('the response matched the spec');
        } catch (AssertionFailedError $error) {
            $this->assertStringContainsString($message, $error->getMessage());
        }
    }

    public function testStatusDocumentedOnlyAsTheDefaultResponseMatches(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\ApiDecider
                - Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
                - Tomaj\NetteApi\Error\DefaultErrorHandler
                - Tomaj\NetteApi\Test\Testing\Fixtures\StubSpecBuilder('{"paths": {"/endpoint": {"get": {"responses": {"default": {"content": {"application/json": {}}}}}}}}')
            NEON);
        $container->getByType(ApiDecider::class)->addApi(new EndpointIdentifier('GET', 1, 'article'), new ArticleHandler(), new NoAuthorization());

        ApiTester::fromContainer($container)->get('/v1/article?id=1')->send()->assertMatchesOpenApi();
    }

    public function testConditionalRequestsFollowTheCachingSettingsOfTheApplication(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $container = ContainerFactory::create(<<<'NEON'
            services:
                router: Tomaj\NetteApi\Test\Testing\Fixtures\RouterFactory::create
            api:
                outputConfigurator: debugger
                caching: {autoETag: true}
                endpoints:
                    - {method: GET, version: 1, package: article, handler: Tomaj\NetteApi\Test\Testing\Fixtures\ArticleHandler}
            NEON, application: true);
        $request = ApiTester::fromContainer($container)->get('/backend/v1/article?id=1');

        $etag = (string) $request->send()->assertOk()->assertMatchesOpenApi()->header('ETag');
        $request->withHeader('If-None-Match', $etag)->send()->assertStatus(304)->assertMatchesOpenApi();
        $request->withHeader('If-Match', '"another"')->send()->assertStatus(412)->assertJsonPath('message', 'precondition failed');
    }

    public function testCookiesAreSentWithTheSettingsOfTheResponseOfTheApplication(): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = true;
        }
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\ApiDecider
                - Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
                - Tomaj\NetteApi\Error\DefaultErrorHandler
                http.response:
                    create: Nette\Http\Response
                    setup:
                        - $cookiePath(/app)
            NEON);
        $container->getByType(ApiDecider::class)->addApi(
            new EndpointIdentifier('GET', 1, 'cookie'),
            new FixedResponseHandler(200, '', whenSent: static fn (IResponse $response) => $response->setCookie('visit', '1', null)),
            new NoAuthorization(),
        );

        ApiTester::fromContainer($container)->get('/v1/cookie')->send()->assertOk()
            ->assertHeader('Set-Cookie', 'visit=1; path=/app; HttpOnly; SameSite=Lax');
    }

    public function testPathOutsideTheRouterIsReadByItsVersion(): void
    {
        $this->tokens()->add('secret');

        $this->api()->get('/v1/article?id=3')->withToken('secret')->send()->assertOk()->assertJsonPath('id', 3);
    }

    public function testApplicationWithoutTheApiMappingIsExplained(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                router: Nette\Application\Routers\RouteList
                - Tomaj\NetteApi\Test\Testing\Fixtures\ApiPresenter
            application:
                mapping: {Api: Tomaj\NetteApi\Test\Testing\Fixtures\*Presenter}
            NEON, application: true);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("application: mapping: {Api: 'Tomaj\\NetteApi\\Presenters\\*Presenter'}");
        ApiTester::fromContainer($container)->get('/v1/article')->send();
    }

    public function testContainerWithoutAPresenterFactory(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\ApiDecider
                - Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
                - Tomaj\NetteApi\Error\DefaultErrorHandler
            NEON);
        $api = ApiTester::fromContainer($container);
        $decider = $container->getByType(ApiDecider::class);
        $decider->addApi(new EndpointIdentifier('GET', 1, 'echo'), new EchoHandler(), new NoAuthorization());

        $api->get('/v1/echo?status=ok')->send()->assertOk();
    }

    public function testTraitAlsoTakesADeciderOrATesterAndKeepsIt(): void
    {
        $decider = new class (new ApiDecider(new Container())) {
            use ApiTesting;

            public function __construct(public ApiDecider|ApiTester|null $source = null)
            {
            }

            protected function createApi(): ApiDecider|ApiTester
            {
                return $this->source;
            }

            public function tester(): ApiTester
            {
                return $this->api();
            }
        };
        $first = $decider->tester();
        $this->assertSame($first, $decider->tester());

        $tester = ApiTester::fromApiDecider(new ApiDecider(new Container()));
        $class = $decider::class;
        $this->assertSame($tester, new $class($tester)->tester());
    }

    public function testTraitOfABaseTestCaseServesItsSubclasses(): void
    {
        $test = new class extends BaseApiCase {
            public function tester(): ApiTester
            {
                return $this->api();
            }
        };

        $this->assertInstanceOf(ApiTester::class, $test->tester());
    }

    private function tokens(): FakeTokenRepository
    {
        $this->api();
        return $this->container->getByType(FakeTokenRepository::class);
    }
}
