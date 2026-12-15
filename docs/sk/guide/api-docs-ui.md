---
title: UI dokumentácie API
description: 'Zobrazte OpenAPI špecifikáciu vášho Nette API v modernej stránke cez ScalarHandler alebo RedocHandler, so skriptom prehliadača z CDN alebo z vášho servera.'
---

# UI dokumentácie API

::: tip Od verzie 4.0.0
`ScalarHandler`, `RedocHandler` a `api.openapi.ui` sú nové vo verzii 4.0.0.
:::

`OpenApiHandler` vracia špecifikáciu ako dáta. `ScalarHandler` a `RedocHandler` vrátia HTML stránku, ktorá ju načíta do prehliadača dokumentácie: [Scalar](https://scalar.com) alebo [Redoc](https://redocly.com/redoc). Sú voliteľné a stoja vedľa [webovej konzoly](/sk/guide/console), ktorá zostáva spôsobom, ako poslať požiadavku formulárom.

Stránka je malá: názov, adresa špecifikácie a jeden tag so skriptom. Špecifikáciu aj skript načíta prehliadač, takže handler nepotrebuje inú službu ani šablónovací systém.

## S DI rozšírením

```yaml
api:
	openapi:
		version: 1
		ui:
			type: scalar
			spec: /api/v1/openapi
			title: Bookshelf API
	endpoints:
		- {method: GET, version: 1, package: openapi, handler: Tomaj\NetteApi\Handlers\OpenApiHandler, authorization: false}
```

`GET /api/v1/docs` teraz ukáže stránku Scalar. Rozšírenie zaregistruje stránku ako endpoint bez autorizácie a bez obmedzenia požiadaviek, aj keď ich nastavuje `api.defaults`, lebo prehliadač pri otvorení odkazu nevie poslať token. Stránka obsahuje iba adresu špecifikácie. Ak endpoint `OpenApiHandler` chránite, prehliadač nenačíta ani špecifikáciu pre stránku, takže stránky sa hodia pre verejnú špecifikáciu.

| Kľúč | Predvolene | Význam |
| --- | --- | --- |
| `type` | `null` | `scalar` alebo `redoc`. Stránka sa zaregistruje iba keď je nastavený. |
| `spec` | žiadna, povinný | Adresa, z ktorej prehliadač načíta špecifikáciu: URL endpointu `OpenApiHandler`. |
| `title` | `API documentation` | Názov stránky. |
| `version` | `api.openapi.version` | Verzia v URL stránky. Treba jednu z dvoch. |
| `package`, `action` | `docs`, žiadna | Zvyšok URL: `GET /api/v{version}/docs`. |
| `scriptUrl` | pripnutý build z CDN | Adresa skriptu prehliadača, pozri [Súbory](#subory). |
| `scriptIntegrity` | hash predvoleného skriptu | Atribút `integrity` tagu skriptu. |

Jedna sekcia `ui` zaregistruje jednu stránku. Pre druhý prehliadač zaregistrujte jeho handler ako endpoint, ako nižšie.

## Bez rozšírenia

Handler zaregistrujte ako každý iný, s adresou špecifikácie ako prvým argumentom:

```yaml
services:
	- Tomaj\NetteApi\Handlers\ScalarHandler(/api/v1/openapi, Bookshelf API)
	- Tomaj\NetteApi\Handlers\RedocHandler(/api/v1/openapi, Bookshelf API)
```

```php
$apiDecider->addApi(new EndpointIdentifier('GET', 1, 'docs'), $scalarHandler, new NoAuthorization());
$apiDecider->addApi(new EndpointIdentifier('GET', 1, 'redoc'), $redocHandler, new NoAuthorization());
```

Konštruktor oboch je `(string $specUrl, string $title = 'API documentation', ?string $scriptUrl = null, ?string $scriptIntegrity = null)`. [Príklad](/sk/examples/openapi-snapshot) ukazuje obe stránky pre jednu špecifikáciu.

## Súbory

Predvolene stránka načíta prehliadač z jsDelivr, v pripnutej verzii s hashom [subresource integrity](https://developer.mozilla.org/docs/Web/Security/Subresource_Integrity), takže zmenený súbor na CDN prehliadač odmietne:

| Handler | Predvolený skript |
| --- | --- |
| `ScalarHandler` | `@scalar/api-reference@1.88.1`, `ScalarHandler::SCRIPT_URL` |
| `RedocHandler` | `redoc@3.4.1`, `RedocHandler::SCRIPT_URL` |

Ak chcete súbor hostiť sami, napríklad keď API beží v sieti bez internetu, skopírujte skript z npm balíka (`dist/browser/standalone.js` z `@scalar/api-reference`, `bundles/redoc.standalone.js` z `redoc`) do webového koreňa a zadajte jeho adresu:

```yaml
api:
	openapi:
		ui:
			type: redoc
			spec: /api/v1/openapi
			version: 1
			scriptUrl: /assets/redoc.standalone.js
```

`RedocHandler` načíta skript ako modul (`type="module"`), lebo bundle Redoc 3 sa ako klasický skript nespustí. Vlastná `scriptUrl` nedostane atribút `integrity`, kým nenastavíte aj `scriptIntegrity`. Hodnotu vytvoríte cez `openssl dgst -sha384 -binary FILE | openssl base64 -A` a zapíšete ako `sha384-` plus výsledok.

Ak váš web posiela `Content-Security-Policy`, povoľte hostiteľa skriptu v `script-src` a adresu špecifikácie v `connect-src`. Prehliadače dokumentácie zapisujú aj inline štýly, takže môžu potrebovať `style-src 'unsafe-inline'`.

## Časté otázky

### Prečo zostane stránka prázdna?

Prehliadač nenačítal skript alebo špecifikáciu. Otvorte vývojárske nástroje: zablokovaný skript znamená Content Security Policy alebo zlú `scriptUrl`, zlyhaná požiadavka na špecifikáciu zlú adresu `spec` alebo endpoint, ktorý vyžaduje token.

### Môže byť stránka a špecifikácia na rôznych hostiteľoch?

Áno, zadajte `spec` ako úplnú URL. Hostiteľ špecifikácie musí stránke povoliť prístup cez [CORS](/sk/guide/cors).

### Zobrazí stránka moju vlastnú tému?

Cez handler nie. Oba prehliadače majú na to voľby: rozšírte handler a prepíšte `body()`, alebo vráťte vlastný HTML súbor. Handler escapuje každú hodnotu, ktorú zapíše do stránky, zachovajte to aj pri rozšírení.

### Nahrádza to webovú konzolu?

Nie. Prehliadače ukazujú zmluvu a vedia posielať testovacie požiadavky. [Konzola](/sk/guide/console) je Nette formulár zostavený z vašich handlerov a endpoint volá cez cURL zo servera.
