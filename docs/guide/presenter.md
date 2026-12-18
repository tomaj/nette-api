---
title: ApiPresenter pipeline
description: 'The exact order of steps in Nette API ApiPresenter::run(), from CORS and endpoint lookup to authorization, handler, output check and logging, with each exit code.'
---

# ApiPresenter pipeline

`Tomaj\NetteApi\Presenters\ApiPresenter::run()` is the whole request. In 4.0 it runs as a [PSR-15 pipeline](/guide/middlewares) of the middlewares and the handlers named below, and you can add your own middlewares to it. This page follows the steps in their order, from the source.

<Diagram name="presenter-1" alt="run() sends CORS headers, finds the endpoint, checks the rate limit, reads params, checks authorization, reports param errors, calls the handler, validates the output and logs the request; exits with 404, 429, 401, 400 and 500" />

| Step | Code | Exit |
| --- | --- | --- |
| 1. CORS headers | `CorsMiddleware` | |
| 2. Endpoint | `$this->apiDecider->getApi(...)`, then `matchPath(...)` for `{name}` URLs (first when the URL has segments after the action) | `404` through `DefaultHandler` and `handleNotFound()` |
| 2b. Deprecation | `DeprecationMiddleware`, the `Deprecation`, `Sunset` and `Link` headers of a deprecated endpoint | `410` after the sunset date when `gone` is on, not logged |
| 3. Rate limit | `RateLimitMiddleware` | `429`, not logged |
| 4. Read params | `ParamsMiddleware`, `new ParamsProcessor($handler->params())` | |
| 5. Authorization | `AuthorizationMiddleware` | `401` or `500`, not logged |
| 6. Param errors | `errorHandler->handleUnsupportedMediaType()`, `errorHandler->handleInputParams()` | `415` of a typed handler, logged; `400`, not logged |
| 7. Handler | `ApiRequestHandler`, `$handler->handle($params)` | exception: `500`; `InvalidPaginationException`: `400`, logged |
| 8. Output check | `$output->validate($response)` | no match: `500` |
| 9. Logger | `LoggingMiddleware` | |
| 10. Conditional request | `ConditionalRequestMiddleware`, runs around steps 7 and 8, inside the log | `304` or `412`, logged, see [Caching](/guide/caching) |

## 1. CORS

Headers go out first, so even a `404` or `401` carries them and the browser can read the error. `setCorsAllowedOrigins()` takes precedence over `setCorsHeader()`. See [CORS](/guide/cors).

## 2. Endpoint lookup

The method and the `version`, `package` and `apiAction` route parameters go to `ApiDecider`. A `HEAD` request without an endpoint of its own takes the `GET` endpoint of the URL. An unknown URL gets `DefaultHandler`, which goes through the remaining steps; instead of calling it the presenter asks the error handler's `handleNotFound()` for the `404`, which is logged. See [ApiDecider and endpoints](/guide/api-decider).

## 3. Rate limit

```php
$results = $rateLimit->consume(new RateLimitContext($api, $request, RateLimitStage::BeforeAuthorization, $ip));
// adds RateLimit-Policy and RateLimit for every result
if (/* a result is not accepted */) {
    // 429, Retry-After, your error response or errorHandler->handleRateLimit()
}
```

Before authorization, so failed logins count. After a successful authorization (step 5) the presenter calls `consume()` again with `RateLimitStage::AfterAuthorization` and the identity, for the policies keyed by `identity`. An exception of a limiter goes to `ErrorHandlerInterface::handle()`; a storage outage does not, the request passes. See [Rate limiting](/guide/rate-limit).

## 4. Params are read

```php
$paramsProcessor = new ParamsProcessor($handler->params());
$params = $paramsProcessor->isError() ? [] : $paramsProcessor->getValues();
```

Every param is read and validated. With an error, `$params` is empty and the error waits for step 6. An exception thrown while reading, for example by the constructor of a nested DTO or by a caster, also waits: after the authorization the error handler answers it with `500`.

## 5. Authorization

`authorized()` returning `false` goes to `handleAuthorization()`: `401` with `getErrorMessage()`. When the authorization knows the caller and does not allow it, for example a [role or ACL rule](/guide/nette-security) refused it, the answer comes from `handleForbidden()`: `403`. An exception goes to `handleAuthorizationException()`: `500 Internal server error`, logged to Tracy, or to PHP's `error_log` without `tracy/tracy`; the exception message is sent as `detail` only when error details are on (3.x sent the message). See [Authorization](/guide/authorization).

## 6. Param errors

Only now, after authorization, a wrong input answers `400`:

```json
{"status": "error", "message": "wrong input", "detail": {"page": ["Field is required"]}}
```

`detail` is shown unless the configurator hides it, as `EnvConfigurator` does in production. See [Input params](/guide/params).

## 7. The handler

`handle($params)` runs inside `try`. An `InvalidPaginationException` (a wrong `page`, `limit` or `cursor`, see [Pagination](/guide/pagination)) goes to `ErrorHandlerInterface::handleInputParams()` and answers `400`. Any other `Throwable` goes to `ErrorHandlerInterface::handle()`, which logs it to Tracy, or to PHP's `error_log` without `tracy/tracy`, and answers `500`. See [Error handling](/guide/errors).

On an endpoint with [idempotency](/guide/idempotency), `IdempotencyMiddleware` runs inside the log, before the conditional request and the handler. A repeated request with the same `Idempotency-Key` header is answered there with the kept response, `409` or `422`, and the handler and the output check do not run; these answers are logged.

## 8. Output check

When `ConfiguratorInterface::validateSchema()` is true, the response is compared with each of `outputs()`; **the first match is enough**. No match goes to `handleSchema()` and `500`. An empty `outputs()` is not checked. Every code your handler returns needs an output, so a handler that returns `404` lists it. See [Outputs](/guide/outputs).

## 9. Logging

If the container has an `ApiLoggerInterface`, the request is logged with its final code and time. Secret headers and query parameters are masked first, by default as `***` (`setMaskedLogHeaders()`, `setMaskedLogQueryParams()`, `setLogMasking()`, see [the methods](/guide/logging#presenter-methods)). Steps 3, 5 and 6 returned already, so `429`, `401` and the `400` of wrong input are not logged; the `400` of a pagination mistake comes from step 7 and is. See [Logging](/guide/logging).

## Configuring the presenter

```yaml
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			- setCorsAllowedOrigins(['https://app.example.com'])
			- addMaskedLogHeader(X-Session)
```

This is the one `apiPresenter` service from [Getting started](/guide/getting-started#_3-register-the-services): add these `setup:` lines to it, or put the block in another config file under the same name and Nette merges the two. Do not register a second `ApiPresenter` service; two of them fail with "Multiple services of type Tomaj\NetteApi\Presenters\ApiPresenter found".

The class is `final`. Change its behaviour through these setters and through the services it takes from the container: `ErrorHandlerInterface`, `ConfiguratorInterface`, `ApiLoggerInterface` and `IpDetectorInterface`.

## FAQ

### Why does wrong input with a wrong token answer 401?

Authorization (step 5) runs before param errors (step 6).

### Why is my 400 turned into 500?

The handler returned `400` but no output with code `400` matches. Add one, or turn validation off in production.

### Does the rate limit see the authorized user?

Yes, a policy with `key: identity` runs after the authorization and counts per identity of an `AuthorizationIdentityInterface`. The other policies run before it, by IP or endpoint. See the [rate limit example](/examples/rate-limit).

### Is the response time logged with the rate limit or auth checks?

Only for logged requests: the time from the start of `run()` to after the output check.

### Can I add a step, for example a request ID?

Yes, with a [PSR-15 middleware](/guide/middlewares): globally, for one API version or for one endpoint. It runs after the endpoint lookup, before the rate limit.
