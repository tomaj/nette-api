<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Nette\Application\IResponse;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\Caching\ETag;
use Tomaj\NetteApi\Caching\HttpDate;
use Tomaj\NetteApi\Caching\Preconditions;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;
use Tomaj\NetteApi\Response\CacheableResponseInterface;
use Tomaj\NetteApi\Response\XmlApiResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;

/**
 * Applies api: caching: to successful responses, and answers a GET or HEAD whose response has an ETag or Last-Modified
 * with 304 when the client has it already, or 412 when its If-Match does not fit. ApiPresenter runs it next to the handler.
 *
 * It never turns the answer of another method into an error: the handler has changed the data by then, so it checks
 * If-Match first with BaseHandler::preconditionFailed().
 */
final readonly class ConditionalRequestMiddleware implements MiddlewareInterface
{
    private const int OK = 200;

    public function __construct(
        private ErrorHandlerInterface $errorHandler,
        private CachingConfig $config = new CachingConfig(),
    ) {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $status = $response->getStatusCode();
        if (($status < 200 || $status > 299) && $status !== Preconditions::NOT_MODIFIED) {
            return $response;
        }

        $preconditions = Preconditions::of($request);
        $read = $preconditions->isRead() && $status === self::OK;
        $bridge = HttpBridge::of($request);

        // null for the PSR-7 response a PsrHandlerInterface built on its own
        $origin = $bridge->origin($response);
        if ($origin !== null && $this->needsHeaders($origin, $read)) {
            $response = $bridge->render($response);
        }

        $response = $this->defaultCacheControl($response, $origin);
        if (!$read) {
            return $response;
        }

        // hashing a stream that cannot be rewound would leave nothing of the body to send
        if ($this->config->autoETag && !$response->hasHeader('ETag') && $response->getBody()->isSeekable()) {
            $response = $response->withHeader('ETag', ETag::ofBody((string) $response->getBody()));
        }

        $etag = $response->hasHeader('ETag') ? $response->getHeaderLine('ETag') : null;
        $lastModified = HttpDate::parse($response->getHeaderLine('Last-Modified'));
        if ($etag === null && $lastModified === null) {
            return $response;
        }

        return match ($preconditions->evaluate($etag, $lastModified)) {
            Preconditions::NOT_MODIFIED => $response
                ->withStatus(Preconditions::NOT_MODIFIED)
                ->withoutHeader('Content-Type')
                ->withoutHeader('Content-Length')
                ->withBody(new Psr17Factory()->createStream('')),
            Preconditions::FAILED => $bridge->response($this->errorHandler->handlePreconditionFailed()),
            default => $response,
        };
    }

    /**
     * The default is for responses whose endpoint set nothing: no withCacheControl() and no expiration.
     * The Cache-Control a JsonApiResponse sends on its own counts as nothing set.
     */
    private function defaultCacheControl(ResponseInterface $response, ?IResponse $origin): ResponseInterface
    {
        $default = $this->config->defaultCacheControl;
        if ($default === null) {
            return $response;
        }

        $sent = $response->getHeaderLine('Cache-Control');
        $own = $origin instanceof JsonApiResponse || $origin instanceof XmlApiResponse
            ? $origin->getCacheControl() !== null || $origin->getExpiration() !== null || ($sent !== '' && $sent !== RecordingHttpResponse::CACHE_OFF)
            : $sent !== '';

        return $own ? $response : $response
            ->withoutHeader('Expires')
            ->withoutHeader('Pragma')
            ->withHeader('Cache-Control', (string) $default);
    }

    /** whether the headers of the response have to be known here, otherwise Nette sends it as it is */
    private function needsHeaders(IResponse $origin, bool $read): bool
    {
        return $this->config->defaultCacheControl !== null
            || ($read && ($this->config->autoETag || ($origin instanceof CacheableResponseInterface && $origin->hasValidators())));
    }
}
