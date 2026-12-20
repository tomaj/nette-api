---
title: DI extension
description: 'Configure Nette API in one neon section with NetteApiExtension: endpoints, authorization, rate limits, CORS, logging and error format, checked when the container is compiled.'
---

# DI extension

::: tip Since 4.0.0
`Tomaj\NetteApi\DI\NetteApiExtension` is new in 4.0.0. The `services:` setup from [Getting started](/guide/getting-started) keeps working, the extension is optional.
:::

The extension registers everything the API needs and reads the endpoints from one `api:` section. Instead of a list of `addApi()` calls with long class names you write what the endpoint is:

```yaml [config/api.neon]
extensions:
	api: Tomaj\NetteApi\DI\NetteApiExtension

api:
	endpoints:
		- {method: GET, version: 1, package: hello, handler: App\Api\HelloHandler}
```

That is a complete API. `GET /api/v1/hello` calls `App\Api\HelloHandler` from [Getting started](/guide/getting-started#_4-write-the-handler). You still need the API route from [step 2 of Getting started](/guide/getting-started#_2-route-the-api-to-apipresenter). The `application: mapping` for the `Api` module is added by the extension; if you already have one, yours is kept.

Every mistake is found when Nette compiles the container, not when a client calls the endpoint: an unknown handler class, a typo in an authorization name, the same endpoint twice. The error message says which endpoint and what to change.

## What the extension registers

| Service | Class | Change it with |
| --- | --- | --- |
| `api.decider` | `ApiDecider` | `api.endpoints` |
| `api.presenter` | `ApiPresenter` | `api.cors`, `api.logging` |
| `api.outputConfigurator` | `EnvConfigurator` | `api.outputConfigurator` |
| `api.errorHandler` | `DefaultErrorHandler` | `api.errors` |
| `api.ipDetector` | `IpDetector` | `api.ipDetector` |
| `api.logger` | only when you set it | `api.logger` |

With an empty `api:` section you get no endpoints, no CORS headers, the 3.x error format and error details unless `APP_ENV=production`. That is the `services:` setup from Getting started, except that Getting started uses `DebuggerConfigurator` (set `outputConfigurator: debugger` to get it) and the presenter there sends no CORS headers either; `cors: {mode: '*'}` sends `Access-Control-Allow-Origin: *`.

::: info Your own services win
If the `services:` section already has an `ApiDecider`, `ApiPresenter`, error handler, output configurator or IP detector, the extension uses yours and adds its configuration to it. So you can switch to the extension one endpoint at a time, see [Moving from services](#moving-from-services).
:::

## Endpoints

Each item of `api.endpoints` is one endpoint:

| Key | Required | Meaning |
| --- | --- | --- |
| `method` | yes | HTTP method, `GET`, `post`, ... (case does not matter) |
| `version` | yes | `1`, `2`, `'2.1'` without the `v`; the URL is `/api/v{version}/...`. Write a version with a dot in quotes, neon reads `2.10` as the number `2.1` |
| `package` | yes | the first part of the URL after the version, without a slash |
| `action` | no | the second part, `/api/v1/users/detail` has the action `detail`, without a slash; `'{id}/detail'` (quoted) is a URL template, see [Typed input](/guide/typed-input#path-values-and-url-templates) |
| `handler` | yes | the handler, see below |
| `authorization` | no | who may call it, see [Authorization](#authorization-and-rate-limits) |
| `authorize` | no | which roles and permissions of `nette/security` the caller needs, see [Roles and ACL](#roles-and-acl) |
| `rateLimit` | no | how often, see [Authorization](#authorization-and-rate-limits) |
| `deprecation` | no | `since`, `sunset`, `link`, `replacement`: the endpoint ends, see [Deprecation](/guide/deprecation) |
| `idempotency` | no | `true`, `false` or `{ttl, required}`: a repeated request with the same `Idempotency-Key` header gets the first response, see [Idempotency keys](/guide/idempotency) |

```yaml
api:
	endpoints:
		# GET /api/v1/users
		- {method: GET, version: 1, package: users, handler: App\Api\UsersListHandler}
		# GET /api/v1/users/detail?id=5
		- {method: GET, version: 1, package: users, action: detail, handler: App\Api\UserDetailHandler}
		# GET /api/v1/users/5/detail, the id is read by a #[Path] property
		- {method: GET, version: 1, package: users, action: '{id}/detail', handler: App\Api\UserDetailByPathHandler}
		# POST /api/v1/users
		- {method: POST, version: 1, package: users, handler: App\Api\UserCreateHandler}
		# GET /api/v2.1/users
		- {method: GET, version: '2.1', package: users, handler: App\Api\V2\UsersListHandler}
```

Endpoints are registered in this order, which is also the order in the [endpoint listing](/guide/openapi) and in the [web console](/guide/console).

The same method, version, package and action twice stops the compilation:

```
Endpoint GET /v1/users is defined twice: in api.endpoints[0] and in api.endpoints[3]. Remove one of them, or change the method, version, package or action of one so the URLs differ.
```

### The handler

You can write the handler in three ways:

```yaml
api:
	endpoints:
		# 1. a class: the extension creates it with autowiring
		- {method: GET, version: 1, package: users, handler: App\Api\UsersListHandler}

		# 2. a class with arguments: a statement, like in services:
		- {method: GET, version: 1, package: export, handler: App\Api\ExportHandler(%tempDir%/exports)}

		# 3. a service from the services: section
		- {method: GET, version: 1, package: reports, handler: @reportsHandler}

services:
	reportsHandler: App\Api\ReportsHandler(%tempDir%/reports)
```

- **A class** becomes a service, so its constructor gets other services by autowiring, the same as any other service. One class used by more endpoints is one service. When the `services:` section already has an autowired service of exactly that class, the extension uses it.
- **A statement** `Class(arguments)` is a new service only for this endpoint.
- **`@name`** is the service with that name. Write it without quotes, `'@name'` in quotes is a plain string in neon.

Handlers are created only when their endpoint is called, so an API with a hundred endpoints does not create a hundred objects on every request.

## Authorization and rate limits

Name the authorizations and rate limits once, then use the names in endpoints:

```yaml
parameters:
	adminPassword: change-me
	apiTokens:
		secret-token: '*'

api:
	authorizations:
		token: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(Tomaj\NetteApi\Misc\StaticTokenRepository(%apiTokens%))
		admin: Tomaj\NetteApi\Authorization\BasicAuthentication([admin: %adminPassword%])
	rateLimits:
		strict: {algorithm: fixedWindow, limit: 2, interval: 1 minute}

	endpoints:
		- {method: GET, version: 1, package: users, handler: App\Api\UsersListHandler, authorization: token}
		- {method: DELETE, version: 1, package: users, handler: App\Api\UserDeleteHandler, authorization: admin, rateLimit: strict}
```

`authorization` and `rateLimit` of an endpoint accept:

| Value | Meaning |
| --- | --- |
| a name from `api.authorizations` / `api.rateLimits` | that object, shared by all endpoints that use the name |
| `rateLimit` only: a list of names, or `{limit, interval, ...}` | the policies are checked in order until one rejects the request; an inline limit of this endpoint, see [Rate limiting](/guide/rate-limit) |
| `@service` | a service from `services:` |
| a class or `Class(arguments)` | a new object for this endpoint |
| `false` | none, even when there is a default |
| nothing | the default from `api.defaults`, else no authorization and no rate limit |

### Defaults

Most APIs protect almost every endpoint. Set the authorization and the rate limit once in `api.defaults` for all endpoints, then change them only where an endpoint needs something else:

```yaml
api:
	authorizations:
		token: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(Tomaj\NetteApi\Misc\StaticTokenRepository(%apiTokens%))
		admin: Tomaj\NetteApi\Authorization\BasicAuthentication([admin: %adminPassword%])
	rateLimits:
		normal: {algorithm: slidingWindow, limit: 100, interval: 1 minute}
		strict: {algorithm: fixedWindow, limit: 5, interval: 1 minute}
	defaults:
		authorization: token
		rateLimit: normal
	endpoints:
		# token and normal, from the defaults
		- {method: GET, version: 1, package: users, handler: App\Api\UsersListHandler}
		# admin instead of token, the rate limit stays normal
		- {method: DELETE, version: 1, package: users, handler: App\Api\UserDeleteHandler, authorization: admin}
		# public and with the strict rate limit
		- {method: POST, version: 1, package: login, handler: App\Api\LoginHandler, authorization: false, rateLimit: strict}
		# public and without a rate limit
		- {method: GET, version: 1, package: hello, handler: App\Api\HelloHandler, authorization: false, rateLimit: false}
```

Each of the two keys is decided on its own: an endpoint without the key uses the default, a name or a class replaces it, `false` turns it off. `api.defaults` itself does not take `false`, leave the key out when you want no default. Use a name from `api.authorizations` / `api.rateLimits` as the default, so all endpoints share one object; a class name there creates a new object for every endpoint.

A class of the wrong type stops the compilation too, for example a handler class used as an authorization:

```
Class 'App\Api\HelloHandler' in api.authorizations.token must implement Tomaj\NetteApi\Authorization\ApiAuthorizationInterface, but it does not. Implement the interface in the class, or use another class.
```

A typo in a name stops the compilation and lists the names you defined:

```
Unknown authorization 'tokne' in the authorization of endpoint GET /v1/users (api.endpoints[0]), it is not a name from api.authorizations nor an existing class. Did you mean 'token'? Names defined in api.authorizations: 'token'. Or use @serviceName, a class implementing Tomaj\NetteApi\Authorization\ApiAuthorizationInterface, or a statement like App\MyClass(arguments). To add the name, write api: {authorizations: {tokne: App\Api\MyAuthorization}}.
```

Read [Authorization](/guide/authorization) and [Rate limiting](/guide/rate-limit) for the classes you can use.

### Roles and ACL

With `nette/security` installed, an endpoint can ask for the roles and the permissions of the application. The `authorize` key takes one rule or a list of rules, and every rule must pass:

```yaml
api:
	security:
		identityResolver: App\Security\ApiUsers
	authorizations:
		token: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(Tomaj\NetteApi\Misc\StaticTokenRepository(%apiTokens%))
	defaults:
		authorization: token
	endpoints:
		- {method: GET, version: 1, package: reports, handler: App\Api\ReportHandler, authorize: {role: admin}}
		- {method: DELETE, version: 1, package: articles, handler: App\Api\ArticleDeleteHandler, authorize: [{role: editor}, {resource: article, privilege: delete}]}
```

| Key | Meaning |
| --- | --- |
| `endpoints: authorize` | `{role, resource, privilege}` or a list of them; `#[Authorize]` attributes of the handler class add to it |
| `security: identityResolver` | an `IdentityResolverInterface` that turns an accepted token into a `Nette\Security\IIdentity`; every token authorization of the container gets it |
| `security: authorizator` | the `Nette\Security\Authorizator` that answers the rules with a resource; by default the only service of that type |

The extension wraps the authorization of such an endpoint in `AclAuthorization`. Nobody known answers `401`, a known caller that a rule refuses answers `403`. See [Roles and ACL](/guide/nette-security).

## Errors

`api.errors.format` picks the [error format](/guide/errors):

```yaml
api:
	errors:
		# default: {"status":"error","message":"..."}, the 3.x format
		# problemDetails: RFC 9457 application/problem+json for every error
		# negotiating: problem details only for clients that send Accept: application/problem+json
		format: problemDetails
		typeBaseUri: https://api.example.com/problems/
```

`typeBaseUri` is the start of the problem `type` (`https://api.example.com/problems/not-found`), see [Problem Details](/guide/problem-details). It works only with `problemDetails` and `negotiating`.

Your own error handler goes to `handler` instead:

```yaml
api:
	errors:
		handler: App\Api\MyErrorHandler
```

## Output configurator

`api.outputConfigurator` decides whether error responses show the exception message and whether outputs are validated, see [Outputs](/guide/outputs):

| Value | Class |
| --- | --- |
| nothing, or `env` | `EnvConfigurator`: details unless `APP_ENV=production` |
| `debugger` | `DebuggerConfigurator`: details when Tracy is installed and in development mode |
| `query` | `QueryConfigurator`: details with `?error_detail=1` |
| a class, `Class(arguments)` or `@service` | your own `ConfiguratorInterface` |

```yaml
api:
	outputConfigurator: Tomaj\NetteApi\Output\Configurator\EnvConfigurator('APP_ENV', 'production')
```

## CORS

```yaml
api:
	cors:
		# the origins that may call the API from a browser
		allowedOrigins: [https://app.example.com, 'http://localhost:3000']
		# send Access-Control-Allow-Credentials: true to them (cookies)
		allowCredentials: true
		# answer OPTIONS for every endpoint
		preflight: true
```

| Key | Same as | Default |
| --- | --- | --- |
| `mode` | `setCorsHeader()`: `'*'`, `'off'`, `'reflect-unsafe'` ([unsafe](/guide/cors#can-i-keep-the-auto-behaviour-in-4-0), the old `'auto'`) or one origin (`'auto'` fails the compilation with the allowlist to use instead) | `'off'` |
| `allowedOrigins` | `setCorsAllowedOrigins()` | not set |
| `originValidator` | `setCorsOriginValidator()`: a class, `@service` or statement implementing `CorsOriginValidatorInterface` ([dynamic origins](/guide/cors#dynamic-origins)), cannot be combined with `mode` or `allowedOrigins` | not set |
| `allowCredentials` | the second argument of `setCorsAllowedOrigins()` / `setCorsOriginValidator()`, needs `allowedOrigins` or `originValidator` | `false` |
| `preflight` | `enableGlobalPreflight()`: `true`, or a map of headers for `CorsPreflightHandler` | `false` |

```yaml
api:
	cors:
		mode: 'off'
		preflight:
			Access-Control-Allow-Headers: [Content-Type, Authorization]
			Access-Control-Max-Age: '600'
```

Without `mode` the extension sends no CORS headers, the same as `ApiPresenter` on its own. A browser app on another origin needs `allowedOrigins` or `mode`. If you register your own `ApiPresenter` with `setCorsHeader()` in `services:`, the extension keeps that value. The [CORS](/guide/cors) page explains what each mode sends.

## Logging

```yaml
api:
	logger: App\Api\DatabaseLogger
	logging:
		maskHeaders:                 # true (default) | false | a list | a map
			add: [X-Session]
			remove: [Set-Cookie]
			patterns: {add: [x-signature-*], remove: ['*key*']}
		maskQueryParams:             # true (default) | false | a list | a map
			add: [session_id]
		masking: partial             # full (default) | partial | hash | omit | your masker
```

Secret headers and query parameters are masked by default, also without the `logging:` section. Each key is optional:

| Key | Values |
| --- | --- |
| `maskHeaders` | `true` (default), `false` (off, with the patterns and the authorization names), a list that replaces the default names, or `{names, add, remove, patterns}`; `patterns` is `true`, `false`, a list or `{add, remove}` |
| `maskQueryParams` | `true` (default), `false`, a list that replaces the default names, or `{names, add, remove}` |
| `masking` | `full` (default), `partial`, `hash`, `omit`, or your `LogValueMaskerInterface` as `Class`, `Class(args)` or `@service` |
| `hashKey` | the HMAC key for `masking: hash`, for example `%env.API_LOG_HASH_KEY%` |

A map applies `names`, then `add`, then `remove`. The names used by your `HeaderApiKeyAuthentication`, `QueryApiKeyAuthentication` and `CookieApiKeyAuthentication` are masked too. Do not change the same thing in the `setup:` of your `ApiPresenter` service as well; the extension would replace it, so compiling fails. See [Logging](/guide/logging#neon-reference) for every form, the defaults, the modes and the logged output.

## Middlewares

```yaml
api:
	middlewares:
		- Middlewares\ResponseTime       # a list is global
	endpoints:
		- {method: GET, version: 1, package: users, handler: App\Api\UserListHandler, middlewares: [App\Api\CacheControlMiddleware('public, max-age=60')]}
```

`middlewares` is a list of PSR-15 middlewares for every endpoint, or `{global: [...], versions: {1: [...]}}` to add some only for one API version. An endpoint can list its own. Each entry is a `Class`, `Class(args)` or `@service` that implements `Psr\Http\Server\MiddlewareInterface`; another class fails the compilation. See [Middlewares (PSR-15)](/guide/middlewares).

## IP detector

```yaml
api:
	ipDetector: App\Api\ProxyIpDetector
```

The default `IpDetector` takes the address from `Nette\Http\IRequest::getRemoteAddress()`, which trusts forwarded headers only from the proxies in `http: proxy:`. In debug mode without `http: proxy:` it logs a warning on the first request with a forwarded header. See [Which IP is counted?](/guide/rate-limit#which-ip-is-counted).

## Configuration reference

All keys with their defaults:

```yaml
api:
	outputConfigurator: null   # env | debugger | query | Class | Class(args) | @service
	ipDetector: null           # Class | Class(args) | @service, default IpDetector
	logger: null               # Class | Class(args) | @service, default no logger
	errors:
		format: null           # default | problemDetails | negotiating
		typeBaseUri: null      # with problemDetails or negotiating
		handler: null          # Class | Class(args) | @service, instead of format
	cors:
		mode: null             # '*' | 'off' | 'reflect-unsafe' (unsafe) | an origin, default 'off'
		allowedOrigins: null   # list of origins
		originValidator: null  # Class | Class(args) | @service implementing CorsOriginValidatorInterface
		allowCredentials: false
		preflight: false       # true | map of headers
	observability:
		requestId:
			header: X-Request-Id   # the header of the request and the response
		metrics:
			collector: null    # prometheus | Class | Class(args) | @service
			registry: null     # @service, a CollectorRegistry; only with prometheus
			namespace: nette_api   # only with prometheus
			endpoint: null     # {authorization, version: 1, package: metrics, action}, only with prometheus
		tracing:
			tracer: null       # opentelemetry | Class | Class(args) | @service
			provider: null     # @service, a TracerProviderInterface; only with opentelemetry
	debug:
		panel: null            # true | false, default %debugMode%
		bodyPreview: 4096      # bytes or "4 kB", 0 shows no body
	logging:
		maskHeaders: true      # false | list of headers | {names, add, remove, patterns}
		maskQueryParams: true  # false | list of parameters | {names, add, remove}
		masking: full          # partial | hash | omit | Class | Class(args) | @service
		hashKey: null          # string, only with masking: hash
	authorizations: []         # name: Class | Class(args) | @service
	rateLimits: []             # name: {algorithm, limit, interval, key, name} | Class | Class(args) | @service
	rateLimiting:
		storage: cache         # memory | redis | Class | Class(args) | @service
		redis: null            # @service with Redis (ext-redis) or Predis\Client, needed by storage: redis
		prefix: 'nette-api:rate-limit:'
		clock: null            # Class | Class(args) | @service implementing Psr\Clock\ClockInterface
		logger: null           # Class | Class(args) | @service implementing Tracy\ILogger, by default the Tracy log or error_log
	deprecation:
		gone: false            # true: 410 after the sunset date of an endpoint
	idempotency:
		storage: null         # cache | memory | redis | Class | Class(args) | @service; left out: your IdempotencyStorageInterface service, else cache
		redis: null            # @service with Redis (ext-redis) or Predis\Client, needed by storage: redis
		prefix: 'nette-api:idempotency:'
		ttl: 24 hours          # how long a response is sent again
		lockTtl: 5 minutes     # how long a request that never finished holds its key
		required: false        # true: a request without the Idempotency-Key header gets 400
		methods: [POST, PATCH] # the methods an endpoint may be idempotent with, also PUT and DELETE
	pagination:
		defaultLimit: 20       # the limit of a request without one
		maxLimit: 100          # the largest limit a request may ask for
		cursorSecret: null     # string of 16 or more characters, signs cursors
		keys: {data: data, meta: meta, links: links}
	caching:
		defaultCacheControl: null   # Cache-Control of successful responses that set none, for example no-store
		autoETag: false             # an ETag of the body for every 200 answer to GET and HEAD
	security:
		identityResolver: null # Class | Class(args) | @service implementing IdentityResolverInterface (needs nette/security)
		authorizator: null     # Class | Class(args) | @service implementing Nette\Security\Authorizator, default the only one
	defaults:
		authorization: null    # a name | Class | Class(args) | @service
		rateLimit: null        # a name | a list of names | {limit, interval, ...} | Class | Class(args) | @service
		idempotency: false     # true: every endpoint with a method of idempotency.methods
	middlewares: []            # a list (global) | {global: [...], versions: {1: [...]}}, each Class | Class(args) | @service
	openapi:
		export: null           # the snapshot file, registers the api:openapi:export command (needs symfony/console)
		format: null           # json | yaml
		version: null          # the version to export, also the default of ui.version
		baseUrl: null          # URL the API is served from, for servers in the exported document, default http://localhost
		initData: []           # merged into the exported document
		allowedEndpoints: []   # the allowedEndpoints of OpenApiHandler
		specBuilder: null      # Class | Class(args) | @service implementing SpecBuilderInterface
		ui:
			type: null         # scalar | redoc, registers the documentation page
			spec: null         # the address of the spec, required with type
			title: API documentation
			version: null      # default openapi.version
			package: docs      # the page is GET /api/v{version}/{package}[/{action}]
			action: null
			scriptUrl: null    # the viewer script, default a pinned CDN build
			scriptIntegrity: null
	endpoints: []              # {method, version, package, action, handler, authorization, authorize, rateLimit, middlewares, deprecation, idempotency}
```

An unknown key is an error, so a typo such as `cors: {origins: ...}` does not silently do nothing.

## Configuration errors

Every mistake in the `api:` section stops the container compilation with a `Nette\DI\InvalidConfigurationException`. The message names the neon key, says what is wrong and how to fix it, usually with an example. The most common ones:

| Mistake | Example | The error says |
|---|---|---|
| Unknown key | `cors: {origins: [...]}`, `pakage: users` | `Unexpected item 'api › cors › origins'`, a "did you mean" and all allowed keys of that section |
| Wrong type | `endpoints: 5`, `maskHeaders: 5` | what the key expects and an example, e.g. `Use a list of endpoints, for example endpoints: [{...}]` |
| Missing endpoint key | `- {method: GET, version: 1}` | `The mandatory item ... is missing. Every endpoint needs method, version, package and handler` |
| Unknown value | `errors: {format: problemdetails}` | `Did you mean 'problemDetails'?` and the allowed values |
| Class does not exist | `logger: App\Nope`, `logger: App\Nope(1)` | the class, the key, and to check the spelling and the composer autoload |
| Class of the wrong type | `logger: stdClass` | which interface the class must implement |
| Service does not exist or has the wrong type | `logger: @nope` | to register the service, or to use a class name |
| Quoted reference | `handler: '@users'` | to remove the quotes |
| Unknown authorization or rate limit name | `authorization: berer` | `Did you mean 'bearer'?` and the defined names |
| Invalid authorization or rate limit name | `authorizations: {my-auth: ...}` | that a name has only letters, digits and underscores |
| Two rate limits with the same `name` | `a: {limit: 5, interval: 60, name: x}`, `b: {limit: 9, interval: 60, name: x}` | that they would share their counters, to give each its own name |
| An inline limit with the `name` of a named policy | `rateLimits: {perIp: {limit: 5, interval: 60}}`, `rateLimit: {limit: 1, interval: 60, name: perIp}` | the named policy, to give the inline limit its own name or to use `rateLimit: perIp` |
| A wrong Redis client | `rateLimiting: {storage: redis, redis: redis}` | that it is not a `@service` nor a Redis client, and how to write it |
| An endpoint that cannot be idempotent | `idempotency: true` on a `GET` endpoint, on a method that is not in `idempotency.methods`, or with an authorization without `AuthorizationIdentityInterface` | that a `GET` is safe to repeat, to add the method, or to implement `getIdentity()` |
| Idempotency settings that would be ignored | `idempotency: {redis: @redis}` without `storage: redis`, `methods: []` | to add `storage: redis` or to remove the key, to list the methods |
| Typo in the HTTP method | `method: GETT` | `Did you mean 'GET'?` and the HTTP methods |
| Invalid version, package or action | `version: v1`, `package: users/list`, `package: 'u x'` | which characters are allowed, with an example |
| Duplicate endpoint | two `GET /v1/users` | both places |
| `errors.handler` with `format` or `typeBaseUri` | `errors: {handler: ..., format: problemDetails}` | to keep only one of them |
| `typeBaseUri` without a problem details format, or not an absolute URI | `typeBaseUri: example.com/errors` | to add `format: problemDetails`, or to use e.g. `https://example.com/errors/` |
| Invalid CORS settings | `mode: ''`, `mode: https://a.com/path`, `allowedOrigins: []`, `allowCredentials` without `allowedOrigins` or `originValidator`, `originValidator` together with `mode` or `allowedOrigins`, a validator without `CorsOriginValidatorInterface` | the valid modes or origins, what to remove or which interface to implement, with an example |
| Empty or invalid header list | `preflight: {}`, `maskHeaders: []`, `maskHeaders: ['X Secret']` | to use `true` for the defaults, `false` to turn the masking off, or to write only header names |
| Masking entry that is not there or is malformed | `maskHeaders: {remove: [Set-Cokie]}`, `maskHeaders: {remove: [X-Auth-Token]}`, `maskQueryParams: {add: ['token[]']}` | `Did you mean 'Set-Cookie'?` and the current list, the pattern that masks the header, or to write only the name |
| Same entry in `add` and `remove`, or an empty map | `maskHeaders: {add: [X-A], remove: [X-A]}`, `maskHeaders: {}`, `patterns: {}` | to keep it in one of them, or to use `true` or `false` |
| Invalid header pattern | `patterns: [token]`, `patterns: {add: ['*']}`, `patterns: ['x auth*']` | to use `*` or add it as a name, that it would match every header, or which characters are allowed |
| Unknown masking mode or wrong `hashKey` | `masking: hashed`, `hashKey` with `masking: full`, `hashKey: ''` | `Did you mean 'hash'?` and the modes, to use `masking: hash`, or a long random key |
| `logging:` key and `ApiPresenter` setup change the same thing | `maskHeaders: false` and `- addMaskedLogHeader(X-A)` in `services:` | that the extension would replace the setup, and how to move the call into the key |
| Discovery path is missing or is a file | `paths: [%appDir%/Api/UsersHandler.php]` | to use a directory |
| `discovery.namespace` without `paths`, or matching no class | `discovery: {namespace: App}` | to add the paths, or the namespaces that were found |
| `api.openapi` settings of the command without `export`, or of the page without `ui.type` | `openapi: {baseUrl: https://example.com}`, `ui: {title: Books}` | which keys have nothing to configure, and to add `export` or `type`, or to remove them |
| `export` without `symfony/console` | `openapi: {export: openapi.yaml}` | to run `composer require symfony/console`, or to remove `export` |
| `ui.type` without `ui.spec` or a version | `ui: {type: scalar}` | the address of the spec and the version to add, with an example |
| Roles and ACL without `nette/security` | `authorize: {role: admin}`, `security: {...}` | to run `composer require nette/security` |
| Invalid rule | `authorize: {privilege: edit}`, `authorize: {}`, `#[Authorize]` on a method | that a rule needs a role or a resource, that a privilege belongs to a resource, or to move the attribute to the class |
| Rules on an endpoint that knows no caller | `authorization: false` with `authorize`, rules with `BasicAuthentication` | to use a token authorization with `security.identityResolver`, `NetteUserAuthorization`, or to implement `IdentityAuthorizationInterface` |
| A resource rule and no authorizator, or several | `authorize: {resource: article}` with no `Nette\Security\Authorizator` service | to register one, or to choose one with `security: {authorizator: @name}` |
| Option and your own service of the same type | `logger: ...` and a logger in `services:` | to remove one of them |

## Moving from services

The extension uses the services you already have. Add it, then move one endpoint at a time from `addApi()` to `api.endpoints`:

```yaml
extensions:
	api: Tomaj\NetteApi\DI\NetteApiExtension

services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
	- Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator
	- Tomaj\NetteApi\Error\DefaultErrorHandler
	apiDecider:
		factory: Tomaj\NetteApi\ApiDecider
		setup:
			# not moved yet
			- addApi(Tomaj\NetteApi\EndpointIdentifier('GET', 1, 'old'), App\Api\OldHandler(), Tomaj\NetteApi\Authorization\NoAuthorization())

api:
	endpoints:
		# moved
		- {method: GET, version: 1, package: hello, handler: App\Api\HelloHandler}
```

Both endpoints end up in your `apiDecider`. When all of them are moved, delete the `services:` lines.

::: warning Browsers on other origins need api: cors
Your `apiPresenter` sends no CORS headers by default, and with the extension and no `api: cors` that stays so. If browsers on other origins call the API, add `cors: allowedOrigins: [...]`, or `cors: mode: '*'` to allow every origin. A `setCorsHeader()` in your presenter's `setup:` is kept.
:::

Setting an option and having the same service in `services:` is a conflict, because the extension would not know which one you mean:

```
api.errors is set, but service 'errorHandler' of type Tomaj\NetteApi\Error\ErrorHandlerInterface is registered in the services section too, and the api extension does not know which one to use. Remove api.errors, or remove the service 'errorHandler'.
```

## Design decisions

Deliberate limits of the extension. Each one has a backlog issue with the pros, the cons and when it would be added.

### `openapi:` does not register the spec endpoint

[`api: openapi:`](/guide/openapi-export#configuration) configures the export command and the [documentation page](/guide/api-docs-ui). The endpoint that serves the spec is still registered like any other one, in `api: endpoints:` with the arguments of `OpenApiHandler`.

- **Why:** the handler has several options (`initData` with info, servers and security, `allowedEndpoints`, `specBuilder`), and a second way to register the same endpoint adds schema and documentation to keep in sync. The command has no endpoint, so a section is the only place for its settings.
- **Cost:** `initData` and `allowedEndpoints` are written twice when you want the same values in the command and in the served document. Put them in one neon parameter, as [the example](/examples/openapi-snapshot) does.
- **When it would make sense:** most projects copy the same block, or the extension can fill in useful defaults, such as security schemes from `api: authorizations:`. See [#230](https://github.com/tomaj/nette-api/issues/230).

Decisions about [attribute endpoints](/guide/attributes#design-decisions) are on their page.

## FAQ

### Do I have to use the extension?

No. The `services:` configuration from 3.x works without any change. The extension is a shorter way to write the same thing.

### Why does my endpoint answer 404?

Check the API route from [Getting started](/guide/getting-started#_2-route-the-api-to-apipresenter). The extension registers the presenter and maps the `Api` module to it, but the route is yours. If your `application: mapping` has its own `Api` entry, the extension keeps it, so it must point to the namespace of the `ApiPresenter` you use (`Tomaj\NetteApi\Presenters\*Presenter` unless you have your own subclass).

### Why does the browser say the CORS header is missing?

With the extension, CORS is off until you configure it. Add the origins of your frontend to `api: cors: allowedOrigins`, or set `mode`, see [CORS](#cors).

### Why does `handler: '@myHandler'` say the service does not exist?

In neon a quoted `'@myHandler'` is a plain string that starts with `@`. Write `@myHandler` without quotes.

### Can a handler get other services in its constructor?

Yes. A handler written as a class is created with autowiring, like any service. See the `UserRepository` in the [example](/examples/di-extension).

### How do I make one endpoint public when there is a default authorization?

Set `authorization: false` on that endpoint.

### Can I set the authorization and the rate limit for all endpoints and change them for one?

Yes. Put them in `api.defaults`, then write `authorization` or `rateLimit` only on the endpoints that differ: a name to use another one, `false` for none. See [Defaults](#defaults).

### How do I see what the extension generated?

Open the compiled container in `temp/cache/nette.configurator/`. The `createServiceApi__decider()` method has an `addApi()` call for each endpoint.

### Can another extension add endpoints?

Yes, call `addEndpoint()` on the API extension in its `loadConfiguration()`. The duplicate check covers these endpoints too:

```php
use Nette\DI\CompilerExtension;
use Tomaj\NetteApi\DI\EndpointDefinition;
use Tomaj\NetteApi\DI\NetteApiExtension;

final class ReportsExtension extends CompilerExtension
{
    public function loadConfiguration(): void
    {
        foreach ($this->compiler->getExtensions(NetteApiExtension::class) as $api) {
            $api->addEndpoint(new EndpointDefinition(
                method: 'GET',
                version: 1,
                package: 'reports',
                action: null,
                handler: \App\Api\ReportsHandler::class,
                authorization: null, // null: api.defaults, false: none
                rateLimit: null,
                source: 'ReportsExtension', // shown in error messages
            ));
        }
    }
}
```

Register it after the API extension in `extensions:`.

### Where is a complete project?

In [examples/di-extension](/examples/di-extension). Its `e2e.sh` test runs in CI.

## Can I declare endpoints on the handler classes instead?

Yes, with `#[Get]`, `#[Post]` and the other attributes. The extension reads them at compile time and checks them together with `endpoints`. See [Attribute endpoints](/guide/attributes).
