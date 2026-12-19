---
title: 'Example: request IDs, metrics and tracing'
description: 'Runnable Nette API example of request IDs, Prometheus metrics behind a token and OpenTelemetry spans: a kept and a replaced X-Request-Id, a traceparent, a request ID in the log and in Problem Details.'
---

# Example: request IDs, metrics and tracing

Two endpoints with [request IDs, metrics and tracing](/guide/observability): `GET /api/v1/hello` answers, `GET /api/v1/broken` fails.

<ProjectSource name="observability" :files="['config/common.neon', 'app/Services.php', 'app/FileApiLogger.php', 'e2e.sh']" />

::: tip Since 4.0.0
Request IDs, metrics and tracing are new in 4.0.0.
:::

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i -H 'X-Request-Id: order-42' http://127.0.0.1:8000/api/v1/hello
curl -H 'Authorization: Bearer scrape-secret-token' http://127.0.0.1:8000/api/v1/metrics
```

`log/api.log` has a line with the request ID of every request, `log/spans.log` the spans, and the metrics live in `temp/metrics.sqlite`.

| Request | What happens |
| --- | --- |
| `X-Request-Id: order-42` | the same ID is in the response, the log and the span |
| `X-Request-Id: bad id with spaces` | replaced by a generated UUIDv7 |
| a `traceparent` header | its trace ID is the request ID, and the span continues the trace |
| `/api/v1/broken` | the Problem Details body has `requestId` |
| `/api/v1/metrics` without a token | `401` |

## The configuration

<<< @/../examples/observability/config/common.neon{yaml}

## The metrics storage and the spans

<<< @/../examples/observability/app/Services.php

## The test

<<< @/../examples/observability/e2e.sh{bash}
