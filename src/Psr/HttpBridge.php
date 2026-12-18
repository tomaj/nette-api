<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Nette\Application\IResponse;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\Http\RequestFactory;
use Nette\Http\Response as HttpResponse;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface as PsrResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Turns the Nette HTTP request into a PSR-7 request and the responses of this library into PSR-7 responses and back.
 * One instance serves one request.
 *
 * A response is rendered into PSR-7 when a middleware of the project can read it, or when a stage of the library needs
 * its headers or body (conditional requests, api: caching: and a request with an Idempotency-Key). Otherwise the PSR-7
 * response only carries the status and the headers that the stages of the library add, and the response itself is sent
 * by Nette, once, as in 3.x.
 */
final class HttpBridge
{
    private const string DEFAULT_PROTOCOL = '1.1';

    /** lower-case names of the headers that add up, every other header takes its first value in place of the one Nette already sent */
    private const array ACCUMULATING = ['vary', 'set-cookie'];

    private const int FIRST_STATUS_WITH_BODY = 200;

    private const int NO_CONTENT = 204;

    private const int NOT_MODIFIED = 304;

    private readonly Psr17Factory $factory;

    private bool $passThrough = false;

    /** @var \WeakMap<StreamInterface, array{response: IResponse, code: int, rendered: bool}> by the body of what response() returned */
    private \WeakMap $origins;

    /** The attribute of the PSR-7 request that holds the bridge of the request */
    public const string ATTRIBUTE = 'nette-api.bridge';

    public function __construct(private readonly IRequest $httpRequest, private readonly ?HttpResponse $httpResponse = null)
    {
        $this->factory = new Psr17Factory();
        $this->origins = new \WeakMap();
    }

    /**
     * Whether the responses of the library are left unrendered: true when no middleware of the project runs. A stage of
     * the library that needs the headers or the body of one calls render().
     */
    public function passThrough(bool $passThrough): void
    {
        $this->passThrough = $passThrough;
    }

    /**
     * The bridge the presenter made for this request, or a new one for the globals when a middleware runs without the presenter
     */
    public static function of(ServerRequestInterface $request): self
    {
        $bridge = $request->getAttribute(self::ATTRIBUTE);
        return $bridge instanceof self ? $bridge : new self(new RequestFactory()->fromGlobals());
    }

    /**
     * @param array<mixed> $serverParams usually $_SERVER
     */
    public function request(array $serverParams = []): ServerRequestInterface
    {
        $http = $this->httpRequest;

        $protocol = is_string($serverParams['SERVER_PROTOCOL'] ?? null) && preg_match('~^HTTP/(\d(?:\.\d)?)$~', $serverParams['SERVER_PROTOCOL'], $m) === 1
            ? $m[1]
            : self::DEFAULT_PROTOCOL;

        $request = $this->createRequest($http, $serverParams);
        // a web server sends text; a value of another type comes from a script that changed the globals.
        // A client chooses the headers: the ones PSR-7 refuses (a control character in the value) are left out, the endpoint is answered
        foreach (array_filter($http->getHeaders(), is_string(...)) as $name => $value) {
            try {
                $request = $request->withHeader((string) $name, $value);
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        $contentType = strtolower(explode(';', (string) $http->getHeader('Content-Type'))[0]);
        $parsedBody = in_array($contentType, ['application/x-www-form-urlencoded', 'multipart/form-data'], true) ? $http->getPost() : null;

        return $request
            ->withProtocolVersion($protocol)
            ->withBody(new LazyStream(fn (): StreamInterface => $this->factory->createStream($http->getRawBody() ?? '')))
            ->withCookieParams($http->getCookies())
            ->withQueryParams($http->getQuery())
            ->withParsedBody($parsedBody)
            ->withUploadedFiles($this->uploadedFiles($http->getFiles()));
    }

    /**
     * @param array<mixed> $serverParams
     */
    private function createRequest(IRequest $http, array $serverParams): ServerRequestInterface
    {
        try {
            return $this->factory->createServerRequest($http->getMethod(), $http->getUrl()->getAbsoluteUrl(), $serverParams);
        } catch (\InvalidArgumentException) {
            // the client chose the Host header, for example a port above 65535, which no URI holds
            $url = $http->getUrl();
            // built from its parts: a path such as /api/users:8080 is not a string a URI parser accepts
            return $this->factory->createServerRequest($http->getMethod(), $this->factory->createUri()->withPath($url->getPath())->withQuery($url->getQuery()), $serverParams);
        }
    }

    /**
     * @param array<array-key, mixed> $files
     * @return array<array-key, mixed>
     */
    private function uploadedFiles(array $files): array
    {
        $result = [];
        foreach ($files as $key => $file) {
            if ($file instanceof FileUpload) {
                $result[$key] = $this->uploadedFile($file);
            } elseif (is_array($file)) {
                $result[$key] = $this->uploadedFiles($file);
            }
        }
        return $result;
    }

    private function uploadedFile(FileUpload $file): UploadedFileInterface
    {
        $path = $file->getTemporaryFile();
        $stream = is_file($path) ? $this->factory->createStreamFromFile($path) : $this->factory->createStream('');
        return $this->factory->createUploadedFile($stream, $file->getSize(), $file->getError(), $file->getUntrustedName(), $file->getContentType());
    }

    /**
     * The PSR-7 response of a response of this library, with its status (a response that is not one of this library has 200 unless $code says otherwise).
     * It has the headers, cookies and body the response sends when a middleware of the project runs; otherwise it is
     * a placeholder that toNette() swaps for the response itself.
     */
    public function response(IResponse $response, ?int $code = null): PsrResponse
    {
        $code ??= $response instanceof ResponseInterface ? $response->getCode() : HttpResponse::S200_OK;
        $psr = $this->passThrough
            ? $this->factory->createResponse($code)->withBody($this->factory->createStream(''))
            : $this->record($response, $code);
        $this->origins[$psr->getBody()] = ['response' => $response, 'code' => $code, 'rendered' => !$this->passThrough];
        return $psr;
    }

    private function record(IResponse $response, int $code): PsrResponse
    {
        $recording = new RecordingHttpResponse($this->httpResponse);
        $recording->setCode($code);
        $body = '';
        // the handler returns nothing, so the output stays in $body and never reaches the client;
        // PHP also passes the text ob_clean() throws away, which is not part of the answer
        ob_start(static function (string $chunk, int $phase) use (&$body): string {
            if (($phase & PHP_OUTPUT_HANDLER_CLEAN) === 0) {
                $body .= $chunk;
            }
            return '';
        });
        try {
            $response->send($this->httpRequest, $recording);
        } finally {
            ob_end_flush();
        }

        $headers = $recording->recordedHeaders();
        unset($headers['Content-Length'], $headers['content-length']);
        $psr = $this->factory->createResponse($recording->getCode());
        foreach ($headers as $name => $values) {
            $psr = $psr->withHeader((string) $name, $values);
        }

        return $psr->withBody($this->factory->createStream($body));
    }

    /** The response of this library that response() made this PSR-7 response of, null once its status or body changed */
    public function origin(PsrResponse $response): ?IResponse
    {
        $origin = $this->origins[$response->getBody()] ?? null;
        return $origin !== null && $origin['code'] === $response->getStatusCode() ? $origin['response'] : null;
    }

    private function unrendered(PsrResponse $response): ?IResponse
    {
        $origin = $this->origins[$response->getBody()] ?? null;
        return $origin !== null && !$origin['rendered'] ? $this->origin($response) : null;
    }

    /**
     * A response that response() left unrendered, with the headers and the body it sends; any other one is returned as it is.
     * For a stage of the library that has to read them.
     */
    public function render(PsrResponse $response): PsrResponse
    {
        $origin = $this->unrendered($response);
        if ($origin === null) {
            return $response;
        }

        $rendered = $this->record($origin, $response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            $rendered = $rendered->withAddedHeader((string) $name, $values);
        }
        return $rendered;
    }

    /**
     * Sets the headers of a PSR-7 response on the Nette response and returns what Nette sends as its body: the response
     * itself when response() left it unrendered and nothing changed its status, otherwise a PsrApiResponse.
     */
    public function toNette(PsrResponse $response, HttpResponse|RecordingHttpResponse $http): IResponse
    {
        $origin = $this->unrendered($response);

        $seen = [];
        foreach (self::lines(self::headerMap($response)) as [$name, $value]) {
            $key = strtolower($name);
            if ($origin !== null || array_key_exists($key, $seen) || in_array($key, self::ACCUMULATING, true)) {
                // the headers of the stages of the library are added to the ones of the response, as 3.x does
                $http->addHeader($name, $value);
            } else {
                // a whole PSR-7 answer replaces what Nette has already sent at the start, for example Content-Type: text/html and X-Frame-Options
                $http->setHeader($name, $value);
                $seen[$key] = null;
            }
        }

        if ($response->getStatusCode() === self::NOT_MODIFIED) {
            // Nette sends Content-Type: text/html at its start, a 304 would tell a cache to store it
            $http->deleteHeader('Content-Type');
        }

        if ($origin !== null) {
            return $origin;
        }

        $size = $response->getBody()->getSize();
        $bodyless = $response->getStatusCode() < self::FIRST_STATUS_WITH_BODY || in_array($response->getStatusCode(), [self::NO_CONTENT, self::NOT_MODIFIED], true);
        if ($size !== null && !$bodyless && !$response->hasHeader('Content-Length')) {
            $http->setHeader('Content-Length', (string) $size);
        }
        return new PsrApiResponse($response);
    }

    /**
     * @return array<array-key, list<string>> by the header name as the response keeps it, which PHP turns into an int for a name of digits only, such as 123
     */
    private static function headerMap(PsrResponse $response): array
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[$name] = array_values($values);
        }
        return $headers;
    }

    /**
     * The header lines in the order of the headers, except RateLimit-Policy and RateLimit, which are sent policy by policy as
     * the rate limit sent them in 3.x: PSR-7 keeps the values of a header together, which would sort all the policies first.
     *
     * @param array<array-key, list<string>> $headers
     * @return list<array{string, string}>
     */
    private static function lines(array $headers): array
    {
        $policies = $headers['RateLimit-Policy'] ?? [];
        $states = $headers['RateLimit'] ?? [];
        $paired = count($policies) === count($states);

        $lines = [];
        foreach ($headers as $name => $values) {
            $name = (string) $name;
            if ($paired && $name === 'RateLimit') {
                continue;
            }
            foreach ($values as $index => $value) {
                $lines[] = [$name, $value];
                if ($paired && $name === 'RateLimit-Policy') {
                    $lines[] = ['RateLimit', $states[$index]];
                }
            }
        }
        return $lines;
    }
}
