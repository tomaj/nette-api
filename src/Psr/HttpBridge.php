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
 * One instance serves one request: it remembers the responses it converted, so a response that no middleware changed
 * is given back as the very object the handler made (with its payload) and not as an opaque body.
 */
final class HttpBridge
{
    private const string DEFAULT_PROTOCOL = '1.1';

    private readonly Psr17Factory $factory;

    /** @var \WeakMap<StreamInterface, array{response: IResponse, code: int, headers: array<string, list<string>>}> by the body of the converted response */
    private \WeakMap $converted;

    /** The attribute of the PSR-7 request that holds the bridge of the request */
    public const string ATTRIBUTE = 'nette-api.bridge';

    public function __construct(private readonly IRequest $httpRequest)
    {
        $this->factory = new Psr17Factory();
        $this->converted = new \WeakMap();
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
        // a web server sends text; a value of another type comes from a script that changed the globals
        $headers = array_filter($http->getHeaders(), is_string(...));

        $protocol = is_string($serverParams['SERVER_PROTOCOL'] ?? null) && preg_match('~^HTTP/(\d(?:\.\d)?)$~', $serverParams['SERVER_PROTOCOL'], $m) === 1
            ? $m[1]
            : self::DEFAULT_PROTOCOL;

        $request = $this->factory->createServerRequest($http->getMethod(), $http->getUrl()->getAbsoluteUrl(), $serverParams);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $contentType = strtolower(explode(';', (string) $http->getHeader('Content-Type'))[0]);
        $parsedBody = in_array($contentType, ['application/x-www-form-urlencoded', 'multipart/form-data'], true) ? $http->getPost() : null;

        return $request
            ->withProtocolVersion($protocol)
            ->withBody($this->factory->createStream($http->getRawBody() ?? ''))
            ->withCookieParams($http->getCookies())
            ->withQueryParams($http->getQuery())
            ->withParsedBody($parsedBody)
            ->withUploadedFiles($this->uploadedFiles($http->getFiles()));
    }

    /**
     * @param array<array-key, mixed> $files
     * @return array<array-key, mixed>
     */
    private function uploadedFiles(array $files): array
    {
        $result = [];
        foreach ($files as $key => $file) {
            $result[$key] = $file instanceof FileUpload ? $this->uploadedFile($file) : (is_array($file) ? $this->uploadedFiles($file) : $file);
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
     * Renders the response as Nette would send it and keeps the status (a response that is not one of this library has 200 unless $code says otherwise), the headers and the body.
     * Content-Length is left out, because a middleware may change the body; PsrApiResponse and the web server set it.
     */
    public function response(IResponse $response, ?int $code = null): PsrResponse
    {
        $recording = new RecordingHttpResponse();
        $recording->setCode($code ?? ($response instanceof ResponseInterface ? $response->getCode() : HttpResponse::S200_OK));
        ob_start();
        try {
            $response->send($this->httpRequest, $recording);
            $body = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $headers = $recording->recordedHeaders();
        unset($headers['Content-Length'], $headers['content-length']);
        $psr = $this->factory->createResponse($recording->getCode());
        foreach ($headers as $name => $values) {
            $psr = $psr->withHeader($name, $values);
        }
        $psr = $psr->withBody($this->factory->createStream($body));
        $this->converted[$psr->getBody()] = ['response' => $response, 'code' => $psr->getStatusCode(), 'headers' => self::headerMap($psr)];

        return $psr;
    }

    /**
     * Sets the headers of a PSR-7 response on the Nette response and returns what Nette sends as its body.
     *
     * A response that is still the converted response of this library, with the same status and body, is given back as it
     * was and only the headers that a middleware added or changed are set. Any other response is sent as a PsrApiResponse.
     */
    public function toNette(PsrResponse $response, HttpResponse|RecordingHttpResponse $http): IResponse
    {
        $origin = $this->converted[$response->getBody()] ?? null;
        if ($origin !== null && $origin['code'] !== $response->getStatusCode()) {
            $origin = null;
        }

        $current = self::headerMap($response);
        if ($origin !== null && self::changesHeaderOfOrigin($origin['headers'], $current)) {
            // the original response writes this header again when it is sent (Cache-Control of JsonApiResponse, for example) and
            // would undo the change of the middleware, so the whole response is sent as the PSR-7 one
            $origin = null;
        }

        $known = $origin['headers'] ?? [];
        $changed = [];
        foreach ($current as $name => $values) {
            if (($known[$name] ?? null) !== $values) {
                $changed[$name] = $values;
            }
        }
        // added, not set: a handler or an error handler of 3.x writes to the Nette response itself, for example Vary: Accept
        foreach (self::lines($changed) as [$name, $value]) {
            $http->addHeader($name, $value);
        }

        if ($origin !== null) {
            return $origin['response'];
        }

        $size = $response->getBody()->getSize();
        if ($size !== null && !$response->hasHeader('Content-Length')) {
            $http->setHeader('Content-Length', (string) $size);
        }
        return new PsrApiResponse($response);
    }

    /**
     * @param array<string, list<string>> $known the headers the original response sends
     * @param array<string, list<string>> $current
     */
    private static function changesHeaderOfOrigin(array $known, array $current): bool
    {
        return array_any($known, fn(array $values, $name): bool => ($current[$name] ?? null) !== $values);
    }

    /**
     * @return array<string, list<string>> by the header name as the response keeps it
     */
    private static function headerMap(PsrResponse $response): array
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = array_values($values);
        }
        return $headers;
    }

    /**
     * The header lines in the order of the headers, except RateLimit-Policy and RateLimit, which are sent policy by policy as
     * the rate limit sent them in 3.x: PSR-7 keeps the values of a header together, which would sort all the policies first.
     *
     * @param array<string, list<string>> $headers
     * @return list<array{string, string}>
     */
    private static function lines(array $headers): array
    {
        $policies = $headers['RateLimit-Policy'] ?? [];
        $states = $headers['RateLimit'] ?? [];
        $paired = count($policies) === count($states);

        $lines = [];
        foreach ($headers as $name => $values) {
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
