<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Error\DefaultIdempotencyErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\Misc\SafeLog;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Trace\RequestTrace;

/**
 * Answers a repeated request that has the same Idempotency-Key header with the response of the first one, on an endpoint
 * that has an IdempotencyPolicy. The first request runs the handler; its response (status, headers and body) is kept unless
 * it is a 5xx. A repetition gets it again with the header Idempotent-Replayed: true, 409 while the first request still runs
 * and 422 when its payload differs.
 *
 * ApiPresenter runs it inside the log, around the conditional request and the handler: the request is authorized, within
 * its rate limits and its input is valid. The key of the client is kept under the identity of the caller, the method and
 * the path, so two callers who send the same key never get the response of each other.
 *
 * @internal
 */
final readonly class IdempotencyMiddleware implements MiddlewareInterface
{
    private const int FIRST_SERVER_ERROR = 500;

    /**
     * @param \Closure(): ?IdempotencyStorageInterface $storage read by the first request with a key, null when the project has no storage
     */
    public function __construct(
        private ErrorHandlerInterface $errorHandler,
        private \Closure $storage,
    ) {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        if (!$api instanceof Api) {
            throw new \LogicException('IdempotencyMiddleware runs after the endpoint lookup of ApiPresenter, the request has no "' . RequestAttributes::API . '" attribute.');
        }
        $policy = $api->getIdempotency();
        // a request whose params could not be read is answered without its handler (415, 500), so it takes no key:
        // the client corrects it and sends it again with the same key
        if ($policy === null || $request->getAttribute(RequestAttributes::PARAMS_INPUT) instanceof Throwable) {
            return $handler->handle($request);
        }

        $bridge = HttpBridge::of($request);
        $params = $request->getAttribute(RequestAttributes::PARAMS);
        $params = is_array($params) ? $params : [];
        if (!$request->hasHeader(IdempotencyPolicy::HEADER)) {
            return $policy->required
                ? $this->refuseKey($request, $params, 'The Idempotency-Key header is required.')
                : $handler->handle($request);
        }
        $key = $request->getHeaderLine(IdempotencyPolicy::HEADER);
        if ($key === '' || strlen($key) > IdempotencyPolicy::MAX_KEY_LENGTH) {
            return $this->refuseKey($request, $params, sprintf('The Idempotency-Key header must have 1 to %d characters.', IdempotencyPolicy::MAX_KEY_LENGTH));
        }

        try {
            $scope = self::scope($request, $api, $key);
            $fingerprint = self::fingerprint($request);
            $storage = ($this->storage)() ?? throw new \LogicException(sprintf(
                'The endpoint %s %s is idempotent, but there is no storage for the idempotency keys. Set api.idempotency.storage, register a service implementing %s, or call ApiPresenter::setIdempotencyStorage().',
                $api->getEndpoint()->getMethod(),
                $api->getEndpoint()->getUrl(),
                IdempotencyStorageInterface::class,
            ));
            $token = bin2hex(random_bytes(16));
            $kept = $storage->acquire($scope, $fingerprint, $token, $policy->lockTtl);
        } catch (Throwable $throwable) {
            RequestTrace::of($request)?->failed($throwable);
            // refused, not run: without the storage a repeated request would run the handler twice
            return $bridge->response($this->errorHandler->handle($throwable, $params));
        }

        if ($kept !== null) {
            $errors = DefaultIdempotencyErrorHandler::of($this->errorHandler);
            return match (true) {
                $kept->fingerprint !== $fingerprint => $bridge->response($errors->handleIdempotencyMismatch()),
                $kept->response === null => $bridge->response($errors->handleIdempotencyConflict()),
                default => new Response($kept->response->status, $kept->response->headers, $kept->response->body)->withHeader(IdempotencyPolicy::REPLAYED_HEADER, 'true'),
            };
        }

        // without a middleware of the project the bridge leaves the response to Nette unrendered; its headers and body are needed here
        $bridge->passThrough(false);
        try {
            $response = $handler->handle($request);
        } catch (Throwable $throwable) {
            self::release($storage, $scope, $token);
            throw $throwable;
        }
        if ($response->getStatusCode() >= self::FIRST_SERVER_ERROR) {
            self::release($storage, $scope, $token);
            return $response;
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            // PHP keeps a header name of digits only, such as 123, under an int key
            $name = (string) $name;
            // a cookie is for the client of the first request: on an endpoint without an authorization everyone who knows the key gets the response
            if (strtolower($name) !== 'set-cookie') {
                /** @var list<string> $values */
                $headers[$name] = $values;
            }
        }
        $body = (string) $response->getBody();
        try {
            $storage->save($scope, $token, new StoredResponse($response->getStatusCode(), $headers, $body), $policy->ttl);
        } catch (Throwable $throwable) {
            // the handler has run, its response must not be lost; the key stays held until its lock expires
            SafeLog::write($throwable, SafeLog::EXCEPTION, context: 'The response of an idempotent request was not kept: ');
        }

        // the body may be a stream that is read only once
        return $response->withBody(Stream::create($body));
    }

    /**
     * @param array<mixed> $params
     */
    private function refuseKey(ServerRequestInterface $request, array $params, string $message): ResponseInterface
    {
        $errors = [IdempotencyPolicy::HEADER => [$message]];
        RequestTrace::of($request)?->params($params, $errors);

        return HttpBridge::of($request)->response($this->errorHandler->handleInputParams($errors));
    }

    /**
     * The key of the storage: the key of the client under the caller, the method and the path. Every part has its length
     * in front, so no two different sets of parts give the same text.
     */
    private static function scope(ServerRequestInterface $request, Api $api, string $key): string
    {
        $identity = $request->getAttribute(RequestAttributes::IDENTITY);
        $identity = is_string($identity) && $identity !== '' ? $identity : null;
        $authorization = $api->getAuthorization();
        if ($identity === null && !$authorization instanceof NoAuthorization) {
            throw new \LogicException(sprintf(
                'The endpoint %s %s is idempotent, but its authorization %s gives no identity of the caller, so one caller would get the kept response of another. Implement %s in the authorization.',
                $api->getEndpoint()->getMethod(),
                $api->getEndpoint()->getUrl(),
                $authorization::class,
                AuthorizationIdentityInterface::class,
            ));
        }

        return hash('sha256', self::part($identity === null ? 'public' : 'identity')
            . self::part((string) $identity)
            . self::part($request->getMethod())
            . self::part($request->getUri()->getPath())
            . self::part($key));
    }

    /**
     * The hash of what the client sent to be done: the query, the media type and the body, the form fields and the files.
     * The boundary of a multipart body is left out, a client makes a new one for every attempt.
     */
    private static function fingerprint(ServerRequestInterface $request): string
    {
        $mediaType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        $stream = $request->getBody();
        $body = (string) $stream;
        if ($stream->isSeekable()) {
            // the handler reads the body from its start
            $stream->rewind();
        }

        return hash('sha256', self::part($request->getUri()->getQuery())
            . self::part($mediaType)
            . self::part($body)
            . self::part(serialize($request->getParsedBody()))
            . self::files($request->getUploadedFiles()));
    }

    /**
     * @param array<mixed> $files
     */
    private static function files(array $files, string $prefix = ''): string
    {
        $text = '';
        foreach ($files as $name => $file) {
            // every level of a nested field has its length in front, like the parts: the field a[b] is not the field 'a][b'
            $field = $prefix . self::part((string) $name);
            if (is_array($file)) {
                $text .= self::files($file, $field);
            } elseif ($file instanceof UploadedFileInterface) {
                $text .= self::part($field)
                    . self::part((string) $file->getClientFilename())
                    . self::part((string) $file->getError())
                    . self::part($file->getError() === UPLOAD_ERR_OK ? self::content($file) : '');
            }
        }
        return $text;
    }

    private static function content(UploadedFileInterface $file): string
    {
        $stream = $file->getStream();
        $hash = hash_init('sha256');
        // a middleware of the project may have read the file already
        $stream->rewind();
        while (!$stream->eof()) {
            /** @infection-ignore-all the size of a chunk does not change the hash */
            hash_update($hash, $stream->read(65536));
        }
        // the handler reads the file from its start
        $stream->rewind();
        return hash_final($hash);
    }

    private static function part(string $value): string
    {
        return strlen($value) . ':' . $value;
    }

    private static function release(IdempotencyStorageInterface $storage, string $scope, string $token): void
    {
        try {
            $storage->release($scope, $token);
        } catch (Throwable $throwable) {
            // the response of the handler must not be lost; the key stays held until its lock expires
            SafeLog::write($throwable, SafeLog::EXCEPTION, context: 'The idempotency key was not released: ');
        }
    }
}
