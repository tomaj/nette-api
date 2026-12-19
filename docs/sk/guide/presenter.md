---
title: Spracovanie v ApiPresenteri
description: 'Presné poradie krokov v Nette API ApiPresenter::run(), od CORS a hľadania endpointu po autorizáciu, handler, kontrolu výstupu a logovanie, s kódom každého kroku.'
---

# Spracovanie v ApiPresenteri

`Tomaj\NetteApi\Presenters\ApiPresenter::run()` je celá požiadavka. V 4.0 beží ako [PSR-15 pipeline](/sk/guide/middlewares) z middlewarov a handlerov uvedených nižšie a môžete do nej pridať vlastné middlewary. Táto stránka prechádza kroky v ich poradí podľa zdrojového kódu.

<Diagram name="presenter-1" alt="run() pošle CORS hlavičky, nájde endpoint, overí obmedzenie požiadaviek, načíta parametre, overí autorizáciu, nahlási chyby parametrov, zavolá handler, overí výstup a zaloguje požiadavku; výstupy 404, 429, 401, 400 a 500" />

| Krok | Kód | Výstup |
| --- | --- | --- |
| 1. CORS hlavičky | `CorsMiddleware` | |
| 2. Endpoint | `$this->apiDecider->getApi(...)`, potom `matchPath(...)` pre URL s `{name}` (ako prvé, keď má URL za akciou ďalšie segmenty) | `404` cez `DefaultHandler` a `handleNotFound()` |
| 2b. Zastarávanie | `DeprecationMiddleware`, hlavičky `Deprecation`, `Sunset` a `Link` zastaraného endpointu | `410` po dátume sunsetu, keď je zapnuté `gone`, neloguje sa |
| 3. Obmedzenie požiadaviek | `RateLimitMiddleware` | `429`, neloguje sa |
| 4. Načítanie parametrov | `ParamsMiddleware`, `new ParamsProcessor($handler->params())` | |
| 5. Autorizácia | `AuthorizationMiddleware` | `401` alebo `500`, neloguje sa |
| 6. Chyby parametrov | `errorHandler->handleUnsupportedMediaType()`, `errorHandler->handleInputParams()` | `415` typovaného handlera, logované; `400`, nelogované |
| 7. Handler | `ApiRequestHandler`, `$handler->handle($params)` | výnimka: `500`; `InvalidPaginationException`: `400`, zalogované |
| 8. Kontrola výstupu | `$output->validate($response)` | bez zhody: `500` |
| 9. Logger | `LoggingMiddleware` | |
| 10. Podmienená požiadavka | `ConditionalRequestMiddleware`, obaľuje kroky 7 a 8, vnútri logu | `304` alebo `412`, zalogované, pozrite si [Cachovanie](/sk/guide/caching) |

## 1. CORS

Hlavičky idú von ako prvé, takže ich má aj `404` či `401` a prehliadač chybu prečíta. `setCorsAllowedOrigins()` má prednosť pred `setCorsHeader()`. Pozrite si [CORS](/sk/guide/cors).

## 2. Hľadanie endpointu

Metóda a parametre routy `version`, `package` a `apiAction` idú do `ApiDecider`. Požiadavka `HEAD` bez vlastného endpointu vezme `GET` endpoint tej istej URL. Neznáma URL dostane `DefaultHandler`, ktorý prejde zvyšnými krokmi; namiesto jeho volania si presenter vypýta `404` od metódy `handleNotFound()` error handlera a zaloguje ho. Pozrite si [ApiDecider a endpointy](/sk/guide/api-decider).

## 3. Obmedzenie požiadaviek

```php
$results = $rateLimit->consume(new RateLimitContext($api, $request, RateLimitStage::BeforeAuthorization, $ip));
// pridá RateLimit-Policy a RateLimit pre každý výsledok
if (/* niektorý výsledok nie je prijatý */) {
    // 429, Retry-After, vaša chybová odpoveď alebo errorHandler->handleRateLimit()
}
```

Pred autorizáciou, takže sa počítajú aj neúspešné prihlásenia. Po úspešnej autorizácii (krok 5) presenter zavolá `consume()` znova s `RateLimitStage::AfterAuthorization` a identitou, pre politiky s kľúčom `identity`. Výnimka limitera ide do `ErrorHandlerInterface::handle()`; výpadok úložiska nie, požiadavka prejde. Pozrite si [Obmedzenie požiadaviek](/sk/guide/rate-limit).

## 4. Načítanie parametrov

```php
$paramsProcessor = new ParamsProcessor($handler->params());
$params = $paramsProcessor->isError() ? [] : $paramsProcessor->getValues();
```

Každý parameter sa načíta a overí. Pri chybe je `$params` prázdne a chyba počká na krok 6. Počká aj výnimka vyhodená pri načítaní, napríklad z konštruktora vnoreného DTO alebo z castera: po autorizácii na ňu error handler odpovie `500`.

## 5. Autorizácia

`authorized()`, ktoré vráti `false`, ide do `handleAuthorization()`: `401` s `getErrorMessage()`. Keď autorizácia volajúceho pozná, ale nepustí ho, napríklad ho odmietlo [pravidlo s rolou alebo ACL](/sk/guide/nette-security), odpoveď príde z `handleForbidden()`: `403`. Výnimka ide do `handleAuthorizationException()`: `500 Internal server error`, zalogované do Tracy, alebo bez `tracy/tracy` do PHP `error_log`; správa výnimky sa pošle ako `detail` len keď sú zapnuté detaily chýb (3.x posielala správu). Pozrite si [Autorizácia](/sk/guide/authorization).

## 6. Chyby parametrov

Až teraz, po autorizácii, zlý vstup odpovie `400`:

```json
{"status": "error", "message": "wrong input", "detail": {"page": ["Field is required"]}}
```

`detail` sa ukáže, pokiaľ ho konfigurátor neskryje, ako to robí `EnvConfigurator` v produkcii. Pozrite si [Vstupné parametre](/sk/guide/params).

## 7. Handler

`handle($params)` beží v `try`. `InvalidPaginationException` (zlé `page`, `limit` alebo `cursor`, pozrite [Stránkovanie](/sk/guide/pagination)) ide do `ErrorHandlerInterface::handleInputParams()` a odpovie `400`. Každý iný `Throwable` ide do `ErrorHandlerInterface::handle()`, ktorý ho zapíše do Tracy, alebo bez `tracy/tracy` do PHP `error_log`, a odpovie `500`. Pozrite si [Spracovanie chýb](/sk/guide/errors).

Na endpointe s [idempotenciou](/sk/guide/idempotency) beží vnútri logu, pred podmienenou požiadavkou a handlerom, `IdempotencyMiddleware`. Na opakovanú požiadavku s rovnakou hlavičkou `Idempotency-Key` tam odpovie uchovanou odpoveďou, `409` alebo `422` a handler ani kontrola výstupu sa nespustia; tieto odpovede sa logujú.

## 8. Kontrola výstupu

Keď `ConfiguratorInterface::validateSchema()` vráti true, odpoveď sa porovná s každým z `outputs()`; **stačí prvá zhoda**. Bez zhody ide do `handleSchema()` a `500`. Prázdne `outputs()` sa nekontroluje. Každý kód, ktorý handler vracia, potrebuje výstup, takže handler, ktorý vracia `404`, ho uvedie. Pozrite si [Výstupy](/sk/guide/outputs).

## 9. Logovanie

Ak má kontajner `ApiLoggerInterface`, požiadavka sa zaloguje s konečným kódom a časom. Tajné hlavičky a query parametre sa predtým zamaskujú, predvolene na `***` (`setMaskedLogHeaders()`, `setMaskedLogQueryParams()`, `setLogMasking()`, pozrite [metódy](/sk/guide/logging#metody-presentera)). Kroky 3, 5 a 6 už skončili, takže `429`, `401` a `400` zo zlého vstupu sa nelogujú; `400` z chyby stránkovania prichádza z kroku 7 a loguje sa. Pozrite si [Logovanie](/sk/guide/logging).

## Nastavenie presentera

```yaml
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			- setCorsAllowedOrigins(['https://app.example.com'])
			- addMaskedLogHeader(X-Session)
```

Toto je jediná služba `apiPresenter` zo stránky [Začíname](/sk/guide/getting-started#_3-zaregistrujte-sluzby): pridajte k nej tieto riadky `setup:`, alebo dajte blok pod rovnakým názvom do iného konfiguračného súboru a Nette ich zlúči. Druhú službu `ApiPresenter` neregistrujte; dve skončia chybou „Multiple services of type Tomaj\NetteApi\Presenters\ApiPresenter found“.

Trieda je `final`. Správanie zmeníte cez tieto settery a cez služby, ktoré berie z kontajnera: `ErrorHandlerInterface`, `ConfiguratorInterface`, `ApiLoggerInterface` a `IpDetectorInterface`.

## Časté otázky

### Prečo zlý vstup so zlým tokenom odpovie 401?

Autorizácia (krok 5) beží pred chybami parametrov (krok 6).

### Prečo sa moja 400 zmení na 500?

Handler vrátil `400`, ale žiadny výstup s kódom `400` nezodpovedá. Pridajte ho, alebo v produkcii validáciu vypnite.

### Vidí obmedzenie požiadaviek autorizovaného používateľa?

Áno, politika s `key: identity` beží po autorizácii a počíta podľa identity z `AuthorizationIdentityInterface`. Ostatné politiky bežia pred ňou, podľa IP alebo endpointu. Pozrite si [príklad obmedzenia požiadaviek](/sk/examples/rate-limit).

### Loguje sa čas odpovede aj pri obmedzení požiadaviek alebo autorizácii?

Iba pri logovaných požiadavkách: čas od začiatku `run()` po kontrolu výstupu.

### Môžem pridať krok, napríklad ID požiadavky?

Áno, cez [PSR-15 middleware](/sk/guide/middlewares): globálne, pre jednu verziu API alebo pre jeden endpoint. Beží po nájdení endpointu, pred obmedzením požiadaviek.
