<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Trace;

use Nette\Application\IResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Caching\HttpDate;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\RateLimit\RateLimitResult;
use Tomaj\NetteApi\RateLimit\RateLimitStage;
use Tomaj\NetteApi\Response\CacheableResponseInterface;

/**
 * What happened to one request in the pipeline of ApiPresenter. The values are raw, secrets included: whoever shows or
 * sends them masks them. The pipeline fills it only when the request has the RequestAttributes::TRACE attribute.
 */
final class RequestTrace
{
    private const float NANOSECONDS_PER_MILLISECOND = 1e6;

    public private(set) ?Api $api = null;

    /** @var list<EndpointInterface> the registered endpoints, only when none matched the request */
    public private(set) array $candidates = [];

    public private(set) ?ApiAuthorizationInterface $authorization = null;

    public private(set) ?bool $authorized = null;

    public private(set) ?string $authorizationMessage = null;

    public private(set) ?string $identity = null;

    /** The ACL rule that refused the caller; a copy, the authorization is shared and may be asked again */
    public private(set) ?Authorize $deniedRule = null;

    /** @var array<mixed> */
    public private(set) array $params = [];

    /** @var array<mixed> */
    public private(set) array $validationErrors = [];

    /** @var list<Throwable> exceptions the pipeline answered with an error */
    public private(set) array $exceptions = [];

    /** @var list<array{stage: RateLimitStage, result: RateLimitResult}> */
    public private(set) array $rateLimits = [];

    /** @var array{mode: string, origin: string|null, headers: array<string, list<string>>}|null */
    public private(set) ?array $cors = null;

    /** @var array<string, float> phase => milliseconds */
    public private(set) array $timings = [];

    public private(set) ?float $duration = null;

    public private(set) ?int $status = null;

    /** @var array<array-key, string> a header named with digits has an int key */
    public private(set) array $responseHeaders = [];

    public private(set) ?IResponse $response = null;

    /** @var array<string, int> phase => hrtime of its start */
    private array $running = [];

    private readonly int $started;

    public function __construct(public readonly ServerRequestInterface $request)
    {
        $this->started = hrtime(true);
    }

    public static function of(ServerRequestInterface $request): ?self
    {
        $trace = $request->getAttribute(RequestAttributes::TRACE);
        return $trace instanceof self ? $trace : null;
    }

    /**
     * @param \Closure(): list<EndpointInterface> $candidates
     */
    public function endpoint(Api $api, \Closure $candidates): void
    {
        $this->api = $api;
        $this->candidates = $this->matched() ? [] : $candidates();
    }

    public function matched(): bool
    {
        return $this->api !== null && !$this->api->getHandler() instanceof DefaultHandler;
    }

    public function authorization(ApiAuthorizationInterface $authorization, bool $authorized, ?string $message = null, ?string $identity = null): void
    {
        $this->authorization = $authorization;
        $this->authorized = $authorized;
        $this->authorizationMessage = $message;
        $this->identity = $identity;
        // an AclAuthorization of the application may sit inside the one the extension adds, the rule is in the one that refused
        for ($acl = $authorization; $acl instanceof AclAuthorization && $this->deniedRule === null; $acl = $acl->getAuthorization()) {
            $this->deniedRule = $acl->getDeniedRule();
        }
    }

    /**
     * @param array<mixed> $values
     * @param array<mixed> $errors
     */
    public function params(array $values, array $errors): void
    {
        $this->params = $values;
        $this->validationErrors = $errors;
    }

    public function failed(Throwable $exception): void
    {
        $this->exceptions[] = $exception;
    }

    /**
     * @param list<RateLimitResult> $results
     */
    public function rateLimit(RateLimitStage $stage, array $results): void
    {
        foreach ($results as $result) {
            $this->rateLimits[] = ['stage' => $stage, 'result' => $result];
        }
    }

    /**
     * @param array<string, list<string>> $headers the headers CORS adds to the response
     */
    public function cors(string $mode, ?string $origin, array $headers): void
    {
        $this->cors = ['mode' => $mode, 'origin' => $origin, 'headers' => $headers];
    }

    public function start(string $phase): void
    {
        $this->running[$phase] = hrtime(true);
    }

    /**
     * Does nothing for a phase that is not running
     */
    public function stop(string $phase): void
    {
        if (isset($this->running[$phase])) {
            $this->timings[$phase] = (hrtime(true) - $this->running[$phase]) / self::NANOSECONDS_PER_MILLISECOND;
            unset($this->running[$phase]);
        }
    }

    /**
     * @param array<array-key, string> $sentHeaders the headers Nette already has, the PSR-7 response does not know them all
     */
    public function finish(ResponseInterface $psrResponse, array $sentHeaders, IResponse $response): void
    {
        $this->duration = (hrtime(true) - $this->started) / self::NANOSECONDS_PER_MILLISECOND;
        $this->status = $psrResponse->getStatusCode();
        $headers = $sentHeaders;
        foreach ($psrResponse->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }
        // send() of a response that was not rendered into the PSR-7 answer sets these after the presenter returns, over what Nette holds
        if ($response instanceof CacheableResponseInterface) {
            if ($response->getCacheControl() !== null) {
                // a PHP session sends these, send() deletes them
                unset($headers['Pragma'], $headers['Expires']);
            }
            $headers = array_filter([
                'ETag' => $response->getETag(),
                'Last-Modified' => $response->getLastModified() === null ? null : HttpDate::format($response->getLastModified()),
                'Cache-Control' => $response->getCacheControl()?->__toString(),
            ], static fn (?string $value): bool => $value !== null) + $headers;
        }
        // Nette sends the Content-Type of the response after the presenter returns
        if (method_exists($response, 'getContentType') && is_string($response->getContentType())) {
            $headers['Content-Type'] = $response->getContentType();
        }
        $this->responseHeaders = $headers;
        $this->response = $response;
    }
}
