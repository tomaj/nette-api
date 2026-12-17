<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Psr;

use Nette\Http\IRequest;
use Nette\Application\Responses\TextResponse;
use Nette\Http\FileUpload;
use Nette\Http\IResponse;
use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\Url;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\NotModifiedResponse;
use Tomaj\NetteApi\Response\RedirectResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Response\TextApiResponse;

/**
 * The bridge between the Nette HTTP request and response and PSR-7, both ways (issue 209).
 */
final class HttpBridgeTest extends TestCase
{
    private string $upload;

    protected function setUp(): void
    {
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'bridge');
        file_put_contents($this->upload, "id,name\n1,Tom\n");
    }

    protected function tearDown(): void
    {
        unlink($this->upload);
    }

    private function avatar(): FileUpload
    {
        return new FileUpload(['name' => 'users.csv', 'type' => 'text/csv', 'size' => 14, 'tmp_name' => $this->upload, 'error' => UPLOAD_ERR_OK]);
    }

    private function request(): Request
    {
        return new Request(
            new UrlScript('https://api.example.com:8443/api/v1/users/detail?page=2&tags[]=a&tags[]=b', '/'),
            ['name' => 'Tom'],
            [
                'avatar' => $this->avatar(),
                'docs' => [new FileUpload(['name' => 'missing.txt', 'size' => 0, 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE])],
            ],
            ['sid' => 'abc 123', 'theme' => 'dark'],
            ['Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8', 'X-Token' => 'secret', 'Accept' => 'application/json'],
            'POST',
            '203.0.113.7',
            null,
            static fn (): string => 'name=Tom',
        );
    }

    public function testRequestKeepsMethodUriHeadersBodyCookiesQueryAndPost(): void
    {
        $psr = new HttpBridge($this->request())->request(['SERVER_PROTOCOL' => 'HTTP/2.0', 'REMOTE_ADDR' => '203.0.113.7']);

        $this->assertSame('POST', $psr->getMethod());
        $this->assertSame('https://api.example.com:8443/api/v1/users/detail?page=2&tags%5B0%5D=a&tags%5B1%5D=b', (string) $psr->getUri());
        $this->assertSame('2.0', $psr->getProtocolVersion());
        $this->assertSame('secret', $psr->getHeaderLine('X-Token'));
        $this->assertSame('application/x-www-form-urlencoded; charset=utf-8', $psr->getHeaderLine('content-type'));
        $this->assertSame('name=Tom', (string) $psr->getBody());
        $this->assertSame(['sid' => 'abc 123', 'theme' => 'dark'], $psr->getCookieParams());
        $this->assertSame(['page' => '2', 'tags' => ['a', 'b']], $psr->getQueryParams());
        $this->assertSame(['name' => 'Tom'], $psr->getParsedBody());
        $this->assertSame('203.0.113.7', $psr->getServerParams()['REMOTE_ADDR']);
    }

    public function testRequestWithoutFormContentTypeHasNoParsedBody(): void
    {
        $http = new Request(new UrlScript('http://localhost/', '/'), ['ignored' => '1'], headers: ['Content-Type' => 'application/json'], method: 'POST', rawBodyCallback: static fn (): string => '{"a":1}');
        $psr = new HttpBridge($http)->request();

        $this->assertNull($psr->getParsedBody());
        $this->assertSame('{"a":1}', (string) $psr->getBody());
        $this->assertSame('1.1', $psr->getProtocolVersion());
    }

    public function testRequestKeepsUploadedFiles(): void
    {
        $files = new HttpBridge($this->request())->request()->getUploadedFiles();

        $avatar = $files['avatar'];
        $this->assertSame('users.csv', $avatar->getClientFilename());
        // Nette detects the type from the content, and what a detector calls a CSV file differs between systems
        $this->assertSame($this->avatar()->getContentType(), $avatar->getClientMediaType());
        $this->assertSame(14, $avatar->getSize());
        $this->assertSame(UPLOAD_ERR_OK, $avatar->getError());
        $this->assertSame("id,name\n1,Tom\n", (string) $avatar->getStream());

        $missing = $files['docs'][0];
        $this->assertSame(UPLOAD_ERR_NO_FILE, $missing->getError());
        $this->assertSame('missing.txt', $missing->getClientFilename());
    }

    public function testResponseKeepsStatusHeadersAndBody(): void
    {
        $bridge = new HttpBridge($this->request());
        $psr = $bridge->response(new JsonApiResponse(201, ['id' => 7], 'application/vnd.api+json', 'utf-8'));

        $this->assertSame(201, $psr->getStatusCode());
        $this->assertSame('application/vnd.api+json; charset=utf-8', $psr->getHeaderLine('Content-Type'));
        $this->assertSame('{"id":7}', (string) $psr->getBody());
        $this->assertSame('s-maxage=0, max-age=0, must-revalidate', $psr->getHeaderLine('Cache-Control'));
        $this->assertFalse($psr->hasHeader('Content-Length'), 'a middleware may change the body, the length is set when it is sent');
    }

    public function testResponseKeepsRedirectAndText(): void
    {
        $bridge = new HttpBridge($this->request());

        $redirect = $bridge->response(new RedirectResponse('/elsewhere', 301));
        $this->assertSame(301, $redirect->getStatusCode());
        $this->assertSame('/elsewhere', $redirect->getHeaderLine('Location'));

        $text = $bridge->response(new TextApiResponse(202, 'accepted'));
        $this->assertSame(202, $text->getStatusCode());
        $this->assertSame('accepted', (string) $text->getBody());
    }

    public function testResponseKeepsCookiesSetBySend(): void
    {
        $response = new class implements ResponseInterface {
            public function getCode(): int
            {
                return 200;
            }

            public function send(IRequest $httpRequest, IResponse $httpResponse): void
            {
                $httpResponse->setCookie('sid', 'a b', 0, '/api', null, true, true);
                $httpResponse->setCookie('theme', 'dark', null);
            }
        };

        $psr = new HttpBridge($this->request())->response($response);

        $this->assertSame(['sid=a%20b; path=/api; secure; HttpOnly; SameSite=Lax', 'theme=dark; path=/; HttpOnly; SameSite=Lax'], $psr->getHeader('Set-Cookie'));
    }

    /**
     * 3.x sends the cookie settings of the Nette response and the SameSite and Partitioned attributes of the response that sets them.
     */
    public function testCookiesKeepTheSettingsOfTheNetteResponseAndTheirOwnAttributes(): void
    {
        $response = new class implements ResponseInterface {
            public function getCode(): int
            {
                return 200;
            }

            public function send(IRequest $httpRequest, IResponse $httpResponse): void
            {
                $httpResponse->setCookie('a', '1', null);
                $httpResponse->setCookie('b', '1', null, sameSite: 'Strict');
                $httpResponse->setCookie('c', '1', null, sameSite: 'None', partitioned: true);
                $httpResponse->sendAsFile('report "1".csv');
            }
        };
        $http = new Response();
        $http->cookiePath = '/api';
        $http->cookieDomain = 'example.com';
        $http->cookieSecure = true;

        $psr = new HttpBridge($this->request(), $http)->response($response);

        $this->assertSame([
            'a=1; path=/api; domain=example.com; secure; HttpOnly; SameSite=Lax',
            'b=1; path=/api; domain=example.com; secure; HttpOnly; SameSite=Strict',
            'c=1; path=/api; domain=example.com; secure; HttpOnly; SameSite=None; Partitioned',
        ], $psr->getHeader('Set-Cookie'));
        $this->assertSame('attachment; filename="report 1.csv"; filename*=utf-8\'\'report%20%221%22.csv', $psr->getHeaderLine('Content-Disposition'));
    }

    public function testAResponseThatIsNotOfThisLibraryHasTheGivenStatus(): void
    {
        $response = new TextResponse('hello');

        $this->assertSame(429, new HttpBridge($this->request())->response($response, 429)->getStatusCode());
        $this->assertSame(200, new HttpBridge($this->request())->response($response)->getStatusCode());
    }

    public function testAnUnchangedResponseComesBackAsTheSameResponse(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $original = new JsonApiResponse(200, ['ok' => true]);

        $back = $bridge->toNette($bridge->response($original), new Response());

        $this->assertSame($original, $back);
    }

    public function testAHeaderAddedByAMiddlewareIsSentAndTheResponseStaysTheSame(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $original = new JsonApiResponse(200, ['ok' => true]);
        $psr = $bridge->response($original)->withHeader('X-Trace', 't-1')->withAddedHeader('X-Trace', 't-2');

        $http = new RecordingHttpResponse();
        $back = $bridge->toNette($psr, $http);

        $this->assertSame($original, $back);
        $this->assertSame(['X-Trace' => ['t-1', 't-2']], $http->recordedHeaders(), 'only what the stage added is sent, the response sends its own headers itself');
    }

    /**
     * A JsonApiResponse sends Cache-Control itself when it is sent, so keeping it would undo the middleware (example psr15-middlewares).
     */
    public function testAHeaderTheResponseSendsItselfAndAMiddlewareChangedIsSentWithThePsrResponse(): void
    {
        $bridge = new HttpBridge($this->request());
        $http = new RecordingHttpResponse();
        $psr = $bridge->response(new JsonApiResponse(200, ['ok' => true]))->withHeader('Cache-Control', 'max-age=60');

        $back = $bridge->toNette($psr, $http);

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertSame('max-age=60', $http->getHeader('Cache-Control'));
        $this->assertSame('application/json; charset=utf-8', $http->getHeader('Content-Type'));
        ob_start();
        $back->send($this->request(), $http);
        $this->assertSame('{"ok":true}', ob_get_clean());
    }

    public function testAHeaderRemovedByAMiddlewareIsNotSent(): void
    {
        $bridge = new HttpBridge($this->request());
        $http = new RecordingHttpResponse();
        $psr = $bridge->response(new JsonApiResponse(200, []))->withoutHeader('Expires');

        $back = $bridge->toNette($psr, $http);

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertNull($http->getHeader('Expires'));
        $this->assertNotNull($http->getHeader('Cache-Control'));
    }

    public function testAResponseOfAMiddlewareIsSentWithItsHeadersBodyAndLength(): void
    {
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(202)->withHeader('X-Own', 'yes')->withBody($factory->createStream('{"queued":true}'));

        $http = new RecordingHttpResponse();
        $back = new HttpBridge($this->request())->toNette($psr, $http);

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertSame(202, $back->getCode());
        $this->assertSame(['X-Own' => ['yes'], 'Content-Length' => ['15']], $http->recordedHeaders());
        ob_start();
        $back->send($this->request(), new Response());
        $this->assertSame('{"queued":true}', ob_get_clean());
    }

    public function testAContentLengthOfAMiddlewareIsNotReplacedByTheSizeOfTheBody(): void
    {
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(200)->withHeader('Content-Length', '3')->withBody($factory->createStream('abc'));

        $http = new RecordingHttpResponse();
        new HttpBridge($this->request())->toNette($psr, $http);

        $this->assertSame(['Content-Length' => ['3']], $http->recordedHeaders());
    }

    /**
     * A header name of digits only, such as 123, is a valid HTTP token, but PHP keeps it under an int key: a handler
     * answering with such a header ended in a TypeError instead of being sent.
     */
    public function testAHeaderNamedWithDigitsOnlyIsSent(): void
    {
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(200)->withHeader('123', 'x')->withHeader('X-Own', 'yes')->withBody($factory->createStream('sent'));

        $http = new RecordingHttpResponse();
        $back = new HttpBridge($this->request())->toNette($psr, $http);

        $this->assertSame(['123' => ['x'], 'X-Own' => ['yes'], 'Content-Length' => ['4']], $http->recordedHeaders());
        ob_start();
        $back->send($this->request(), new Response());
        $this->assertSame('sent', ob_get_clean());
    }

    public function testAHeaderOfAPsrAnswerTakesThePlaceOfTheOneNetteSentAtStartAndVaryAddsUp(): void
    {
        $http = new RecordingHttpResponse();
        $http->setHeader('Content-Type', 'text/html; charset=utf-8');
        $http->setHeader('X-Frame-Options', 'SAMEORIGIN');
        $http->addHeader('Vary', 'Accept');
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(200)
            ->withHeader('X-Multi', ['1', '2'])
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Vary', 'Origin')
            ->withHeader('Set-Cookie', ['a=1', 'b=2'])
            ->withBody($factory->createStream('{}'));

        new HttpBridge($this->request())->toNette($psr, $http);

        $sent = $http->recordedHeaders();
        ksort($sent);
        $this->assertSame([
            'Content-Length' => ['2'],
            'Content-Type' => ['application/json'],
            'Set-Cookie' => ['a=1', 'b=2'],
            'Vary' => ['Accept', 'Origin'],
            'X-Frame-Options' => ['DENY'],
            'X-Multi' => ['1', '2'],
        ], $sent);
    }

    public function testAnAnswerWithoutABodyGetsNoContentLength(): void
    {
        $factory = new Psr17Factory();
        $bridge = new HttpBridge($this->request());

        foreach ([100 => null, 204 => null, 304 => null, 200 => '0'] as $status => $length) {
            $http = new RecordingHttpResponse();
            $bridge->toNette($factory->createResponse($status), $http);

            $this->assertSame($length, $http->getHeader('Content-Length'), (string) $status);
        }
    }

    /**
     * A client chooses the headers and the host of its request; what PSR-7 refuses is left out and the rest is kept.
     */
    public function testARequestMadeUpByAClientKeepsWhatPsr7Accepts(): void
    {
        $http = new Request(new UrlScript('https://api.example.com/api/v1/users', '/'), headers: ['X-Bad' => "a\x01b", 123 => 'x', 'X-Fine' => 'y', 'X-Last' => 'z']);

        $psr = new HttpBridge($http)->request();

        $this->assertFalse($psr->hasHeader('X-Bad'));
        $this->assertSame('y', $psr->getHeaderLine('X-Fine'));
        $this->assertSame('z', $psr->getHeaderLine('X-Last'));
    }

    public function testAHostPortThatNoUriHoldsGivesTheRelativeUri(): void
    {
        foreach (['/api/v1/users?page=2&tags=a' => 'api/v1/users?page=2&tags=a', '/api/v1/users' => 'api/v1/users', '/api/v1/users:8080' => 'api/v1/users:8080'] as $expected => $path) {
            $url = new Url('https://api.example.com/' . $path)->setPort(99999);

            $psr = new HttpBridge(new Request(new UrlScript($url, '/')))->request();

            $this->assertSame($expected, (string) $psr->getUri());
        }
    }

    public function testTheBodyOfTheRequestIsNotReadUntilAMiddlewareReadsIt(): void
    {
        $reads = 0;
        $http = new Request(new UrlScript('http://localhost/', '/'), method: 'POST', rawBodyCallback: static function () use (&$reads): string {
            $reads++;
            return 'raw';
        });

        $psr = new HttpBridge($http)->request();

        $this->assertSame(0, $reads);
        $this->assertSame('raw', (string) $psr->getBody());
        $this->assertSame(1, $reads);
    }

    public function testAFileFieldLeftEmptyIsNotAnUploadedFile(): void
    {
        $http = new Request(new UrlScript('http://localhost/', '/'), files: ['empty' => null, 'nested' => ['gap' => null]], method: 'POST');

        $this->assertSame(['nested' => []], new HttpBridge($http)->request()->getUploadedFiles());
    }

    public function testAStatusThatAStageChangedIsNoLongerTheUnrenderedResponse(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $psr = $bridge->response(new JsonApiResponse(200, ['ok' => true]))->withStatus(503);

        $back = $bridge->toNette($psr, new RecordingHttpResponse());

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertSame(503, $back->getCode());
    }

    public function testAnotherStatusOfAConvertedResponseIsNoLongerTheSameResponse(): void
    {
        $bridge = new HttpBridge($this->request());
        $psr = $bridge->response(new JsonApiResponse(200, ['ok' => true]))->withStatus(503);

        $back = $bridge->toNette($psr, new Response());

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertSame(503, $back->getCode());
    }

    public function testAChangedBodyIsSentInsteadOfThePayload(): void
    {
        $bridge = new HttpBridge($this->request());
        $psr = $bridge->response(new JsonApiResponse(200, ['ok' => true]));
        $psr = $psr->withBody(new Psr17Factory()->createStream('replaced'));

        $back = $bridge->toNette($psr, new Response());

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        ob_start();
        $back->send($this->request(), new Response());
        $this->assertSame('replaced', ob_get_clean());
    }

    public function testAFailingSendIsNotHiddenAndLeavesNoOutputBuffer(): void
    {
        $response = new class implements ResponseInterface {
            public function getCode(): int
            {
                return 200;
            }

            public function send(IRequest $httpRequest, IResponse $httpResponse): void
            {
                echo 'half';
                throw new \RuntimeException('cannot encode');
            }
        };
        $level = ob_get_level();

        try {
            new HttpBridge($this->request())->response($response);
            $this->fail('the exception is not thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('cannot encode', $e->getMessage());
        }

        $this->assertSame($level, ob_get_level());
    }

    public function testAResponseErasedWithObCleanIsNotInTheBody(): void
    {
        $response = new class implements ResponseInterface {
            public function getCode(): int
            {
                return 200;
            }

            public function send(IRequest $httpRequest, IResponse $httpResponse): void
            {
                echo 'erased';
                ob_clean();
                echo 'kept ';
                ob_flush();
                echo 'too';
            }
        };

        $psr = new HttpBridge($this->request())->response($response);

        $this->assertSame('kept too', (string) $psr->getBody());
    }

    /**
     * When a middleware runs, a header of digits only that a response sends reaches the PSR-7 response, which refused the
     * int key PHP keeps the name under.
     */
    public function testAHeaderNamedWithDigitsOnlyThatAResponseSendsIsInThePsrResponse(): void
    {
        $response = new class implements ResponseInterface {
            public function getCode(): int
            {
                return 200;
            }

            public function send(IRequest $httpRequest, IResponse $httpResponse): void
            {
                $httpResponse->setHeader('123', 'x');
                echo 'sent';
            }
        };

        $psr = new HttpBridge($this->request())->response($response);

        $this->assertSame(['x'], $psr->getHeader('123'));
        $this->assertSame('sent', (string) $psr->getBody());
    }

    /** Nette's HttpExtension sends a Content-Type when the container starts, a 304 must not keep it */
    public function testA304DropsTheContentTypeNetteSentAtItsStart(): void
    {
        $factory = new Psr17Factory();
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $rendered = new HttpBridge($this->request());

        $sent = [];
        foreach ([[$bridge, $bridge->response(new NotModifiedResponse())], [$rendered, $factory->createResponse(304)]] as [$through, $psr]) {
            $http = new RecordingHttpResponse();
            $http->setHeader('Content-Type', 'text/html; charset=utf-8');
            $through->toNette($psr, $http);
            $sent[] = $http->recordedHeaders();
        }

        $this->assertSame([[], []], $sent);
    }

    /** issue 202: a stage of the library renders a response to read it, what the stages before added stays */
    public function testRenderingKeepsTheHeadersAStageAdded(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $psr = $bridge->response(new JsonApiResponse(200, ['ok' => true]))->withHeader('X-Trace', 't-1');

        $rendered = $bridge->render($psr);

        $this->assertSame(['t-1', '{"ok":true}'], [$rendered->getHeaderLine('X-Trace'), (string) $rendered->getBody()]);
    }

    #[RequiresFunction('xdebug_get_headers')]
    public function testRateLimitHeadersAreSentPolicyByPolicy(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $psr = $bridge->response(new JsonApiResponse(200, []))
            ->withHeader('RateLimit-Policy', ['"a";q=1', '"b";q=2'])
            ->withHeader('RateLimit', ['"a";r=0', '"b";r=1'])
            ->withHeader('X-After', 'yes');

        $before = count(xdebug_get_headers());
        $bridge->toNette($psr, new Response());

        $this->assertSame(['RateLimit-Policy: "a";q=1', 'RateLimit: "a";r=0', 'RateLimit-Policy: "b";q=2', 'RateLimit: "b";r=1', 'X-After: yes'], array_slice(xdebug_get_headers(), $before));
    }

    public function testHeadersAfterTheRateLimitPairAreKept(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $psr = $bridge->response(new JsonApiResponse(200, []))
            ->withHeader('RateLimit-Policy', ['"a";q=1', '"b";q=2'])
            ->withHeader('RateLimit', ['"a";r=0', '"b";r=1'])
            ->withHeader('X-After', 'yes');

        $http = new RecordingHttpResponse();
        $bridge->toNette($psr, $http);

        $this->assertSame([
            'RateLimit-Policy' => ['"a";q=1', '"b";q=2'],
            'RateLimit' => ['"a";r=0', '"b";r=1'],
            'X-After' => ['yes'],
        ], $http->recordedHeaders());
    }

    public function testRateLimitHeadersOfDifferentCountsAreNotPaired(): void
    {
        $bridge = new HttpBridge($this->request());
        $bridge->passThrough(true);
        $http = new Response();
        $psr = $bridge->response(new JsonApiResponse(200, []))
            ->withHeader('RateLimit-Policy', ['"a";q=1'])
            ->withHeader('RateLimit', ['"a";r=0', '"b";r=1']);

        $this->assertInstanceOf(JsonApiResponse::class, $bridge->toNette($psr, $http));
    }
}
