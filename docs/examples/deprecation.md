---
title: 'Example: deprecation'
description: 'Runnable Nette API example that announces the end of endpoints with the Deprecation, Sunset and Link headers on every response, written with #[DeprecatedEndpoint] and in neon, with the dates in OpenAPI and 410 Gone after the sunset date.'
---

# Example: deprecation

`GET /api/v1/customers` and `GET /api/v1/orders` end in 2099 and say so in every response, `GET /api/v1/invoices` is past its sunset date and answers `410 Gone`, and `GET /api/v2/orders` is the replacement without any notice.

::: tip Since 4.0.0
This example needs Nette API 4.0.0, which is not released yet, so `composer install` cannot resolve it yet. Run it against a checkout of `master` with `examples/ci/example.sh deprecation` from the repository root.
:::

<ProjectSource name="deprecation" :files="['config/common.neon', 'app/Api/Discovered/CustomersHandler.php', 'app/Api/Discovered/InvoicesHandler.php', 'e2e.sh']" />

| Request | Response |
| --- | --- |
| `/customers` | `200` with `Deprecation: @1793491200`, `Sunset`, and two `Link` headers (`deprecation`, `successor-version`) |
| `/orders` without a key | `401` with the same headers |
| the 4th request to `/orders` in an hour | `429` with `Retry-After` and the same headers |
| `/invoices` | `410`, the sunset date was 2021-06-30, with the headers |
| `/v2/orders` | `200` without any of them |
| `/openapi` | `deprecated: true`, `x-sunset` and a note with the dates |

## The configuration

`deprecation: gone: true` turns on the `410`. `/orders` is deprecated in neon, `/customers` and `/invoices` with `#[DeprecatedEndpoint]` in `app/Api/Discovered`.

<<< @/../examples/deprecation/config/common.neon{yaml}

## The handlers

<<< @/../examples/deprecation/app/Api/Discovered/CustomersHandler.php

A deprecated endpoint past its sunset date, which never runs once `gone` is on:

<<< @/../examples/deprecation/app/Api/Discovered/InvoicesHandler.php

## The test

<<< @/../examples/deprecation/e2e.sh{bash}

## FAQ

### Why do the 401 and 429 have the headers?

The notice is for the client, and a client that is refused or limited still needs to learn that the endpoint ends. See [Which responses have the headers](/guide/deprecation#which-responses-have-the-headers).

### Why is `/customers` not answered with 410?

Its sunset date, 2099-06-30, has not come. `gone` only acts from the sunset moment on.

### What does the neon `deprecation:` give that the attribute does not?

The same keys. Use neon for a handler you cannot edit, for example one from a package, and the attribute when the handler is yours.
