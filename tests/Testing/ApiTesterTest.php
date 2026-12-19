<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing;

use Tomaj\NetteApi\Test\Testing\Fixtures\PathHandler;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Nette\DI\Container;
use Nette\Security\Permission;
use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\BasicAuthentication;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Response\ProblemDetailsResponse;
use Tomaj\NetteApi\Testing\RecordingErrorHandler;
use Tomaj\NetteApi\Misc\IpDetector;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\SapiInput;
use Tomaj\NetteApi\RateLimit\FixedWindowLimiter;
use Tomaj\NetteApi\RateLimit\Key\IdentityKey;
use Tomaj\NetteApi\RateLimit\Key\IpKey;
use Tomaj\NetteApi\Test\Testing\Fixtures\ArticleHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\BodyHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\MovingHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\RequestDumpHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\ServerDumpHandler;
use Tomaj\NetteApi\Test\Testing\Fixtures\UploadHandler;
use Tomaj\NetteApi\Testing\ApiTester;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\Testing\DiscardingLogger;
use Tomaj\NetteApi\Testing\FakeTokenRepository;
use Tracy\ILogger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Test\Testing\Fixtures\LoggerSpyHandler;
use Tomaj\NetteApi\Testing\FrozenClock;
use Tomaj\NetteApi\Testing\InMemoryRateLimitStorage;
use Tracy\Debugger;
use Tomaj\NetteApi\Test\Error\QuietErrorLog;
use Tomaj\NetteApi\Input\RequestInput;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Test\Testing\Fixtures\FixedResponseHandler;

/**
 * Issue #199: endpoints are tested in the process, through the real pipeline of ApiPresenter
 */
final class ApiTesterTest extends TestCase
{
    use QuietErrorLog {
        setUp as private quietErrorLog;
        tearDown as private restoreErrorLog;
    }

    private ApiDecider $decider;

    private ApiTester $api;

    /** @var list<string> */
    private array $fixtures = [];

    /** @var array<array-key, mixed> */
    private array $server = [];

    #[\Override]
    protected function tearDown(): void
    {
        $this->restoreErrorLog();
        $_SERVER = $this->server;
        array_map(unlink(...), array_filter($this->fixtures, is_file(...)));
    }

    protected function setUp(): void
    {
        $this->quietErrorLog();
        $this->server = $_SERVER;
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = false;
        }
        $this->decider = new ApiDecider(new Container());
        $this->api = ApiTester::fromApiDecider($this->decider);
    }

    public function testQueryCookieAndFormValuesAreReadLikeFromAClient(): void
    {
        $this->add('POST', 'dump', new RequestDumpHandler());

        $response = $this->api->post('/v1/dump?page=2&search=a+b?')
            ->withQuery(['tags' => [1, true], 'skipped' => null])
            ->withForm(['count' => 7])
            ->withCookie('session', 'abc')
            ->send();

        $this->assertSame(200, $response->status(), $response->body());
        $this->assertSame(['params' => ['page' => 2, 'tags' => ['1', '1'], 'search' => 'a b?', 'count' => 7, 'session' => 'abc']], $response->json());
    }

    public function testValueOfAnotherShapeIsLeftOutLikeFromAClient(): void
    {
        $this->add('GET', 'dump', new RequestDumpHandler());

        $response = $this->api->get('/v1/dump')->withQuery(['search' => ['a'], 'tags' => 'one'])->send();

        $this->assertSame(['params' => ['page' => null, 'tags' => null, 'search' => null, 'count' => null, 'session' => null]], $response->json());
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function bodies(): iterable
    {
        yield 'JSON' => ['json', 'application/json', ['body' => ['name' => 'Ada']]];
        yield 'raw' => ['raw', 'text/plain', ['body' => '{"name":"Ada"}']];
        yield 'PUT' => ['put', 'application/json', ['name' => null]];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('bodies')]
    public function testBodyIsReadByTheParams(string $kind, string $contentType, array $expected): void
    {
        $this->add('PUT', 'body', new BodyHandler($kind));

        $response = $this->api->put('/v1/body')->withBody('{"name":"Ada"}', $contentType)->send();

        $this->assertSame(['params' => $expected], $response->json());
    }

    public function testFormOfAPutIsSentInTheBody(): void
    {
        $this->add('PUT', 'body', new BodyHandler('put'));

        $response = $this->api->put('/v1/body')->withForm(['name' => 'Ada'])->withForm(['age' => 36])->send();

        $this->assertSame(['params' => ['name' => 'Ada']], $response->json());
    }

    public function testRequestWithoutABodyReadsAnEmptyOne(): void
    {
        $this->add('PUT', 'body', new BodyHandler('raw'));

        $this->assertSame(['params' => ['body' => null]], $this->api->put('/v1/body')->send()->json());
    }

    public function testTypedHandlerGetsTheUploadedFile(): void
    {
        $this->add('POST', 'upload', new UploadHandler());
        $path = $this->file('report');

        $response = $this->api->post('/v1/upload')
            ->withForm(['label' => 'Q3'])
            ->withFile('document', $path, 'q3.txt', 'text/x-report')
            ->send();

        $this->assertSame(['label' => 'Q3', 'name' => 'q3.txt', 'type' => 'text/x-report', 'size' => 6, 'content' => 'report'], $response->json());
    }

    public function testEmptyFileIsUploadedAsEmpty(): void
    {
        $this->add('POST', 'upload', new UploadHandler());

        $this->api->post('/v1/upload')->withForm(['label' => 'Q3'])->withFile('document', $this->file(''))->send()
            ->assertJsonPath('size', 0)
            ->assertJsonPath('content', '');
    }

    public function testMoreFilesOfOneFieldReachTheParamsAndTheRequestAndTheCopiesAreRemoved(): void
    {
        $this->add('POST', 'photos', new MovingHandler($this->api->getHttpRequest()));
        $first = $this->file('one');
        $second = $this->file('two');

        $response = $this->api->post('/v1/photos')->withFile('cover', $first)->withFile('photos[]', $first)->withFile('photos[]', $second, 'b.txt')->send();

        $json = $response->json();
        $this->assertSame([basename($first), 'b.txt'], $json['params'], $response->body());
        $this->assertSame([[basename($first), 'one'], ['b.txt', 'two']], $json['request']);
        $this->assertSame(['cover', 'photos'], $json['fields']);
        $this->assertCount(2, $json['files']);
        foreach ($json['files'] as $copy) {
            $this->assertNotContains($copy, [$first, $second]);
            $this->assertFileDoesNotExist($copy);
        }
        $this->assertFileExists($first);
    }

    public function testFileIsRefusedWhereAWebServerWouldNotReadIt(): void
    {
        $this->add('PUT', 'body', new BodyHandler('put'));
        $request = $this->api->put('/v1/body')->withFile('document', $this->file('x'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('PHP reads uploaded files only from a POST request, this one is PUT');
        $request->send();
    }

    public function testMissingFileIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("withFile('document'): there is no file '/nowhere/a.pdf'.");
        $this->api->post('/v1/upload')->withFile('document', '/nowhere/a.pdf');
    }

    public function testMethodsAndVersionsReachTheirEndpoints(): void
    {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $this->decider->addApi(new EndpointIdentifier($method, '2.1', 'items', 'all'), new RequestDumpHandler(), new NoAuthorization());
        }

        foreach (
            [
            $this->api->get('v2.1/items/all'),
            $this->api->post('/api/v2.1/items/all'),
            $this->api->put('/v2.1/items/all/'),
            $this->api->patch('/v2.1/items/all'),
            $this->api->delete('/v2.1/items/all'),
            $this->api->options('/v2.1/items/all'),
            $this->api->request('get', '/v2.1/items/all'),
            ] as $request
        ) {
            $this->assertSame(200, $request->send()->status());
        }
    }

    public function testUrlTemplateGetsItsValuesFromThePath(): void
    {
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'users', '{id}/detail'), new PathHandler(), new NoAuthorization());

        $this->assertSame(['id' => 'ada lovelace'], $this->api->get('/api/v1/users/ada%20lovelace/detail')->send()->json());
    }

    public function testQueryFillsWhatThePathLeavesOut(): void
    {
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'users', 'other'), new RequestDumpHandler(), new NoAuthorization());

        $this->assertSame(200, $this->api->get('/v1/users?apiAction=other')->send()->status());
    }

    public function testPathThatIsNotAnEndpointIsExplained(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'/users/5' is not the path of an endpoint");
        $this->api->get('/users/5')->send();
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function credentials(): iterable
    {
        yield 'no token' => ['no token', 401];
        yield 'a bearer token' => ['bearer', 200];
        yield 'an unknown token' => ['unknown bearer', 401];
        yield 'a key in a header' => ['header', 200];
        yield 'a key in a cookie' => ['cookie', 200];
        yield 'a key in the query' => ['query', 200];
        yield 'a password' => ['password', 200];
        yield 'a wrong password' => ['wrong password', 401];
        yield 'a token from its address' => ['from its address', 200];
        yield 'a token from another address' => ['from another address', 401];
    }

    #[DataProvider('credentials')]
    public function testEveryAuthorizationReadsTheSentCredentials(string $credentials, int $status): void
    {
        $tokens = new FakeTokenRepository()->add('secret')->add('office', ipRestrictions: '10.0.0.7');
        $ip = new IpDetector();
        $authorizations = [
            'bearer' => new BearerTokenAuthorization($tokens, $ip),
            'header' => new HeaderApiKeyAuthentication('X-Api-Key', $tokens, $ip),
            'cookie' => new CookieApiKeyAuthentication('key', $tokens, $ip),
            'query' => new QueryApiKeyAuthentication('key', $tokens, $ip),
            'basic' => new BasicAuthentication(['ada' => 'lovelace'], $this->api->getHttpRequest()),
        ];
        foreach ($authorizations as $package => $authorization) {
            $this->decider->addApi(new EndpointIdentifier('GET', 1, $package, 'x'), new EchoHandler(), $authorization);
        }
        $api = $this->api;
        $request = match ($credentials) {
            'no token' => $api->get('/v1/bearer/x'),
            'bearer' => $api->get('/v1/bearer/x')->withToken('secret'),
            'unknown bearer' => $api->get('/v1/bearer/x')->withToken('other'),
            'header' => $api->get('/v1/header/x')->withHeaders(['X-Api-Key' => 'secret']),
            'cookie' => $api->get('/v1/cookie/x')->withCookie('key', 'secret'),
            'query' => $api->get('/v1/query/x?key=secret'),
            'password' => $api->get('/v1/basic/x')->withBasicAuth('ada', 'lovelace'),
            'wrong password' => $api->get('/v1/basic/x')->withBasicAuth('ada', 'byron'),
            'from its address' => $api->get('/v1/bearer/x')->withToken('office')->withIp('10.0.0.7'),
            'from another address' => $api->get('/v1/bearer/x')->withToken('office'),
        };

        $response = $request->withQuery(['status' => 'ok'])->send();

        $this->assertSame($status, $response->status(), $response->body());
    }

    public function testRequestLeavesTheSuperglobalsAsTheyWere(): void
    {
        $this->add('GET', 'dump', new RequestDumpHandler());
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer before';
        $_GET = ['kept' => '1'];
        $before = [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES, $_REQUEST];

        $this->api->get('/v1/dump?page=1')->withCookie('session', 'x')->send();

        $this->assertSame($before, [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES, $_REQUEST]);
        $_GET['page'] = '5';
        $this->assertSame('5', new GetInputParam('page', 'integer')->getValue(), 'a param outside a request reads the raw value again');
    }

    public function testSentRequestReplacesThePreviousOne(): void
    {
        $this->decider->addApi(
            new EndpointIdentifier('GET', 1, 'basic', 'x'),
            new EchoHandler(),
            new BasicAuthentication(['ada' => 'lovelace'], $this->api->getHttpRequest()),
        );
        $request = $this->api->get('/v1/basic/x?status=ok');
        $signedIn = $request->withBasicAuth('ada', 'lovelace');

        $this->assertSame(200, $signedIn->send()->status());
        $this->assertSame(401, $request->send()->status(), 'the request without credentials was not changed');
        $this->assertSame(200, $signedIn->send()->status());
    }

    public function testSuperglobalsHoldTheSentRequestOnly(): void
    {
        $this->add('POST', 'server', new ServerDumpHandler());
        $_SERVER['HTTP_X_STALE'] = 'left by the runner';
        $_SERVER['CONTENT_TYPE'] = 'text/left-by-the-runner';
        $_SERVER['PHP_AUTH_USER'] = 'runner';
        $_SERVER['APP_ENV'] = 'test';

        $this->api->request('post', '/v1/server?page=2')->withForm(['name' => 'Ada'])->send()
            ->assertJsonPath('server', [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/v1/server?page=2',
                'QUERY_STRING' => 'page=2',
                'HTTP_X_STALE' => null,
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
                'CONTENT_LENGTH' => '8',
                'PHP_AUTH_USER' => null,
                'APP_ENV' => 'test',
            ])
            ->assertJsonPath('request', ['page' => '2', 'name' => 'Ada'])
            ->assertJsonPath('post', ['name' => 'Ada']);
        $this->api->post('/v1/server')->send()->assertJsonPath('server.REQUEST_URI', '/v1/server');

        $request = $this->api->getHttpRequest();
        $this->api->post('/v1/server')->withForm(['name' => 'Ada'])->send();
        $this->assertSame(['name' => 'Ada'], $request->getPost());
        $this->assertSame('Ada', $request->getPost('name'));
    }

    public function testFormIsPostedOnlyByAPostRequestWithAFormContentType(): void
    {
        $this->decider->addApi(new EndpointIdentifier('PUT', 1, 'server'), new ServerDumpHandler(), new NoAuthorization());
        $this->add('POST', 'server', new ServerDumpHandler());

        $this->api->put('/v1/server')->withForm(['name' => 'Ada'])->send()->assertJsonPath('post', []);
        $this->api->post('/v1/server')->withBody('name=Ada', 'text/plain')->send()->assertJsonPath('post', []);
        $this->api->post('/v1/server')->withBody('name=Ada', 'Application/X-WWW-Form-Urlencoded')->send()->assertJsonPath('post', ['name' => 'Ada']);
        $this->api->post('/v1/server')->withHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8')->withForm(['name' => 'Ada'])->send()
            ->assertJsonPath('server.CONTENT_TYPE', 'application/x-www-form-urlencoded; charset=UTF-8');
    }

    public function testLengthOfAnUploadIsTheSizeOfItsFiles(): void
    {
        $this->add('POST', 'server', new ServerDumpHandler());

        $this->api->post('/v1/server')->withFile('a', $this->file('abc'))->withFile('b', $this->file('defgh'))->send()
            ->assertJsonPath('server.CONTENT_LENGTH', '8');
    }

    public function testNothingOfTheBodyStaysAfterTheRequest(): void
    {
        $this->add('POST', 'raw', new BodyHandler('raw'));
        $this->add('POST', 'upload', new UploadHandler());

        $this->api->post('/v1/raw')->withBody('{"name":"Ada"}', 'text/plain')->send()->assertOk();
        $this->assertSame('', RequestInput::rawContents());

        $this->api->post('/v1/upload')->withForm(['label' => 'Q3'])->withFile('document', $this->file('report'))->send()->assertOk();

        $this->assertNull(RequestInput::mediaType());
    }

    public function testBufferOfTheResponseIsClosedWhenSendingFails(): void
    {
        // the response matches no output, so it gets to be sent only without the check of them, as in production
        if (class_exists(Debugger::class)) {
            Debugger::$productionMode = true;
        } else {
            putenv('APP_ENV=production');
        }
        $this->add('GET', 'fails', new FixedResponseHandler(200, '', whenSent: static fn (): never => throw new \LogicException('cannot send')));
        $level = ob_get_level();

        try {
            $this->api->get('/v1/fails')->send();
            $this->fail('the response failed to send');
        } catch (\LogicException $exception) {
            $this->assertSame('cannot send', $exception->getMessage());
        } finally {
            $leaked = ob_get_level() - $level;
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        $this->assertSame(0, $leaked);
    }

    public function testErrorDetailFollowsTheConfiguratorOfTheTester(): void
    {
        $hidden = new class implements ConfiguratorInterface {
            public function validateSchema(): bool
            {
                return false;
            }

            public function showErrorDetail(): bool
            {
                return false;
            }
        };
        $this->add('GET', 'article', new ArticleHandler());

        $shown = $this->api->get('/v1/article?id=boom')->send();
        $kept = ApiTester::fromApiDecider($this->decider, outputConfigurator: $hidden)->get('/v1/article?id=boom')->send();

        $this->assertStringContainsString('the database is gone', $shown->body());
        $this->assertSame(500, $kept->status());
        $this->assertStringNotContainsString('the database is gone', $kept->body());
    }

    public function testEveryMethodOfARequestLeavesItAsItWas(): void
    {
        $this->add('POST', 'dump', new RequestDumpHandler());
        $request = $this->api->post('/v1/dump')->withQuery(['page' => 1]);

        $request->withQuery(['search' => 'other']);
        $request->withCookie('session', 'other');
        $request->withIp('10.9.9.9');
        $request->withForm(['count' => 9]);
        $request->withFile('document', $this->file('x'));

        $this->assertSame(['params' => ['page' => 1, 'tags' => null, 'search' => null, 'count' => null, 'session' => null]], $request->send()->json());
        $this->assertSame('127.0.0.1', $this->api->getHttpRequest()->getRemoteAddress());
        $this->assertSame([], $this->api->getHttpRequest()->getFiles());
        $this->assertSame(
            ['page' => 1, 'tags' => null, 'search' => 'a', 'count' => null, 'session' => null],
            $request->withQuery(['search' => 'a'])->send()->json()['params'],
        );
    }

    public function testHeaderSetAgainInAnotherCaseReplacesTheFirstOne(): void
    {
        $this->add('GET', 'dump', new RequestDumpHandler());

        $this->api->get('/v1/dump')->withToken('first')->withHeader('authorization', 'second')->withToken('third')->send()->assertOk();

        $this->assertSame('Bearer third', $this->api->getHttpRequest()->getHeader('Authorization'));
    }

    public function testContentTypeOfAFileIsReadFromItsContent(): void
    {
        $this->add('POST', 'upload', new UploadHandler());

        $this->api->post('/v1/upload')->withForm(['label' => 'Q3'])->withFile('document', $this->file('plain words'))->send()
            ->assertJsonPath('type', 'text/plain');
    }

    public function testMiddlewareOfAnApiDeciderReadsTheSentBody(): void
    {
        $stamp = new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request)->withHeader('X-Body', (string) $request->getBody());
            }
        };
        $this->decider->addApi(new EndpointIdentifier('POST', 1, 'echo'), new EchoHandler(), new NoAuthorization(), middlewares: [$stamp]);

        $this->api->post('/v1/echo?status=ok')->withBody('signed content', 'text/plain')->send()->assertHeader('X-Body', 'signed content');
    }

    public function testRequestHeadersReachTheApplication(): void
    {
        $this->add('GET', 'dump', new RequestDumpHandler());

        $this->api->get('/v1/dump?page=1')->withHeader('Accept-Language', 'sk')->withHeader('Host', 'api.example.com')->send();

        $request = $this->api->getHttpRequest();
        $this->assertSame('sk', $request->getHeader('Accept-Language'));
        $this->assertSame('http://api.example.com/v1/dump?page=1', $request->getUrl()->getAbsoluteUrl());
        $this->assertSame('127.0.0.1', $request->getRemoteAddress());
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(['page' => '1'], $request->getQuery());
        $this->assertSame('1', $request->getQuery('page'));
    }

    public function testAsUserPassesTheAuthorizationAndTheRulesAreChecked(): void
    {
        $permission = new Permission();
        $permission->addRole('editor');
        $permission->addRole('reader');
        $permission->addResource('article');
        $permission->allow('editor', 'article', 'edit');
        $bearer = new BearerTokenAuthorization(new FakeTokenRepository(), new IpDetector());
        $this->decider->addApi(
            new EndpointIdentifier('GET', 1, 'article'),
            new ArticleHandler(),
            new AclAuthorization($bearer, [new Authorize(resource: 'article', privilege: 'edit')], $permission),
        );
        $request = $this->api->get('/v1/article?id=1');

        $this->assertSame(401, $request->send()->status());
        $this->assertSame('7:editor', $request->asUser(7, ['editor'])->send()->json()['user'] ?? null);
        $this->assertSame(403, $request->asUser(8, ['reader'])->send()->status());
        $this->assertSame('ada:editor', $request->asUser(new SimpleIdentity('ada', ['editor']))->send()->json()['user'] ?? null);
        $this->assertSame('9:editor', $request->asUser(new SimpleIdentity(9, ['editor']))->send()->json()['user'] ?? null);
        $this->assertSame(401, $request->send()->status(), 'asUser() left the request as it was');
    }

    public function testAsUserReplacesAnAuthorizationWithoutRules(): void
    {
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'article'), new ArticleHandler(), new BasicAuthentication([], $this->api->getHttpRequest()));
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'open'), new ArticleHandler(), new NoAuthorization());

        $this->assertSame('7:', $this->api->get('/v1/article?id=1')->asUser(7)->send()->json()['user']);
        $this->assertNull($this->api->get('/v1/open?id=1')->asUser(7)->send()->json()['user'], 'an endpoint without authorization has no user');
    }

    public function testRolesBelongToTheIdentity(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('asUser() takes the roles from the identity');
        $this->api->get('/v1/article')->asUser(new SimpleIdentity(1), ['editor']);
    }

    public function testRateLimitOfTheCallerWithAFrozenClock(): void
    {
        $clock = new FrozenClock('2026-01-01 00:00:00 UTC');
        $limiter = new FixedWindowLimiter('perUser', 1, '1 minute', new IdentityKey(), new InMemoryRateLimitStorage(), $clock);
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'echo'), new EchoHandler(), new BearerTokenAuthorization(new FakeTokenRepository(), new IpDetector()), $limiter);
        $request = $this->api->get('/v1/echo?status=ok');

        $request->asUser(1)->send()->assertOk();
        $request->asUser(2)->send()->assertOk();
        $request->asUser(1)->send()->assertRateLimited(60);
        $clock->advance(45);
        $request->asUser(1)->send()->assertRateLimited(15);
        $clock->advance('15 seconds');
        $request->asUser(1)->send()->assertOk();
    }

    public function testRateLimitByAddress(): void
    {
        $limiter = new FixedWindowLimiter('perIp', 1, '1 minute', new IpKey(), new InMemoryRateLimitStorage(), new FrozenClock('2026-01-01 00:00:00 UTC'));
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'echo'), new EchoHandler(), new NoAuthorization(), $limiter);
        $request = $this->api->get('/v1/echo?status=ok');

        $request->send()->assertOk();
        $request->send()->assertRateLimited();
        $request->withIp('10.1.1.1')->send()->assertOk();
    }

    public function testErrorHandlerAndConfiguratorOfTheTester(): void
    {
        $configurator = new DebuggerConfigurator();
        $api = ApiTester::fromApiDecider($this->decider, new ProblemDetailsErrorHandler($configurator), $configurator);
        $this->add('GET', 'article', new ArticleHandler());

        $api->get('/v1/article')->send()->assertProblem(400)->assertValidationError('id')->assertMatchesOpenApi();
    }

    public function testExceptionThrownWhileTheRequestRunsLeavesNothingBehind(): void
    {
        $this->add('PUT', 'body', new BodyHandler('put'));
        $server = $_SERVER;

        try {
            $this->api->put('/nowhere')->send();
            $this->fail('the path is not an endpoint');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame($server, $_SERVER);
        $this->assertFalse(SapiInput::emulated());
    }

    public function testCallerOfADeprecatedEndpointGetsItsHeaders(): void
    {
        $deprecation = new Deprecation('2026-01-01', '2099-01-01');
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'echo'), new EchoHandler(), new BearerTokenAuthorization(new FakeTokenRepository(), new IpDetector()), deprecation: $deprecation);

        $this->api->get('/v1/echo?status=ok')->asUser(1)->send()
            ->assertOk()
            ->assertHeader('Deprecation', '@1767225600')
            ->assertHeader('Sunset', 'Thu, 01 Jan 2099 00:00:00 GMT');
    }

    public function testHeaderNamedWithDigitsOnly(): void
    {
        $stamp = new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request)->withHeader('123', $request->getHeaderLine('456'));
            }
        };
        $this->decider->addApi(new EndpointIdentifier('GET', 1, 'echo'), new EchoHandler(), new NoAuthorization(), middlewares: [$stamp]);

        $this->api->get('/v1/echo?status=ok')->withHeaders(['456' => 'x'])->send()
            ->assertHeader('123', 'x')
            ->assertHeader('Content-Type');
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testWithoutALogDirectoryNothingIsLogged(): void
    {
        Debugger::$logDirectory = null;
        $logger = Debugger::getLogger();
        $handler = new LoggerSpyHandler();
        $this->add('GET', 'logger', $handler);

        $this->api->get('/v1/logger')->send()->assertOk();

        $this->assertInstanceOf(DiscardingLogger::class, $handler->logger);
        $this->assertNull($handler->logDirectory);
        $this->assertSame($logger, Debugger::getLogger());
    }

    #[RequiresMethod(Debugger::class, 'log')]
    public function testLoggerOfTheProjectIsKept(): void
    {
        Debugger::$logDirectory = null;
        $logger = new class implements ILogger {
            public function log(mixed $value, string $level = self::INFO): void
            {
            }
        };
        Debugger::setLogger($logger);
        $handler = new LoggerSpyHandler();
        $this->add('GET', 'logger', $handler);

        $this->api->get('/v1/logger')->send()->assertOk();

        $this->assertSame($logger, $handler->logger);
    }

    /**
     * Issue #199 (the real pipeline): an idempotent endpoint answers a repeated request as on a server, for asUser() too
     */
    public function testRepeatedRequestWithTheSameIdempotencyKeyIsReplayedPerUser(): void
    {
        $configurator = new DebuggerConfigurator();
        $api = ApiTester::fromApiDecider($this->decider, new ProblemDetailsErrorHandler($configurator, 'https://example.com/problems'), $configurator);
        $this->decider->addApi(new EndpointIdentifier('POST', 1, 'article'), new ArticleHandler(), new BearerTokenAuthorization(new FakeTokenRepository(), new IpDetector()), idempotency: new IdempotencyPolicy());
        $request = $api->post('/v1/article?id=1')->withHeader('Idempotency-Key', 'key-1')->withJson(['title' => 'Hello']);

        $this->assertArrayNotHasKey('Idempotent-Replayed', $request->asUser(7)->send()->assertOk()->headers());
        $request->asUser(7)->send()->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertMatchesOpenApi();
        $this->assertArrayNotHasKey('Idempotent-Replayed', $request->asUser(8)->send()->assertOk()->headers());
        $request->asUser(7)->withJson(['title' => 'Bye'])->send()
            ->assertProblem(422, type: 'https://example.com/problems/' . ProblemDetailsErrorHandler::TYPE_IDEMPOTENCY_MISMATCH);
    }

    /**
     * Issue #199 (the real pipeline): the 409 of a request that still runs is in the format of the application
     */
    public function testConflictOfAnIdempotencyKeyIsAnsweredByTheErrorHandlerOfTheApplication(): void
    {
        $handler = new RecordingErrorHandler(new ProblemDetailsErrorHandler(new DebuggerConfigurator()));

        $response = $handler->handleIdempotencyConflict();

        $this->assertInstanceOf(ProblemDetailsResponse::class, $response);
        $this->assertSame(409, $response->getCode());
    }

    private function add(string $method, string $package, ApiHandlerInterface $handler): void
    {
        $this->decider->addApi(new EndpointIdentifier($method, 1, $package), $handler, new NoAuthorization());
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'fixture-');
        file_put_contents($path, $content);
        $this->fixtures[] = $path;
        return $path;
    }
}
