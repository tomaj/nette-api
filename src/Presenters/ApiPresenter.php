<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Presenters;

use Nette\Http\UrlScript;
use Nette\Application\IPresenter;
use Nette\Application\IResponse;
use Nette\Application\Request;
use Nette\DI\Attributes\Inject;
use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Http\RequestFactory;
use Nette\Http\Response;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Logger\ApiLoggerInterface;
use Tomaj\NetteApi\Logger\LogMaskMode;
use Tomaj\NetteApi\Logger\LogMasking;
use Tomaj\NetteApi\Logger\LogValueMasker;
use Tomaj\NetteApi\Logger\LogValueMaskerInterface;
use Tomaj\NetteApi\Middleware\ApiRequestHandler;
use Tomaj\NetteApi\Middleware\AuthorizationMiddleware;
use Tomaj\NetteApi\Middleware\ConditionalRequestMiddleware;
use Tomaj\NetteApi\Middleware\CorsMiddleware;
use Tomaj\NetteApi\Middleware\DeprecationMiddleware;
use Tomaj\NetteApi\Middleware\Dispatcher;
use Tomaj\NetteApi\Middleware\EndpointLookup;
use Tomaj\NetteApi\Middleware\IdempotencyMiddleware;
use Tomaj\NetteApi\Middleware\InputErrorMiddleware;
use Tomaj\NetteApi\Middleware\LoggingMiddleware;
use Tomaj\NetteApi\Middleware\ParamsMiddleware;
use Tomaj\NetteApi\Middleware\RateLimitMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Misc\CorsOriginAllowlist;
use Tomaj\NetteApi\Misc\CorsOriginCallback;
use Tomaj\NetteApi\Misc\CorsOriginPolicy;
use Tomaj\NetteApi\Misc\CorsOriginValidatorInterface;
use Tomaj\NetteApi\Misc\IpDetectorInterface;
use Tomaj\NetteApi\Misc\SafeLog;
use Tomaj\NetteApi\Misc\TypeHelper;
use Tomaj\NetteApi\Observability\CurrentRequestId;
use Tomaj\NetteApi\Observability\MetricsCollectorInterface;
use Tomaj\NetteApi\Observability\Observation;
use Tomaj\NetteApi\Observability\RequestIdResolver;
use Tomaj\NetteApi\Observability\RequestTracerInterface;
use Tomaj\NetteApi\Observability\StepMiddleware;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Input\RequestInput;
use Tomaj\NetteApi\Params\PathValues;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Psr\RecordingHttpResponse;
use Tomaj\NetteApi\RateLimit\RateLimitStage;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tomaj\NetteApi\Tracy\ApiPanel;

final class ApiPresenter implements IPresenter
{
    /**
     * Start of the error for the renamed 'auto' CORS mode, shared with NetteApiExtension
     *
     * @internal
     */
    public const string AUTO_RENAMED = "The CORS mode 'auto' was renamed to 'reflect-unsafe' in 4.0. It is unsafe: it sends the origin of the Referer header back in Access-Control-Allow-Origin with Access-Control-Allow-Credentials: true, so any website can make requests with the user's cookies and read the responses. ";

    /**
     * Headers masked in the API log by default and by setMaskedLogHeaders() without arguments
     */
    public const array DEFAULT_MASKED_LOG_HEADERS = LogMasking::DEFAULT_HEADERS;

    /**
     * Header name patterns masked in the API log by default and by setMaskedLogHeaderPatterns() without arguments
     */
    public const array DEFAULT_MASKED_LOG_HEADER_PATTERNS = LogMasking::DEFAULT_HEADER_PATTERNS;

    /**
     * Query parameters masked in the logged URI by default and by setMaskedLogQueryParams() without arguments
     */
    public const array DEFAULT_MASKED_LOG_QUERY_PARAMS = LogMasking::DEFAULT_QUERY_PARAMS;

    public const string MASKED_LOG_HEADER_VALUE = LogValueMasker::MASK;

    #[Inject]
    public ApiDecider $apiDecider;

    #[Inject]
    public Response $response;

    #[Inject]
    public Container $context;

    #[Inject]
    public ConfiguratorInterface $outputConfigurator;

    #[Inject]
    public ErrorHandlerInterface $errorHandler;

    /**
     * CORS header settings
     *
     * Available values:
     *   'off'   - no CORS header (the default), use setCorsAllowedOrigins() or setCorsOriginValidator() to allow browsers on other origins
     *   'reflect-unsafe' - UNSAFE: sends back the origin of the Referer header with
     *             Access-Control-Allow-Credentials: true and Vary: Origin, Referer, so ANY website can read responses with the user's cookies
     *             (the 'auto' mode of 3.x), use setCorsAllowedOrigins() instead
     *   '*'     - Access-Control-Allow-Origin: *, for public APIs called without cookies
     *   other   - one origin sent as Access-Control-Allow-Origin, for example 'https://app.example.com'
     */
    protected string $corsHeader = 'off';

    /** setCorsAllowedOrigins() or setCorsOriginValidator() */
    private ?CorsOriginPolicy $corsAllowlist = null;

    private ?LogMasking $logMasking = null;

    private ?ApiPanel $debugPanel = null;

    private ?CachingConfig $caching = null;

    private ?RequestIdResolver $requestIds = null;

    private ?MetricsCollectorInterface $metrics = null;

    private ?RequestTracerInterface $tracer = null;

    /** @var list<MiddlewareInterface> */
    private array $middlewares = [];

    private bool $goneAfterSunset = false;

    private ?ClockInterface $clock = null;

    /** @var (\Closure(): ?IdempotencyStorageInterface)|null */
    private ?\Closure $idempotencyStorage = null;

    private ?RecordingHttpResponse $recording = null;

    /** @var (\Closure(Api): Api)|null */
    private ?\Closure $endpoint = null;

    /**
     * Set cors header
     *
     * See description to property $corsHeader for valid inputs
     */
    public function setCorsHeader(CorsMode|string $corsHeader): void
    {
        $corsHeader = $corsHeader instanceof CorsMode ? $corsHeader->value : $corsHeader;
        if (strtolower($corsHeader) === 'auto') {
            throw new \InvalidArgumentException(self::AUTO_RENAMED . "Safe replacement: setCorsAllowedOrigins(['https://app.example.com'], true) listing the origins that call the API; pass true only when the browser sends cookies or uses withCredentials. To keep the old behaviour anyway, use setCorsHeader(CorsMode::ReflectUnsafe) or setCorsHeader('reflect-unsafe'). See UPGRADE-4.0.md.");
        }
        if (CorsMode::tryFrom($corsHeader) === null && !CorsOriginAllowlist::isOrigin($corsHeader)) {
            throw new \InvalidArgumentException(sprintf(
                "setCorsHeader('%s'): the value is neither a CORS mode nor an origin, it would be sent as Access-Control-Allow-Origin and no browser would accept it. Use 'off', '*', 'reflect-unsafe' (or a CorsMode case), or one origin in the form scheme://host[:port] without a path or trailing slash, for example setCorsHeader('https://app.example.com'); for more origins use setCorsAllowedOrigins().",
                $corsHeader,
            ));
        }
        $this->corsHeader = $corsHeader;
    }

    /**
     * Allow CORS only for the listed origins (compared with the request Origin header).
     *
     * When set, it takes precedence over setCorsHeader().
     *
     * @param string[] $origins e.g. ['https://app.example.com', 'http://localhost:3000']
     * @param bool $allowCredentials send Access-Control-Allow-Credentials: true for allowed origins
     */
    public function setCorsAllowedOrigins(array $origins, bool $allowCredentials = false): void
    {
        $this->checkCorsPolicyConflict(CorsOriginAllowlist::class);
        $this->corsAllowlist = new CorsOriginAllowlist($origins, $allowCredentials);
    }

    /**
     * Allow CORS for origins accepted by a validator called on each request with the request Origin header,
     * for origins not known in advance (for example customer domains stored in a database).
     *
     * The validator gets only an origin in the form scheme://host[:port] and must return a bool; an allowed origin
     * is reflected in Access-Control-Allow-Origin with Vary: Origin. When set, it takes precedence over setCorsHeader().
     *
     * @param CorsOriginValidatorInterface|callable(string): bool $validator
     * @param bool $allowCredentials send Access-Control-Allow-Credentials: true for allowed origins
     */
    public function setCorsOriginValidator(mixed $validator, bool $allowCredentials = false): void
    {
        $this->checkCorsPolicyConflict(CorsOriginCallback::class);
        $this->corsAllowlist = new CorsOriginCallback($validator, $allowCredentials);
    }

    /**
     * @param class-string<CorsOriginPolicy> $policy
     */
    private function checkCorsPolicyConflict(string $policy): void
    {
        if ($this->corsAllowlist !== null && !$this->corsAllowlist instanceof $policy) {
            throw new \LogicException('setCorsAllowedOrigins() and setCorsOriginValidator() are both called, but only one of them can decide which origins are allowed. Keep one: list fixed origins with setCorsAllowedOrigins(), or check them in the validator, for example fn (string $origin): bool => in_array($origin, $fixedOrigins, true) || $this->isCustomerDomain($origin).');
        }
    }

    /**
     * Replace the names of request headers masked before they are passed to ApiLoggerInterface.
     *
     * Masking is on by default with DEFAULT_MASKED_LOG_HEADERS and DEFAULT_MASKED_LOG_HEADER_PATTERNS; the header names of
     * registered HeaderApiKeyAuthentication are always added. Names are case-insensitive. The patterns stay; an empty list
     * turns header masking off, including the patterns and the authorization names.
     *
     * @param string[] $headers
     */
    public function setMaskedLogHeaders(array $headers = self::DEFAULT_MASKED_LOG_HEADERS): void
    {
        $this->logMasking()->setHeaders($headers, __FUNCTION__);
    }

    public function addMaskedLogHeader(string $header): void
    {
        $this->logMasking()->addHeader($header, __FUNCTION__);
    }

    /**
     * @throws \InvalidArgumentException when the header is not in the list
     */
    public function removeMaskedLogHeader(string $header): void
    {
        $this->logMasking()->removeHeader($header, __FUNCTION__);
    }

    /**
     * @return list<string>
     */
    public function getMaskedLogHeaders(): array
    {
        return $this->logMasking()->getHeaders();
    }

    /**
     * Replace the header name patterns masked in the API log, * stands for any characters: *token*, x-auth-*.
     * An empty list removes only the patterns.
     *
     * @param string[] $patterns
     */
    public function setMaskedLogHeaderPatterns(array $patterns = self::DEFAULT_MASKED_LOG_HEADER_PATTERNS): void
    {
        $this->logMasking()->setHeaderPatterns($patterns, __FUNCTION__);
    }

    public function addMaskedLogHeaderPattern(string $pattern): void
    {
        $this->logMasking()->addHeaderPattern($pattern, __FUNCTION__);
    }

    /**
     * @throws \InvalidArgumentException when the pattern is not in the list
     */
    public function removeMaskedLogHeaderPattern(string $pattern): void
    {
        $this->logMasking()->removeHeaderPattern($pattern, __FUNCTION__);
    }

    /**
     * @return list<string>
     */
    public function getMaskedLogHeaderPatterns(): array
    {
        return $this->logMasking()->getHeaderPatterns();
    }

    /**
     * Replace the names of query parameters whose values are masked in the logged URI.
     *
     * Masking is on by default with DEFAULT_MASKED_LOG_QUERY_PARAMS; the parameter names of registered
     * QueryApiKeyAuthentication are always added. Names are case-insensitive and also match name[] and name[key].
     * An empty list turns query masking off, including the authorization names.
     *
     * @param string[] $params
     */
    public function setMaskedLogQueryParams(array $params = self::DEFAULT_MASKED_LOG_QUERY_PARAMS): void
    {
        $this->logMasking()->setQueryParams($params, __FUNCTION__);
    }

    public function addMaskedLogQueryParam(string $param): void
    {
        $this->logMasking()->addQueryParam($param, __FUNCTION__);
    }

    /**
     * @throws \InvalidArgumentException when the parameter is not in the list
     */
    public function removeMaskedLogQueryParam(string $param): void
    {
        $this->logMasking()->removeQueryParam($param, __FUNCTION__);
    }

    /**
     * @return list<string>
     */
    public function getMaskedLogQueryParams(): array
    {
        return $this->logMasking()->getQueryParams();
    }

    /**
     * How masked values are written: LogMaskMode::Full (***, the default), Partial, Hash or Omit, or your own masker
     */
    public function setLogMasking(LogMaskMode|LogValueMaskerInterface $masking): void
    {
        $this->logMasking()->setMasker($masking instanceof LogMaskMode ? new LogValueMasker($masking) : $masking);
    }

    public function getLogMasking(): LogValueMaskerInterface
    {
        return $this->logMasking()->getMasker();
    }

    private function logMasking(): LogMasking
    {
        return $this->logMasking ??= new LogMasking();
    }

    /** The default Cache-Control and automatic ETags, api: caching: in the DI extension */
    public function setCaching(CachingConfig $caching): void
    {
        $this->caching = $caching;
    }

    /**
     * Shows each request in the Tracy panel while Tracy runs in debug mode; the DI extension calls it for api.debug.panel
     */
    public function setDebugPanel(ApiPanel $panel): void
    {
        $this->debugPanel = $panel;
    }

    /**
     * The header the request ID is read from and sent in, X-Request-Id by default; api.observability.requestId.header in neon.
     * A valid traceparent header and a new UUIDv7 are the other sources of the ID, in this order.
     */
    public function setRequestIdResolver(RequestIdResolver $resolver): void
    {
        $this->requestIds = $resolver;
    }

    /**
     * Receives a record of every request after it was answered; api.observability.metrics in neon
     */
    public function setMetricsCollector(MetricsCollectorInterface $metrics): void
    {
        $this->metrics = $metrics;
    }

    /**
     * Starts a span for every request, with a child span for each step of the pipeline; api.observability.tracing in neon
     */
    public function setRequestTracer(RequestTracerInterface $tracer): void
    {
        $this->tracer = $tracer;
    }

    /**
     * For Testing\ApiTester: the status and the headers go to $response in place of the Nette response, which sends them
     * with header(), and $endpoint sees the endpoint of the request and returns the one that runs
     *
     * @internal
     * @param \Closure(Api): Api $endpoint
     */
    public function record(RecordingHttpResponse $response, \Closure $endpoint): void
    {
        $this->recording = $response;
        $this->endpoint = $endpoint;
    }

    /**
     * Adds a PSR-15 middleware for every endpoint. It runs after CORS and the endpoint lookup, in the order of the calls,
     * and before the middlewares of the version and of the endpoint.
     */
    public function addMiddleware(MiddlewareInterface $middleware): void
    {
        $this->middlewares[] = $middleware;
    }

    /**
     * Answers 410 Gone to an endpoint from its sunset date on, instead of calling it. Off by default: the Sunset header only announces the date.
     * The headers of the deprecation are sent either way. api.deprecation.gone sets it from neon.
     *
     * @param ClockInterface|null $clock the current time, for tests
     */
    public function setGoneAfterSunset(bool $gone = true, ?ClockInterface $clock = null): void
    {
        $this->goneAfterSunset = $gone;
        $this->clock = $clock;
    }

    /**
     * The storage of the idempotency keys, used by the endpoints that have an IdempotencyPolicy. Without this call the presenter
     * takes the IdempotencyStorageInterface service of the container.
     *
     * @param IdempotencyStorageInterface|\Closure(): IdempotencyStorageInterface $storage a closure creates the storage on the first request with an Idempotency-Key header
     */
    public function setIdempotencyStorage(IdempotencyStorageInterface|\Closure $storage): void
    {
        $this->idempotencyStorage = $storage instanceof \Closure ? $storage : static fn (): IdempotencyStorageInterface => $storage;
    }

    #[\Override]
    public function run(Request $request): IResponse
    {
        RequestInput::reset();
        PathValues::reset();

        $httpRequest = $this->context->getByType(IRequest::class, false);
        $httpRequest = $httpRequest instanceof IRequest ? $httpRequest : $this->requestFromGlobals($request);
        $bridge = new HttpBridge($httpRequest, $this->response);

        // read only by a limiter that needs it, an error of the detector must not fail the others;
        // read once per request, both stages of the rate limits and the request log get the same address
        $ipRead = false;
        $ipValue = null;
        $ip = function () use (&$ipRead, &$ipValue): ?string {
            if (!$ipRead) {
                $ipValue = $this->context->getByType(IpDetectorInterface::class, false)?->getRequestIp();
                $ipRead = true;
            }
            return $ipValue;
        };

        $psrRequest = $bridge->request($_SERVER)
            ->withAttribute(HttpBridge::ATTRIBUTE, $bridge)
            ->withAttribute(RequestAttributes::APPLICATION_REQUEST, $request)
            ->withAttribute(RequestAttributes::STARTED, microtime(true))
            ->withAttribute(RequestAttributes::IP, $ip);

        $requestIds = $this->requestIds ??= new RequestIdResolver();
        $requestId = $requestIds->resolve($psrRequest);
        $psrRequest = $psrRequest->withAttribute(RequestAttributes::REQUEST_ID, $requestId);
        // the error handlers and the log of the library have no request, they read the ID from here; it stays until the
        // metrics and the trace are finished, because their failures are logged too
        CurrentRequestId::set($requestId);
        try {
            $observation = $this->observe($psrRequest, $requestId);
            if ($observation !== null) {
                $psrRequest = $psrRequest->withAttribute(RequestAttributes::OBSERVATION, $observation);
            }

            $trace = $this->debugPanel?->start($psrRequest, $this->logMasking(), $this->apiDecider->getAuthorizations(...));
            if ($trace !== null) {
                $psrRequest = $psrRequest->withAttribute(RequestAttributes::TRACE, $trace);
            }

            try {
                $psrResponse = $this->pipeline($request)->handle($psrRequest);
            } catch (\Throwable $throwable) {
                // nobody answers this one, Nette does: its error page is a 500 that the metrics and the trace have to know
                $observation?->failed($throwable);
                $observation?->finish(Response::S500_INTERNAL_SERVER_ERROR);
                throw $throwable;
            }
            $psrResponse = $psrResponse->withHeader($requestIds->header(), $requestId);

            // output to nette
            $output = $this->recording ?? $this->response;
            $output->setCode($psrResponse->getStatusCode());
            $result = $bridge->toNette($psrResponse, $output);
            $trace?->finish($psrResponse, $output->getHeaders(), $result);
            $observation?->finish($psrResponse->getStatusCode());

            return $result;
        } finally {
            CurrentRequestId::set(null);
        }
    }

    /**
     * A stage is a step up to the call of the next one; the stages that log or answer after the call have no step of their own
     *
     * @param non-empty-string $name
     */
    private function step(string $name, MiddlewareInterface $stage): MiddlewareInterface
    {
        return $this->metrics !== null || $this->tracer !== null ? new StepMiddleware($name, $stage) : $stage;
    }

    /**
     * Null when neither metrics nor traces are on, so a request without them pays nothing. A tracer that fails
     * leaves the request without a span.
     */
    private function observe(ServerRequestInterface $request, string $requestId): ?Observation
    {
        if ($this->metrics === null && $this->tracer === null) {
            return null;
        }

        $span = null;
        try {
            $span = $this->tracer?->start($request, $requestId);
        } catch (\Throwable $throwable) {
            SafeLog::write($throwable, SafeLog::EXCEPTION, context: 'The trace of the request failed to start: ');
        }

        return new Observation($request, $requestId, $this->metrics, $span);
    }

    /**
     * Only a container without the Nette HTTP request service gets here, such as a test setup. Globals that Nette cannot read
     * (a REQUEST_URI that is not a string) must not stop the pipeline: the log of such a request has an empty URI.
     */
    private function requestFromGlobals(Request $request): IRequest
    {
        try {
            return new RequestFactory()->fromGlobals();
        } catch (\TypeError) {
            return new \Nette\Http\Request(new UrlScript('http://localhost/'), method: $request->getMethod() ?? 'GET');
        }
    }

    /**
     * CORS, the endpoint lookup, the deprecation headers (410 after the sunset date when gone is on), the middlewares of the project, the rate limit before the authorization, the params,
     * the authorization, the rate limit after it, the answer to invalid input (400, not logged as in 3.x), the log, the answer to a repeated request
     * that has an Idempotency-Key, the conditional request (304, 412), and last the answer to a params error (415, 500), the handler and the output check.
     */
    private function pipeline(Request $request): RequestHandlerInterface
    {
        $stages = [
            $this->step('rate_limit', new RateLimitMiddleware($this->errorHandler, stage: RateLimitStage::BeforeAuthorization)),
            $this->step('params', new ParamsMiddleware()),
            $this->step('authorization', new AuthorizationMiddleware($this->errorHandler)),
            $this->step('rate_limit', new RateLimitMiddleware($this->errorHandler, stage: RateLimitStage::AfterAuthorization)),
            new InputErrorMiddleware($this->errorHandler),
            new LoggingMiddleware(
                fn (): ?ApiLoggerInterface => $this->context->findByType(ApiLoggerInterface::class) ? $this->context->getByType(ApiLoggerInterface::class) : null,
                $this->logMasking(),
                $this->apiDecider->getAuthorizations(...),
                fn (): IpDetectorInterface => $this->context->getByType(IpDetectorInterface::class),
            ),
            // around the conditional request: the response it keeps has the Cache-Control of api: caching:, as it is sent
            $this->step('idempotency', new IdempotencyMiddleware(
                $this->errorHandler,
                $this->idempotencyStorage ?? fn (): ?IdempotencyStorageInterface => $this->context->getByType(IdempotencyStorageInterface::class, false),
            )),
            // inside the log, so it has the status that is sent
            $this->step('conditional_request', new ConditionalRequestMiddleware($this->errorHandler, $this->caching ?? new CachingConfig())),
        ];

        $lookup = new EndpointLookup(
            function (ServerRequestInterface $psrRequest) use ($request): Api {
                $api = $this->getApi($request);
                $api = $this->endpoint === null ? $api : ($this->endpoint)($api);
                RequestTrace::of($psrRequest)?->endpoint($api, $this->apiDecider->getEndpoints(...));
                Observation::of($psrRequest)?->route($api);
                return $api;
            },
            $this->middlewares,
            $this->apiDecider->getVersionMiddlewares(...),
            $stages,
            $this->step('deprecation', new DeprecationMiddleware($this->errorHandler, $this->goneAfterSunset, $this->clock)),
            new ApiRequestHandler($this->errorHandler, $this->outputConfigurator),
        );

        return new Dispatcher([new CorsMiddleware($this->corsHeader, $this->corsAllowlist)], $lookup);
    }

    private function getApi(Request $request): Api
    {
        $method = $request->getMethod() ?? '';
        $version = TypeHelper::toString($request->getParameter('version'));
        $package = TypeHelper::toString($request->getParameter('package'));
        $apiAction = $request->getParameter('apiAction') === null ? null : TypeHelper::toString($request->getParameter('apiAction'));
        $params = $request->getParameter('params') === null ? null : TypeHelper::toString($request->getParameter('params'));

        $api = $this->findApi($method, $version, $package, $apiAction, $params);
        if ($method === 'HEAD' && $api->getHandler() instanceof DefaultHandler) {
            // HEAD asks for the headers of GET (RFC 9110), PHP leaves the body out; a HEAD endpoint of its own wins
            $get = $this->findApi('GET', $version, $package, $apiAction, $params);
            return $get->getHandler() instanceof DefaultHandler ? $api : $get;
        }

        return $api;
    }

    private function findApi(string $method, string $version, string $package, ?string $apiAction, ?string $params): Api
    {

        // segments after the action are swallowed by the route's <params>: a static endpoint for the shorter URL must not
        // answer them when a URL template matches the whole path, for example users/me/detail with users/{id}/detail
        $extraSegments = $params !== null && $params !== '';
        if ($extraSegments && $this->paramsFromQuery($params)) {
            // a route without <params> fills it from the query string; ?params=detail must not route to another endpoint
            $params = null;
            $extraSegments = false;
        }
        if ($extraSegments) {
            $templated = $this->matchPath($method, $version, $package, $apiAction, $params);
            if ($templated !== null) {
                return $templated;
            }
        }

        $api = $this->apiDecider->getApi($method, $version, $package, $apiAction);
        if (str_contains($api->getEndpoint()->getUrl(), '{')) {
            // getApi() found a template by its literal URL, so the request holds "{id}" as a value; it is matched as one
            $api = new Api(new EndpointIdentifier($method, $version, $package, $apiAction), new DefaultHandler(), new NoAuthorization());
        }
        if (!$extraSegments && $api->getHandler() instanceof DefaultHandler) {
            // a static endpoint wins; only then are the URL templates of the endpoints tried
            return $this->matchPath($method, $version, $package, $apiAction, $params) ?? $api;
        }

        return $api;
    }

    private function paramsFromQuery(string $params): bool
    {
        $httpRequest = $this->context->getByType(IRequest::class, false);
        return $httpRequest instanceof IRequest
            && $httpRequest->getQuery('params') === $params
            && !str_ends_with(rawurldecode($httpRequest->getUrl()->getPath()), '/' . $params);
    }

    private function matchPath(string $method, string $version, string $package, ?string $apiAction, ?string $params): ?Api
    {
        // the router decodes the path, so an encoded slash (%2F) inside a value would split it into two segments
        $httpRequest = $this->context->getByType(IRequest::class, false);
        if ($httpRequest instanceof IRequest && stripos($httpRequest->getUrl()->getPath(), '%2F') !== false) {
            return null;
        }

        return $this->apiDecider->matchPath($method, $version, $package, $apiAction, $params);
    }
}
