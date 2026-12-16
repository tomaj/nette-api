<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Psr;

use Nette\Http\IRequest;
use Nette\Application\Responses\TextResponse;
use Nette\Http\FileUpload;
use Nette\Http\IResponse;
use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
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

    private function request(): Request
    {
        return new Request(
            new UrlScript('https://api.example.com:8443/api/v1/users/detail?page=2&tags[]=a&tags[]=b', '/'),
            ['name' => 'Tom'],
            [
                'avatar' => new FileUpload(['name' => 'users.csv', 'type' => 'text/csv', 'size' => 14, 'tmp_name' => $this->upload, 'error' => UPLOAD_ERR_OK]),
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
        $this->assertSame('text/csv', $avatar->getClientMediaType());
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

        $this->assertSame(['sid=a%20b; path=/api; secure; HttpOnly', 'theme=dark; path=/; HttpOnly'], $psr->getHeader('Set-Cookie'));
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
        $original = new JsonApiResponse(200, ['ok' => true]);

        $back = $bridge->toNette($bridge->response($original), new Response());

        $this->assertSame($original, $back);
    }

    #[RequiresFunction('xdebug_get_headers')]
    public function testAHeaderAddedByAMiddlewareIsSentAndTheResponseStaysTheSame(): void
    {
        $bridge = new HttpBridge($this->request());
        $original = new JsonApiResponse(200, ['ok' => true]);
        $psr = $bridge->response($original)->withHeader('X-Trace', 't-1')->withAddedHeader('X-Trace', 't-2');

        $before = count(xdebug_get_headers());
        $back = $bridge->toNette($psr, new Response());

        $this->assertSame($original, $back);
        $this->assertSame(['X-Trace: t-1', 'X-Trace: t-2'], array_slice(xdebug_get_headers(), $before), 'only what the middleware changed is sent, the response sends its own headers itself');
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

    #[RequiresFunction('xdebug_get_headers')]
    public function testAResponseOfAMiddlewareIsSentWithItsHeadersBodyAndLength(): void
    {
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(202)->withHeader('X-Own', 'yes')->withBody($factory->createStream('{"queued":true}'));

        $before = count(xdebug_get_headers());
        $back = new HttpBridge($this->request())->toNette($psr, new Response());

        $this->assertInstanceOf(PsrApiResponse::class, $back);
        $this->assertSame(202, $back->getCode());
        $this->assertSame(['X-Own: yes', 'Content-Length: 15'], array_slice(xdebug_get_headers(), $before));
        ob_start();
        $back->send($this->request(), new Response());
        $this->assertSame('{"queued":true}', ob_get_clean());
    }

    #[RequiresFunction('xdebug_get_headers')]
    public function testAContentLengthOfAMiddlewareIsNotReplacedByTheSizeOfTheBody(): void
    {
        $factory = new Psr17Factory();
        $psr = $factory->createResponse(200)->withHeader('Content-Length', '3')->withBody($factory->createStream('abc'));

        $before = count(xdebug_get_headers());
        new HttpBridge($this->request())->toNette($psr, new Response());

        $this->assertSame(['Content-Length: 3'], array_slice(xdebug_get_headers(), $before));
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

    #[RequiresFunction('xdebug_get_headers')]
    public function testRateLimitHeadersAreSentPolicyByPolicy(): void
    {
        $bridge = new HttpBridge($this->request());
        $psr = $bridge->response(new JsonApiResponse(200, []))
            ->withHeader('RateLimit-Policy', ['"a";q=1', '"b";q=2'])
            ->withHeader('RateLimit', ['"a";r=0', '"b";r=1']);

        $before = count(xdebug_get_headers());
        $bridge->toNette($psr, new Response());

        $this->assertSame(['RateLimit-Policy: "a";q=1', 'RateLimit: "a";r=0', 'RateLimit-Policy: "b";q=2', 'RateLimit: "b";r=1'], array_slice(xdebug_get_headers(), $before));
    }

    public function testRateLimitHeadersOfDifferentCountsAreNotPaired(): void
    {
        $bridge = new HttpBridge($this->request());
        $http = new Response();
        $psr = $bridge->response(new JsonApiResponse(200, []))
            ->withHeader('RateLimit-Policy', ['"a";q=1'])
            ->withHeader('RateLimit', ['"a";r=0', '"b";r=1']);

        $this->assertInstanceOf(JsonApiResponse::class, $bridge->toNette($psr, $http));
    }
}
