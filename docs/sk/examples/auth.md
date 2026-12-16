---
title: 'Príklad: autorizácia a obmedzenie požiadaviek'
description: 'Spustiteľný príklad Nette API: bearer token, hlavička X-API-Key, HTTP Basic, obmedzenie IP bez podvrhnutia a limit 3 požiadavky za minútu.'
---

# Príklad: autorizácia a obmedzenie požiadaviek

Štyri endpointy s rovnakým handlerom, každý chránený inak.

::: tip Od verzie 4.0.0
Tento príklad potrebuje Nette API 4.0.0, ktorá zatiaľ nevyšla: triedy obmedzenia požiadaviek a funkčná `BasicAuthentication` sú novinky vo verzii 4.0.0, takže `composer install` ich zatiaľ nenájde. Spustite ho proti checkoutu vetvy `master` cez `examples/ci/example.sh auth` z koreňa repozitára.
:::

<ProjectSource name="auth" :files="['config/common.neon', 'e2e.sh']" />

<Diagram name="examples-auth-1" alt="Štyri endpointy: bearer, api-key a basic kontrolujú prihlasovacie údaje a pri chybe vrátia 401, limited vráti 429 po troch požiadavkách" />

| Endpoint | Ochrana | Vyskúšajte |
| --- | --- | --- |
| `/api/v1/bearer` | `BearerTokenAuthorization` | `-H 'Authorization: Bearer secret-token'` |
| `/api/v1/api-key` | `HeaderApiKeyAuthentication` | `-H 'X-API-Key: secret-token'` |
| `/api/v1/basic` | `BasicAuthentication` | `-u admin:change-me` |
| `/api/v1/limited` | `NoAuthorization` a `FixedWindowLimiter` s `NetteCacheStorage` | štyri volania za minútu |

## Služby

<<< @/../examples/auth/config/common.neon{yaml}

`office-token` je povolený len z `10.0.0.0/8`; test ukazuje, že podvrhnutá `X-Forwarded-For` nepomôže.

## IP klienta

`IpDetector` berie adresu z `Nette\Http\IRequest::getRemoteAddress()`, takže hlavička `Client-IP` alebo `X-Forwarded-For`, ktorú pošle klient, nič nezmení. Obmedzenie IP pre `office-token` aj obmedzenie požiadaviek podľa IP používajú túto adresu. Za reverzným proxy alebo load balancerom ho uveďte v `http: proxy:`, inak majú všetci klienti adresu proxy.

## HTTP Basic

`BasicAuthentication` číta meno a heslo z hlavičky `Authorization: Basic` a porovnáva ich cez `hash_equals()`. Používateľov berie z parametra `apiUsers` a požiadavku z kontajnera.

## Test

<<< @/../examples/auth/e2e.sh{bash}

## Časté otázky

### Odkiaľ sa berú skutočné tokeny?

Z vášho vlastného `TokenRepositoryInterface` nad databázou. `StaticTokenRepository` s tokenmi v NEON je pre príklady a interné nástroje.

### Ako sa obmedzenie dostane k endpointu?

`addApi()` ho dostane ako štvrtý argument, `RateLimiterInterface` sa neautowiruje. Pozrite si [Obmedzenie požiadaviek](/sk/guide/rate-limit).

### Čo hovoria hlášky 401?

Napríklad `Token doesn't exists or isn't active` alebo `Invalid IP`. Pozrite si [Autorizáciu](/sk/guide/authorization).

### Líši sa handler podľa endpointu?

Nie, `WhoAmIHandler` vráti endpoint, pre ktorý bol zavolaný, takže test vidí, ktorý bežal.

### Môžem to vyskúšať vo webovej konzole?

[Príklad OpenAPI a konzoly](/sk/examples/openapi-console) má v konzole endpoint chránený bearer tokenom.
