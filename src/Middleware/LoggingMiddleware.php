<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\Logger\ApiLoggerInterface;
use Tomaj\NetteApi\Logger\LogMasking;
use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\SafeLog;

/**
 * Passes the request and its response to the ApiLoggerInterface of the project, with the masked headers and URI.
 * ApiPresenter registers it, after the rate limit and the authorization, so the requests that failed there are not logged.
 * A logger that fails never loses the response: the failure is only written to the Tracy log, or to error_log without tracy/tracy.
 */
final readonly class LoggingMiddleware implements MiddlewareInterface
{
    private const int TO_MILLISECONDS = 1000;

    /**
     * @param \Closure(): ?ApiLoggerInterface $logger the project's logger, null when it has none
     * @param \Closure(): list<ApiAuthorizationInterface> $authorizations those of the endpoints, their key names are masked too
     * @param \Closure(): IpDetectorInterface $ipDetector read when the request has no address from the presenter, it may throw when the container has none
     */
    public function __construct(
        private \Closure $logger,
        private LogMasking $masking,
        private \Closure $authorizations,
        private \Closure $ipDetector,
    ) {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $logger = ($this->logger)();
        if ($logger === null) {
            return $response;
        }

        try {
            $this->log($request, $logger, $response->getStatusCode());
        } catch (Throwable $throwable) {
            // the handler has run, a broken logger or IP detector must not lose its response, so the error is only logged
            SafeLog::write($throwable, SafeLog::EXCEPTION, context: 'The request log failed: ');
        }

        return $response;
    }

    private function log(ServerRequestInterface $request, ApiLoggerInterface $logger, int $code): void
    {
        $started = $request->getAttribute(RequestAttributes::STARTED);
        $elapsed = microtime(true) - (is_float($started) ? $started : microtime(true));

        $server = $request->getServerParams();
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            foreach ($server as $name => $value) {
                if (is_string($value) && str_starts_with($name, 'HTTP_')) {
                    $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                    $headers[$key] = $value;
                }
            }
        }

        $authHeaders = $authCookies = $authParams = [];
        foreach (($this->authorizations)() as $authorization) {
            $authorization = AclAuthorization::unwrap($authorization);
            if ($authorization instanceof HeaderApiKeyAuthentication) {
                $authHeaders[] = $authorization->getHeaderName();
            } elseif ($authorization instanceof CookieApiKeyAuthentication) {
                $authCookies[] = $authorization->getCookieName();
            } elseif ($authorization instanceof QueryApiKeyAuthentication) {
                $authParams[] = $authorization->getQueryParamName();
            }
        }

        $attribute = $request->getAttribute(RequestAttributes::IP);
        $ip = $attribute instanceof \Closure ? $attribute() : null;
        $requestId = $request->getAttribute(RequestAttributes::REQUEST_ID);
        $logger->log(
            $code,
            $request->getMethod(),
            $this->masking->headers($headers, $authHeaders, $authCookies),
            $this->masking->uri(is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '', $authParams),
            is_string($ip) ? $ip : ($this->ipDetector)()->getRequestIp(),
            $request->getHeaderLine('User-Agent'),
            (int) ($elapsed * self::TO_MILLISECONDS),
            is_string($requestId) ? $requestId : '',
        );
    }
}
