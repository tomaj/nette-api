---
title: 'Example: PSR-15 middlewares'
description: 'Runnable Nette API example: a third-party PSR-15 middleware, own middlewares for every endpoint, one API version and one endpoint, and a handler that reads the PSR-7 request attributes.'
---

# Example: PSR-15 middlewares

A notes API with [middlewares](/guide/middlewares) at all three levels, configured in the `api:` section of `config/common.neon`.

<ProjectSource name="psr15-middlewares" :files="['config/common.neon', 'app/Middleware/RequestIdMiddleware.php', 'app/Api/WhoAmIHandler.php', 'e2e.sh']" />

::: tip Since 4.0.0
PSR-15 middlewares are new in 4.0.0.
:::

| Request | What the middlewares add |
| --- | --- |
| `GET /api/v1/notes` | `X-Response-Time` (`middlewares/response-time`), `X-Request-Id`, and `Sunset` of version 1 |
| `GET /api/v2/notes` | `X-Response-Time`, `X-Request-Id` and `Cache-Control`, which only this endpoint sends |
| `GET /api/v2/whoami` | the handler reads the endpoint and the request id from the PSR-7 request |
| `GET /api/v2/unknown` | `404`, with the headers of the global middlewares |

## The configuration

<<< @/../examples/psr15-middlewares/config/common.neon{yaml}

## A middleware

<<< @/../examples/psr15-middlewares/app/Middleware/RequestIdMiddleware.php

## A handler with the PSR-7 request

<<< @/../examples/psr15-middlewares/app/Api/WhoAmIHandler.php

## The test

<<< @/../examples/psr15-middlewares/e2e.sh{bash}

## FAQ

### Why does the middleware of version 1 not run for version 2?

It is listed under `versions: 1`. A middleware of a version runs only for the endpoints of that version.

### Where does `X-Response-Time` come from?

From the `middlewares/response-time` package, a normal PSR-15 middleware. The example lists its class in `api: middlewares` and nothing else.
