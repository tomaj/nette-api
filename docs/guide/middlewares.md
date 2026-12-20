---
title: Middlewares (PSR-15)
description: Add standard PSR-15 middlewares to the Nette API pipeline globally, per API version and per endpoint, read the endpoint, handler, params and identity as request attributes, and use the built-in CORS, logging, rate limit and Problem Details middlewares.
---

# Middlewares (PSR-15)

`ApiPresenter` runs every request through a PSR-15 pipeline. You can add any standard middleware (`Psr\Http\Server\MiddlewareInterface`) to it: a request id, response time, a security header, your own audit trail. It works for all endpoints, for one API version or for one endpoint ([#209](https://github.com/tomaj/nette-api/issues/209)).

PSR-15 and PSR-7 are required packages in 4.0 (`nyholm/psr7`, `psr/http-message`, `psr/http-server-handler`, `psr/http-server-middleware`). Nette's own request and response stay what the handlers use, a bridge converts them to PSR-7 and back.

## The order of the pipeline

The order is the one the single `run()` method had in 3.x, now as middlewares. The outermost one comes first:

| Step | What it does |
| --- | --- |
| 1. `CorsMiddleware` | adds the CORS headers to every response, also to `404` and `401` |
| 2. endpoint lookup | finds the endpoint, sets the `endpoint`, `handler` and `api` attributes, answers `404` |
| 3. `DeprecationMiddleware` | adds the headers of a deprecated endpoint to every response after it; with `gone` on it answers `410` after the sunset date. See [Deprecation](/guide/deprecation) |
| 4. your middlewares | global, then of the API version, then of the endpoint, in the order you registered them |
| 5. `RateLimitMiddleware` | the limit of the endpoint before the authorization, `429` |
| 6. `ParamsMiddleware` | reads and validates the params |
| 7. `AuthorizationMiddleware` | `401`, `403` or `500`; sets the `identity` attributes |
| 8. `RateLimitMiddleware` | the limit that needs the identity, after the authorization |
| 9. input errors | answers invalid input with `400`; it is not logged, as in 3.x |
| 10. `LoggingMiddleware` | passes the request and the answer to your `ApiLoggerInterface` |
| 11. `IdempotencyMiddleware` | on an endpoint with [idempotency](/guide/idempotency): answers a repeated `Idempotency-Key` with the kept response, `409` or `422` |
| 12. `ConditionalRequestMiddleware` | [caching](/guide/caching) headers, `304` and `412` for `GET` and `HEAD` |
| 13. the handler | answers a params error with `415` or `500`, calls the handler, checks the output against `outputs()` |

Your middlewares run after the endpoint lookup and the deprecation step, and before the rate limit, the params and the authorization. Of your code they see the request first and the response last. A middleware can answer by itself, for example with `429` or `503`, and the steps after it do not run.

## Register a middleware

A middleware is a normal service. In the [DI extension](/guide/di-extension) list it under `api: middlewares`:

```neon
api:
	middlewares:
		- App\Api\Middleware\RequestIdMiddleware
		- Middlewares\ResponseTime
```

A list is global, it runs for every endpoint. For one API version write `global` and `versions`; a version is written as in the endpoint (`1`, `'2.1'`), without the `v`:

```neon
api:
	middlewares:
		global:
			- Middlewares\ResponseTime
		versions:
			2:
				- App\Api\Middleware\DeprecationHeaderMiddleware
```

For one endpoint add `middlewares:` to it:

```neon
api:
	endpoints:
		- {method: GET, version: 1, package: users, handler: App\Api\UserListHandler, middlewares: [App\Api\Middleware\CacheControlMiddleware('public, max-age=60')]}
```

An entry is a class, a statement with arguments, or `@service`. A class that does not implement `MiddlewareInterface` fails when the container is compiled, with the key that is wrong.

Without the extension, call `ApiPresenter::addMiddleware()` and `ApiDecider::addVersionMiddleware()` in the `setup:` of your services, and pass the list of middlewares of an endpoint as the last argument of `ApiDecider::addApi()`:

```neon
services:
	apiPresenter:
		setup:
			- addMiddleware(@requestId)
	apiDecider:
		setup:
			- addVersionMiddleware(2, @deprecation)
```

The order is global, then version, then endpoint; within each one it is the order of registration.

## Write a middleware

```php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CacheControlMiddleware implements MiddlewareInterface
{
	public function __construct(private string $value) {}

	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		return $handler->handle($request)->withHeader('Cache-Control', $this->value);
	}
}
```

A header you set this way replaces the header of the same name that the response or Nette already had, for example `Content-Type`; `Vary` and `Set-Cookie` add to the ones that are there. When a middleware of yours runs, the library renders the response of the handler once into PSR-7, so you see its finished headers and body, and what you return is what the client gets. Without a middleware of your own Nette sends the response as in 3.x, unless [caching](/guide/caching) has to read its headers or body: when `api: caching:` sets something, or a `GET` or `HEAD` answer has an ETag or `Last-Modified`, the library renders it too.

## Request attributes

`Tomaj\NetteApi\Middleware\RequestAttributes` names the attributes of the PSR-7 request:

| Constant | Value | Available |
| --- | --- | --- |
| `ENDPOINT` | the `EndpointInterface` of the matched endpoint | from your middlewares on |
| `HANDLER` | the `ApiHandlerInterface` | from your middlewares on |
| `API` | the `Api` (endpoint, handler, authorization, rate limit) | from your middlewares on |
| `PARAMS` | the validated params, `array` | after `ParamsMiddleware` |
| `IDENTITY` | the caller from `AuthorizationIdentityInterface`, `string` or `null` | after the authorization |
| `SECURITY_IDENTITY` | the caller from `IdentityAuthorizationInterface`, a `Nette\Security\IIdentity` or `null`, see [Roles and ACL](/guide/nette-security) | after the authorization |
| `APPLICATION_REQUEST` | the `Nette\Application\Request` | always |
| `STARTED` | `microtime(true)` of the start, `float` | always |
| `REQUEST_ID` | the [request ID](/guide/observability), `string` | always |
| `TRACE` | the `Trace\RequestTrace` that fills the [Tracy panel](/guide/tracy-panel) | only while the panel collects |

`PARAMS`, `IDENTITY` and `SECURITY_IDENTITY` exist only for the steps and the handler after the authorization. A middleware of yours runs before them and sees the endpoint, the handler and the API. To act on the identity, wrap the answer on the way out only if you need nothing but the response, or use [`PsrHandlerInterface`](#a-handler-with-the-psr-7-request).

## A handler with the PSR-7 request

A handler that also implements `Tomaj\NetteApi\Handlers\PsrHandlerInterface` gets the PSR-7 request with every attribute, and answers with a PSR-7 response:

```php
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;

final class StreamHandler extends BaseHandler implements PsrHandlerInterface
{
	public function handle(array $params): ResponseInterface
	{
		throw new \LogicException('handlePsr() answers');
	}

	public function handlePsr(ServerRequestInterface $request): ResponseInterface
	{
		$params = $request->getAttribute(RequestAttributes::PARAMS);
		$identity = $request->getAttribute(RequestAttributes::IDENTITY);
		// ...
	}
}
```

`params()` still describes and validates the input, and the console and OpenAPI use it. The output of a PSR-7 response is not checked against `outputs()`.

## Built-in middlewares

| Class | Registered | What it does |
| --- | --- | --- |
| `CorsMiddleware` | by default, first | the [CORS](/guide/cors) headers of `setCorsHeader()`, `setCorsAllowedOrigins()` and `api: cors` |
| `DeprecationMiddleware` | by default, after the endpoint lookup | the headers and the `410` of a deprecated endpoint, see [Deprecation](/guide/deprecation) |
| `LoggingMiddleware` | by default, near the handler | [logging](/guide/logging) with the masking of headers and the URI |
| `RateLimitMiddleware` | by default, twice | the [rate limit](/guide/rate-limit) of the endpoint |
| `IdempotencyMiddleware` | by default, inside the log | the [idempotency key](/guide/idempotency) of the endpoint |
| `ProblemDetailsMiddleware` | by you | answers the exception of a middleware that runs after it as [Problem Details](/guide/problem-details) |

`ProblemDetailsMiddleware` catches what your own middlewares throw. The errors of the handlers are still answered by `api: errors`. Put it first in the list:

```neon
api:
	middlewares:
		- Tomaj\NetteApi\Middleware\ProblemDetailsMiddleware
```

`RateLimitMiddleware` with a limiter of your own is a limit for every endpoint, for example per IP address:

```neon
api:
	rateLimits:
		everyone: {limit: 600, interval: 1 minute, key: ip}
	middlewares:
		- Tomaj\NetteApi\Middleware\RateLimitMiddleware(limiter: @api.rateLimit.everyone)
```

## Third-party middlewares

Any PSR-15 middleware works. The tests of the library run `middlewares/response-time`, and `examples/psr15-middlewares` adds it with one line. Other middleware packages need the same single line in `api: middlewares`. A middleware that reads the request body or the parsed body gets them from the request: the raw body, and the parsed body for form content types. See also [Contributte integration](/guide/contributte).

## FAQ

### Can a middleware change the request for the handler?

Yes. `$handler->handle($request->withAttribute('tenant', $id))` passes it on, and a `PsrHandlerInterface` handler reads it. A handler with `handle(array $params)` gets the params, not the request.

### Why does my middleware not see `IDENTITY`?

It runs before the authorization, see the order above. The identity is for the handler and for the steps after the authorization.

### Is the order of the response headers the same as in 3.x?

CORS first, then the rate limit headers, then the ones of the handler. A header that your middleware sets with `withHeader()` replaces one of the same name, also one that Nette sends by default (`Content-Type`, `X-Frame-Options`); `Vary` and `Set-Cookie` add up.
