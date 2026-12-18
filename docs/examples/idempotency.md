---
title: 'Example: idempotency'
description: 'Runnable Nette API example with idempotency keys: a retried POST and PATCH gets the first response with Idempotent-Replayed, 409 for a concurrent request, 422 for another body, a required key with #[Idempotent], a short ttl and a 500 that is not kept.'
---

# Example: idempotency

A retried `POST` or `PATCH` with the same `Idempotency-Key` header gets the first response instead of running the handler twice. Orders take the key optionally, payments require it, a quote is kept for two seconds only, the first shipment fails with `500`, and notes have no idempotency at all.

::: tip Since 4.0.0
This example needs Nette API 4.0.0, which is not released yet, so `composer install` cannot resolve it yet. Run it against a checkout of `master` with `examples/ci/example.sh idempotency` from the repository root.
:::

<ProjectSource name="idempotency" :files="['config/common.neon', 'app/Api/OrderCreateHandler.php', 'app/Api/Discovered/PaymentCreateHandler.php', 'e2e.sh']" />

| Request | Response |
| --- | --- |
| `POST /orders` with `Idempotency-Key: order-1` | `201`, order 1 |
| the same request again | `201`, order 1, `Idempotent-Replayed: true`; still one order |
| `order-1` with another body | `422` |
| `POST /payments` without the header | `400` |
| two `POST /payments` with one key at the same time | one `201`, one `409` |
| `POST /quotes` again after 3 seconds | `201`, a new quote |
| `POST /shipments`, the first attempt | `500`; the retry with the same key runs again, `201` |
| a key that another caller already used | `201`, an order of its own; each caller gets only their own response again |
| `POST /notes` twice with one key | `201` twice, two notes |

## The configuration

`idempotency: true` on an endpoint turns the header on, `{ttl: 2 seconds}` gives the quotes their own time, and the endpoint of the notes has no key, so it ignores the header. Two bearer tokens are two callers.

<<< @/../examples/idempotency/config/common.neon{yaml}

## The handlers

A handler knows nothing about the header. A repeated request does not reach it:

<<< @/../examples/idempotency/app/Api/OrderCreateHandler.php

`#[Idempotent(required: true)]` on a discovered handler makes the header required:

<<< @/../examples/idempotency/app/Api/Discovered/PaymentCreateHandler.php

## The test

<<< @/../examples/idempotency/e2e.sh{bash}

## FAQ

### Where are the responses kept?

In the Nette cache in `temp/cache`, with lock files in `temp/nette-api-idempotency`. With more servers use `storage: redis`, see [Storages](/guide/idempotency#storages).

### Why does the same key work for both callers?

A key is kept under the identity of the caller, here the bearer token, with the method and the path. See [Whose key it is](/guide/idempotency#whose-key-it-is).

### Why did the shipment run twice?

Its first attempt threw an exception, which is answered with `500`. A `5xx` is not kept, so the retry with the same key runs the handler again. The `404` of an unknown order is kept, see [What is kept](/guide/idempotency#what-is-kept).

### Why does the payment handler sleep?

To give the second request time to arrive while the first one runs. That request gets `409`, and after the first one finishes the key gets the kept `201`.

### What is the ledger?

A JSON file that counts what the handlers did, shared by the processes of the PHP web server. The test reads it through `GET /api/v1/ledger` to see that a repeated request made nothing new. In a real application it is your database.
