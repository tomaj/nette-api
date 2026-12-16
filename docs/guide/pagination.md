---
title: Pagination
description: 'Offset and cursor pagination for Nette API endpoints: page, limit and signed cursor params, the data, meta and links response, the RFC 8288 Link header built through ApiLink, the OpenAPI params and wrapper schema, the api: pagination: neon keys and typed input DTOs.'
---

# Pagination

Since 4.0.0 an endpoint gets the same pagination params, response shape, `Link` header and OpenAPI description without code of its own. There are two kinds:

| | Offset | Cursor |
| --- | --- | --- |
| Params | `page`, `limit` | `cursor`, `limit` |
| Class | `OffsetPagination` | `CursorPagination` |
| Use it for | a list the client may open at any page, with a total | a long or changing list that the client reads page after page |
| Response meta | `limit`, `total`, `page`, `pages` | `limit`, `next_cursor`, `prev_cursor` |

The classes are in `Tomaj\NetteApi\Pagination`. The settings are in `api: pagination:` of the [DI extension](/guide/di-extension) and reach your handler as the `PaginationConfig` service.

## Settings

```yaml
api:
	pagination:
		defaultLimit: 20                        # used when a request has no limit, default 20
		maxLimit: 100                           # the largest limit a request may ask for, default 100
		cursorSecret: %env.API_CURSOR_SECRET%   # signs cursors, at least 16 characters, needed only for cursor pagination
		keys: {data: data, meta: meta, links: links}   # the names of the three keys of the response

services:
	apiLink: Tomaj\NetteApi\Link\ApiLink      # the handlers below take it to build the links
```

The extension does not register `ApiLink`, so add it as above when a handler builds links. See [Links](/guide/links).

The container does not compile when `defaultLimit` is below 1, `maxLimit` is below `defaultLimit`, the secret is shorter than 16 characters or two keys have the same name. A secret read from env is known only when the container starts, so a short one fails when the `PaginationConfig` service is created, not when the container compiles.

## Offset pagination

```php
use Tomaj\NetteApi\Pagination\PaginationConfig;

final class ProductListHandler extends BaseHandler
{
    public function __construct(private readonly PaginationConfig $pagination, private readonly ApiLink $apiLink)
    {
        parent::__construct();
    }

    public function params(): array
    {
        return $this->pagination->offsetParams();   // page and limit
    }

    public function outputs(): array
    {
        return [$this->pagination->offsetOutput($itemSchema)];
    }

    public function handle(array $params): ResponseInterface
    {
        $page = $this->pagination->offsetFromParams($params);
        $items = $repository->find(limit: $page->limit, offset: $page->offset());

        return $this->pagination->offsetResponse($items, $page, total: $repository->count(), links: $this->paginationLinks($this->apiLink));
    }
}
```

`GET /api/v1/products?page=2&limit=20` answers:

```json
{
  "data": [{"id": 21, "name": "Product 21"}],
  "meta": {"limit": 20, "total": 134, "page": 2, "pages": 7},
  "links": {
    "first": "https://example.com/api/v1/products?page=1&limit=20",
    "prev": "https://example.com/api/v1/products?page=1&limit=20",
    "next": "https://example.com/api/v1/products?page=3&limit=20",
    "last": "https://example.com/api/v1/products?page=7&limit=20"
  }
}
```

`prev` is missing on the first page and `next` on the last one. A page past the end answers an empty list with a `prev` link to the last page.

Without `PaginationConfig` the same is a static call with the limits as arguments: `OffsetPagination::params(defaultLimit: 20, maxLimit: 100)`, `OffsetPagination::fromParams($params, 20, 100)` and `PaginatedResponse::offset($items, $page, $total, $links)`.

## Cursor pagination

A cursor tells where the next page starts, for example the id of the last item. It is any JSON value. The API signs it with HMAC-SHA256 and the client sends it back as is, so it is opaque and cannot be changed:

```php
public function params(): array
{
    return $this->pagination->cursorParams();   // cursor and limit
}

public function handle(array $params): ResponseInterface
{
    $page = $this->pagination->cursorFromParams($params);
    $afterId = is_int($page->cursor) ? $page->cursor : 0;   // null on the first page, check the type of a cursor
    $items = $repository->findAfter($afterId, $page->limit + 1);

    $hasMore = count($items) > $page->limit;
    $items = array_slice($items, 0, $page->limit);

    return $this->pagination->cursorResponse(
        $items,
        $page,
        nextCursor: $hasMore ? end($items)->id : null,      // null: no next page
        prevCursor: null,
        links: $this->paginationLinks($this->apiLink),
    );
}
```

```json
{
  "data": [{"id": 6}],
  "meta": {"limit": 5, "next_cursor": "MTA.Qn3hV1...", "prev_cursor": null},
  "links": {
    "first": "https://example.com/api/v1/events?limit=5",
    "next": "https://example.com/api/v1/events?cursor=MTA.Qn3hV1...&limit=5"
  }
}
```

The wire form of a cursor is `base64url(json).base64url(hmac)`. The signature is checked before the payload is read. A cursor that was changed, signed with another secret, longer than 2048 characters or not a string is refused. Changing the secret makes every cursor in circulation invalid, so clients start again from the first page.

The signature covers the value only, not the endpoint. Two endpoints with the same secret accept each other's cursors, so a handler checks the type of the value it reads, as the sample does with `is_int()`. A value that is too long or nested too deeply (2048 characters, 15 levels) is not signed: `encode()` throws a `LogicException` when your code builds such a cursor, so keep a short key of the last item in it, not the item.

## Bad values answer 400

`fromParams()` and `fromValues()` throw `InvalidPaginationException` for a page or a limit that is not a whole number from 1, a limit over `maxLimit` and a cursor that is not valid. `ApiPresenter` answers it with `400` and the name of the param in the error, in the same format as other input errors:

```json
{"status": "error", "message": "wrong input", "detail": {"limit": ["limit must be at most 100."]}}
```

A missing value uses the default. The params from `params()` have no value type on purpose: a value such as `page=abc` reaches `fromParams()` and is refused there, while an `INTEGER` param would turn it into `null`.

## The Link header

A response made with links sends the `Link` header of [RFC 8288](https://www.rfc-editor.org/rfc/rfc8288) with the same URLs as `links`:

```http
Link: <https://example.com/api/v1/products?page=1&limit=20>; rel="first", <https://example.com/api/v1/products?page=1&limit=20>; rel="prev", <https://example.com/api/v1/products?page=3&limit=20>; rel="next", <https://example.com/api/v1/products?page=7&limit=20>; rel="last"
```

`BaseHandler::paginationLinks($apiLink, $query)` makes the URLs with [`ApiLink`](/guide/links) from the endpoint of the handler. Pass the other query params of the request, such as a filter, as `$query`, so every link keeps them. Without links the response has no `links` key and no header. Cursor pages have `first`, `prev` and `next`.

## OpenAPI

The params are `GetInputParam`s with an OpenAPI schema, so the [spec](/guide/openapi) shows `page` (an integer from 1, default 1), `limit` (an integer from 1 to `maxLimit`, default `defaultLimit`) or `cursor` (a string). `offsetOutput()` and `cursorOutput()` return a `PaginatedOutput`: a `200` response with the wrapper around the item schema you give, under the configured key names, and a documented `Link` header. The response is also checked against it, as any other [output](/guide/outputs).

## Typed input

A handler with a [typed input DTO](/guide/typed-input) declares the params as properties and passes the values to `offsetFromValues()` or `cursorFromValues()`, which apply the same limits and throw the same exception:

```php
final readonly class EventListInput
{
    public function __construct(
        #[Query] public ?string $cursor = null,
        #[Query] #[Range(min: 1)] public ?int $limit = null,
    ) {
    }
}

public function handleDto(EventListInput $input): ResponseInterface
{
    $page = $this->pagination->cursorFromValues($input->cursor, $input->limit);
    // ...
}
```

A `null` value is the default, so a property may be `?int` with no default of its own. The maximum comes from `maxLimit` and answers `400` from `fromValues()`; declare only the lower bound on the DTO.

## Where to see it

The [pagination example](/examples/pagination) runs both kinds, including a tampered cursor, the `Link` header and the OpenAPI spec.
