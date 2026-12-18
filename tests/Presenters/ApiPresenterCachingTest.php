<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Presenters;

use Closure;
use DateTimeImmutable;
use Nette\Application\Request;
use Nette\Application\UI\ITemplate;
use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as PsrResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;
use Tomaj\NetteApi\Response\HtmlApiResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\RedirectResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Response\TextApiResponse;
use Tomaj\NetteApi\Response\XmlApiResponse;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;

/**
 * Issue 202: ETag, Last-Modified and Cache-Control of the responses, 304 and 412 through the presenter, notModified(),
 * and the api: caching: defaults. A project that sets none of it gets the headers it got before.
 */
#[RequiresFunction('xdebug_get_headers')]
final class ApiPresenterCachingTest extends TestCase
{
    private const string BODY = '{"id":1}';


    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function testWithoutCachingSettingsTheResponseHasTheHeadersItHadBefore(): void
    {
        [$status, $headers, $body] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, ['id' => 1]), ['If-None-Match' => '*']);

        $this->assertSame(200, $status);
        $this->assertSame(self::BODY, $body);
        $this->assertSame('s-maxage=0, max-age=0, must-revalidate', $headers['cache-control']);
        $this->assertArrayHasKey('expires', $headers);
        $this->assertArrayNotHasKey('etag', $headers);
        $this->assertArrayNotHasKey('last-modified', $headers);
    }

    public function testTheValidatorsAndCacheControlOfTheResponseAreSent(): void
    {
        [$status, $headers] = $this->call(static fn (): ResponseInterface => self::versioned());

        $this->assertSame(200, $status);
        $this->assertSame('"v1"', $headers['etag']);
        $this->assertSame('Thu, 15 Jan 2026 10:00:00 GMT', $headers['last-modified']);
        $this->assertSame('private, max-age=60', $headers['cache-control']);
        $this->assertArrayNotHasKey('expires', $headers);
    }

    #[DataProvider('reads')]
    public function testAClientThatHasTheVersionGets304WithoutABody(string $method, array $request): void
    {
        [$status, $headers, $body] = $this->call(static fn (): ResponseInterface => self::versioned(), $request, $method);

        $this->assertSame(304, $status);
        $this->assertSame('', $body);
        $this->assertSame('"v1"', $headers['etag']);
        $this->assertSame('private, max-age=60', $headers['cache-control']);
        $this->assertArrayNotHasKey('content-type', $headers);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function reads(): iterable
    {
        yield 'GET by ETag' => ['GET', ['If-None-Match' => '"v1"']];
        yield 'HEAD by ETag' => ['HEAD', ['If-None-Match' => 'W/"v1"']];
        yield 'GET by date' => ['GET', ['If-Modified-Since' => 'Thu, 15 Jan 2026 10:00:00 GMT']];
    }

    #[DataProvider('oneValidator')]
    public function testAResponseWithOneValidatorIsRevalidated(JsonApiResponse $response, array $request): void
    {
        [$status] = $this->call(static fn (): ResponseInterface => $response, $request);

        $this->assertSame(304, $status);
    }

    /**
     * @return iterable<string, array{JsonApiResponse, array<string, string>}>
     */
    public static function oneValidator(): iterable
    {
        yield 'only an ETag' => [new JsonApiResponse(200, [])->withETag('v1'), ['If-None-Match' => '"v1"']];
        yield 'only a date' => [
            new JsonApiResponse(200, [])->withLastModified(new DateTimeImmutable('2026-01-15T10:00:00+00:00')),
            ['If-Modified-Since' => 'Thu, 15 Jan 2026 10:00:00 GMT'],
        ];
    }

    public function testAReadWhoseIfMatchFailsGets412(): void
    {
        [$status, , $body] = $this->call(static fn (): ResponseInterface => self::versioned(), ['If-Match' => '"v0"']);

        $this->assertSame(412, $status);
        $this->assertSame('{"status":"error","message":"precondition failed"}', $body);
    }

    public function testHeadOfAGetEndpointHasTheHeadersOfGet(): void
    {
        [$status, $headers] = $this->call(static fn (): ResponseInterface => self::versioned(), method: 'HEAD');

        $this->assertSame(200, $status);
        $this->assertSame('"v1"', $headers['etag']);
    }

    public function testAHeadEndpointOfItsOwnWinsOverTheGetEndpoint(): void
    {
        $presenter = $this->presenter(static fn (): ResponseInterface => self::versioned(), 'HEAD', []);
        $presenter->apiDecider->addApi(new EndpointIdentifier('HEAD', '1', 'items'), $this->handler(static fn (): ResponseInterface => new JsonApiResponse(202, [])), new NoAuthorization());

        [$status] = $this->send($presenter, 'HEAD');

        $this->assertSame(202, $status);
    }

    public function testHeadOfAnUnknownEndpointStaysUnknown(): void
    {
        $presenter = $this->presenter(static fn (): ResponseInterface => self::versioned(), 'HEAD', []);

        [$status] = $this->send($presenter, 'HEAD', 'unknown');

        $this->assertSame(404, $status);
    }

    public function testAnAutomaticETagOfOneResponseIsMadeOfItsBodyAlsoWithoutAnySetting(): void
    {
        $handle = static fn (): ResponseInterface => new JsonApiResponse(200, ['id' => 1])->withETag();
        [, $headers] = $this->call($handle);
        $expected = '"' . hash('sha256', self::BODY) . '"';

        $this->assertSame($expected, $headers['etag']);
        $this->assertSame(304, $this->call($handle, ['If-None-Match' => $expected])[0]);

        [, $weak] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, ['id' => 1])->withETag(weak: true));
        $this->assertSame('W/' . $expected, $weak['etag']);
    }

    #[DataProvider('otherResponses')]
    public function testEveryResponseOfTheLibraryCanBeValidated(ResponseInterface $response, string $body): void
    {
        [$status, $headers] = $this->call(static fn (): ResponseInterface => $response->withETag()->withCacheControl(CacheControl::public()));

        $this->assertSame($response->getCode(), $status);
        $this->assertSame('"' . hash('sha256', $body) . '"', $headers['etag']);
        $this->assertSame('public', $headers['cache-control']);
        $this->assertArrayNotHasKey('expires', $headers);
    }

    /**
     * @return iterable<string, array{ResponseInterface, string}>
     */
    public static function otherResponses(): iterable
    {
        yield 'xml' => [new XmlApiResponse(200, '<id>1</id>'), '<id>1</id>'];
        yield 'text' => [new TextApiResponse(200, 'hello'), 'hello'];
        yield 'html' => [new HtmlApiResponse(200, '<p>hello</p>'), '<p>hello</p>'];
    }

    public function testARedirectSendsItsCachingHeaders(): void
    {
        [$status, $headers] = $this->call(static fn (): ResponseInterface => new RedirectResponse('https://example.com/', 301)->withCacheControl(CacheControl::public()->maxAge(3600)));

        $this->assertSame(301, $status);
        $this->assertSame('public, max-age=3600', $headers['cache-control']);
    }

    public function testNotModifiedSkipsTheBodyWhenTheClientHasTheVersion(): void
    {
        $built = 0;
        $handle = static function (BaseHandler $handler) use (&$built): ResponseInterface {
            $updated = new DateTimeImmutable('2026-01-15T10:00:00+00:00');
            $cache = CacheControl::private();
            if ($notModified = $handler->testNotModified('v1', $updated, cacheControl: $cache)) {
                return $notModified;
            }
            $built++;
            return new JsonApiResponse(200, ['id' => 1])->withETag('v1')->withLastModified($updated)->withCacheControl($cache);
        };

        [$status, $headers, $body] = $this->call($handle, ['If-None-Match' => '"v1"']);

        $this->assertSame([304, '', 0], [$status, $body, $built]);
        $this->assertSame('"v1"', $headers['etag']);
        $this->assertSame('Thu, 15 Jan 2026 10:00:00 GMT', $headers['last-modified']);
        $this->assertSame('private', $headers['cache-control']);
        $this->assertSame([200, 1], [$this->call($handle, ['If-None-Match' => '"v0"'])[0], $built]);
    }

    public function testThe304OfNotModifiedIsNotCheckedAgainstTheDeclaredOutputs(): void
    {
        $handler = new class extends BaseHandler {
            public function outputs(): array
            {
                return [new JsonOutput(200, '{"type": "object"}')];
            }

            public function handle(array $params): ResponseInterface
            {
                return $this->notModified('v1') ?? new JsonApiResponse(200, ['id' => 1]);
            }
        };
        $presenter = $this->presenter(static fn (): ResponseInterface => new JsonApiResponse(200, []), 'GET', ['If-None-Match' => '"v1"']);
        $presenter->apiDecider->addApi(new EndpointIdentifier('GET', '1', 'declared'), $handler, new NoAuthorization());

        $this->assertSame(304, $this->send($presenter, 'GET', 'declared')[0]);
    }

    /** a handler called without the presenter, as a unit test of an application does */
    public function testAHandlerWithoutARequestAnswersNothing(): void
    {
        $handler = $this->handler(static fn (): ResponseInterface => new JsonApiResponse(200, []));

        $this->assertNull($handler->testNotModified('v1'));
        $this->assertNull($handler->testPreconditionFailed('v1'));
    }

    public function testATemplateIsRenderedWithItsCachingHeaders(): void
    {
        $template = new class implements ITemplate {
            public function render(): void
            {
                echo '<h1>Article</h1>';
            }

            public function setFile(string $file): static
            {
                return $this;
            }

            public function getFile(): ?string
            {
                return null;
            }
        };

        [, $own, $body] = $this->call(static fn (): ResponseInterface => new TextApiResponse(200, $template)->withETag('v1'));
        $this->assertSame(['"v1"', '<h1>Article</h1>'], [$own['etag'], $body]);

        [, $automatic, $body] = $this->call(static fn (): ResponseInterface => new TextApiResponse(200, $template)->withETag());
        $this->assertSame(['"' . hash('sha256', '<h1>Article</h1>') . '"', '<h1>Article</h1>'], [$automatic['etag'], $body]);
    }

    public function testATemplateThatFailsLeavesNoOutputBufferBehind(): void
    {
        $template = new class implements ITemplate {
            public function render(): void
            {
                echo '<h1>Half a page';
                throw new \RuntimeException('template failed');
            }

            public function setFile(string $file): static
            {
                return $this;
            }

            public function getFile(): ?string
            {
                return null;
            }
        };
        $level = ob_get_level();

        try {
            new TextApiResponse(200, $template)->withETag()->send(new HttpRequest(new UrlScript()), new HttpResponse());
            $this->fail('the exception of the template is not swallowed');
        } catch (\RuntimeException $exception) {
            $this->assertSame('template failed', $exception->getMessage());
        }

        $this->assertSame($level, ob_get_level());
    }

    /** PHP sessions send Expires and Pragma, which would contradict the Cache-Control of the endpoint */
    public function testADeclaredCacheControlRemovesTheHeadersOfASession(): void
    {
        $http = new RecordingHttpResponse();
        $http->setHeader('Expires', 'Thu, 19 Nov 1981 08:52:00 GMT');
        $http->setHeader('Pragma', 'no-cache');

        $this->expectOutputString('a');
        new TextApiResponse(200, 'a')->withCacheControl(CacheControl::private())->send(new HttpRequest(new UrlScript()), $http);

        $this->assertNull($http->getHeader('Expires'));
        $this->assertNull($http->getHeader('Pragma'));
        $this->assertSame('private', $http->getHeader('Cache-Control'));
    }

    public function testNotModifiedWorksWithOneValidator(): void
    {
        $byETag = static fn (BaseHandler $handler): ResponseInterface => $handler->testNotModified('v1', weak: true) ?? new JsonApiResponse(200, []);
        [$status, $headers] = $this->call($byETag, ['If-None-Match' => '"v1"']);

        $this->assertSame(304, $status);
        $this->assertSame('W/"v1"', $headers['etag']);
        $this->assertArrayNotHasKey('last-modified', $headers);
        $this->assertArrayNotHasKey('cache-control', $headers);

        $byDate = static fn (BaseHandler $handler): ResponseInterface => $handler->testNotModified(lastModified: new DateTimeImmutable('2026-01-15T10:00:00+00:00')) ?? new JsonApiResponse(200, []);
        [$status, $headers] = $this->call($byDate, ['If-Modified-Since' => 'Thu, 15 Jan 2026 10:00:00 GMT']);

        $this->assertSame(304, $status);
        $this->assertArrayNotHasKey('etag', $headers);
    }

    public function testNotModifiedAnswersNothingToAWriteOrWithoutAValidator(): void
    {
        $handle = static fn (BaseHandler $handler): ResponseInterface => new JsonApiResponse(200, [
            'short' => $handler->testNotModified('v1') !== null,
            'nothing' => $handler->testNotModified() !== null,
        ]);

        [, , $write] = $this->call($handle, ['If-None-Match' => '"v1"'], 'POST');
        [, , $read] = $this->call($handle, ['If-None-Match' => '*'], 'GET');

        $this->assertSame('{"short":false,"nothing":false}', $write);
        // "*" holds for whatever there is, so the read with a version has a 304 to return
        $this->assertSame('{"short":true,"nothing":false}', $read);
    }

    #[DataProvider('writes')]
    public function testAWriteIsRefusedBeforeItHappensWhenItsPreconditionFails(int $expected, array $request, ?string $current): void
    {
        $written = false;
        $handle = static function (BaseHandler $handler) use (&$written, $current): ResponseInterface {
            if ($failed = $handler->testPreconditionFailed($current)) {
                return $failed;
            }
            $written = true;
            return new JsonApiResponse(200, []);
        };

        [$status, , $body] = $this->call($handle, $request, 'PUT');

        $this->assertSame($expected, $status);
        $this->assertSame($expected === 200, $written);
        if ($expected === 412) {
            $this->assertSame('{"status":"error","message":"precondition failed"}', $body);
        }
    }

    /**
     * @return iterable<string, array{int, array<string, string>, ?string}>
     */
    public static function writes(): iterable
    {
        yield 'no header' => [200, [], 'v2'];
        yield 'current version' => [200, ['If-Match' => '"v2"'], 'v2'];
        yield 'stale version' => [412, ['If-Match' => '"v1"'], 'v2'];
        yield 'weak tag' => [412, ['If-Match' => 'W/"v2"'], 'v2'];
        yield 'any of a missing resource' => [412, ['If-Match' => '*'], null];
        yield 'create over an existing one' => [412, ['If-None-Match' => '*'], 'v2'];
        yield 'create a missing one' => [200, ['If-None-Match' => '*'], null];
    }

    public function testTheAnswerOfAWriteIsNeverTurnedIntoAnError(): void
    {
        [$status] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, [])->withETag('v2'), ['If-Match' => '"v1"'], 'PUT', new CachingConfig(autoETag: true));

        $this->assertSame(200, $status);
    }

    public function testAnErrorOfTheHandlerIsNotRevalidatedAndGetsNoDefault(): void
    {
        [$status, $headers] = $this->call(
            static fn (): ResponseInterface => new JsonApiResponse(404, [])->withETag('v1'),
            ['If-None-Match' => '"v1"'],
            config: new CachingConfig('public, max-age=60', true),
        );

        $this->assertSame(404, $status);
        $this->assertSame('s-maxage=0, max-age=0, must-revalidate', $headers['cache-control']);
    }

    #[DataProvider('otherSuccesses')]
    public function testASuccessOtherThan200GetsTheDefaultButNoAutomaticETag(int $code): void
    {
        [$status, $headers] = $this->call(static fn (): ResponseInterface => new JsonApiResponse($code, []), ['If-None-Match' => '*'], config: new CachingConfig('no-store', true));

        $this->assertSame($code, $status);
        $this->assertSame('no-store', $headers['cache-control']);
        $this->assertArrayNotHasKey('etag', $headers);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function otherSuccesses(): iterable
    {
        yield 'created' => [201];
        yield 'the last success code' => [299];
    }

    public function testTheDefaultCacheControlReplacesTheHeadersOfAResponseThatSetsNothing(): void
    {
        foreach ([new JsonApiResponse(200, []), new XmlApiResponse(200, '<a/>'), new TextApiResponse(200, 'a')] as $response) {
            [, $headers] = $this->call(static fn (): ResponseInterface => $response, config: new CachingConfig('no-store'));

            $this->assertSame('no-store', $headers['cache-control'], $response::class);
            $this->assertArrayNotHasKey('expires', $headers, $response::class);
            $this->assertArrayNotHasKey('pragma', $headers, $response::class);
            $this->assertArrayNotHasKey('etag', $headers, $response::class);
        }
    }

    public function testWhatTheEndpointSetsWinsOverTheDefault(): void
    {
        $config = new CachingConfig('no-store');

        [, $own] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, [])->withCacheControl(CacheControl::private()), config: $config);
        $this->assertSame('private', $own['cache-control']);

        [, $expiration] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, [], expiration: new DateTimeImmutable('+1 hour')), config: $config);
        $this->assertStringContainsString('max-age=3', $expiration['cache-control']);

        [, $xml] = $this->call(static fn (): ResponseInterface => new XmlApiResponse(200, '<a/>', expiration: new DateTimeImmutable('+1 hour')), config: $config);
        $this->assertStringContainsString('max-age=3', $xml['cache-control']);

        [, $text] = $this->call(static fn (): ResponseInterface => new TextApiResponse(200, 'a')->withCacheControl(CacheControl::public()), config: $config);
        $this->assertSame('public', $text['cache-control']);
    }

    /** expiration: false is what the endpoint set: it sends no caching header, and the default does not add one */
    public function testAResponseWithoutExpirationHeadersGetsNoDefault(): void
    {
        foreach ([new JsonApiResponse(200, [], expiration: false), new XmlApiResponse(200, '<a/>', expiration: false)] as $response) {
            [, $headers] = $this->call(static fn (): ResponseInterface => $response, config: new CachingConfig('no-store'));

            $this->assertArrayNotHasKey('cache-control', $headers, $response::class);
        }
    }

    public function testAutomaticETagsFromTheConfiguration(): void
    {
        $handle = static fn (): ResponseInterface => new JsonApiResponse(200, ['id' => 1]);
        $config = new CachingConfig(autoETag: true);

        [, $headers] = $this->call($handle, config: $config);
        $this->assertSame('"' . hash('sha256', self::BODY) . '"', $headers['etag']);
        $this->assertSame('s-maxage=0, max-age=0, must-revalidate', $headers['cache-control']);

        $this->assertSame(304, $this->call($handle, ['If-None-Match' => $headers['etag']], config: $config)[0]);

        [, $own] = $this->call(static fn (): ResponseInterface => new JsonApiResponse(200, ['id' => 1])->withETag('v1'), config: $config);
        $this->assertSame('"v1"', $own['etag']);

        [, $write] = $this->call($handle, method: 'POST', config: $config);
        $this->assertArrayNotHasKey('etag', $write);
    }

    public function testAPsrHandlerGetsTheDefaultsAnd304Too(): void
    {
        $handler = new class extends BaseHandler implements PsrHandlerInterface {
            public function handle(array $params): ResponseInterface
            {
                throw new \LogicException('handlePsr() answers');
            }

            public function handlePsr(ServerRequestInterface $request): PsrResponse
            {
                return new Response(200, ['Content-Type' => 'text/plain', 'ETag' => '"psr"'], 'from psr');
            }
        };
        $presenter = $this->presenter(static fn (): ResponseInterface => new JsonApiResponse(200, []), 'GET', ['If-None-Match' => '"psr"'], new CachingConfig('no-store'));
        $presenter->apiDecider->addApi(new EndpointIdentifier('GET', '1', 'psr'), $handler, new NoAuthorization());

        [$status, $headers, $body] = $this->send($presenter, 'GET', 'psr');

        $this->assertSame([304, ''], [$status, $body]);
        $this->assertSame('no-store', $headers['cache-control']);
    }

    public function testAPsrResponseWithItsOwnCacheControlKeepsIt(): void
    {
        $handler = new class extends BaseHandler implements PsrHandlerInterface {
            public function handle(array $params): ResponseInterface
            {
                throw new \LogicException('handlePsr() answers');
            }

            public function handlePsr(ServerRequestInterface $request): PsrResponse
            {
                return new Response(200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'private'], 'from psr');
            }
        };
        $presenter = $this->presenter(static fn (): ResponseInterface => new JsonApiResponse(200, []), 'GET', [], new CachingConfig('no-store'));
        $presenter->apiDecider->addApi(new EndpointIdentifier('GET', '1', 'psr'), $handler, new NoAuthorization());

        [, $headers] = $this->send($presenter, 'GET', 'psr');

        $this->assertSame('private', $headers['cache-control']);
    }

    /** a middleware of the project has the response rendered before the default is applied */
    public function testTheDefaultCacheControlAppliesInAProjectWithItsOwnMiddleware(): void
    {
        $sent = [];
        foreach ([new JsonApiResponse(200, []), new XmlApiResponse(200, '<a/>'), new JsonApiResponse(200, [])->withCacheControl(CacheControl::private())] as $response) {
            $presenter = $this->presenter(static fn (): ResponseInterface => $response, 'GET', [], new CachingConfig('no-store'));
            $presenter->addMiddleware(self::passingMiddleware());
            $sent[] = $this->send($presenter, 'GET')[1]['cache-control'];
        }

        $this->assertSame(['no-store', 'no-store', 'private'], $sent);
    }

    public function testAPsrHandlerKeepsTheCacheControlItSetsOnAResponseOfTheLibrary(): void
    {
        $handler = new class extends BaseHandler implements PsrHandlerInterface {
            public function handle(array $params): ResponseInterface
            {
                throw new \LogicException('handlePsr() answers');
            }

            public function handlePsr(ServerRequestInterface $request): PsrResponse
            {
                return HttpBridge::of($request)->response(new JsonApiResponse(200, []))->withHeader('Cache-Control', 'private');
            }
        };
        $presenter = $this->presenter(static fn (): ResponseInterface => new JsonApiResponse(200, []), 'GET', [], new CachingConfig('no-store'));
        $presenter->apiDecider->addApi(new EndpointIdentifier('GET', '1', 'psr'), $handler, new NoAuthorization());
        $presenter->addMiddleware(self::passingMiddleware());

        [, $headers] = $this->send($presenter, 'GET', 'psr');

        $this->assertSame('private', $headers['cache-control']);
    }

    public function testABodyThatCanBeReadOnlyOnceGetsNoAutomaticETagAndIsSentWhole(): void
    {
        $handler = new class extends BaseHandler implements PsrHandlerInterface {
            public function handle(array $params): ResponseInterface
            {
                throw new \LogicException('handlePsr() answers');
            }

            public function handlePsr(ServerRequestInterface $request): PsrResponse
            {
                $pipe = popen('echo streamed', 'r');
                assert($pipe !== false);
                return new Response(200, ['Content-Type' => 'text/plain'], Stream::create($pipe));
            }
        };
        $presenter = $this->presenter(static fn (): ResponseInterface => new JsonApiResponse(200, []), 'GET', [], new CachingConfig(autoETag: true));
        $presenter->apiDecider->addApi(new EndpointIdentifier('GET', '1', 'stream'), $handler, new NoAuthorization());

        [, $headers, $body] = $this->send($presenter, 'GET', 'stream');

        $this->assertSame("streamed\n", $body);
        $this->assertArrayNotHasKey('etag', $headers);
    }

    private static function passingMiddleware(): MiddlewareInterface
    {
        return new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): PsrResponse
            {
                return $handler->handle($request);
            }
        };
    }

    private static function versioned(): JsonApiResponse
    {
        return new JsonApiResponse(200, ['id' => 1])
            ->withETag('v1')
            ->withLastModified(new DateTimeImmutable('2026-01-15T11:00:00+01:00'))
            ->withCacheControl(CacheControl::private()->maxAge(60));
    }

    /**
     * @param Closure(BaseHandler): ResponseInterface|Closure(): ResponseInterface $handle
     * @param array<string, string> $headers
     * @return array{int, array<string, string>, string}
     */
    private function call(Closure $handle, array $headers = [], string $method = 'GET', ?CachingConfig $config = null): array
    {
        return $this->send($this->presenter($handle, $method, $headers, $config), $method);
    }

    private function handler(Closure $handle): BaseHandler
    {
        return new class ($handle) extends BaseHandler {
            public function __construct(private readonly Closure $respond)
            {
                parent::__construct();
            }

            public function handle(array $params): ResponseInterface
            {
                return ($this->respond)($this);
            }

            public function testNotModified(mixed ...$arguments): ?ResponseInterface
            {
                return $this->notModified(...$arguments);
            }

            public function testPreconditionFailed(?string $etag): ?ResponseInterface
            {
                return $this->preconditionFailed($etag);
            }
        };
    }

    /**
     * An endpoint GET /api/v1/items, and the same handler for a write of the given method
     *
     * @param array<string, string> $headers
     */
    private function presenter(Closure $handle, string $method, array $headers, ?CachingConfig $config = null): ApiPresenter
    {
        $request = new HttpRequest(new UrlScript('http://localhost/api/v1/items', '/'), headers: $headers, method: $method);
        $decider = new ApiDecider(new Container());
        $handler = $this->handler($handle);
        $decider->addApi(new EndpointIdentifier(in_array($method, ['GET', 'HEAD'], true) ? 'GET' : $method, '1', 'items'), $handler, new NoAuthorization());

        $presenter = new ApiPresenter();
        $presenter->apiDecider = $decider;
        $presenter->response = new HttpResponse();
        $presenter->context = new class ($request) extends Container {
            public function __construct(private readonly IRequest $request)
            {
                parent::__construct();
            }

            public function findByType(string $type): array
            {
                return [];
            }

            public function getByType(string $type, bool $throw = true): ?object
            {
                return $type === IRequest::class ? $this->request : null;
            }
        };
        $presenter->outputConfigurator = new StaticConfigurator(false);
        $presenter->errorHandler = new DefaultErrorHandler($presenter->outputConfigurator);
        if ($config !== null) {
            $presenter->setCaching($config);
        }

        return $presenter;
    }

    /**
     * @return array{int, array<string, string>, string} status, headers by their name in lower case, body
     */
    private function send(ApiPresenter $presenter, string $method, string $package = 'items'): array
    {
        header_remove();
        $response = $presenter->run(new Request('Api:Api:default', $method, ['version' => '1', 'package' => $package]));
        ob_start();
        $response->send(new HttpRequest(new UrlScript('http://localhost/'), method: $method), $presenter->response);
        $body = (string) ob_get_clean();

        // Nette sends headers with header(); in CLI they are only observable through xdebug_get_headers()
        $headers = [];
        foreach (xdebug_get_headers() as $line) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower($name)] = trim($value);
        }
        header_remove();

        return [(int) $presenter->response->getCode(), $headers, $body];
    }
}
