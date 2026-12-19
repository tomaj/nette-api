---
title: Spracovanie chýb
description: Ako Nette API mení výnimky, zlý vstup, zlyhanú autorizáciu a pokazené výstupy na JSON cez DefaultErrorHandler a ako napísať vlastný ErrorHandlerInterface.
---

# Spracovanie chýb

`ApiPresenter` chybové odpovede nikdy nevytvára sám. Zavolá službu `ErrorHandlerInterface`, zvyčajne `DefaultErrorHandler`.

## Rozhranie a predvolené odpovede

| Metóda | Volá sa, keď | DefaultErrorHandler odpovie |
| --- | --- | --- |
| `handle(Throwable, array $params)` | `handle()` vyhodil výnimku | `500 Internal server error`, zaloguje chybu |
| `handleInputParams(array $errors)` | parametre sú neplatné alebo handler vyhodí `InvalidPaginationException` | `400 wrong input` |
| `handleSchema(array $errors, array $params)` | kontrola výstupu zlyhala | `500 Internal server error`, zaloguje chybu |
| `handleAuthorization(ApiAuthorizationInterface, array $params)` | `authorized()` je false | `401` s `getErrorMessage()` |
| `handleForbidden(ApiAuthorizationInterface, array $params)` | volajúci je známy, ale nemá oprávnenie: odmietlo ho [pravidlo s rolou alebo ACL](/sk/guide/nette-security) | `403` s `getErrorMessage()`, pri pravidle `Access denied` |
| `handleAuthorizationException(Throwable, array $params)` | `authorized()` vyhodil výnimku | `500 Internal server error`, zaloguje chybu |
| `handleNotFound(EndpointInterface)` | URL nezodpovedá žiadny endpoint | `404 Unknown api endpoint` |
| `handleRateLimit(RateLimitResponse)` | limit je vyčerpaný a nemá vlastnú odpoveď | `429 Too many requests.`, ak je čas známy, aj `Retry after N seconds.` |
| `handleUnsupportedMediaType(string $detail)` | typovaný handler dostane telo s typom obsahu, ktorý neprijíma | `415 unsupported media type`, s akceptovanými typmi v `detail` len so zapnutými detailmi chýb |
| `handleGone(EndpointInterface)` z `GoneErrorHandlerInterface` (4.0.0) | endpoint je po dátume sunsetu a `gone` je zapnuté, pozrite [Zastarávanie](/sk/guide/deprecation); handler bez tohto rozhrania dostane predvolenú odpoveď | `410 This api endpoint is gone` |
| `handlePreconditionFailed()` | `If-Match` alebo `If-None-Match` nezodpovedá aktuálnej verzii, pozrite si [Cachovanie](/sk/guide/caching) | `412 precondition failed` |

Všetky vracajú `ResponseInterface`; `DefaultErrorHandler` vracia `JsonApiResponse` so `status: error` a `message`.

`409` a `422` [idempotentného kľúča](/sk/guide/idempotency#chyby) v `ErrorHandlerInterface` nie sú. Error handler na ne odpovedá, keď implementuje aj `IdempotencyErrorHandlerInterface` (`handleIdempotencyConflict()`, `handleIdempotencyMismatch()`), ako to robia vstavané; bez neho sa pošlú vo formáte `DefaultErrorHandler`.

::: tip Od verzie 4.0.0
`handleNotFound()`, `handleRateLimit()`, `handleUnsupportedMediaType()` a `handleForbidden()` sú nové, takže `404`, `429`, `415` a `403` sa dajú zmeniť na jednom mieste, a nová je aj `handlePreconditionFailed()` pre `412`. Vlastný `error handler` ich musí doplniť. Metódy vracajú `ResponseInterface` namiesto `JsonApiResponse`. `handleAuthorizationException()` už nepošle text výnimky, ak nie sú zapnuté detaily. Pozrite si [návod na upgrade](/sk/upgrade).
:::

Pre nové projekty odporúčame chyby `application/problem+json` podľa RFC 9457 cez `ProblemDetailsErrorHandler`, pozrite si [Problem Details](/sk/guide/problem-details). `DefaultErrorHandler` ostáva predvolený, aby klienti, ktorí čítajú `message`, fungovali ďalej.

## Detaily chýb

`DefaultErrorHandler(ConfiguratorInterface)` pridá `detail`, keď je `showErrorDetail()` konfigurátora true: text výnimky pre `500` (aj z `authorized()`), chyby jednotlivých polí pre `400`, chyby schémy pre pokazený výstup.

```json
{"status":"error","message":"Internal server error","detail":"Database connection refused"}
```

Ktorý konfigurátor použiť, opisujú [Výstupy](/sk/guide/outputs#kedy-sa-vystupy-validuju). V produkcii majú byť detaily vypnuté.

## Vlastný `error handler`

`DefaultErrorHandler` je `final`, takže ho obaľte. [Príklad logovania](/sk/examples/logging-errors) zmení jednu výnimku na `503` a zvyšok nechá predvolenému:

<<< @/../examples/logging-errors/app/AppErrorHandler.php

```yaml
services:
	defaultErrorHandler:
		factory: Tomaj\NetteApi\Error\DefaultErrorHandler
		autowired: false
	- App\AppErrorHandler(@defaultErrorHandler)
```

`autowired: false` zabezpečí, že na autowiring ostane jediný `ErrorHandlerInterface`.

## Časté otázky

### Prečo produkcia vráti 400 bez toho, aby povedala, ktoré pole je zlé?

`DefaultErrorHandler` skryje `detail` pre všetky kódy, keď je `showErrorDetail()` false, vrátane `400`. `DefaultErrorHandler` je `final`, preto implementujte `ErrorHandlerInterface`, všetky metódy delegujte na obalený `DefaultErrorHandler` ako v časti [Vlastný `error handler`](#vlastny-error-handler) a v `handleInputParams()` vráťte `new JsonApiResponse(400, ['status' => 'error', 'message' => 'wrong input', 'detail' => $errors])`.

### Ako pošlem 404 pre chýbajúci záznam?

Vráťte ho z handlera: `new JsonApiResponse(404, [...])`. Error handlery sú na neočakávané zlyhania. Pozrite si [Handlery](/sk/guide/handlers).

### Kde uvidím výnimku?

V adresári logov Tracy, `exception.log` a HTML súbor pre každú výnimku; bez `tracy/tracy` v PHP `error_log`. [Príklad logovania](/sk/examples/logging-errors) to kontroluje.

### Môžu chyby autorizácie mať vlastný stavový kód?

Rozhoduje váš `error handler`; `handleAuthorization()` a `handleForbidden()` dostanú objekt autorizácie a môžu z neho čítať čokoľvek. Pozrite si [Autorizáciu](/sk/guide/authorization).

### Je pokazený výstup chybou v produkcii?

Len ak tam konfigurátor výstupy validuje. S `EnvConfigurator` a `APP_ENV=production` sa odpoveď pošle bez kontroly.
