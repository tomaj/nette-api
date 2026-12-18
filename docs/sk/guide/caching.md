---
title: Cachovanie a podmienené požiadavky
description: 'ETag, Last-Modified a Cache-Control v Nette API: withETag(), withLastModified() a withCacheControl() na odpovedi, 304 Not Modified pre GET a HEAD, 412 Precondition Failed pre optimistické zamykanie cez If-Match, notModified(), neon kľúče api: caching: a výstup OpenAPI.'
---

# Cachovanie a podmienené požiadavky

Od verzie 4.0.0 môže odpoveď povedať, akú verziu dát obsahuje. Klient, ktorý tú verziu už má, dostane `304 Not Modified` bez tela, a klient, ktorý chce zmeniť dáta medzitým zmenené niekým iným, dostane `412 Precondition Failed`.

Nič sa nezmení, kým to projekt nepoužije: bez metód nižšie a bez `api: caching:` majú odpovede rovnaké hlavičky ako doteraz.

## Validátory a Cache-Control

`JsonApiResponse`, `XmlApiResponse`, `TextApiResponse`, `HtmlApiResponse` a `RedirectResponse` implementujú `CacheableResponseInterface`. Každá metóda vracia novú odpoveď:

```php
use Tomaj\NetteApi\Caching\CacheControl;

return (new JsonApiResponse(200, $data))
    ->withETag('v' . $user->version)
    ->withLastModified($user->updatedAt)
    ->withCacheControl(CacheControl::private()->maxAge(60)->mustRevalidate());
```

| Metóda | Hlavička |
| --- | --- |
| `withETag('v42')` | `ETag: "v42"` |
| `withETag()` | `ETag` z kódovaného tela (sha256) |
| `withETag('v42', weak: true)` | `ETag: W/"v42"` |
| `withLastModified($date)` | `Last-Modified`, vždy v GMT |
| `withCacheControl($cacheControl)` | `Cache-Control`; nahrádza `expiration` JSON alebo XML odpovede |

ETag zadávajte bez úvodzoviek. Hodnota s medzerou, úvodzovkou alebo riadiacim znakom vyhodí `InvalidArgumentException`.

`CacheControl` sa začína cez `CacheControl::private()`, `CacheControl::public()` alebo `CacheControl::create()` a má `maxAge()`, `sharedMaxAge()`, `staleWhileRevalidate()`, `staleIfError()`, `noCache()`, `noStore()`, `noTransform()`, `mustRevalidate()`, `proxyRevalidate()` a `immutable()`.

Automatický ETag šetrí prenos, nie prácu: handler telo aj tak zostaví. Ak máte verziu alebo dátum zmeny, použite ich a najprv sa spýtajte `notModified()`.

## 304 Not Modified

Pri `GET` a `HEAD` s odpoveďou `200` presenter porovná validátory odpovede s požiadavkou:

- `If-None-Match` s ETagom (slabé porovnanie: `W/` sa ignoruje), alebo `*`
- bez `If-None-Match` porovná `If-Modified-Since` s `Last-Modified`

Pri zhode klient dostane `304` s hlavičkami cachovania a bez tela.

### Preskočenie tela

`notModified()` z `BaseHandler` odpovie skôr, než čokoľvek zostavíte:

```php
public function handle(array $params): ResponseInterface
{
    $version = $this->users->version((int) $params['id']);
    if ($notModified = $this->notModified(etag: $version)) {
        return $notModified;
    }

    return (new JsonApiResponse(200, $this->users->detail((int) $params['id'])))->withETag($version);
}
```

Vráti `null`, keď treba poslať telo, a vždy pri iných metódach než `GET` a `HEAD`. Berie `etag`, `lastModified`, `weak` a `cacheControl`. Plnej odpovedi dajte rovnaké validátory a do `notModified()` pošlite jej `cacheControl`, aby `304` hovorila to isté.

### HEAD

Požiadavka `HEAD` na `GET` endpoint spustí tento endpoint, takže má rovnaký stav a hlavičky, bez tela. Vlastný endpoint pre `HEAD` má prednosť.

## 412 a optimistické zamykanie

Dvaja klienti prečítajú verziu `v1`. Prvý zapíše a vznikne `v2`. Druhý pošle `If-Match: "v1"` a musí byť odmietnutý, inak prepíše prvú zmenu.

Presenter to po handleri skontrolovať nemôže, dáta by už boli zapísané. Pred zápisom sa spýtajte `preconditionFailed()`:

```php
public function handle(array $params): ResponseInterface
{
    $user = $this->users->find((int) $params['id']);
    if ($failed = $this->preconditionFailed(etag: $user?->version)) {
        return $failed;
    }
    // ...
    $this->users->update($user->id, $params, whereVersion: $user->version);
}
```

Vráti `412` z [error handlera](/sk/guide/errors), keď:

- `If-Match` nemenuje aktuálnu verziu (silné porovnanie: slabý ETag sa nezhoduje nikdy), alebo je `*` a `etag` je `null`
- `If-None-Match` menuje aktuálnu verziu, alebo je `*` a nejaká existuje („len vytvoriť“)

Požiadavka bez týchto hlavičiek pokračuje. Ak `If-Match` vyžadujete, skontrolujte hlavičku sami a odpovedzte `428`.

Kontrola a zápis sú dva kroky, preto chráňte aj zápis, napríklad `UPDATE ... WHERE id = ? AND version = ?`. Pre dáta, ktoré klienti zapisujú späť, posielajte silné ETagy.

`GET` alebo `HEAD` s odpoveďou `200`, ktorá má ETag alebo `Last-Modified`, dostane `412` tiež, keď jeho `If-Match` nesedí, bez akéhokoľvek kódu. Odpoveď bez oboch sa nekontroluje.

`If-Unmodified-Since` a `If-Range` nie sú podporované.

## Predvolené hodnoty pre celé API

```yaml
api:
	caching:
		defaultCacheControl: no-store   # predvolene nenastavené
		autoETag: false                 # ETag z tela pre každú odpoveď 200 na GET a HEAD
```

`defaultCacheControl` dostane každá úspešná (`2xx` a `304`) odpoveď, ktorej endpoint nenastavil `withCacheControl()`, `expiration` ani vlastný `Cache-Control` v [PSR-7 odpovedi](/sk/guide/middlewares). Chyby si hlavičky ponechajú, takže `public, max-age=60` nikdy nespôsobí, že cache uchová zlyhanie.

Bez DI rozšírenia dajte presenteru `CachingConfig`:

```yaml
services:
	- Tomaj\NetteApi\Caching\CachingConfig('no-store', false)
```

a v setupe `ApiPresenter` zavolajte `setCaching()`.

## CORS

Aplikácia v prehliadači z iného originu potrebuje dve veci:

- aby mohla poslať `If-Match` alebo `If-None-Match`, musí ich povoliť preflight, napríklad `api: cors: preflight: {Access-Control-Allow-Headers: [Authorization, If-Match, If-None-Match]}`
- aby mohla čítať `ETag`, odpoveď potrebuje `Access-Control-Expose-Headers: ETag`, ktorú knižnica neposiela; pridajte ju cez [middleware](/sk/guide/middlewares)

Pozrite si [CORS](/sk/guide/cors).

## OpenAPI

Na výstupe povedzte, ktoré hlavičky má:

```php
(new JsonOutput(200, $schema))->documentCaching(etag: true, lastModified: true, cacheControl: CacheControl::private()->maxAge(60))
```

[Špecifikácia](/sk/guide/openapi) potom uvádza hlavičky, `304` pre `GET` a `HEAD` a `412` pre inú metódu s ETagom. Nastavenia `api: caching:` sa zdokumentujú bez kódu. `documentCaching()` len dokumentuje: hlavičky posiela handler.

## Vlastný error handler

`ErrorHandlerInterface` má pre `412` metódu `handlePreconditionFailed()`. `ProblemDetailsErrorHandler` na ňu odpovie typom `precondition-failed`.

Spustiteľný projekt je v [príklade](/sk/examples/etag).

## Časté otázky

### Prečo moja chybová odpoveď nedostane 304?

Overujú sa len odpovede `200`. Chyba nemá verziu zdroja.

### Prečo má odpoveď no-store aj ETag?

`no-store` hovorí cache, aby ju neuchovávali, takže prehliadač `If-None-Match` nepošle. Klient, ktorý si ETag drží sám, `304` aj tak dostane.

### Odpovie POST niekedy sám 304 alebo 412?

Nie. Presenter nikdy nezmení odpoveď zápisu na chybu. V handleri zavolajte `preconditionFailed()`.
