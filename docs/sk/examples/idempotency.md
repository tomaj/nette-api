---
title: 'Príklad: idempotencia'
description: 'Spustiteľný príklad Nette API s idempotentnými kľúčmi: opakovaný POST a PATCH dostane prvú odpoveď s Idempotent-Replayed, 409 pre súbežnú požiadavku, 422 pre iné telo, povinný kľúč cez #[Idempotent], krátke ttl a 500, ktorá sa neuchová.'
---

# Príklad: idempotencia

Opakovaný `POST` alebo `PATCH` s rovnakou hlavičkou `Idempotency-Key` dostane prvú odpoveď namiesto toho, aby sa handler spustil dvakrát. Objednávky berú kľúč nepovinne, platby ho vyžadujú, cenová ponuka sa uchová len na dve sekundy, prvá zásielka zlyhá s `500` a poznámky idempotenciu nemajú vôbec.

::: tip Od verzie 4.0.0
Tento príklad potrebuje Nette API 4.0.0, ktorá zatiaľ nevyšla, takže `composer install` ho zatiaľ nenájde. Spustite ho proti checkoutu vetvy `master` cez `examples/ci/example.sh idempotency` z koreňa repozitára.
:::

<ProjectSource name="idempotency" :files="['config/common.neon', 'app/Api/OrderCreateHandler.php', 'app/Api/Discovered/PaymentCreateHandler.php', 'e2e.sh']" />

| Požiadavka | Odpoveď |
| --- | --- |
| `POST /orders` s `Idempotency-Key: order-1` | `201`, objednávka 1 |
| tá istá požiadavka znova | `201`, objednávka 1, `Idempotent-Replayed: true`; stále jedna objednávka |
| `order-1` s iným telom | `422` |
| `POST /payments` bez hlavičky | `400` |
| dva `POST /payments` s jedným kľúčom naraz | jedna `201`, jedna `409` |
| `POST /quotes` znova po 3 sekundách | `201`, nová ponuka |
| `POST /shipments`, prvý pokus | `500`; opakovanie s rovnakým kľúčom beží znova, `201` |
| kľúč, ktorý už použil iný volajúci | `201`, vlastná objednávka; každý volajúci dostane znova len svoju odpoveď |
| `POST /notes` dvakrát s jedným kľúčom | dvakrát `201`, dve poznámky |

## Konfigurácia

`idempotency: true` na endpointe hlavičku zapne, `{ttl: 2 seconds}` dá ponukám vlastný čas a endpoint poznámok kľúč nemá, takže hlavičku ignoruje. Dva bearer tokeny sú dvaja volajúci.

<<< @/../examples/idempotency/config/common.neon{yaml}

## Handlery

Handler o hlavičke nič nevie. Opakovaná požiadavka sa k nemu nedostane:

<<< @/../examples/idempotency/app/Api/OrderCreateHandler.php

`#[Idempotent(required: true)]` na objavenom handleri urobí hlavičku povinnou:

<<< @/../examples/idempotency/app/Api/Discovered/PaymentCreateHandler.php

## Test

<<< @/../examples/idempotency/e2e.sh{bash}

## Časté otázky

### Kde sa odpovede uchovávajú?

V Nette cache v `temp/cache`, so súbormi zámkov v `temp/nette-api-idempotency`. Pri viacerých serveroch použite `storage: redis`, pozrite si [Úložiská](/sk/guide/idempotency#uloziska).

### Prečo rovnaký kľúč funguje pre oboch volajúcich?

Kľúč sa uchováva pod identitou volajúceho, tu pod bearer tokenom, s metódou a cestou. Pozrite si [Komu kľúč patrí](/sk/guide/idempotency#komu-kluc-patri).

### Prečo sa zásielka spustila dvakrát?

Jej prvý pokus vyhodil výnimku, na ktorú sa odpovedá `500`. `5xx` sa neuchováva, takže opakovanie s rovnakým kľúčom spustí handler znova. `404` neznámej objednávky sa uchová, pozrite si [Čo sa uchováva](/sk/guide/idempotency#co-sa-uchovava).

### Prečo handler platby čaká?

Aby druhá požiadavka stihla prísť, kým prvá beží. Tá dostane `409` a keď prvá skončí, kľúč dostane uchovanú `201`.

### Čo je ledger?

JSON súbor, ktorý počíta, čo handlery urobili, zdieľaný procesmi PHP servera. Test ho číta cez `GET /api/v1/ledger`, aby videl, že opakovaná požiadavka nič nové nevytvorila. V skutočnej aplikácii je to vaša databáza.
