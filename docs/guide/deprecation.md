---
title: Endpoint deprecation and sunset
description: 'Tell the clients of a Nette API that an endpoint ends: #[DeprecatedEndpoint] or deprecation in neon sends the Deprecation (RFC 9745), Sunset (RFC 8594) and Link headers on every response, shows the dates in OpenAPI, the console and the listing, and can answer 410 Gone after the sunset date.'
---

# Endpoint deprecation and sunset

Since 4.0.0 an endpoint can announce that it ends. Clients and gateways read the notice from the headers, so nobody learns about the end from a `404`. Marking an endpoint deprecated does not change how it works: it keeps answering, only with three more headers. Answering `410 Gone` after the sunset date is optional and off by default.

## Quick start

Put `#[DeprecatedEndpoint]` on the handler class. `since` is required, the rest is optional:

```php
use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;

#[Get(1, 'users')]
#[DeprecatedEndpoint(
    since: '2026-11-01',
    sunset: '2027-06-30',
    link: 'https://api.example.com/docs/migrate-v2',
    replacement: 'GET /api/v2/users',
)]
final class UsersV1Handler extends BaseHandler
{
}
```

Every response of `GET /api/v1/users` now has:

```http
Deprecation: @1793491200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://api.example.com/docs/migrate-v2>; rel="deprecation"
Link: </api/v2/users>; rel="successor-version"
```

::: warning Not PHP's `#[\Deprecated]`
PHP 8.4 has its own `#[\Deprecated]` attribute. It marks a function or class for the developers who call it and raises a PHP deprecation notice. `#[DeprecatedEndpoint]` marks an HTTP endpoint for the clients of your API. They do not know about each other, so use the one that matches the audience, or both.
:::

## The keys

| Key | Required | Meaning | Header |
| --- | --- | --- | --- |
| `since` | yes | when the endpoint was or will be deprecated | `Deprecation: @<unix time>` (RFC 9745) |
| `sunset` | no | when it stops working, not before `since` | `Sunset: <HTTP date>` (RFC 8594) |
| `link` | no | an absolute `http(s)` URL of the migration guide | `Link: <url>; rel="deprecation"` |
| `replacement` | no | the endpoint that replaces it: a path or an absolute URL, optionally after a method | `Link: <url>; rel="successor-version"` |

A date is written `2027-06-30`, which means midnight UTC, or with a time and an offset, `2027-06-30T12:00:00+02:00`. A `Sunset` is always sent in GMT. In PHP a `DateTimeInterface` works too. `replacement: 'GET /api/v2/users'` is sent as the path `/api/v2/users`; the method is only for people reading the code and the docs.

A value that no client could read fails when the container is compiled, with the reason: a date that does not exist, a `sunset` before `since`, a `link` that is not an absolute URL, a `replacement` that is not a path or a URL.

## The same in neon

`api.endpoints[].deprecation` takes the same keys:

```yaml
api:
	endpoints:
		- method: GET
		  version: 1
		  package: orders
		  handler: App\Api\OrdersHandler
		  deprecation:
		      since: 2026-11-01
		      sunset: 2027-06-30
		      link: https://api.example.com/docs/migrate-v2
		      replacement: GET /api/v2/orders
```

An unquoted `2026-11-01` is read by Neon as a date. The extension takes it as midnight UTC, whatever time zone PHP uses. For endpoints found by `api.discovery`, `#[DeprecatedEndpoint]` works like `#[RateLimit]`: on the class, once, and only with a route attribute. Without the DI extension pass a `Tomaj\NetteApi\Deprecation\Deprecation` as the last argument of `ApiDecider::addApi()`.

## Which responses have the headers

Every response of the endpoint: the answer of the handler, and the errors the library sends before the handler, `401` from the authorization, `429` from a rate limit, `400` for invalid input, `415`, `500`. A response of a middleware of the project gets them too, because the headers are added right after the endpoint is found. A `Link` header of the handler, for example from [pagination](/guide/pagination), stays after the ones of the deprecation. One exception: with a middleware of your project, a `Link` that a handler sets directly on the Nette response is replaced by the deprecation ones; a [PSR-7 handler](/guide/middlewares) keeps it by putting it in the response it returns. An unknown endpoint, the `404`, has none: there is nothing to announce.

## 410 Gone after the sunset date

By default the endpoint keeps working after its `sunset` date, and the header says what the date was. To switch it off on that date, turn on `gone`:

```yaml
api:
	deprecation:
		gone: true
```

From the sunset moment on, a request to the endpoint is answered `410 Gone` in the format of your [error handler](/guide/errors) (a problem detail with `type` `gone` for Problem Details), still with the three headers. The other middlewares, the authorization and the handler do not run. An endpoint without a `sunset` date never answers `410`. Without the DI extension call `$presenter->setGoneAfterSunset()`. A custom `ErrorHandlerInterface` that also implements `GoneErrorHandlerInterface` words the answer; without it the answer is a JSON error like the one of `DefaultErrorHandler`.

## OpenAPI, console and listing

- **OpenAPI:** the operation gets `deprecated: true`, `x-sunset` with the date (`2027-06-30`, or a date and time in UTC when the sunset has a time) and a note at the end of the `description`: `Deprecated since 2026-11-01. Stops working on 2027-06-30. Use GET /api/v2/users instead. Migration guide: ...`.
- **Console:** the "API is deprecated" mark is followed by the same sentence. Pass the deprecation as the last argument of `ApiConsoleControl` (`$api->getDeprecation()`).
- **Listing:** `ApiListingControl` strikes the URL through and shows the sentence under it.

## `deprecated(): bool`

It keeps working as before: the handler is marked in OpenAPI, the console and the listing. It has no date, so it sends no header, because a `Deprecation` header is a date by definition. Add `#[DeprecatedEndpoint]` when clients should be told.

## FAQ

### Do I need a `sunset` date?

No. `Deprecation` alone says "do not build on this". Add `sunset` when you know the day, so clients can plan.

### Can the endpoint be deprecated in the future?

Yes. `Deprecation: @<time>` with a time that has not come yet announces a future deprecation, as RFC 9745 allows.

### Why `Link` and not a header with the address?

RFC 9745 uses the `Link` header with `rel="deprecation"` for the page that explains the deprecation, and RFC 5829 defines `rel="successor-version"` for the replacement.

### How do I see it working?

Run the [Deprecation example](/examples/deprecation); its `e2e.sh` checks every case above with curl.
