---
title: Reference
description: Every public class and interface of Nette API 3.x by namespace, with a one line description and a link to the guide page.
---

# Reference

All classes live under `Tomaj\NetteApi`.

## Core

| Class | What it does | Guide |
| --- | --- | --- |
| `ApiDecider` | registry of endpoints: `addApi()`, `getApi()`, `getApis()`, `enableGlobalPreflight()` | [Architecture](/guide/architecture) |
| `Api` | one registered endpoint: endpoint, handler, authorization, rate limit | [Architecture](/guide/architecture) |
| `ApiHolder` | used inside `ApiDecider`: how it stores an endpoint before its handler is created; the handler can still be a class or service name | [ApiDecider](/guide/api-decider#three-ways-to-pass-a-handler) |
| `EndpointIdentifier` / `EndpointInterface` | method, version, package, action | [Handlers](/guide/handlers#registering-a-handler) |
| `Presenters\ApiPresenter` | runs a request step by step | [ApiPresenter pipeline](/guide/presenter) |
| `DI\NetteApiExtension` | registers the services and endpoints from the `api:` neon section (4.0.0) | [DI extension](/guide/di-extension) |
| `Attribute\Get`, `Post`, `Put`, `Patch`, `Delete`, `Endpoint` | endpoint attributes on a handler class (4.0.0) | [Attribute endpoints](/guide/attributes) |
| `Attribute\Authorization`, `Attribute\RateLimit` | authorization and rate limit of the attribute endpoints of a class (4.0.0) | [Attribute endpoints](/guide/attributes#authorization-and-rate-limit) |
| `DI\EndpointDefinition` | one endpoint for `NetteApiExtension::addEndpoint()` from another extension (4.0.0) | [DI extension](/guide/di-extension#can-another-extension-add-endpoints) |
| `Attribute\Route` | the base of the endpoint attributes above; you do not use it directly (4.0.0) | [Attribute endpoints](/guide/attributes) |
| `Presenters\CorsMode` (enum) | `Any`, `Off`, `ReflectUnsafe` for `ApiPresenter::setCorsHeader()` (4.0.0) | [CORS](/guide/cors) |

## Handlers

| Class | What it does | Guide |
| --- | --- | --- |
| `Handlers\ApiHandlerInterface`, `BaseHandler` | your endpoints | [Handlers](/guide/handlers) |
| `Handlers\OpenApiHandler` | OpenAPI 3.0 document | [OpenAPI](/guide/openapi) |
| `Handlers\ApiListingHandler` | JSON list of the endpoints in its own version | [Handlers](/guide/handlers#handlers-that-ship-with-the-library) |
| `Handlers\AlwaysOkHandler`, `EchoHandler` | health check and test endpoints | [Handlers](/guide/handlers#handlers-that-ship-with-the-library) |
| `Handlers\DefaultHandler` | `404 Unknown api endpoint` | [Architecture](/guide/architecture) |
| `Handlers\CorsPreflightHandler`, `CorsPreflightHandlerInterface` | answers `OPTIONS` | [CORS](/guide/cors#preflight-requests) |

## Params and validation

| Class | What it does | Guide |
| --- | --- | --- |
| `Params\GetInputParam`, `PostInputParam`, `PutInputParam`, `CookieInputParam`, `FileInputParam`, `RawInputParam`, `JsonInputParam` | one input each | [Params](/guide/params) |
| `Params\InputParam`, `ParamInterface`, `ParamsProcessor`, `ParamType` (enum) | the base class, the processing and the kind of a param | [Params](/guide/params) |
| `Validation\InputValidator`, `JsonSchemaValidator`, `InputType` (enum) | value checks | [Params](/guide/params#types) |
| `ValidationResult\ValidationResult`, `ValidationResultInterface` | the result of a check | [Params](/guide/params) |

## Responses and outputs

| Class | What it does | Guide |
| --- | --- | --- |
| `Response\ResponseInterface` | what every response implements | [Outputs](/guide/outputs#responses) |
| `Response\JsonApiResponse`, `TextApiResponse`, `XmlApiResponse`, `RedirectResponse` | what `handle()` returns | [Outputs](/guide/outputs#responses) |
| `Output\JsonOutput`, `RedirectOutput`, `AbstractOutput`, `OutputInterface` | declared outputs | [Outputs](/guide/outputs#outputs) |
| `Output\Configurator\ConfiguratorInterface`, `EnvConfigurator`, `QueryConfigurator`, `DebuggerConfigurator` | when to check outputs and show details | [Outputs](/guide/outputs#when-outputs-are-validated) |
| `Error\ErrorHandlerInterface`, `DefaultErrorHandler` | error responses | [Error handling](/guide/errors) |
| `Error\ProblemDetailsErrorHandler`, `NegotiatingErrorHandler`, `ProblemDetails`, `Response\ProblemDetailsResponse` | RFC 9457 errors, 4.0.0 | [Problem Details](/guide/problem-details) |

## Security

| Class | What it does | Guide |
| --- | --- | --- |
| `Authorization\NoAuthorization`, `BearerTokenAuthorization`, `HeaderApiKeyAuthentication`, `QueryApiKeyAuthentication`, `CookieApiKeyAuthentication`, `BasicAuthentication` | built-in authorization | [Authorization](/guide/authorization) |
| `Authorization\ApiAuthorizationInterface`, `TokenAuthorization` | your own | [Authorization](/guide/authorization#your-own-authorization) |
| `Misc\TokenRepositoryInterface`, `StaticTokenRepository` | tokens and their IPs | [Authorization](/guide/authorization#tokens-and-ip-restrictions) |
| `Misc\IpDetectorInterface`, `IpDetector`, `StaticIpDetector` | the client IP | [Authorization](/guide/authorization#tokens-and-ip-restrictions) |
| `RateLimit\RateLimiterInterface`, `RateLimitResult`, `RateLimitContext`, `RateLimitStage` (enum), `FixedWindowLimiter`, `SlidingWindowLimiter`, `TokenBucketLimiter`, `AlgorithmLimiter`, `StorageRateLimiter`, `RateLimiterChain`, `NoRateLimit` | the limiters and what they get and return (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Algorithm\RateLimitAlgorithmInterface`, `RedisScriptAlgorithmInterface`, `FixedWindow`, `SlidingWindow`, `TokenBucket`, `RateLimit\RateLimitAlgorithm` (enum) | the algorithms, and the interface for your own (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Storage\RateLimitStorageInterface`, `KeyValueStorage`, `InMemoryStorage`, `NetteCacheStorage`, `RedisStorage`, `LazyStorage`, `AlgorithmStep`, `StorageResult`, `RateLimitStorageException`, `Redis\RedisClientInterface`, `PhpRedisClient`, `PredisClient` | where the counters are kept, with the Redis clients (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Key\RateLimitKeyInterface`, `IpKey`, `IdentityKey`, `EndpointKey`, `CompositeKey`, `RateLimitKeys` | whose quota a request uses (4.0.0) | [Rate limiting](/guide/rate-limit) |
| `RateLimit\Interval`, `SystemClock`, `Authorization\AuthorizationIdentityInterface` | interval parsing, the clock of the limiters and the identity of a caller (4.0.0) | [Rate limiting](/guide/rate-limit) |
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

The classes `DI\AttributeDiscovery`, `ConfigSchema`, `EndpointCollector`, `Hint`, `LoggingConfig`, `Misc\CorsOriginCallback`, `CorsOriginPolicy`, `SafeLog`, `TypeHelper` and `RateLimit\AutowiredRateLimit` are `@internal`: they may change in any release and are not listed above.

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
