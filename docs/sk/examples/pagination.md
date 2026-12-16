---
title: 'Príklad: stránkovanie'
description: 'Spustiteľný príklad Nette API so stránkovaním podľa offsetu a kurzora: parametre page, limit a podpísaný cursor, data, meta a links v tele, hlavička Link, zmenený kurzor s odpoveďou 400, typované vstupné DTO a obalová schéma OpenAPI.'
---

# Príklad: stránkovanie

`GET /api/v1/products?page=2&limit=5` vráti jednu stránku z 23 produktov podľa offsetu. `GET /api/v1/events?limit=5` vráti 12 udalostí podľa kurzora, s podpísaným kurzorom v každom odkaze. Obe odpovedajú `data`, `meta` a `links` a posielajú hlavičku `Link`.

<ProjectSource name="pagination" :files="['config/common.neon', 'app/Api/ProductListHandler.php', 'app/Api/EventListHandler.php', 'app/Api/Input/EventListInput.php', 'e2e.sh']" />

| Požiadavka | Odpoveď |
| --- | --- |
| `/api/v1/products` | `200`, stránka 1, 10 položiek, odkazy `next` a `last` |
| `?page=3&limit=10` | `200`, 3 položky, odkaz `prev` a bez `next` |
| `?limit=21` alebo `?page=0` alebo `?page=abc` | `400`, správa pomenuje parameter |
| `?page=9` | `200` s prázdnym `data` |
| `/api/v1/events?limit=5` | `200`, 5 udalostí, podpísaný `next_cursor` |
| `?cursor=` z odkazu, s jedným zmeneným znakom | `400 cursor is not valid.` |
| `/api/v1/openapi` | parametre, obalová schéma a hlavička `Link` |

## Handler s offsetom

<<< @/../examples/pagination/app/Api/ProductListHandler.php

## Handler s kurzorom a jeho DTO

Endpoint s kurzorom číta vstup z [typovaného DTO](/sk/guide/typed-input) a hodnoty odovzdá do `cursorFromValues()`.

<<< @/../examples/pagination/app/Api/EventListHandler.php

<<< @/../examples/pagination/app/Api/Input/EventListInput.php

## Nastavenia

<<< @/../examples/pagination/config/common.neon{yaml}

## Test

<<< @/../examples/pagination/e2e.sh{bash}

## Časté otázky

### Čo obsahuje kurzor?

Ľubovoľnú hodnotu JSON. Tento príklad používa `{"after": 5}` a `{"before": 6}` a API ju podpíše pomocou `cursorSecret`. Klient ju nemôže zmeniť, pozrite si [Stránkovanie](/sk/guide/pagination).

### Prečo page=abc odpovie 400?

Parametre page a limit nemajú typ hodnoty, takže `abc` sa dostane do `OffsetPagination::fromParams()`, ktorá vyhodí `InvalidPaginationException`. `ApiPresenter` na ňu odpovie `400`.

### Prečo je na DTO len dolná hranica?

Maximálny limit pochádza z `api: pagination: maxLimit` a `cursorFromValues()` ho kontroluje. Číslo v atribúte by bola druhá kópia.

### Prečo je tajomstvo v súbore neon?

Len aby bol príklad spustiteľný. V aplikácii ho čítajte z prostredia, napríklad `%env.API_CURSOR_SECRET%`.

### Ako stránkovať databázu?

Pri offsete použite `$page->limit` ako `LIMIT`, `$page->offset()` ako `OFFSET` a jeden `COUNT(*)` pre celkový počet. Pri kurzore pýtajte `WHERE id > :cursor ORDER BY id LIMIT :limit + 1` a ďalší kurzor pošlite, keď extra riadok existuje.
