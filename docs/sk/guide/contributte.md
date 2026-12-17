---
title: Integrácia s Contributte
description: Ako Nette API funguje vedľa contributte/middlewares, ktorý vedie reťaz middlewarov okolo Nette Application, a ako použiť double-pass middleware z Contributte ako PSR-15 middleware API.
---

# Integrácia s Contributte

[contributte/middlewares](https://github.com/contributte/middlewares) obaľuje aplikáciu Nette reťazou middlewarov. Nette API má vlastnú [PSR-15 pipeline](/sk/guide/middlewares) vnútri `ApiPresenter`. Obe fungujú spolu ako dve vrstvy.

::: warning Middlewary z Contributte nie sú PSR-15
`contributte/middlewares` 0.x definuje `IMiddleware` s `__invoke($request, $response, $next)`, teda starší štýl double-pass. To nie je `Psr\Http\Server\MiddlewareInterface`, takže ho nemôžete uviesť priamo v `api: middlewares`. Použite adaptér nižšie, alebo middleware dajte do reťaze Contributte okolo celej aplikácie.
:::

## API za reťazou Contributte

Použite režim Nette z `contributte/middlewares`: jeho `PresenterMiddleware` spúšťa aplikáciu Nette na konci reťaze, takže routovanie nájde `ApiPresenter` ako zvyčajne a v API sa nič nemení:

```neon
extensions:
	middleware: Contributte\Middlewares\DI\NetteMiddlewaresExtension

middleware:
	middlewares:
		- Contributte\Middlewares\TracyMiddleware
		- Contributte\Middlewares\PresenterMiddleware
```

Čo beží v reťazi Contributte, platí pre celú aplikáciu, web aj API. Čo uvediete v `api: middlewares`, platí len pre API, po nájdení endpointu, a v atribútoch požiadavky vidí endpoint, handler a neskôr parametre a identitu. Prvé uprednostnite pre veci, ktoré od endpointu nezávisia, napríklad vynútenie HTTPS, druhé pre zvyšok.

## Middleware z Contributte v API

Adaptér na pár riadkov zmení double-pass middleware na PSR-15. Je to váš kód, nie súčasť knižnice:

```php
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class DoublePassAdapter implements MiddlewareInterface
{
	public function __construct(private object $middleware) {}

	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		return ($this->middleware)(
			$request,
			new Response(),
			static fn (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface => $handler->handle($request),
		);
	}
}
```

```neon
api:
	middlewares:
		- App\Api\Middleware\DoublePassAdapter(Contributte\Middlewares\EnforceHttpsMiddleware())
```

`EnforceHttpsMiddleware` odpovie na požiadavku cez obyčajné HTTP kódom `400` a požiadavku cez HTTPS pošle ďalej. Vyberte middleware, ktorý nemení routu ani metódu: endpoint sa hľadá pred spustením vašich middlewarov, takže prepísanie metódy by prišlo neskoro.

Prázdna odpoveď v druhom argumente je len zástupný objekt pre middlewary, ktoré do nej píšu, odpoveď API príde z ďalšieho kroku. Middleware, ktorý potrebuje skutočnú odpoveď ešte pred behom API, takto nefunguje.

## Apitte

Apitte je samostatný framework na API postavený na `contributte/middlewares`. Nette API ho nepoužíva a nepotrebuje. Ak z Apitte prechádzate, middlewary, ktoré ste napísali ako PSR-15, tu môžete použiť bez zmeny.

## Časté otázky

### Potrebujem contributte/middlewares, aby som mohol v Nette API používať middlewary?

Nie. Pipeline `ApiPresenter` je PSR-15 sama o sebe, balík je len možnosť pre časť aplikácie mimo API.

### Prečo knižnica neobsahuje adaptér pre Contributte?

Rozhranie double-pass z 0.x nie je štandard a jeho argument s odpoveďou nemá v PSR-15 pipeline zmysel. Adaptér vo vašom projekte sa môže rozhodnúť, čo s ním urobiť.
