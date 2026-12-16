---
title: 'Example: pagination'
description: 'Runnable Nette API example with offset and cursor pagination: page, limit and signed cursor params, data, meta and links in the body, the Link header, a tampered cursor answering 400, a typed input DTO and the OpenAPI wrapper schema.'
---

# Example: pagination

`GET /api/v1/products?page=2&limit=5` returns one page of 23 products by offset. `GET /api/v1/events?limit=5` returns 12 events by cursor, with a signed cursor in every link. Both answer `data`, `meta` and `links` and send the `Link` header.

<ProjectSource name="pagination" :files="['config/common.neon', 'app/Api/ProductListHandler.php', 'app/Api/EventListHandler.php', 'app/Api/Input/EventListInput.php', 'e2e.sh']" />

| Request | Response |
| --- | --- |
| `/api/v1/products` | `200`, page 1, 10 items, `next` and `last` links |
| `?page=3&limit=10` | `200`, 3 items, a `prev` link and no `next` |
| `?limit=21` or `?page=0` or `?page=abc` | `400`, the message names the param |
| `?page=9` | `200` with an empty `data` |
| `/api/v1/events?limit=5` | `200`, 5 events, a signed `next_cursor` |
| `?cursor=` of a link, with one character changed | `400 cursor is not valid.` |
| `/api/v1/openapi` | the params, the wrapper schema and the `Link` header |

## The offset handler

<<< @/../examples/pagination/app/Api/ProductListHandler.php

## The cursor handler and its DTO

The cursor endpoint reads its input from a [typed DTO](/guide/typed-input) and passes the values to `cursorFromValues()`.

<<< @/../examples/pagination/app/Api/EventListHandler.php

<<< @/../examples/pagination/app/Api/Input/EventListInput.php

## The settings

<<< @/../examples/pagination/config/common.neon{yaml}

## The test

<<< @/../examples/pagination/e2e.sh{bash}

## FAQ

### What does a cursor hold?

Any JSON value. This example uses `{"after": 5}` and `{"before": 6}`, and the API signs it with `cursorSecret`. A client cannot read it as meaning or change it, see [Pagination](/guide/pagination).

### Why does page=abc answer 400?

The page and limit params have no value type, so `abc` reaches `OffsetPagination::fromParams()`, which throws `InvalidPaginationException`. `ApiPresenter` answers it with `400`.

### Why only a lower bound on the DTO?

The maximum limit comes from `api: pagination: maxLimit`, and `cursorFromValues()` checks it. A number in an attribute would be a second copy of it.

### Why does the secret sit in the neon file?

Only to keep the example runnable. In an application read it from the environment, for example `%env.API_CURSOR_SECRET%`.

### How do I paginate a database?

For offset pagination use `$page->limit` as `LIMIT`, `$page->offset()` as `OFFSET` and one `COUNT(*)` for the total. For a cursor query `WHERE id > :cursor ORDER BY id LIMIT :limit + 1` and send a next cursor when the extra row exists.
