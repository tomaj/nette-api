---
title: 'Príklad: PSR-15 middlewary'
description: 'Spustiteľný príklad Nette API: PSR-15 middleware tretej strany, vlastné middlewary pre každý endpoint, jednu verziu API a jeden endpoint, a handler, ktorý číta atribúty požiadavky PSR-7.'
---

# Príklad: PSR-15 middlewary

API poznámok s [middlewarmi](/sk/guide/middlewares) na všetkých troch úrovniach, nastavené v sekcii `api:` súboru `config/common.neon`.

<ProjectSource name="psr15-middlewares" :files="['config/common.neon', 'app/Middleware/RequestIdMiddleware.php', 'app/Api/WhoAmIHandler.php', 'e2e.sh']" />

::: tip Od verzie 4.0.0
PSR-15 middlewary sú nové vo verzii 4.0.0.
:::

| Požiadavka | Čo pridajú middlewary |
| --- | --- |
| `GET /api/v1/notes` | `X-Response-Time` (`middlewares/response-time`), `X-Request-Id` a `Sunset` verzie 1 |
| `GET /api/v2/notes` | `X-Response-Time`, `X-Request-Id` a `Cache-Control`, ktorú posiela len tento endpoint |
| `GET /api/v2/whoami` | handler číta endpoint a ID požiadavky z požiadavky PSR-7 |
| `GET /api/v2/unknown` | `404`, s hlavičkami globálnych middlewarov |

## Konfigurácia

<<< @/../examples/psr15-middlewares/config/common.neon{yaml}

## Middleware

<<< @/../examples/psr15-middlewares/app/Middleware/RequestIdMiddleware.php

## Handler s požiadavkou PSR-7

<<< @/../examples/psr15-middlewares/app/Api/WhoAmIHandler.php

## Test

<<< @/../examples/psr15-middlewares/e2e.sh{bash}

## Časté otázky

### Prečo middleware verzie 1 nebeží pre verziu 2?

Je uvedený pod `versions: 1`. Middleware verzie beží len pre endpointy tejto verzie.

### Odkiaľ je `X-Response-Time`?

Z balíka `middlewares/response-time`, bežného PSR-15 middlewaru. Príklad uvádza jeho triedu v `api: middlewares` a nič iné.
