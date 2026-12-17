---
title: Zastarávanie endpointov a sunset
description: 'Oznámte klientom Nette API, že endpoint končí: #[DeprecatedEndpoint] alebo deprecation v neone pošle hlavičky Deprecation (RFC 9745), Sunset (RFC 8594) a Link v každej odpovedi, ukáže dátumy v OpenAPI, v konzole aj v zozname a po dátume sunsetu vie odpovedať 410 Gone.'
---

# Zastarávanie endpointov a sunset

Od verzie 4.0.0 môže endpoint oznámiť, že končí. Klienti a brány to prečítajú z hlavičiek, takže sa o konci nedozvedia z odpovede `404`. Označenie endpointu ako zastaraného nemení, ako funguje: stále odpovedá, len s tromi ďalšími hlavičkami. Odpoveď `410 Gone` po dátume sunsetu je voliteľná a predvolene vypnutá.

## Rýchly štart

Dajte `#[DeprecatedEndpoint]` na triedu handlera. `since` je povinný, ostatné kľúče nie:

```php
use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;

#[Get(1, 'users')]
#[DeprecatedEndpoint(
    since: '2026-11-01',
    sunset: '2027-06-30',
    link: 'https://api.example.com/docs/migrate-v2',
    replacement: 'GET /api/v2/users',
)]
final class UsersV1Handler extends BaseHandler
{
}
```

Každá odpoveď `GET /api/v1/users` má teraz:

```http
Deprecation: @1793491200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://api.example.com/docs/migrate-v2>; rel="deprecation"
Link: </api/v2/users>; rel="successor-version"
```

::: warning Nie je to `#[\Deprecated]` z PHP
PHP 8.4 má vlastný atribút `#[\Deprecated]`. Označuje funkciu alebo triedu pre vývojárov, ktorí ju volajú, a vyvolá upozornenie PHP o zastaranosti. `#[DeprecatedEndpoint]` označuje HTTP endpoint pre klientov vášho API. O sebe nevedia, použite ten, ktorý zodpovedá publiku, alebo oba.
:::

## Kľúče

| Kľúč | Povinný | Význam | Hlavička |
| --- | --- | --- | --- |
| `since` | áno | kedy bol endpoint alebo bude zastaraný | `Deprecation: @<unix čas>` (RFC 9745) |
| `sunset` | nie | kedy prestane fungovať, nie skôr než `since` | `Sunset: <HTTP dátum>` (RFC 8594) |
| `link` | nie | absolútna `http(s)` URL návodu na migráciu | `Link: <url>; rel="deprecation"` |
| `replacement` | nie | endpoint, ktorý ho nahrádza: cesta alebo absolútna URL, voliteľne s metódou pred ňou | `Link: <url>; rel="successor-version"` |

Dátum sa píše `2027-06-30`, čo znamená polnoc UTC, alebo s časom a posunom `2027-06-30T12:00:00+02:00`. `Sunset` sa posiela vždy v GMT. V PHP funguje aj `DateTimeInterface`. `replacement: 'GET /api/v2/users'` sa pošle ako cesta `/api/v2/users`; metóda je len pre ľudí, ktorí čítajú kód a dokumentáciu.

Hodnota, ktorú by žiadny klient neprečítal, zlyhá pri kompilácii kontajnera s dôvodom: neexistujúci dátum, `sunset` pred `since`, `link`, ktorý nie je absolútna URL, `replacement`, ktorý nie je cesta ani URL.

## To isté v neone

`api.endpoints[].deprecation` berie rovnaké kľúče:

```yaml
api:
	endpoints:
		- method: GET
		  version: 1
		  package: orders
		  handler: App\Api\OrdersHandler
		  deprecation:
		      since: 2026-11-01
		      sunset: 2027-06-30
		      link: https://api.example.com/docs/migrate-v2
		      replacement: GET /api/v2/orders
```

Neon číta neuvedený `2026-11-01` ako dátum. Rozšírenie ho vezme ako polnoc UTC bez ohľadu na časové pásmo PHP. Pri endpointoch nájdených cez `api.discovery` funguje `#[DeprecatedEndpoint]` ako `#[RateLimit]`: na triede, raz a len s atribútom trasy. Bez DI rozšírenia predajte `Tomaj\NetteApi\Deprecation\Deprecation` ako posledný argument `ApiDecider::addApi()`.

## Ktoré odpovede majú hlavičky

Každá odpoveď endpointu: odpoveď handlera aj chyby, ktoré knižnica pošle pred handlerom, `401` z autorizácie, `429` z obmedzenia požiadaviek, `400` pri neplatnom vstupe, `415`, `500`. Odpoveď middlewaru projektu ich má tiež, lebo sa pridávajú hneď po nájdení endpointu. Hlavička `Link` z handlera, napríklad zo [stránkovania](/sk/guide/pagination), zostane za hlavičkami zastaranosti. Výnimka: s middlewarom projektu sa `Link`, ktorý handler nastaví priamo na Nette response, nahradí tými zo zastarávania; [PSR-7 handler](/sk/guide/middlewares) ho zachová, keď ho dá do odpovede, ktorú vracia. Neznámy endpoint, `404`, ich nemá: nie je čo oznamovať.

## 410 Gone po dátume sunsetu

Predvolene endpoint po dátume `sunset` ďalej funguje a hlavička hovorí, aký bol dátum. Aby v ten deň prestal, zapnite `gone`:

```yaml
api:
	deprecation:
		gone: true
```

Od okamihu sunsetu sa požiadavka na endpoint odpovie `410 Gone` vo formáte vášho [spracovania chýb](/sk/guide/errors) (pri Problem Details je to problém s `type` `gone`), stále s tromi hlavičkami. Ostatné middlewary, autorizácia ani handler sa nespustia. Endpoint bez dátumu `sunset` nikdy neodpovie `410`. Bez DI rozšírenia zavolajte `$presenter->setGoneAfterSunset()`. Vlastný `ErrorHandlerInterface`, ktorý implementuje aj `GoneErrorHandlerInterface`, odpoveď sformuluje; bez neho je odpoveď JSON chyba ako pri `DefaultErrorHandler`.

## OpenAPI, konzola a zoznam

- **OpenAPI:** operácia dostane `deprecated: true`, `x-sunset` s dátumom (`2027-06-30`, alebo dátum a čas v UTC, ak má sunset čas) a poznámku na konci `description`: `Deprecated since 2026-11-01. Stops working on 2027-06-30. Use GET /api/v2/users instead. Migration guide: ...`.
- **Konzola:** za označením „API is deprecated“ je tá istá veta. Zastaranosť predajte ako posledný argument `ApiConsoleControl` (`$api->getDeprecation()`).
- **Zoznam:** `ApiListingControl` prečiarkne URL a pod ňou ukáže tú vetu.

## `deprecated(): bool`

Funguje ako doteraz: handler je označený v OpenAPI, v konzole a v zozname. Nemá dátum, takže neposiela žiadnu hlavičku, lebo hlavička `Deprecation` je podľa definície dátum. Keď majú byť klienti upozornení, pridajte `#[DeprecatedEndpoint]`.

## Časté otázky

### Potrebujem dátum `sunset`?

Nie. Samotné `Deprecation` hovorí „nestavajte na tom“. Pridajte `sunset`, keď poznáte deň, aby si klienti mohli naplánovať prácu.

### Môže byť endpoint zastaraný v budúcnosti?

Áno. `Deprecation: @<čas>` s časom, ktorý ešte nenastal, oznamuje budúce zastaranie, ako to RFC 9745 dovoľuje.

### Prečo `Link` a nie hlavička s adresou?

RFC 9745 používa hlavičku `Link` s `rel="deprecation"` pre stránku, ktorá zastaranie vysvetľuje, a RFC 5829 definuje `rel="successor-version"` pre náhradu.

### Ako to uvidím v praxi?

Spustite [príklad Deprecation](/sk/examples/deprecation); jeho `e2e.sh` skontroluje každý prípad vyššie cez curl.
