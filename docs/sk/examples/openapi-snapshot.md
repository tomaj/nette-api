---
title: 'Príklad: snapshot OpenAPI'
description: 'Spustiteľný príklad Nette API, ktorý exportuje svoju OpenAPI špecifikáciu do commitnutého súboru, zlyhá, keď sa API zmení bez snapshotu, a ukáže špecifikáciu v stránke Scalar a Redoc.'
---

# Príklad: snapshot OpenAPI

::: tip Potrebuje 4.0.0
`api:openapi:export`, `ScalarHandler` a `RedocHandler` sú nové vo verzii 4.0.0.
:::

API knižnice s `openapi.yaml` commitnutým vedľa kódu. `php bin/console api:openapi:export --check` prejde, kým súbor zodpovedá API, a zlyhá s diffom, keď sa handler zmení bez súboru. To isté API vracia špecifikáciu v stránke Scalar na `/api/v1/docs` a v stránke Redoc na `/api/v1/redoc`.

<ProjectSource name="openapi-snapshot" :files="['config/common.neon', 'bin/console', 'openapi.yaml', 'e2e.sh']" />

## Konfigurácia

<<< @/../examples/openapi-snapshot/config/common.neon{yaml}

`api.openapi.export` zaregistruje príkaz a pomenuje snapshot. `baseUrl` je hostiteľ v `servers` dokumentu, lebo príkaz nemá požiadavku, z ktorej by ho prečítal. `ui` pridá stránku Scalar, stránka Redoc je obyčajný endpoint handlera. Názov a popis sú v jednom parametri neonu, ktorý číta príkaz aj vrátený `OpenApiHandler`, takže snapshot a vrátený dokument sa zhodujú.

## Príkaz

<<< @/../examples/openapi-snapshot/bin/console{php}

## Snapshot

Commitnutý `openapi.yaml` začína takto a pokračuje schémami a každou cestou:

```text
openapi: 3.0.0
info:
  version: '1'
  title: 'Bookshelf API'
  description: 'Example API with a committed OpenAPI snapshot'
servers:
  -
    url: 'https://api.example.com'
```

Voľby a job v CI nájdete v [príručke exportu](/sk/guide/openapi-export), stránky v [UI dokumentácie API](/sk/guide/api-docs-ui).

## Test

<<< @/../examples/openapi-snapshot/e2e.sh{bash}

## Časté otázky

### Prečo test mení handler?

Aby videl zlyhanie kontroly. `e2e.sh` zmení súhrn jedného endpointu, očakáva kód `1` a diff, aktualizuje snapshot, očakáva `0` a oba súbory vráti späť.

### Prečo stránky potrebujú internet?

Skript prehliadača načítajú z CDN. Nastavte `scriptUrl`, aby ste ho hostili sami, pozri [Súbory](/sk/guide/api-docs-ui#subory). Test kontroluje iba HTML, prehliadač nespúšťa.

### Kde je zaregistrovaná druhá stránka?

V `endpoints:` ako `RedocHandler(/api/v1/openapi, Bookshelf API)`. Jedna sekcia `ui` zaregistruje jednu stránku, druhý prehliadač potrebuje vlastný endpoint.
