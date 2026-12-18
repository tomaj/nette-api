---
title: Caching and conditional requests
description: 'ETag, Last-Modified and Cache-Control in Nette API: withETag(), withLastModified() and withCacheControl() on a response, 304 Not Modified for GET and HEAD, 412 Precondition Failed for optimistic locking with If-Match, notModified(), the api: caching: neon keys and the OpenAPI output.'
---

# Caching and conditional requests

Since 4.0.0 a response can say which version of the data it holds. A client that has that version already gets `304 Not Modified` without a body, and a client that wants to change data somebody else changed in the meantime gets `412 Precondition Failed`.

Nothing changes until a project uses it: without the methods below and without `api: caching:` the responses have the headers they had before.

## Validators and Cache-Control

`JsonApiResponse`, `XmlApiResponse`, `TextApiResponse`, `HtmlApiResponse` and `RedirectResponse` implement `CacheableResponseInterface`. Each method returns a new response:

```php
use Tomaj\NetteApi\Caching\CacheControl;

return (new JsonApiResponse(200, $data))
    ->withETag('v' . $user->version)
    ->withLastModified($user->updatedAt)
    ->withCacheControl(CacheControl::private()->maxAge(60)->mustRevalidate());
```

| Method | Header |
| --- | --- |
| `withETag('v42')` | `ETag: "v42"` |
| `withETag()` | `ETag` made of the encoded body (sha256) |
| `withETag('v42', weak: true)` | `ETag: W/"v42"` |
| `withLastModified($date)` | `Last-Modified`, always in GMT |
| `withCacheControl($cacheControl)` | `Cache-Control`; it replaces the `expiration` of a JSON or XML response |

Pass the ETag without quotes. A value with a space, a quote or a control character throws `InvalidArgumentException`.

`CacheControl` starts with `CacheControl::private()`, `CacheControl::public()` or `CacheControl::create()` and has `maxAge()`, `sharedMaxAge()`, `staleWhileRevalidate()`, `staleIfError()`, `noCache()`, `noStore()`, `noTransform()`, `mustRevalidate()`, `proxyRevalidate()` and `immutable()`.

An automatic ETag saves the transfer, not the work: the handler still builds the body. When you have a version or a change date, use it and ask `notModified()` first.

## 304 Not Modified

For `GET` and `HEAD` answered `200`, the presenter compares the validators of the response with the request:

- `If-None-Match` with the ETag (weak comparison: `W/` is ignored), or `*`
- without `If-None-Match`, `If-Modified-Since` with `Last-Modified`

When they match, the client gets `304` with the caching headers and no body.

### Skip the body

`notModified()` of `BaseHandler` answers before you build anything:

```php
public function handle(array $params): ResponseInterface
{
    $version = $this->users->version((int) $params['id']);
    if ($notModified = $this->notModified(etag: $version)) {
        return $notModified;
    }

    return (new JsonApiResponse(200, $this->users->detail((int) $params['id'])))->withETag($version);
}
```

It returns `null` when the body has to be sent, and always for other methods than `GET` and `HEAD`. It takes `etag`, `lastModified`, `weak` and `cacheControl`. Give the full response the same validators, and pass the `cacheControl` it has so the `304` says the same.

### HEAD

A `HEAD` request to a `GET` endpoint runs that endpoint, so it has the same status and headers, without a body. An endpoint of its own for `HEAD` wins.

## 412 and optimistic locking

Two clients read version `v1`. The first one writes and makes it `v2`. The second one sends `If-Match: "v1"` and has to be refused, or it overwrites the first change.

The presenter cannot check that after the handler, the data would be written already. Ask `preconditionFailed()` before you write:

```php
public function handle(array $params): ResponseInterface
{
    $user = $this->users->find((int) $params['id']);
    if ($failed = $this->preconditionFailed(etag: $user?->version)) {
        return $failed;
    }
    // ...
    $this->users->update($user->id, $params, whereVersion: $user->version);
}
```

It gives a `412` from the [error handler](/guide/errors) when:

- `If-Match` does not name the current version (strong comparison: a weak ETag never matches), or is `*` and `etag` is `null`
- `If-None-Match` names the current version, or is `*` and there is one ("create only")

A request without these headers goes on. When you require `If-Match`, check the header yourself and answer `428`.

The check and the write are two steps, so guard the write too, for example `UPDATE ... WHERE id = ? AND version = ?`. Send strong ETags for data clients write back.

A `GET` or `HEAD` answered `200` with an ETag or `Last-Modified` gets `412` as well when its `If-Match` does not fit, without any code. A response without either is not checked.

`If-Unmodified-Since` and `If-Range` are not supported.

## Defaults for the whole API

```yaml
api:
	caching:
		defaultCacheControl: no-store   # not set by default
		autoETag: false                 # an ETag of the body for every 200 answer to GET and HEAD
```

`defaultCacheControl` goes to every successful (`2xx` and `304`) response whose endpoint set neither `withCacheControl()`, an `expiration` nor its own `Cache-Control` in a [PSR-7 response](/guide/middlewares). Errors keep their headers, so `public, max-age=60` never makes a cache keep a failure.

Without the DI extension give the presenter a `CachingConfig`:

```yaml
services:
	- Tomaj\NetteApi\Caching\CachingConfig('no-store', false)
```

and call `setCaching()` on the `ApiPresenter` in its setup.

## CORS

A browser app on another origin needs two things:

- to send `If-Match` or `If-None-Match`, the preflight has to allow them, for example `api: cors: preflight: {Access-Control-Allow-Headers: [Authorization, If-Match, If-None-Match]}`
- to read `ETag`, the response needs `Access-Control-Expose-Headers: ETag`, which the library does not send; add it with a [middleware](/guide/middlewares)

See [CORS](/guide/cors).

## OpenAPI

Say on an output which headers it has:

```php
(new JsonOutput(200, $schema))->documentCaching(etag: true, lastModified: true, cacheControl: CacheControl::private()->maxAge(60))
```

The [spec](/guide/openapi) then lists the headers, a `304` for `GET` and `HEAD`, and a `412` for another method with an ETag. The settings of `api: caching:` are documented without any code. `documentCaching()` only documents: the handler sends the headers.

## Your own error handler

`ErrorHandlerInterface` has `handlePreconditionFailed()` for the `412`. `ProblemDetailsErrorHandler` answers it with the type `precondition-failed`.

A runnable project is in the [example](/examples/etag).

## FAQ

### Why is there no 304 for my error response?

Only `200` answers are revalidated. An error has no version of the resource.

### Why does the response have no-store and an ETag?

`no-store` asks caches not to keep it, so a browser will not send `If-None-Match`. A client that keeps the ETag itself still gets `304`.

### Does a POST ever answer 304 or 412 on its own?

No. The presenter never turns the answer of a write into an error. Call `preconditionFailed()` in the handler.
