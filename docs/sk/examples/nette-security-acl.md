---
title: 'Príklad: roly a ACL z Nette Security'
description: 'Spustiteľný príklad Nette API: endpointy obmedzené rolami a ACL z nette/security atribútom Authorize a kľúčom authorize, identita z bearer tokenu, 401 a 403 a pravidlá v OpenAPI.'
---

# Príklad: roly a ACL z Nette Security

API redakcie, ktorého endpointy sa pýtajú na [roly a ACL](/sk/guide/nette-security), ktoré aplikácia už má v `nette/security`.

<ProjectSource name="nette-security-acl" :files="['config/common.neon', 'app/Security/AclFactory.php', 'app/Security/ApiUsers.php', 'app/Api/ArticlePublishHandler.php', 'e2e.sh']" />

::: tip Od verzie 4.0.0
Roly a ACL na endpointoch sú nové vo verzii 4.0.0, ktorá zatiaľ nevyšla, takže `composer install` ju ešte nenájde. Spustite príklad proti checkoutu vetvy `master` príkazom `examples/ci/example.sh nette-security-acl` z koreňa repozitára.
:::

| Token | Používateľ | Roly |
| --- | --- | --- |
| `reader-token` | Rudo | `reader` |
| `editor-token` | Emil | `editor` |
| `chief-token` | Clara | `editor`, `chief` |
| `admin-token` | Anna | `admin` |
| `printer-token` | nikto, stroj | |

| Endpoint | Pravidlo | Pustí |
| --- | --- | --- |
| `GET /api/v1/reports` | `#[Authorize(role: 'admin')]` | Annu |
| `GET /api/v1/articles` | `#[Authorize(resource: 'article', privilege: 'view')]` | každého používateľa |
| `POST /api/v1/articles/edit` | `#[Authorize(resource: 'article', privilege: 'edit')]` | Emila, Claru, Annu |
| `POST /api/v1/articles/publish` | `#[Authorize(role: 'editor')]` a `#[Authorize(resource: 'article', privilege: 'publish')]` | Claru |
| `DELETE /api/v1/articles` | `authorize: {resource: article, privilege: delete}` v neon | Claru, Annu |
| `GET /api/v1/me` | žiadne, stačí token | každý token |

Požiadavka bez tokenu alebo s neznámym tokenom odpovie `401`. Používateľ, ktorého pravidlo odmietne, dostane `403 {"status":"error","message":"Access denied"}`. Príklad nastavuje `errors: {format: negotiating}`, takže klient, ktorý pošle `Accept: application/problem+json`, dostane obe ako [problem details](/sk/guide/problem-details).

## Konfigurácia

<<< @/../examples/nette-security-acl/config/common.neon{yaml}

## Roly a oprávnenia

<<< @/../examples/nette-security-acl/app/Security/AclFactory.php

## Z tokenu identita

<<< @/../examples/nette-security-acl/app/Security/ApiUsers.php

## Dve pravidlá na jednom handleri

<<< @/../examples/nette-security-acl/app/Api/ArticlePublishHandler.php

Emil má rolu, ale ACL redaktorovi publikovať nedovolí. Anna podľa ACL publikovať smie, ale nemá rolu `editor`. Oboma pravidlami prejde len Clara.

## Identita v handleri

<<< @/../examples/nette-security-acl/app/Api/MeHandler.php

## Test

<<< @/../examples/nette-security-acl/e2e.sh{bash}

## Časté otázky

### Prečo `printer-token` dostane 401 na článkoch a 200 na `/me`?

Token je platný a nepatrí nikomu. `/me` nemá pravidlá, takže token stačí. Články pravidlo majú a pravidlo potrebuje identitu.

### Odkiaľ by prišli skutoční používatelia?

Z vašej databázy: `ApiUsers` by token vyhľadal a vrátil `SimpleIdentity` s id a rolami jeho používateľa, tú istú identitu, akú vráti váš autentifikátor pri prihlásení.

### Potrebuje aplikácia sekciu `security:` z Nette?

Nie. Príklad registruje `Permission` ako službu. Autorizátor zo sekcií `security: roles:` a `resources:` balíka `nette/security` funguje rovnako, aj to je služba typu `Nette\Security\Authorizator`.
