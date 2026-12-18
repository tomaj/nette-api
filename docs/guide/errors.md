---
title: Error handling
description: How Nette API turns exceptions, wrong input, failed authorization and broken outputs into JSON with DefaultErrorHandler, and how to wrap it in your own handler.
---

# Error handling

`ApiPresenter` never builds error responses itself. It calls the `ErrorHandlerInterface` service, usually `DefaultErrorHandler`.

## The interface and the default answers

| Method | Called when | DefaultErrorHandler answers |
| --- | --- | --- |
| `handle(Throwable, array $params)` | `handle()` threw | `500 Internal server error`, logs the error |
| `handleInputParams(array $errors)` | params are invalid, or a handler throws `InvalidPaginationException` | `400 wrong input` |
| `handleSchema(array $errors, array $params)` | the output check failed | `500 Internal server error`, logs the error |
| `handleAuthorization(ApiAuthorizationInterface, array $params)` | `authorized()` is false | `401` with `getErrorMessage()` |
| `handleForbidden(ApiAuthorizationInterface, array $params)` | the caller is known and not allowed: a [role or ACL rule](/guide/nette-security) refused it | `403` with `getErrorMessage()`, `Access denied` for a rule |
| `handleAuthorizationException(Throwable, array $params)` | `authorized()` threw | `500 Internal server error`, logs the error |
| `handleNotFound(EndpointInterface)` | no endpoint matches the URL | `404 Unknown api endpoint` |
| `handleRateLimit(RateLimitResponse)` | the rate limit is reached and has no own response | `429 Too many requests.`, plus `Retry after N seconds.` when the time is known |
| `handleUnsupportedMediaType(string $detail)` | a typed handler gets a body of a content type it does not accept | `415 unsupported media type`, with the accepted types in `detail` only when error details are on |
| `handleGone(EndpointInterface)` of `GoneErrorHandlerInterface` (4.0.0) | the endpoint is past its sunset date and `gone` is on, see [Deprecation](/guide/deprecation); a handler without the interface gets the default answer | `410 This api endpoint is gone` |
| `handlePreconditionFailed()` | `If-Match` or `If-None-Match` does not fit the current version, see [Caching](/guide/caching) | `412 precondition failed` |

All of them return a `ResponseInterface`; `DefaultErrorHandler` returns a `JsonApiResponse` with `status: error` and `message`.

The `409` and `422` of an [idempotency key](/guide/idempotency#errors) are not in `ErrorHandlerInterface`. An error handler answers them when it also implements `IdempotencyErrorHandlerInterface` (`handleIdempotencyConflict()`, `handleIdempotencyMismatch()`), as the built-in ones do; without it they are sent in the format of `DefaultErrorHandler`.

::: tip Since 4.0.0
`handleNotFound()`, `handleRateLimit()`, `handleUnsupportedMediaType()` and `handleForbidden()` are new, so `404`, `429`, `415` and `403` can be changed in one place, and so is `handlePreconditionFailed()` for `412`. Your own error handler must add them. The methods return `ResponseInterface` instead of `JsonApiResponse`. `handleAuthorizationException()` no longer sends the exception message unless error details are on. See the [upgrade guide](/upgrade).
:::

For new projects we recommend RFC 9457 `application/problem+json` errors with `ProblemDetailsErrorHandler`, see [Problem Details](/guide/problem-details). `DefaultErrorHandler` stays the default so that clients reading `message` keep working.

## Error details

`DefaultErrorHandler(ConfiguratorInterface)` adds `detail` when the configurator's `showErrorDetail()` is true: the exception message for `500` (also from `authorized()`), the errors per field for `400`, the schema errors for a broken output.

```json
{"status":"error","message":"Internal server error","detail":"Database connection refused"}
```

Which configurator to use is described in [Outputs](/guide/outputs#when-outputs-are-validated). In production details should be off.

## Your own error handler

`DefaultErrorHandler` is `final`, so wrap it. The [logging example](/examples/logging-errors) turns one exception into `503` and leaves the rest to the default:

<<< @/../examples/logging-errors/app/AppErrorHandler.php

```yaml
services:
	defaultErrorHandler:
		factory: Tomaj\NetteApi\Error\DefaultErrorHandler
		autowired: false
	- App\AppErrorHandler(@defaultErrorHandler)
```

`autowired: false` keeps a single `ErrorHandlerInterface` for autowiring.

## FAQ

### Why does production answer 400 without saying which field is wrong?

`DefaultErrorHandler` hides `detail` for every code when `showErrorDetail()` is false, including `400`. `DefaultErrorHandler` is `final`, so implement `ErrorHandlerInterface`, delegate every method to the wrapped `DefaultErrorHandler` as in [Your own error handler](#your-own-error-handler), and in `handleInputParams()` return `new JsonApiResponse(400, ['status' => 'error', 'message' => 'wrong input', 'detail' => $errors])`.

### How do I send a 404 for a missing record?

Return it from the handler: `new JsonApiResponse(404, [...])`. Error handlers are for unexpected failures. See [Handlers](/guide/handlers).

### Where do I see the exception?

In the Tracy log directory, `exception.log` and an HTML file per exception; without `tracy/tracy`, in PHP's `error_log`. The [logging example](/examples/logging-errors) checks it.

### Can authorization errors carry their own status code?

Your error handler decides; `handleAuthorization()` and `handleForbidden()` get the authorization object and can read anything from it. See [Authorization](/guide/authorization).

### Is a broken output an error in production?

Only if the configurator validates outputs there. With `EnvConfigurator` and `APP_ENV=production` the response is sent unchecked.
