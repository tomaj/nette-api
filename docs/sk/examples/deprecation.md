---
title: 'Príklad: zastarávanie'
description: 'Spustiteľný príklad Nette API, ktorý oznamuje koniec endpointov hlavičkami Deprecation, Sunset a Link v každej odpovedi, zapísanými cez #[DeprecatedEndpoint] aj v neone, s dátumami v OpenAPI a odpoveďou 410 Gone po dátume sunsetu.'
---

# Príklad: zastarávanie

`GET /api/v1/customers` a `GET /api/v1/orders` končia v roku 2099 a hovoria to v každej odpovedi, `GET /api/v1/invoices` je po dátume sunsetu a odpovedá `410 Gone`, a `GET /api/v2/orders` je náhrada bez akéhokoľvek oznámenia.

::: tip Od verzie 4.0.0
Tento príklad potrebuje Nette API 4.0.0, ktorá zatiaľ nevyšla, takže `composer install` ho zatiaľ nenájde. Spustite ho proti checkoutu vetvy `master` cez `examples/ci/example.sh deprecation` z koreňa repozitára.
:::

<ProjectSource name="deprecation" :files="['config/common.neon', 'app/Api/Discovered/CustomersHandler.php', 'app/Api/Discovered/InvoicesHandler.php', 'e2e.sh']" />

| Požiadavka | Odpoveď |
| --- | --- |
| `/customers` | `200` s `Deprecation: @1793491200`, `Sunset` a dvoma `Link` (`deprecation`, `successor-version`) |
| `/orders` bez kľúča | `401` s rovnakými hlavičkami |
| 4. požiadavka na `/orders` za hodinu | `429` s `Retry-After` a rovnakými hlavičkami |
| `/invoices` | `410`, dátum sunsetu bol 2021-06-30, s hlavičkami |
| `/v2/orders` | `200` bez ktorejkoľvek z nich |
| `/openapi` | `deprecated: true`, `x-sunset` a poznámka s dátumami |

## Konfigurácia

`deprecation: gone: true` zapne `410`. `/orders` je zastaraný v neone, `/customers` a `/invoices` cez `#[DeprecatedEndpoint]` v `app/Api/Discovered`.

<<< @/../examples/deprecation/config/common.neon{yaml}

## Handlery

<<< @/../examples/deprecation/app/Api/Discovered/CustomersHandler.php

Zastaraný endpoint po dátume sunsetu, ktorý sa po zapnutí `gone` nikdy nespustí:

<<< @/../examples/deprecation/app/Api/Discovered/InvoicesHandler.php

## Test

<<< @/../examples/deprecation/e2e.sh{bash}

## Časté otázky

### Prečo majú hlavičky aj `401` a `429`?

Oznámenie je pre klienta a klient, ktorého odmietli alebo obmedzili, sa o konci endpointu musí dozvedieť tiež. Pozrite [Ktoré odpovede majú hlavičky](/sk/guide/deprecation).

### Prečo `/customers` neodpovedá 410?

Jeho dátum sunsetu, 2099-06-30, ešte nenastal. `gone` pôsobí až od okamihu sunsetu.

### Čo dáva `deprecation:` v neone navyše oproti atribútu?

Rovnaké kľúče. Neon použite pri handleri, ktorý nemôžete upraviť, napríklad z balíka, a atribút, keď je handler váš.
