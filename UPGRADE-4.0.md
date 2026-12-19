# Upgrade from 3.x to 4.0

4.0 is developed on `master`. There is no commitment to fix 3.x after 4.0: development continues in 4.0 on `master`, and 3.x (the `3.x` branch, `composer require tomaj/nette-api:^3.7`) gets a fix only when one is needed, with no promised period or kind of fixes.

## Requirements

* PHP 8.4 or newer.
* `nette/application` ^3.2, `nette/http` ^3.3, `latte/latte` ^3.0.20, `league/fractal` ^0.21, `justinrainbow/json-schema` ^6.3.1, `nette/di` ^3.2, `nette/schema` ^1.3.6, `nette/caching` ^3.2, `psr/clock` ^1.0, `tomaj/nette-bootstrap-form` ^2.1.
* The extensions `curl`, `json`, `session` and `filter`.
* The PSR packages `nyholm/psr7` ^1.8, `psr/http-factory` ^1.0, `psr/http-message` ^1.1 or ^2.0, `psr/http-server-handler` ^1.0 and `psr/http-server-middleware` ^1.0. Composer installs them with the library, see [PSR-15 middlewares](#psr-15-middlewares).

## tracy/tracy is optional

`tracy/tracy` moved from `require` to `suggest`. If your project uses Tracy, `DebuggerConfigurator`, or reads the errors of the API in the Tracy log, require it yourself, otherwise it is removed on upgrade when nothing else needs it:

```bash
composer require tracy/tracy
```

Without it `DebuggerConfigurator` hides error details and skips the output check, as in production, and the errors the library logs go to PHP's `error_log`. Versions of Tracy below 2.10 conflict with the library. With it, debug mode now shows the [API panel](https://tomaj.github.io/nette-api/guide/tracy-panel) in the Tracy Bar; `api: debug: panel: false` turns it off.

## IpDetector does not trust headers from any client

`Misc\IpDetector` preferred the `Client-IP` and `X-Forwarded-For` headers, so any client could forge its address: pass an IP restriction of a token, get a new rate limit quota, write another address to the log. It now returns `Nette\Http\IRequest::getRemoteAddress()`, which trusts forwarded headers only from the proxies you list. `Client-IP` is not used any more.

**Behind a reverse proxy or a load balancer you have to list it,** otherwise every client has the address of the proxy: logs show the proxy, all clients share one rate limit quota, and IP restrictions of tokens compare the address of the proxy:

- a token restricted to client addresses stops matching, so it answers `401`;
- **a token restricted to the address of the proxy (`127.0.0.1` behind a local nginx, a `10.0.0.0/8` range with a load balancer in it) passes for every client that has the token.** Check these restrictions before you deploy.

```yaml
http:
	proxy: 10.0.0.0/8      # one range or a list of them
```

In debug mode without `http: proxy:`, the first request with an `X-Forwarded-For` or `Forwarded` header logs a warning with this fix (once per process).

A detector of your own that reads the headers keeps working; if it only read `REMOTE_ADDR` to avoid the forged headers, you can remove it. `new IpDetector()` without the request reads `REMOTE_ADDR`.

## CORS: 'auto' renamed to 'reflect-unsafe', no CORS headers by default

`'auto'` sent the origin of the `Referer` header with `Access-Control-Allow-Credentials: true`, so any website could call the API with the user's cookies and read the response (#186). In 4.0:

* `'auto'` is renamed to `'reflect-unsafe'` (the `CorsMode` enum is new in 4.0, as `CorsMode::ReflectUnsafe`) with the same behaviour plus `Vary: Origin, Referer` (so shared caches do not reuse the reflected origin for another site), so the risk is visible in the config. `setCorsHeader('auto')` throws `InvalidArgumentException`, and `api: cors: mode: auto` fails the container compilation; the message shows the allowlist to use instead and the new name.
* `ApiPresenter` sends no `Access-Control-Allow-Origin` until you configure it (default `'off'`, before `'*'`), the same as with the DI extension.
* `setCorsHeader()` accepts only `'off'`, `'*'`, `'reflect-unsafe'` (or a `CorsMode` case) or one origin like `'https://app.example.com'`. Other values (`'OFF'`, a trailing slash, a list) were sent as a header browsers reject; now they throw `InvalidArgumentException` with the valid values, the same check as `api: cors: mode`.
* `setCorsAllowedOrigins()` errors name the method and the fix; do not match the old wording (`CORS allowlist must contain at least one origin`, `Invalid CORS origin ...`).

List the origins that call the API from a browser:

```neon
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			# was: - setCorsHeader('auto')
			- setCorsAllowedOrigins(['https://app.example.com', 'http://localhost:3000'], true)
```

or with the extension `api: cors: {allowedOrigins: [https://app.example.com], allowCredentials: true}`. Pass `true` / `allowCredentials` only when the browser sends cookies or uses `withCredentials`. If you relied on the old default `'*'`, add `setCorsHeader('*')` (or `cors: {mode: '*'}`). To keep the old behaviour anyway (an API without cookies, or during the migration), use `setCorsHeader('reflect-unsafe')` or `cors: {mode: reflect-unsafe}`; any website can still read responses made with the user's cookies.

If the origins are not known in advance (for example customer domains in a database), use the new `setCorsOriginValidator()` with a callable or a `CorsOriginValidatorInterface` (`api: cors: {originValidator: App\Api\CustomerOrigins}`) instead of reflecting every origin. See [dynamic origins](https://tomaj.github.io/nette-api/guide/cors#dynamic-origins).

## BasicAuthentication reads the Authorization header

`BasicAuthentication` takes the user and password from the `Authorization: Basic` header, which `nette/http` fills from `PHP_AUTH_USER` and `PHP_AUTH_PW`. In 3.x it read the request URL, which `nette/http` 3.2 and newer leaves empty, so it rejected every request there. If you wrote your own class for that (like the `BasicCredentialsAuthorization` the auth example had until 4.0), you can use `BasicAuthentication` again. Credentials written into the URL (`https://user:pass@host/`) are no longer used.

## JSON schemas are checked when defined

`new JsonInputParam($key, $schema)` and `new JsonOutput($code, $schema)` throw `InvalidArgumentException` when `$schema` is not valid JSON or is not a JSON object (or `true`/`false`). Before, such a schema accepted every value. The message names the parameter or output and shows a valid schema. Validation messages come from `justinrainbow/json-schema` 6, so their wording may differ from 5.x; do not match them exactly in clients.

## Removed deprecated bearer token classes

| Removed | Replacement |
|---|---|
| `Tomaj\NetteApi\Misc\BearerTokenRepositoryInterface` | `Tomaj\NetteApi\Misc\TokenRepositoryInterface` |
| `Tomaj\NetteApi\Misc\StaticBearerTokenRepository` | `Tomaj\NetteApi\Misc\StaticTokenRepository` |

The interfaces have the same methods, so in most cases renaming the class is enough:

```php
// 3.x
new BearerTokenAuthorization(new StaticBearerTokenRepository(['token' => '*']), $ipDetector);

// 4.0
new BearerTokenAuthorization(new StaticTokenRepository(['token' => '*']), $ipDetector);
```

## Typed input: enum cases and InputParam methods

`TypedHandler` is an additional way to declare input; handlers on `params()` keep their conversion, validation and OpenAPI output. What can affect existing code:

* `ParamType` has new cases `Path`, `Header` and `Body`. An exhaustive `match` on `ParamType` without a `default` arm throws `UnhandledMatchError` for them.
* `InputParam` has new public methods `setOpenApiSchema()`, `getOpenApiSchema()`, `setContentTypes()` and `getContentTypes()`. A subclass with a method of the same name must match their signatures.
* An own `InputParam` subclass whose `$type` is `'PATH'`, `'HEADER'` or `'BODY'` is now treated as the new `PathInputParam`, `HeaderInputParam` or `BodyInputParam`: OpenAPI lists it `in: path`, `in: header` or in the request body, and the console sends it there. A `'PATH'` param also needs a `{name}` segment of the same name in the endpoint URL; without it the first request to the endpoint throws a `LogicException` that names the handler. Rename such a type, for example to `'CUSTOM_HEADER'`, to keep the 3.x behaviour.

`ApiDecider::getApi()` keeps its signature (`ApiLink::link()` takes `array $params`, see [Stricter types](#stricter-types)); endpoints with `{name}` segments are found by the new `ApiDecider::matchPath($method, $version, $package, $apiAction, $params)` from the values of the route, where `$params` are the segments after the action. `ApiPresenter` calls it when `getApi()` returns no static endpoint, and first when the URL has segments after the action. An own presenter that should serve URL templates calls `matchPath()` the same way; `getApi()` returns a template only for its literal URL, such as `{id}/detail`, which the presenter must not treat as a match of a request.

## Stricter types

* Every file declares `strict_types=1`.
* Properties are natively typed; many are constructor-promoted and `readonly`. If you extend library classes, do not reassign these properties and match the native parameter and return types in overridden methods.
* `ApiPresenter::DEFAULT_MASKED_LOG_HEADERS` and `ApiPresenter::MASKED_LOG_HEADER_VALUE` are typed constants.

### Every property, parameter and return in `src/` has a native type

The last untyped declarations got a native type. What breaks, in the order you will meet it:

* **A subclass that redeclares a typed property without the type** stops with a fatal error (`Type of ...::$type must be string (as in class ...)`). Add the type, for example `protected string $type = 'CUSTOM';`.
* **An override of `AbstractOutput::getExample()` without `: mixed`** is a fatal error. Add the return type.
* An override of the other methods below, or a subclass constructor, with untyped parameters keeps loading (a parameter type may widen), but should use the new types so static analysis stays quiet.
* A value of another type now throws `TypeError`: assigning to the typed properties, `ApiLink::link()` with anything but an array, a `JsonApiResponse` with a payload that is not an array or `JsonSerializable`, an `XmlApiResponse` expiration that is not a `DateTimeInterface`, `false` or `null`.

Properties of classes you can extend, with the 3.7.0 declaration and the 4.0 one:

| Class | 3.7.0 | 4.0 |
|-------|-------|-----|
| `InputParam` | `protected $type;` | `protected string $type = '';` |
| `InputParam` | `protected $key;` | `protected string $key;` (set by the constructor) |
| `InputParam` | `protected $required = self::OPTIONAL;` | `protected bool $required = self::OPTIONAL;` |
| `InputParam` | `protected $availableValues = null;` | `protected ?array $availableValues = null;` |
| `InputParam` | `protected $multi = false;` | `protected bool $multi = false;` |
| `InputParam` | `protected $description = '';` | `protected string $description = '';` |
| `InputParam` | `protected $default;` | `protected mixed $default = null;` |
| `InputParam` | `protected $examples = [];` | `protected array $examples = [];` |
| `InputParam` | `protected $valueType;` | `protected ?string $valueType = null;` |
| `PostInputParam`, `GetInputParam`, `PutInputParam`, `FileInputParam`, `CookieInputParam`, `RawInputParam`, `JsonInputParam` | `protected $type = self::TYPE_...;` | `protected string $type = self::TYPE_...;` |
| `TokenAuthorization` | `protected $tokenRepository;` | `protected TokenRepositoryInterface $tokenRepository;` |
| `TokenAuthorization` | `protected $errorMessage = null;` | `protected ?string $errorMessage = null;` |
| `TokenAuthorization` | `protected $ipDetector;` | `protected IpDetectorInterface $ipDetector;` |
| `BaseHandler` | `protected $linkGenerator;` | `protected ?LinkGenerator $linkGenerator = null;` |

`InputParam::$type` has the default `''`. In 3.x a custom subclass that never set `$type` threw a `TypeError` at `getType()`; now `getType()` returns `''`, so the param is accepted silently, is left out of the OpenAPI output and the console sends it as a query value. Set `$type` to a `TYPE_*` constant or an own string, as the built-in params do.

Methods and constructors of classes you can extend or call:

| Declaration | 3.7.0 | 4.0 |
|-------------|-------|-----|
| `ApiLink::link()` | `link(EndpointInterface $endpoint, $params = [])` | `link(EndpointInterface $endpoint, array $params = [])` |
| `InputParam::setDefault()` | `setDefault($default)` | `setDefault(mixed $default)` |
| `InputParam::addExample()` | `addExample(string $name, $example)` | `addExample(string $name, mixed $example)` |
| `AbstractOutput::addExample()` | `addExample(string $name, $example)` | `addExample(string $name, mixed $example)` |
| `AbstractOutput::getExample()` | `getExample()` | `getExample(): mixed` |
| `JsonApiResponse::__construct()` | `$payload`, `$expiration = null` untyped | `array\|JsonSerializable $payload`, `DateTimeInterface\|false\|null $expiration = null` |
| `TextApiResponse::__construct()` | `$data` untyped | `mixed $data` |
| `XmlApiResponse::__construct()` | `$expiration = null` untyped | `DateTimeInterface\|false\|null $expiration = null` |

`InputValidator::validate()` and `transformType()` (`mixed $value`, `InputType|string|null $expectedType`), `OpenApiTransform::transformTypes()` (`string|int|null $parent`), the `ApiPresenter::$corsHeader` property (`string`) and the `ApiLinkNode` properties (`ArrayNode`) are typed too; those classes are `final` in 4.0, so only their callers are affected.

There is no enum for HTTP methods (the DI extension already checks them). The file handles in the private lock code of `NetteCacheStorage` stay documented as `resource`, which PHP cannot declare natively.

## OpenAPI builders

* `Tomaj\NetteApi\OpenApi\SchemaRegistry` and `Tomaj\NetteApi\OpenApi\EndpointFilter` are `final` (`EndpointFilter` is also `readonly`). Use composition instead of extending them.
* `SpecBuilder::$pathBuilder` is typed as `PathBuilderInterface`. Constructors of `OpenApiHandler`, `SpecBuilder` and `PathBuilder` accept the builder interfaces, so passing the concrete builders still works.

## Removed setExample()

`InputParam::setExample()` and `AbstractOutput::setExample()` were removed. Use `addExample()`:

```php
// 3.x
$param->setExample('abc');

// 4.0
$param->addExample('default', 'abc');
```

## Enums

* `Tomaj\NetteApi\Validation\InputType` is a string-backed enum (`InputType::Integer`, ...). The old constants (`InputType::INTEGER` = `'integer'`, ...) are kept, so existing code keeps working. It can no longer be instantiated or extended.
* The `$valueType` constructor argument of `InputParam` and its subclasses is typed `InputType|string|null`; passing another type (e.g. an int) now throws `TypeError`. `InputValidator::validate()` / `transformType()` accept an `InputType` case or a string.
* New `Params\ParamType` enum and `InputParam::getParamType()`; `getType()` and the `TYPE_*` constants are unchanged.
* New `Presenters\CorsMode` enum (`Any`, `Off`, `ReflectUnsafe`); `setCorsHeader()` accepts it or a string. See [CORS](#cors-auto-renamed-to-reflect-unsafe-no-cors-headers-by-default) for the renamed `'auto'`.

## Final classes

These classes are now `final`: `Api`, `ApiHolder`, `EndpointIdentifier`, `Authorization\NoAuthorization`, `RateLimit\NoRateLimit`, `RateLimit\RateLimitResponse`, `Misc\IpDetector`, `Misc\StaticIpDetector`, `Misc\StaticTokenRepository`, `Misc\ConsoleRequest`, `Misc\ConsoleResponse`, `Misc\OpenApiTransform`, `Params\ParamsProcessor`, `Validation\InputValidator`, `Validation\JsonSchemaValidator`, `ValidationResult\ValidationResult`, `Output\Configurator\DebuggerConfigurator`, `EnvConfigurator` and `QueryConfigurator`. Implement the interface (`IpDetectorInterface`, `TokenRepositoryInterface`, `ApiAuthorizationInterface`, `RateLimiterInterface`, `ConfiguratorInterface`, ...) instead of extending them. Extension points stay open: handlers (except `Handlers\DefaultHandler`, see [Error handlers](#error-handlers)), params, outputs, responses, authorizations, OpenAPI builders, `ApiDecider`, `ApiLink`, console components and `DefaultApiConsoleFormFactory`.

Overriding methods are marked with `#[\Override]`.

## Value conversion

* `TextApiResponse` with an array or a non-`Stringable` object now throws `InvalidArgumentException` (the request ends with 500) instead of outputting `Array` (arrays) or failing with an `Error` (objects). Return a `JsonApiResponse` for structured data.
* Non-string values in validation messages, IP headers, console fields and OpenAPI examples are converted to strings (scalars directly, other values as JSON) instead of raising warnings or `TypeError`.

## Renamed constructor parameter

`BasicAuthentication::__construct()` parameter `$autentications` is now `$authentications`. This only matters if you pass it as a named argument.

## API key authentication

`QueryApiKeyAuthentication`, `HeaderApiKeyAuthentication` and `CookieApiKeyAuthentication` now return `false` with the error message `API key is not set` when the key is not a string (for example `?api_key[]=x`). Previously this ended with a `TypeError`. `BearerTokenAuthorization` treats a non-string `Authorization` header as missing.

## Error handlers

`ErrorHandlerInterface` methods return `ResponseInterface` instead of `JsonApiResponse`, and the interface has five new methods compared with 3.x: `handleNotFound()` and `handleRateLimit()` (#196), `handleUnsupportedMediaType(string $detail)` for the `415` that a typed handler sends when the body content type is missing or not accepted (#197; a `params()` handler gets it only with a `BodyInputParam`), `handleForbidden()` for the `403` of a caller that is known and not allowed (#208, see [Roles and ACL of Nette Security](#roles-and-acl-of-nette-security-optional)), and `handlePreconditionFailed()` for the `412` of a [conditional request](https://tomaj.github.io/nette-api/guide/caching) (#202). An own implementation must add them; a wrapper can delegate to `DefaultErrorHandler`:

```php
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

public function handleForbidden(ApiAuthorizationInterface $auth, array $params): ResponseInterface
{
    return $this->inner->handleForbidden($auth, $params);
}

public function handleNotFound(EndpointInterface $endpoint): ResponseInterface
{
    return $this->inner->handleNotFound($endpoint);
}

public function handlePreconditionFailed(): ResponseInterface
{
    return $this->inner->handlePreconditionFailed();
}

public function handleRateLimit(RateLimitResponse $rateLimit): ResponseInterface
{
    return $this->inner->handleRateLimit($rateLimit);
}

public function handleUnsupportedMediaType(string $detail): ResponseInterface
{
    return $this->inner->handleUnsupportedMediaType($detail);
}
```

Returning `JsonApiResponse` from the old methods still satisfies the interface. Code that calls an error handler and needs `JsonApiResponse` methods such as `getPayload()` must check the type.

`ApiPresenter` asks the error handler for the `404` of an unknown endpoint and for the `429` of a reached rate limit, unless `RateLimitResponse` has its own error response. With `DefaultErrorHandler` the bodies are unchanged: `{"status":"error","message":"Unknown api endpoint"}` and `{"status":"error","message":"Too many requests. Retry after N seconds."}`, or only `Too many requests.` when the rate limit does not know the retry time.

`Tomaj\NetteApi\Handlers\DefaultHandler` is `final`. `ApiPresenter` no longer calls its `handle()`, so a subclass that changed the `404` would be silently ignored. Move that code to `handleNotFound()` of your error handler:

```php
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

public function handleNotFound(EndpointInterface $endpoint): ResponseInterface
{
    return new JsonApiResponse(404, ['status' => 'error', 'message' => 'No endpoint ' . $endpoint->getUrl()]);
}
```

## New methods of handlers and responses

`BaseHandler` has new `final` methods: `notModified()`, `preconditionFailed()` and `setPreconditions()`. A handler with a method of the same name no longer loads, rename it.

`JsonApiResponse`, `XmlApiResponse`, `TextApiResponse`, `HtmlApiResponse` and `RedirectResponse` have new `withETag()`, `withLastModified()`, `withCacheControl()`, `getETag()`, `getLastModified()`, `getCacheControl()` and `hasValidators()`. Check your subclasses of them for methods of the same name.

## HEAD requests reach GET endpoints

A `HEAD` request to a URL with a `GET` endpoint and no `HEAD` endpoint of its own used to get `404`. Now it runs the `GET` endpoint, with its authorization, rate limit and `handle()`, and answers with its status and headers without a body. A `GET` handler that counts or changes something does it for `HEAD` too.

## Rate limits

4.0 has built-in rate limits (#195), see the [documentation](https://tomaj.github.io/nette-api/guide/rate-limit).

**Headers:** `X-RateLimit-Limit` and `X-RateLimit-Remaining` are replaced by `RateLimit-Policy: "name";q=60;w=60` and `RateLimit: "name";r=59;t=60` (the IETF draft). Update clients that read the old headers. `Retry-After` on `429` is unchanged.

**RateLimitInterface is deprecated:** an own `RateLimitInterface` still works; `ApiDecider::addApi()`, `Api` and `ApiHolder` wrap it in `LegacyRateLimitAdapter`, which triggers a silenced `E_USER_DEPRECATED`. A handler that respects `error_reporting()`, like Tracy by default, ignores it; to see it in Tracy set `Debugger::$scream = E_USER_DEPRECATED`, or search your code for `RateLimitInterface`. It is removed in 5.0. Replace it with a built-in limiter:

```yaml
api:
	rateLimits:
		perIp: {algorithm: slidingWindow, limit: 60, interval: 1 minute, key: ip}
	defaults:
		rateLimit: perIp
```

or implement `RateLimiterInterface::consume(RateLimitContext $context, int $cost = 1): array`, which returns a `RateLimitResult` per policy.

**Return types:** `Api::getRateLimit()` and `ApiHolder::getRateLimit()` return `RateLimiterInterface` instead of `RateLimitInterface`. Code that called `->check()` on it must call `->consume()`.

**Redis keys:** `RedisStorage` stores a counter under `prefix` + `{policy:key}` (default prefix `nette-api:rate-limit:`), with the braces as a Redis Cluster hash tag.

**Reverse proxy:** `key: ip` counts the address from `IpDetector`. Behind a reverse proxy list it in `http: proxy:`, otherwise all clients share the quota of the proxy, see [IpDetector](#ipdetector-does-not-trust-headers-from-any-client).

**getIdentity():** `TokenAuthorization` and `BasicAuthentication` implement `AuthorizationIdentityInterface` with `public function getIdentity(): ?string`. A subclass with its own `getIdentity()` must use this signature, otherwise PHP fails with a fatal error when the class loads. Both classes are now stateful: `authorized()` remembers the identity of the request (the user or the token) and `getIdentity()` returns it, so one instance must not authorize two requests at the same time (a long-running worker that handles requests in parallel needs an instance per request). A subclass that overrides `authorized()` without calling the parent must override `getIdentity()` too, or limits keyed by `identity` are skipped with a warning in the log (once per process and policy).

**Autowiring:** an autowired `RateLimitInterface` service still goes to `addApi()` calls without the 4th argument, also to calls from your PHP code; pass `null` for no limit. With more such services `addApi()` throws a `LogicException` that names them (in 3.x none was used): pass the one you want, or set `autowired: false` on all of them but one. A `RateLimiterInterface` is not autowired.

**Dependencies:** `nette/caching` ^3.2 and `psr/clock` ^1.0 are required. For Redis install `ext-redis` or `predis/predis`.

## Exceptions from authorization are not sent to the client

`DefaultErrorHandler::handleAuthorizationException()` answered with the exception message, which could reveal database hosts or internal paths. It now answers `{"status":"error","message":"Internal server error"}`, logs the exception (to Tracy, or to PHP's `error_log` without `tracy/tracy`) and adds the message as `detail` only when the configurator's `showErrorDetail()` is true, the same as `handle()`. Clients that parsed the message must read the log instead.

## Logs are masked by default

`ApiLoggerInterface::log()` got the request headers and the URI exactly as they arrived, so API keys, bearer tokens and cookies ended up in the log unless you called `setMaskedLogHeaders()` (#187). In 4.0 the presenter masks them before `log()`, with or without the DI extension:

* headers `Authorization`, `Proxy-Authorization`, `Cookie`, `Set-Cookie`, `X-Api-Key` (`ApiPresenter::DEFAULT_MASKED_LOG_HEADERS`) and every header whose name contains `token`, `secret` or `key`, or starts with `X-Auth-` (`DEFAULT_MASKED_LOG_HEADER_PATTERNS`);
* query parameters `api_key`, `apikey`, `key`, `token`, `access_token`, `refresh_token`, `id_token`, `auth`, `password`, `secret`, `signature`, `sig`, `code`, `client_secret` (`DEFAULT_MASKED_LOG_QUERY_PARAMS`) in `$requestUri`;
* the header, query parameter and cookie names of your `HeaderApiKeyAuthentication`, `QueryApiKeyAuthentication` and `CookieApiKeyAuthentication`.

The value becomes `***`, the name stays: `GET /v1/users?api_key=***&page=2`, `Authorization: ***`. If your logger already masked these, it now sees `***` and can stop. If you need a value in the log (for example a non-secret `X-Request-Key`), remove it:

```neon
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			- removeMaskedLogHeaderPattern('*key*')
			- removeMaskedLogQueryParam(code)
```

or with the extension `api: logging: {maskHeaders: {patterns: {remove: ['*key*']}}, maskQueryParams: {remove: [code]}}`. To log everything as in 3.x, use `setMaskedLogHeaders([])` and `setMaskedLogQueryParams([])`, or `api: logging: {maskHeaders: false, maskQueryParams: false}`.

* `setMaskedLogHeaders()` keeps its name and its no-argument call (the defaults); `setMaskedLogHeaders([])` still turns header masking off, now with the patterns and the authorization names.
* The extension's `logging: maskHeaders` defaults to `true` (was `false`).
* Change each list in one place. A `logging:` key that is not left at its default, together with a masking call in the `setup:` of your `ApiPresenter` service for the same list, fails when the container is compiled; before, the extension silently replaced the setup.
* New: one-entry `add*`/`remove*` methods, getters, `maskQueryParams`, and `setLogMasking()` / `logging: masking` with `full`, `partial`, `hash`, `omit` or your own `LogValueMaskerInterface`. See the [documentation](https://tomaj.github.io/nette-api/guide/logging#masking).
* The request body was never passed to the logger and still is not. The console and Tracy show raw values; keep Tracy in production mode.

## Request ID for the logger

`ApiLoggerInterface::log()` has a new last argument, `string $requestId` ([#204](https://github.com/tomaj/nette-api/issues/204)). Every class that implements the interface must accept it, or PHP stops with a fatal error when it loads the class:

```php
public function log(
    int $responseCode,
    string $requestMethod,
    string $requestHeader,
    string $requestUri,
    string $requestIp,
    string $requestAgent,
    int $responseTime,
    string $requestId,
): bool {
```

The ID is a valid `X-Request-Id` of the request, else the trace ID of a valid `traceparent`, else a generated UUIDv7, and it is also the `X-Request-Id` header of every response. Write it to the log line, and your logs, [metrics and traces](https://tomaj.github.io/nette-api/guide/observability) can be followed together. Nothing else changes: a project with an own logger only adds the argument.

* Every response has an `X-Request-Id` header, and Problem Details have a `requestId` member.
* The lines that Nette API writes to the Tracy log, or to `error_log` without Tracy, start with `[request ID]`. Next to an exception, Tracy's own file logger gets one more line with the ID and the name of the exception file; a logger that you set with `Debugger::setLogger()` gets the exception once.
* Metrics and tracing are optional (`api: observability: metrics`, `tracing`). `promphp/prometheus_client_php` and `open-telemetry/api` are only suggested; nothing of them is loaded unless you configure it.

## Problem Details (optional, recommended)

4.0 can send errors as RFC 9457 `application/problem+json`, the recommended format for new projects. Nothing changes until you register `Tomaj\NetteApi\Error\ProblemDetailsErrorHandler` or `NegotiatingErrorHandler`. See the [documentation](https://tomaj.github.io/nette-api/guide/problem-details) and `examples/problem-details`.

## DI extension (optional)

4.0 adds `Tomaj\NetteApi\DI\NetteApiExtension`, which configures the API from one `api:` neon section. Nothing changes until you add it to `extensions:`; the `services:` setup from 3.x keeps working, and the extension uses an `ApiDecider`, `ApiPresenter`, error handler, output configurator or IP detector you already registered. `nette/di` ^3.2 and `nette/schema` ^1.3 are now required dependencies. The extension also adds the `Api: Tomaj\NetteApi\Presenters\*Presenter` application mapping; an `Api` entry you already have in `application: mapping` is kept.

**CORS default with the extension:** when `api: cors: mode` is not set, the presenter sends no CORS headers (`'off'`), the same as `ApiPresenter` on its own in 4.0. If browsers on other origins call your API, set `cors: allowedOrigins: [...]` (recommended) or `cors: mode: '*'` to keep the 3.x behaviour. A `setCorsHeader()` call on an `ApiPresenter` you register in `services:` is kept. See the [documentation](https://tomaj.github.io/nette-api/guide/di-extension) and `examples/di-extension`.

## Attribute endpoints (optional)

With the DI extension you can write `#[Get(1, 'users')]`, `#[Authorization]` and `#[RateLimit]` from `Tomaj\NetteApi\Attribute` on a handler class instead of an `api: endpoints:` entry. The extension reads them from autowired handler services and from `api: discovery: paths`. An autowired handler you already register in `services:` that happens to carry such an attribute becomes an endpoint, so do not add the attributes to handlers that are also listed in `api: endpoints:` (the compilation fails with a duplicate endpoint). See the [documentation](https://tomaj.github.io/nette-api/guide/attributes) and `examples/attributes`.

## PSR-15 middlewares

`ApiPresenter::run()` now runs the request through a PSR-15 pipeline ([#209](https://github.com/tomaj/nette-api/issues/209), which also closes [#7](https://github.com/tomaj/nette-api/issues/7)). The order of the steps is the one of 3.x: CORS, endpoint lookup, rate limit, params, authorization, rate limit after it, input errors, log, handler, output check. You can add your own middlewares globally, per API version and per endpoint, see the [documentation](https://tomaj.github.io/nette-api/guide/middlewares) and `examples/psr15-middlewares`. Nothing has to change in a project that adds none, except for the items below.

* **PSR packages are required** (see Requirements). The handlers, authorizations and responses still use Nette's request and response; the pipeline converts them to PSR-7 and back.
* **Removed protected methods of `ApiPresenter`**: `sendCorsHeaders()`, `getRequestDomain()`, `checkAuth()`, `checkRateLimit()`, `logRequest()`, `logResponse()` and `assertPathParams()`. The class is `final`, so only code that reaches them through reflection is affected. Use `CorsMiddleware`, `AuthorizationMiddleware`, `RateLimitMiddleware` and `LoggingMiddleware` from `Tomaj\NetteApi\Middleware`, or your own middleware.
* **`PATCH` is in `Access-Control-Allow-Methods`**, which is now `POST, DELETE, PUT, PATCH, GET, OPTIONS`. A browser could not send a `PATCH` preflight before.
* **The order of the response headers can differ** when a handler writes headers to the Nette response itself: the headers of the pipeline (CORS, rate limit) are added around it. A header that a middleware sets replaces the one of the same name that Nette sent by default; `Vary` and `Set-Cookie` add up.
* **With a middleware of your own, the response of the handler is rendered once into PSR-7** before the middleware sees it and is sent from there, so a response that streams a file is read into memory. Without one, the response is rendered only when its headers or body are needed: with `api: caching: defaultCacheControl`, for `GET` and `HEAD` also with `autoETag` or a response that has an `ETag` or `Last-Modified`, and for a request with an `Idempotency-Key` on an endpoint with [idempotency](https://tomaj.github.io/nette-api/guide/idempotency). Otherwise nothing is rendered and the response is sent as before.
* **Every request reads the Nette HTTP request**, also one for a static endpoint, so a middleware can read it. The raw body is read only when a middleware reads it. A container without the `Nette\Http\IRequest` service falls back to the PHP globals.
* **`ApiDecider::addApi()`** takes three optional last arguments, `middlewares`, `deprecation` and `idempotency` ([idempotency keys](https://tomaj.github.io/nette-api/guide/idempotency), off unless you set it), and `EndpointDefinition` takes `middlewares`, `deprecation`, `authorize` and `idempotency`. Code that calls them as before is not affected.

## Roles and ACL of Nette Security (optional)

Endpoints can ask for the roles and the permissions an application has in `nette/security` ([#208](https://github.com/tomaj/nette-api/issues/208)): `#[Authorize(role: 'admin')]` or `#[Authorize(resource: 'article', privilege: 'edit')]` on the handler class, or the `authorize` key of an endpoint in neon. Nobody known answers `401`, a known caller that a rule refuses answers `403`. `nette/security` stays a suggested package, an API that does not use the rules needs nothing new. See the [documentation](https://tomaj.github.io/nette-api/guide/nette-security).

* **`ErrorHandlerInterface::handleForbidden()` is new** and an own error handler must add it, see [Error handlers](#error-handlers). It is called only for an authorization that implements `AuthorizationForbiddenInterface`, so an API without rules never reaches it.
* **`BaseHandler` has two new `final` methods**, `getSecurityIdentity()` and `setSecurityIdentity()`. A handler with a method of one of these names must rename it.
* **`TokenAuthorization` has the new method `getSecurityIdentity()`** and an optional last constructor argument, an `IdentityResolverInterface`; `BearerTokenAuthorization` and the API key authorizations pass it on. A subclass with its own `getSecurityIdentity()` must use the signature `getSecurityIdentity(): ?Nette\Security\IIdentity`. Code that creates them as before is not affected.
* **The OpenAPI document changes only for endpoints with rules**: they get a `403` response and the `x-acl` extension.
