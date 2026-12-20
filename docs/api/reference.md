---
title: Reference
description: Every public class and interface of Nette API by namespace, with a one line description and a link to the guide page.
---

# Reference

All classes live under `Tomaj\NetteApi`.

## Core

| Class | What it does | Guide |
| --- | --- | --- |
| `ApiDecider` | registry of endpoints: `addApi()`, `getApi()`, `matchPath()`, `getApis()`, `getEndpoints()`, `enableGlobalPreflight()` | [Architecture](/guide/architecture) |
| `Api` | one registered endpoint: endpoint, handler, authorization, rate limit | [Architecture](/guide/architecture) |
| `ApiHolder` | used inside `ApiDecider`: how it stores an endpoint before its handler is created; the handler can still be a class or service name | [ApiDecider](/guide/api-decider#three-ways-to-pass-a-handler) |
| `EndpointIdentifier` / `EndpointInterface` | method, version, package, action | [Handlers](/guide/handlers#registering-a-handler) |
| `Presenters\ApiPresenter` | runs a request step by step | [ApiPresenter pipeline](/guide/presenter) |
| `DI\NetteApiExtension` | registers the services and endpoints from the `api:` neon section (4.0.0) | [DI extension](/guide/di-extension) |
| `Attribute\Get`, `Post`, `Put`, `Patch`, `Delete`, `Endpoint` | endpoint attributes on a handler class (4.0.0) | [Attribute endpoints](/guide/attributes) |
| `Attribute\Authorization`, `Attribute\RateLimit` | authorization and rate limit of the attribute endpoints of a class (4.0.0) | [Attribute endpoints](/guide/attributes#authorization-and-rate-limit) |
| `Attribute\DeprecatedEndpoint`, `Deprecation\Deprecation` | the announced end of the endpoints of a class, and its value for `addApi()` (4.0.0) | [Deprecation](/guide/deprecation) |
| `Attribute\Authorize` | a role or ACL rule of `nette/security` for the endpoints of a handler class, repeatable (4.0.0) | [Roles and ACL](/guide/nette-security#the-rules) |
| `Attribute\Idempotent` | the idempotency key of the attribute endpoints of a class (4.0.0) | [Attribute endpoints](/guide/attributes#idempotency) |
| `Console\OpenApiExportCommand` | the `api:openapi:export` command, needs `symfony/console` (4.0.0) | [OpenAPI export and CI check](/guide/openapi-export) |
| `OpenApi\OpenApiExporter` | builds the OpenAPI document outside of a request (4.0.0) | [OpenAPI export and CI check](/guide/openapi-export) |
| `DI\EndpointDefinition` | one endpoint for `NetteApiExtension::addEndpoint()` from another extension (4.0.0) | [DI extension](/guide/di-extension#can-another-extension-add-endpoints) |
| `Attribute\Route` | the base of the endpoint attributes above; you do not use it directly (4.0.0) | [Attribute endpoints](/guide/attributes) |
| `Presenters\CorsMode` (enum) | `Any`, `Off`, `ReflectUnsafe` for `ApiPresenter::setCorsHeader()` (4.0.0) | [CORS](/guide/cors) |

## Handlers

| Class | What it does | Guide |
| --- | --- | --- |
| `Handlers\ApiHandlerInterface`, `BaseHandler`, `TypedHandler` | your endpoints; `TypedHandler` takes a DTO | [Handlers](/guide/handlers), [Typed input](/guide/typed-input) |
| `Handlers\OpenApiHandler` | OpenAPI 3.0 document | [OpenAPI](/guide/openapi) |
| `Handlers\ScalarHandler`, `RedocHandler` | HTML page that shows the OpenAPI document in Scalar or Redoc (4.0.0) | [API docs UI](/guide/api-docs-ui) |
| `Handlers\ApiListingHandler` | JSON list of the endpoints in its own version | [Handlers](/guide/handlers#handlers-that-ship-with-the-library) |
| `Handlers\AlwaysOkHandler`, `EchoHandler` | health check and test endpoints | [Handlers](/guide/handlers#handlers-that-ship-with-the-library) |
| `Handlers\DefaultHandler` | `404 Unknown api endpoint` | [Architecture](/guide/architecture) |
| `Handlers\CorsPreflightHandler`, `CorsPreflightHandlerInterface` | answers `OPTIONS` | [CORS](/guide/cors#preflight-requests) |

## Params and validation

| Class | What it does | Guide |
| --- | --- | --- |
| `Params\GetInputParam`, `PostInputParam`, `PutInputParam`, `PathInputParam`, `HeaderInputParam`, `BodyInputParam`, `CookieInputParam`, `FileInputParam`, `RawInputParam`, `JsonInputParam` | one input each | [Params](/guide/params) |
| `Params\InputParam`, `ParamInterface`, `ParamsProcessor`, `ParamType` (enum) | the base class, the processing and the kind of a param | [Params](/guide/params) |
| `Validation\InputValidator`, `JsonSchemaValidator`, `InputType` (enum) | value checks | [Params](/guide/params#types) |
| `ValidationResult\ValidationResult`, `ValidationResultInterface` | the result of a check | [Params](/guide/params) |

## Typed input (4.0.0)

| Class | What it does | Guide |
| --- | --- | --- |
| `Input\Query`, `Path`, `Header`, `Body`, `File` | attributes that say where a DTO property is read from | [Typed input](/guide/typed-input#source-attributes) |
| `Input\Consumes`, `Input\FileUpload` | restricts the accepted body media types; the typed upload value | [Body, files and content types](/guide/typed-input-body) |
| `Input\Cast`, `CasterInterface`, `OpenApiCasterInterface`, `CastException` | a custom conversion of one property | [Conversion](/guide/typed-input-conversion#custom-conversions-with-cast) |
| `Input\DateFormat`, `UnixTimestamp`, `Split` | built-in casters | [Conversion](/guide/typed-input-conversion#built-in-casters-and-a-czech-date) |
| `Validation\Range`, `Length`, `Pattern`, `Email` | built-in constraints | [Constraints](/guide/typed-input-conversion#constraints) |
| `Validation\ConstraintInterface`, `ConstraintContext` | your own constraints | [Custom constraints](/guide/typed-input-conversion#custom-constraints) |
| `Params\MappedInputParam` | the `InputParam` generated for one DTO property | [Typed input](/guide/typed-input) |

The other classes of the `Input` namespace are the machinery behind these (compiler, mapper, metadata, schema and conversion helpers). They are not listed and are not meant to be extended or called directly.

## Responses and outputs

| Class | What it does | Guide |
| --- | --- | --- |
| `Response\ResponseInterface` | what every response implements | [Outputs](/guide/outputs#responses) |
| `Response\JsonApiResponse`, `TextApiResponse`, `XmlApiResponse`, `HtmlApiResponse`, `RedirectResponse` | what `handle()` returns | [Outputs](/guide/outputs#responses) |
| `Response\CacheableResponseInterface`, the `CacheableResponse` trait | a response with an ETag, `Last-Modified` and `Cache-Control`, 4.0.0 | [Caching](/guide/caching) |
| `Response\NotModifiedResponse`, `PreconditionFailedResponse` | the `304` of `notModified()` and the marker of `preconditionFailed()`, answered with the error handler's `412`, 4.0.0 | [Caching](/guide/caching) |
| `Caching\CacheControl`, `CachingConfig` | the `Cache-Control` value and the `api: caching:` settings, 4.0.0 | [Caching](/guide/caching) |
| `Output\JsonOutput`, `RedirectOutput`, `AbstractOutput`, `OutputInterface` | declared outputs | [Outputs](/guide/outputs#outputs) |
| `Output\Configurator\ConfiguratorInterface`, `EnvConfigurator`, `QueryConfigurator`, `DebuggerConfigurator` | when to check outputs and show details | [Outputs](/guide/outputs#when-outputs-are-validated) |
| `Error\ErrorHandlerInterface`, `DefaultErrorHandler` | error responses | [Error handling](/guide/errors) |
| `Error\GoneErrorHandlerInterface` | words the `410` of an endpoint after its sunset date (4.0.0) | [Deprecation](/guide/deprecation) |
| `Error\ProblemDetailsErrorHandler`, `NegotiatingErrorHandler`, `ProblemDetails`, `Response\ProblemDetailsResponse` | RFC 9457 errors, 4.0.0 | [Problem Details](/guide/problem-details) |
| `Error\IdempotencyErrorHandlerInterface`, `DefaultIdempotencyErrorHandler` | the `409` and `422` of an idempotency key, for your own error handler (4.0.0) | [Idempotency keys](/guide/idempotency#errors) |
| `Pagination\OffsetPagination`, `CursorPagination`, `PaginationConfig` | page and cursor params, signed cursors, the `api: pagination:` settings, 4.0.0 | [Pagination](/guide/pagination) |
| `Pagination\PaginatedResponse`, `PaginatedOutput`, `PaginationKeys`, `PaginationLinks` | the `data`, `meta` and `links` response, its OpenAPI output, key names and `Link` header, 4.0.0 | [Pagination](/guide/pagination) |
| `Pagination\InvalidPaginationException` | a wrong `page`, `limit` or `cursor`, answered with `400`, 4.0.0 | [Pagination](/guide/pagination) |

## Security

| Class | What it does | Guide |
| --- | --- | --- |
| `Authorization\NoAuthorization`, `BearerTokenAuthorization`, `HeaderApiKeyAuthentication`, `QueryApiKeyAuthentication`, `CookieApiKeyAuthentication`, `BasicAuthentication` | built-in authorization | [Authorization](/guide/authorization) |
| `Authorization\ApiAuthorizationInterface`, `TokenAuthorization` | your own | [Authorization](/guide/authorization#your-own-authorization) |
| `Authorization\AclAuthorization`, `NetteUserAuthorization` | role and ACL rules added to another authorization, and the user logged in to `Nette\Security\User`; need `nette/security` (4.0.0) | [Roles and ACL](/guide/nette-security) |
| `Authorization\IdentityAuthorizationInterface`, `IdentityResolverInterface` | an authorization that knows the `Nette\Security\IIdentity` of the caller, and who a token belongs to (4.0.0) | [Roles and ACL](/guide/nette-security#who-is-the-caller) |
| `Authorization\AuthorizationForbiddenInterface` | an authorization that answers `403` for a caller it knows and does not allow (4.0.0) | [Roles and ACL](/guide/nette-security#_403-without-nette-security) |
| `Misc\TokenRepositoryInterface`, `StaticTokenRepository` | tokens and their IPs | [Authorization](/guide/authorization#tokens-and-ip-restrictions) |
| `Misc\IpDetectorInterface`, `IpDetector`, `StaticIpDetector` | the client IP | [Authorization](/guide/authorization#tokens-and-ip-restrictions) |
| `RateLimit\RateLimiterInterface`, `RateLimitResult`, `RateLimitContext`, `RateLimitStage` (enum), `FixedWindowLimiter`, `SlidingWindowLimiter`, `TokenBucketLimiter`, `AlgorithmLimiter`, `StorageRateLimiter`, `RateLimiterChain`, `NoRateLimit` | the limiters and what they get and return (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Algorithm\RateLimitAlgorithmInterface`, `RedisScriptAlgorithmInterface`, `FixedWindow`, `SlidingWindow`, `TokenBucket`, `RateLimit\RateLimitAlgorithm` (enum) | the algorithms, and the interface for your own (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Storage\RateLimitStorageInterface`, `KeyValueStorage`, `InMemoryStorage`, `NetteCacheStorage`, `RedisStorage`, `LazyStorage`, `AlgorithmStep`, `StorageResult`, `RateLimitStorageException`, `Redis\RedisClientInterface`, `PhpRedisClient`, `PredisClient` | where the counters are kept, with the Redis clients (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Key\RateLimitKeyInterface`, `IpKey`, `IdentityKey`, `EndpointKey`, `CompositeKey`, `RateLimitKeys` | whose quota a request uses (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Interval`, `SystemClock`, `Authorization\AuthorizationIdentityInterface` | interval parsing, the clock of the limiters and the identity of a caller (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `Idempotency\IdempotencyPolicy`, `IdempotencyStorageInterface`, `IdempotencyRecord`, `StoredResponse`, `IdempotencyStorageException`, `Storage\NetteCacheIdempotencyStorage`, `RedisIdempotencyStorage`, `InMemoryIdempotencyStorage` | how an endpoint answers a repeated `Idempotency-Key`, and where the first responses are kept (4.0.0) | [Idempotency keys](/guide/idempotency) |
| `Observability\MetricsCollectorInterface`, `InMemoryMetricsCollector`, `RequestMetrics`, `RequestIdResolver`, `RequestTracerInterface`, `RequestSpanInterface`, `OpenTelemetry\OpenTelemetryTracer`, `Prometheus\PrometheusMetricsCollector`, `MetricsHandler`, `MetricsResponse` | request IDs, the metrics collector with its Prometheus adapter and the endpoint that serves them, the tracer with its OpenTelemetry adapter (4.0.0) | [Observability](/guide/observability) |
| `Exception\InvalidTokenException` | thrown by a token repository for a token that is not valid | [Authorization](/guide/authorization#tokens-and-ip-restrictions) |
| `RateLimit\RateLimitInterface` (deprecated), `LegacyRateLimitAdapter`, `RateLimitResponse` | the 3.x rate limit; `RateLimitInterface` and its adapter are removed in 5.0 | [Rate limiting](/guide/rate-limit) |

## Logging, links and console

| Class | What it does | Guide |
| --- | --- | --- |
| `Logger\ApiLoggerInterface` | request log | [Logging](/guide/logging) |
| `Logger\LogMasking`, `LogMaskMode` (enum), `LogValueMasker`, `LogValueMaskerInterface` | which headers and query parameters are masked in the log and how (4.0.0) | [Logging](/guide/logging#masking) |
| `Link\ApiLink`, `ApiLinkExtension`, `ApiLinkNode` | URLs and the `{apiLink}` tag | [Links](/guide/links) |
| `Component\ApiListingControl`, `ApiConsoleControl`, `ApiConsoleFormFactoryInterface`, `DefaultApiConsoleFormFactory` | web console | [Web console](/guide/console) |
| `Misc\ConsoleRequest`, `ConsoleResponse` | the console's cURL request | [Web console](/guide/console) |
| `Misc\CorsOriginValidatorInterface` | decides at request time which origins may call the API (4.0.0) | [CORS](/guide/cors#dynamic-origins) |
| `Misc\CorsOriginAllowlist` | internal (`@internal`), used by `setCorsAllowedOrigins()`; may change | [CORS](/guide/cors#allowed-origins) |
| `Misc\OpenApiTransform` | helpers for OpenAPI | [OpenAPI](/guide/openapi) |
| `OpenApi\SpecBuilder`, `PathBuilder`, `ParameterBuilder`, `RequestBodyBuilder`, `ResponseBuilder`, `SecuritySchemeBuilder`, their `*Interface`s, `SchemaRegistry` and `EndpointFilter` | the parts that build the OpenAPI document; replace one to change it | [OpenAPI](/guide/openapi) |
| `Tracy\ApiPanel` | the Tracy panel of the API request, needs `tracy/tracy` (4.0.0) | [Debugging with Tracy](/guide/tracy-panel) |
| `Trace\RequestTrace` | what happened to one request in the pipeline, filled only for the panel (4.0.0) | [Debugging with Tracy](/guide/tracy-panel) |
| `OpenApi\IdempotencyResponseBuilderInterface` | for an own response builder: the `409`, `422` and `Idempotent-Replayed` of an idempotent endpoint (4.0.0) | [Idempotency keys](/guide/idempotency#openapi) |

The classes `Caching\ETag`, `HttpDate`, `Preconditions`, `Output\CachingHeaders`, `OpenApi\CachingBuilder`, `DI\AttributeDiscovery`, `ConfigSchema`, `EndpointCollector`, `Error\GoneResponse`, `Hint`, `LoggingConfig`, `Misc\CorsOriginCallback`, `CorsOriginPolicy`, `SafeLog`, `TypeHelper`, `Pagination\PaginationLimits`, `Observability\CurrentRequestId`, `Observation`, `StepMiddleware`, `OpenTelemetry\OpenTelemetrySpan`, `Params\SapiInput`, `RateLimit\AutowiredRateLimit`, `Testing\ActingAs`, `RecordingErrorHandler`, `TestContainer` and `TestHttpRequest` are `@internal`: they may change in any release and are not listed above.

## Middlewares (PSR-15, 4.0.0)

| Class | What it does | Guide |
| --- | --- | --- |
| `Middleware\CorsMiddleware` | the CORS headers of every response, registered first by `ApiPresenter` | [CORS](/guide/cors) |
| `Middleware\DeprecationMiddleware` | the headers and the `410` of a deprecated endpoint | [Deprecation](/guide/deprecation) |
| `Middleware\LoggingMiddleware` | passes the request and the answer to your `ApiLoggerInterface` | [Logging](/guide/logging) |
| `Middleware\RateLimitMiddleware` | one of the two rate limit steps, `BeforeAuthorization` or `AfterAuthorization` | [Rate limiting](/guide/rate-limit) |
| `Middleware\ConditionalRequestMiddleware` | applies `api: caching:` and answers `304` and `412` | [Caching](/guide/caching) |
| `Middleware\ProblemDetailsMiddleware` | answers an exception of a middleware after it as Problem Details | [Middlewares](/guide/middlewares) |
| `Middleware\RequestAttributes` | the names of the request attributes: endpoint, handler, API, params, identity, security identity | [Middlewares](/guide/middlewares#request-attributes) |
| `Handlers\PsrHandlerInterface` | a handler that takes the PSR-7 request and returns a PSR-7 response | [Middlewares](/guide/middlewares) |
| `Psr\HttpBridge` | converts the Nette request and responses to PSR-7 and back; one instance per request | [Middlewares](/guide/middlewares) |
| `Psr\PsrApiResponse` | the Nette response that sends a PSR-7 response | [Middlewares](/guide/middlewares) |

## Testing (4.0.0)

| Class | What it does | Guide |
| --- | --- | --- |
| `Testing\ApiTester`, `ApiTesting` (trait), `TestRequest` | sends a request through the real pipeline without a web server | [Testing your API](/guide/testing) |
| `Testing\TestResponse` | the answer with its PHPUnit assertions | [Testing your API](/guide/testing) |
| `Testing\FakeTokenRepository`, `InMemoryRateLimitStorage`, `FrozenClock` | tokens, rate limit counters and the time a test decides on | [Testing your API](/guide/testing) |

## FAQ

### Which classes are final?

`Presenters\ApiPresenter`, `Error\DefaultErrorHandler`, the Latte classes `Link\ApiLinkExtension` and `Link\ApiLinkNode`, and the internal `Misc\CorsOriginAllowlist` are `final`; wrap them instead of extending. See [Error handling](/guide/errors#your-own-error-handler).

Since 4.0 these are `final` too: `Api`, `ApiHolder`, `EndpointIdentifier`, `Authorization\NoAuthorization`, `RateLimit\NoRateLimit`, `RateLimit\RateLimitResponse`, `Misc\IpDetector`, `Misc\StaticIpDetector`, `Misc\StaticTokenRepository`, `Misc\ConsoleRequest`, `Misc\ConsoleResponse`, `Misc\OpenApiTransform`, `Params\ParamsProcessor`, `Validation\InputValidator`, `Validation\JsonSchemaValidator`, `ValidationResult\ValidationResult`, the output configurators `DebuggerConfigurator`, `EnvConfigurator` and `QueryConfigurator`, and `OpenApi\SchemaRegistry` and `OpenApi\EndpointFilter`. Implement the matching interface (`IpDetectorInterface`, `TokenRepositoryInterface`, `ApiAuthorizationInterface`, `RateLimiterInterface`, `ConfiguratorInterface`, …) instead of extending them. Handlers, params, outputs, responses, authorizations, the OpenAPI builders, `ApiDecider`, `ApiLink`, the console components and `DefaultApiConsoleFormFactory` stay open for extension. The exception is `Handlers\DefaultHandler`, which is `final`; customize the `404` in the error handler's `handleNotFound()`.

### Where are the method signatures?

In the source on [GitHub](https://github.com/tomaj/nette-api/tree/master/src); the guide pages show the ones you use.

### Which classes are deprecated?

`RateLimit\RateLimitInterface` and its adapter `LegacyRateLimitAdapter` (use `RateLimiterInterface` or a built-in limiter; removal in 5.0). `setExample()` on params and outputs was removed in 4.0; use `addExample()`. The old `StaticBearerTokenRepository` and `BearerTokenRepositoryInterface` were removed in 4.0. Use `StaticTokenRepository` and `TokenRepositoryInterface`, which work the same way.

### Is there a DI extension?

Yes, since 4.0.0: `DI\NetteApiExtension` configures the whole API from one `api:` neon section, see [DI extension](/guide/di-extension). Registering plain services in NEON, as in [Getting started](/guide/getting-started), keeps working.

### What does a full project look like?

See the [examples](/examples/).
