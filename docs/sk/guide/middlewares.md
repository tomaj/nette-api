---
title: Middlewary (PSR-15)
description: Pridajte štandardné PSR-15 middlewary do pipeline Nette API globálne, pre verziu API alebo pre endpoint, čítajte endpoint, handler, parametre a identitu ako atribúty požiadavky a používajte vstavané middlewary CORS, logovania, obmedzenia požiadaviek a Problem Details.
---

# Middlewary (PSR-15)

`ApiPresenter` vedie každú požiadavku cez PSR-15 pipeline. Môžete do nej pridať ľubovoľný štandardný middleware (`Psr\Http\Server\MiddlewareInterface`): ID požiadavky, čas odpovede, bezpečnostnú hlavičku, vlastný audit. Funguje pre všetky endpointy, pre jednu verziu API alebo pre jeden endpoint ([#209](https://github.com/tomaj/nette-api/issues/209)).

PSR-15 a PSR-7 sú vo 4.0 povinné balíky (`nyholm/psr7`, `psr/http-message`, `psr/http-server-handler`, `psr/http-server-middleware`). Handlery ďalej používajú požiadavku a odpoveď Nette, most ich prevádza na PSR-7 a späť.

## Poradie pipeline

Poradie je to, ktoré mala jediná metóda `run()` v 3.x, teraz ako middlewary. Najvonkajší je prvý:

| Krok | Čo robí |
| --- | --- |
| 1. `CorsMiddleware` | pridá CORS hlavičky ku každej odpovedi, aj ku `404` a `401` |
| 2. hľadanie endpointu | nájde endpoint, nastaví atribúty `endpoint`, `handler` a `api`, odpovie `404` |
| 3. `DeprecationMiddleware` | pridá hlavičky zastaraného endpointu ku každej ďalšej odpovedi; so zapnutým `gone` odpovie po dátume sunsetu `410`. Pozrite [Zastarávanie](/sk/guide/deprecation) |
| 4. vaše middlewary | globálne, potom verzie API, potom endpointu, v poradí, v akom ste ich zaregistrovali |
| 5. `RateLimitMiddleware` | obmedzenie endpointu pred autorizáciou, `429` |
| 6. `ParamsMiddleware` | načíta a overí parametre |
| 7. `AuthorizationMiddleware` | `401`, `403` alebo `500`; nastaví atribúty identity |
| 8. `RateLimitMiddleware` | obmedzenie, ktoré potrebuje identitu, po autorizácii |
| 9. chyby vstupu | na chybný vstup odpovie `400`; nelogujú sa, ako v 3.x |
| 10. `LoggingMiddleware` | pošle požiadavku a odpoveď vášmu `ApiLoggerInterface` |
| 11. `IdempotencyMiddleware` | na endpointe s [idempotenciou](/sk/guide/idempotency): na opakovaný `Idempotency-Key` odpovie uchovanou odpoveďou, `409` alebo `422` |
| 12. `ConditionalRequestMiddleware` | hlavičky [cachovania](/sk/guide/caching), `304` a `412` pre `GET` a `HEAD` |
| 13. handler | na chybu parametrov odpovie `415` alebo `500`, zavolá handler, skontroluje výstup voči `outputs()` |

Vaše middlewary bežia po nájdení endpointu a kroku zastarávania a pred obmedzením požiadaviek, parametrami a autorizáciou. Z vášho kódu vidia požiadavku prvé a odpoveď posledné. Middleware môže odpovedať sám, napríklad `429` alebo `503`, a kroky za ním sa nespustia.

## Registrácia middlewaru

Middleware je obyčajná služba. V [DI rozšírení](/sk/guide/di-extension) ho uveďte v `api: middlewares`:

```neon
api:
	middlewares:
		- App\Api\Middleware\RequestIdMiddleware
		- Middlewares\ResponseTime
```

Zoznam je globálny, beží pre každý endpoint. Pre jednu verziu API napíšte `global` a `versions`; verzia sa píše ako pri endpointe (`1`, `'2.1'`), bez `v`:

```neon
api:
	middlewares:
		global:
			- Middlewares\ResponseTime
		versions:
			2:
				- App\Api\Middleware\DeprecationHeaderMiddleware
```

Pre jeden endpoint pridajte `middlewares:` k nemu:

```neon
api:
	endpoints:
		- {method: GET, version: 1, package: users, handler: App\Api\UserListHandler, middlewares: [App\Api\Middleware\CacheControlMiddleware('public, max-age=60')]}
```

Záznam je trieda, statement s argumentmi alebo `@service`. Trieda, ktorá neimplementuje `MiddlewareInterface`, zlyhá pri kompilácii kontajnera s kľúčom, ktorý je zlý.

Bez rozšírenia volajte `ApiPresenter::addMiddleware()` a `ApiDecider::addVersionMiddleware()` v `setup:` svojich služieb a zoznam middlewarov endpointu odovzdajte ako posledný argument `ApiDecider::addApi()`:

```neon
services:
	apiPresenter:
		setup:
			- addMiddleware(@requestId)
	apiDecider:
		setup:
			- addVersionMiddleware(2, @deprecation)
```

Poradie je globálne, potom verzia, potom endpoint; v rámci každého je to poradie registrácie.

## Napísanie middlewaru

```php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CacheControlMiddleware implements MiddlewareInterface
{
	public function __construct(private string $value) {}

	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		return $handler->handle($request)->withHeader('Cache-Control', $this->value);
	}
}
```

Hlavička nastavená takto nahradí hlavičku s rovnakým názvom, ktorú odpoveď alebo Nette už mali, napríklad `Content-Type`; `Vary` a `Set-Cookie` sa pridávajú k existujúcim. Keď beží váš middleware, knižnica vykreslí odpoveď handlera raz do PSR-7, takže vidíte hotové hlavičky a telo a klient dostane to, čo vrátite. Bez vlastného middlewaru Nette odpoveď pošle ako v 3.x, pokiaľ [cachovanie](/sk/guide/caching) nepotrebuje čítať jej hlavičky alebo telo: keď `api: caching:` niečo nastavuje alebo odpoveď na `GET` či `HEAD` má ETag alebo `Last-Modified`, knižnica ju vykreslí tiež.

## Atribúty požiadavky

`Tomaj\NetteApi\Middleware\RequestAttributes` pomenúva atribúty požiadavky PSR-7:

| Konštanta | Hodnota | Dostupné |
| --- | --- | --- |
| `ENDPOINT` | `EndpointInterface` nájdeného endpointu | od vašich middlewarov |
| `HANDLER` | `ApiHandlerInterface` | od vašich middlewarov |
| `API` | `Api` (endpoint, handler, autorizácia, obmedzenie požiadaviek) | od vašich middlewarov |
| `PARAMS` | overené parametre, `array` | po `ParamsMiddleware` |
| `IDENTITY` | volajúci z `AuthorizationIdentityInterface`, `string` alebo `null` | po autorizácii |
| `SECURITY_IDENTITY` | volajúci z `IdentityAuthorizationInterface`, `Nette\Security\IIdentity` alebo `null`, pozrite si [Roly a ACL](/sk/guide/nette-security) | po autorizácii |
| `APPLICATION_REQUEST` | `Nette\Application\Request` | vždy |
| `STARTED` | `microtime(true)` štartu, `float` | vždy |
| `REQUEST_ID` | [ID požiadavky](/sk/guide/observability), `string` | vždy |
| `TRACE` | `Trace\RequestTrace`, z ktorého sa plní [panel Tracy](/sk/guide/tracy-panel) | len keď panel zbiera údaje |

`PARAMS`, `IDENTITY` a `SECURITY_IDENTITY` existujú len pre kroky a handler po autorizácii. Váš middleware beží pred nimi a vidí endpoint, handler a API. Ak potrebujete identitu, použite [`PsrHandlerInterface`](#handler-s-poziadavkou-psr-7).

## Handler s požiadavkou PSR-7

Handler, ktorý popri `ApiHandlerInterface` implementuje aj `Tomaj\NetteApi\Handlers\PsrHandlerInterface`, dostane požiadavku PSR-7 so všetkými atribútmi a odpovie odpoveďou PSR-7:

```php
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;

final class StreamHandler extends BaseHandler implements PsrHandlerInterface
{
	public function handle(array $params): ResponseInterface
	{
		throw new \LogicException('handlePsr() answers');
	}

	public function handlePsr(ServerRequestInterface $request): ResponseInterface
	{
		$params = $request->getAttribute(RequestAttributes::PARAMS);
		$identity = $request->getAttribute(RequestAttributes::IDENTITY);
		// ...
	}
}
```

`params()` stále popisuje a overuje vstup, používa ho konzola aj OpenAPI. Výstup odpovede PSR-7 sa voči `outputs()` nekontroluje.

## Vstavané middlewary

| Trieda | Registrácia | Čo robí |
| --- | --- | --- |
| `CorsMiddleware` | predvolene, prvý | [CORS](/sk/guide/cors) hlavičky z `setCorsHeader()`, `setCorsAllowedOrigins()` a `api: cors` |
| `DeprecationMiddleware` | predvolene, po nájdení endpointu | hlavičky a `410` zastaraného endpointu, pozrite [Zastarávanie](/sk/guide/deprecation) |
| `LoggingMiddleware` | predvolene, pri handleri | [logovanie](/sk/guide/logging) s maskovaním hlavičiek a URI |
| `RateLimitMiddleware` | predvolene, dvakrát | [obmedzenie požiadaviek](/sk/guide/rate-limit) endpointu |
| `IdempotencyMiddleware` | predvolene, vnútri logu | [idempotentný kľúč](/sk/guide/idempotency) endpointu |
| `ProblemDetailsMiddleware` | vy | odpovie na výnimku middlewaru, ktorý beží po ňom, ako [Problem Details](/sk/guide/problem-details) |

`ProblemDetailsMiddleware` zachytí, čo vyhodia vaše vlastné middlewary. Chyby handlerov ďalej rieši `api: errors`. Dajte ho do zoznamu ako prvý:

```neon
api:
	middlewares:
		- Tomaj\NetteApi\Middleware\ProblemDetailsMiddleware
```

`RateLimitMiddleware` s vlastným limiterom je obmedzenie pre každý endpoint, napríklad podľa IP adresy:

```neon
api:
	rateLimits:
		everyone: {limit: 600, interval: 1 minute, key: ip}
	middlewares:
		- Tomaj\NetteApi\Middleware\RateLimitMiddleware(limiter: @api.rateLimit.everyone)
```

## Middlewary tretích strán

Funguje akýkoľvek PSR-15 middleware. Testy knižnice spúšťajú `middlewares/response-time` a `examples/psr15-middlewares` ho pridáva jedným riadkom. Iné balíky s middlewarmi potrebujú ten istý jediný riadok v `api: middlewares`. Middleware, ktorý číta telo požiadavky alebo spracované telo, ich dostane z požiadavky: surové telo a spracované telo pre formulárové typy obsahu. Pozrite aj [integráciu s Contributte](/sk/guide/contributte).

## Časté otázky

### Môže middleware zmeniť požiadavku pre handler?

Áno. `$handler->handle($request->withAttribute('tenant', $id))` ju pošle ďalej a handler s `PsrHandlerInterface` ju prečíta. Handler s `handle(array $params)` dostane parametre, nie požiadavku.

### Prečo môj middleware nevidí `IDENTITY`?

Beží pred autorizáciou, pozrite poradie vyššie. Identita je pre handler a kroky po autorizácii.

### Je poradie hlavičiek odpovede rovnaké ako v 3.x?

Najprv CORS, potom hlavičky obmedzenia požiadaviek, potom hlavičky handlera. Hlavička, ktorú váš middleware nastaví cez `withHeader()`, nahradí hlavičku s rovnakým názvom, aj takú, ktorú Nette posiela predvolene (`Content-Type`, `X-Frame-Options`); `Vary` a `Set-Cookie` sa pridávajú.
