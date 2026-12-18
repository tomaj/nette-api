---
title: 'Príklad: ETag a podmienené požiadavky'
description: 'Spustiteľný príklad Nette API s ETag, Last-Modified a Cache-Control: 304 Not Modified pre GET a HEAD, 412 Precondition Failed pri zastaranom If-Match, predvolené hodnoty api: caching: a dokument OpenAPI.'
---

# Príklad: ETag a podmienené požiadavky

`GET /api/v1/articles/detail?id=1` posiela verziu článku ako `ETag`. `PUT` na rovnakú URL ho zmení, len keď `If-Match` menuje túto verziu. `GET /api/v1/articles/list` nič nenastavuje a zo súboru neon dostane `no-store` a automatický ETag.

<ProjectSource name="etag" :files="['config/common.neon', 'app/Api/ArticleDetailHandler.php', 'app/Api/ArticleUpdateHandler.php', 'app/Api/ArticleListHandler.php', 'e2e.sh']" />

| Požiadavka | Odpoveď |
| --- | --- |
| `GET` detailu | `200`, `ETag: "v1"`, `Last-Modified`, `Cache-Control: private, max-age=0, must-revalidate` |
| `If-None-Match: "v1"` | `304` bez tela, aj pre `HEAD` |
| `PUT` s `If-Match: "v1"` | `200`, `ETag: "v2"` |
| znova `PUT` s `If-Match: "v1"` | `412`, nič sa nezapíše |
| `GET` zoznamu | `200`, `Cache-Control: no-store`, ETag z tela |
| `/api/v1/openapi` | hlavičky cachovania, `304` a `412` |

## Čítanie

<<< @/../examples/etag/app/Api/ArticleDetailHandler.php

## Zápis

<<< @/../examples/etag/app/Api/ArticleUpdateHandler.php

## Zoznam a predvolené hodnoty

<<< @/../examples/etag/app/Api/ArticleListHandler.php

<<< @/../examples/etag/config/common.neon{yaml}

## Test

<<< @/../examples/etag/e2e.sh{bash}

Pozrite si [Cachovanie a podmienené požiadavky](/sk/guide/caching).
