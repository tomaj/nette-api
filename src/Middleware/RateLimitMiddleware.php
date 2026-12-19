<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Nette\Application\Request;
use Nette\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Psr\Headers;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\RateLimit\RateLimitContext;
use Tomaj\NetteApi\RateLimit\RateLimiterChain;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResponse;
use Tomaj\NetteApi\RateLimit\RateLimitResult;
use Tomaj\NetteApi\RateLimit\RateLimitStage;

/**
 * Sends RateLimit-Policy and RateLimit (draft-ietf-httpapi-ratelimit-headers) for every policy that applied,
 * and answers 429 with Retry-After when any of them did not accept the request.
 *
 * ApiPresenter runs it twice for the limit of the endpoint, before and after the authorization. Register it yourself with
 * a limiter for a limit that applies to every endpoint; it then runs at the place of the middleware list.
 */
final readonly class RateLimitMiddleware implements MiddlewareInterface
{
    /**
     * @param RateLimiterInterface|null $limiter null limits with the rate limit of the endpoint
     */
    public function __construct(
        private ErrorHandlerInterface $errorHandler,
        private ?RateLimiterInterface $limiter = null,
        private RateLimitStage $stage = RateLimitStage::BeforeAuthorization,
    ) {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        $limiter = $this->limiter ?? ($api instanceof Api ? $api->getRateLimit() : null);
        if ($limiter === null) {
            return $handler->handle($request);
        }

        $params = $this->stage === RateLimitStage::AfterAuthorization ? $request->getAttribute(RequestAttributes::PARAMS) : null;
        $params = is_array($params) ? $params : [];
        $bridge = HttpBridge::of($request);
        $context = $this->context($request, $api);

        try {
            // the chain checks the results of each limiter, also of a single one, and names the limiter that returned a wrong one
            $results = new RateLimiterChain($limiter)->consume($context);
        } catch (Throwable $throwable) {
            RequestTrace::of($request)?->failed($throwable);
            // a wrong configuration or a bug of an own limiter or IP detector, answered like an exception of a handler
            return $bridge->response($this->errorHandler->handle($throwable, $params));
        }

        RequestTrace::of($request)?->rateLimit($this->stage, $results);
        $rejected = null;
        $policies = $states = [];
        foreach ($results as $result) {
            // a structured field string: an own limiter may name its policy with any characters
            $policy = '"' . addcslashes((string) preg_replace('~[^\x20-\x7E]~', '', $result->policy), '"\\') . '"';
            // the numbers of the headers are non-negative, an own limiter may return less than 0
            $policies[] = $policy . ';q=' . max(0, $result->limit) . ($result->window > 0 ? ';w=' . $result->window : '');
            $states[] = $policy . ';r=' . max(0, $result->remaining) . ($result->resetAfter === null ? '' : ';t=' . max(0, $result->resetAfter));
            if (!$result->accepted && ($rejected === null || $result->retryAfter > $rejected->retryAfter)) {
                $rejected = $result;
            }
        }

        $headers = ['RateLimit-Policy' => $policies, 'RateLimit' => $states];
        if (!$rejected instanceof RateLimitResult) {
            return Headers::prepend($handler->handle($request), $headers);
        }

        $retryAfter = $rejected->retryAfter === null ? null : max(0, $rejected->retryAfter);
        if ($retryAfter !== null) {
            $headers['Retry-After'] = ["$retryAfter"];
        }
        $response = $rejected->errorResponse
            ?? $this->errorHandler->handleRateLimit(new RateLimitResponse(max(0, $rejected->limit), max(0, $rejected->remaining), $retryAfter));

        return Headers::prepend($bridge->response($response, Response::S429_TOO_MANY_REQUESTS), $headers);
    }

    private function context(ServerRequestInterface $request, mixed $api): RateLimitContext
    {
        $applicationRequest = $request->getAttribute(RequestAttributes::APPLICATION_REQUEST);
        $ip = $request->getAttribute(RequestAttributes::IP);
        $identity = $request->getAttribute(RequestAttributes::IDENTITY);

        return new RateLimitContext(
            $api instanceof Api ? $api : throw new \LogicException('RateLimitMiddleware runs after the endpoint lookup of ApiPresenter, the request has no "' . RequestAttributes::API . '" attribute.'),
            $applicationRequest instanceof Request ? $applicationRequest : new Request('Api:Api:default', $request->getMethod()),
            $this->stage,
            $ip instanceof \Closure ? $ip : null,
            $this->stage === RateLimitStage::AfterAuthorization && is_string($identity) ? $identity : null,
        );
    }
}
