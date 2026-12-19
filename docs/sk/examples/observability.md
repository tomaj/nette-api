---
title: 'Príklad: ID požiadavky, metriky a tracing'
description: 'Spustiteľný príklad ID požiadavky, metrík Prometheus za tokenom a spanov OpenTelemetry v Nette API: zachované a nahradené X-Request-Id, traceparent a ID požiadavky v logu a v Problem Details.'
---

# Príklad: ID požiadavky, metriky a tracing

Dva endpointy s [ID požiadavky, metrikami a tracingom](/sk/guide/observability): `GET /api/v1/hello` odpovie, `GET /api/v1/broken` zlyhá.

<ProjectSource name="observability" :files="['config/common.neon', 'app/Services.php', 'app/FileApiLogger.php', 'e2e.sh']" />

::: tip Od verzie 4.0.0
ID požiadavky, metriky a tracing sú nové vo verzii 4.0.0.
:::

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i -H 'X-Request-Id: order-42' http://127.0.0.1:8000/api/v1/hello
curl -H 'Authorization: Bearer scrape-secret-token' http://127.0.0.1:8000/api/v1/metrics
```

`log/api.log` má riadok s ID každej požiadavky, `log/spans.log` spany a metriky sú v `temp/metrics.sqlite`.

| Požiadavka | Čo sa stane |
| --- | --- |
| `X-Request-Id: order-42` | rovnaké ID je v odpovedi, v logu a v spane |
| `X-Request-Id: bad id with spaces` | nahradené vygenerovaným UUIDv7 |
| hlavička `traceparent` | jeho trace ID je ID požiadavky a span pokračuje v trace |
| `/api/v1/broken` | telo Problem Details má `requestId` |
| `/api/v1/metrics` bez tokenu | `401` |

## Konfigurácia

<<< @/../examples/observability/config/common.neon{yaml}

## Úložisko metrík a spany

<<< @/../examples/observability/app/Services.php

## Test

<<< @/../examples/observability/e2e.sh{bash}
