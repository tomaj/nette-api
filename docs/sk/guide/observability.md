---
title: ID požiadavky, metriky a tracing
description: Sledujte požiadavku na API cez logy, metriky a traces. Nette API prijme alebo vygeneruje ID požiadavky, vráti ho v hlavičke a odovzdá loggeru, Problem Details a logu Tracy, zapisuje metriky Prometheus a posiela spany OpenTelemetry.
---

# ID požiadavky, metriky a tracing

ID požiadavky spája riadok logu, telo chyby, metriky a trace jednej požiadavky. Metriky a traces sú voliteľné: každé potrebuje balík, ktorý Nette API iba odporúča, a bez neho nerobí nič.

::: tip Od verzie 4.0.0
Nové vo verzii 4.0.0. ID požiadavky je vždy zapnuté. `ApiLoggerInterface::log()` dostala posledný argument, takže [váš vlastný logger ho musí prijať](https://github.com/tomaj/nette-api/blob/master/UPGRADE-4.0.md#request-id-for-the-logger).
:::

## ID požiadavky

Každá požiadavka dostane ID v tomto poradí:

1. platná hlavička `X-Request-Id` požiadavky;
2. trace ID platnej hlavičky [`traceparent`](https://www.w3.org/TR/trace-context/);
3. vygenerované UUIDv7, napríklad `019b76da-a87b-7c3e-9a51-3f0c2d7e8b14`.

Platné `X-Request-Id` má 1 až 128 znakov z `A-Z a-z 0-9 . _ : = -`. Čokoľvek iné, napríklad medzery, nové riadky alebo dlhšia hodnota, sa ignoruje a ID príde z ďalšieho pravidla. `traceparent` je platný len vo W3C tvare: štyri polia, verzia iná než `ff`, 32-miestne trace ID a 16-miestne parent ID malými hex číslicami, ani jedno samé nuly.

ID sa dostane do:

| Kam | Ako |
| --- | --- |
| odpovede | hlavička `X-Request-Id`, v každej odpovedi vrátane `401`, `404`, `429` a chýb |
| loggera | posledný argument `ApiLoggerInterface::log()`, pozrite [Logovanie](/sk/guide/logging) |
| Problem Details | člen `requestId`, pozrite [Problem Details](/sk/guide/problem-details) |
| logu Tracy | predpona `[ID požiadavky]` na každom riadku, ktorý Nette API zapíše; výnimka dostane aj riadok s ID a názvom svojho súboru, keď sa používa súborový logger samotnej Tracy; logger nastavený cez `Debugger::setLogger()` dostane výnimku raz, pozrite [Ladenie s Tracy](/sk/guide/tracy-panel) |
| panela Tracy | riadok `Request ID` v sekcii požiadavky |
| spanu | atribút `nette_api.request_id` |

Klient, ktorý ID neposlal, ho vidí v odpovedi a môže ho uviesť podpore.

```yaml
api:
	observability:
		requestId:
			header: X-Correlation-Id   # predvolená je X-Request-Id
```

## Metriky

`MetricsCollectorInterface` dostane pre každú požiadavku jeden `RequestMetrics`: metódu, route, status, trvanie, ID požiadavky a trvanie každého kroku. Route je URL endpointu, napríklad `v1/users/{id}`, nikdy skutočná cesta, takže label má málo hodnôt. Požiadavka, ktorá nenašla endpoint, má route `unmatched`.

Kroky sú `deprecation`, `rate_limit` (pred autorizáciou a po nej), `params`, `authorization`, `idempotency`, `conditional_request`, `handler` a `output`. Krok, ktorý nebežal, sa nezapíše.

Na testy slúži `InMemoryMetricsCollector`, ktorý drží záznamy v `$records`. Váš vlastný collector implementuje `record()`; výnimka v ňom sa zapíše do logu a odpoveď nezmení.

### Prometheus

Nainštalujte [promphp/prometheus_client_php](https://github.com/PromPHP/prometheus_client_php) a adaptéru dajte `CollectorRegistry`. PHP po požiadavke všetko zabudne, preto použite úložisko, ktoré zdieľajú všetky požiadavky: Redis, APCu alebo databázu.

```yaml
api:
	authorizations:
		scrape: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(...)

	observability:
		metrics:
			collector: prometheus
			registry: @prometheusRegistry
			namespace: shop            # predvolený je nette_api
			endpoint:                  # voliteľné
				authorization: scrape
```

| Metrika | Typ | Labely |
| --- | --- | --- |
| `shop_http_requests_total` | counter | `method`, `route`, `status` |
| `shop_http_request_duration_seconds` | histogram | `method`, `route` |
| `shop_http_request_step_duration_seconds` | histogram | `step` |

S `endpoint` rozšírenie pridá `GET /api/v1/metrics` pre scraper Prometheus. Nemá predvolený prístup: `authorization` je povinná, názov služby z `api: authorizations` alebo `@service`. Endpoint nemá obmedzenie požiadaviek. `version`, `package` a `action` menia jeho URL. Bez `endpoint` registry vykreslíte sami.

### Vlastný collector

```yaml
services:
	metricsCollector: App\StatsdMetricsCollector

api:
	observability:
		metrics:
			collector: @metricsCollector
```

`registry` a `namespace` patria adaptéru Prometheus: s iným collectorom sú chybou.

## Tracing

Nainštalujte [open-telemetry/api](https://packagist.org/packages/open-telemetry/api) a SDK alebo exportér podľa výberu. Adaptér vytvorí jeden span `SERVER` pre požiadavku s názvom `HTTP GET v1/users/{id}` a podriadený span pre každý krok. Hlavička `traceparent` požiadavky je rodič, takže trace pokračuje od volajúceho. Span má `http.request.method`, `url.path`, `http.route`, `http.response.status_code` a `nette_api.request_id`. Odpoveď so statusom 500 alebo vyšším označí span ako chybu a zapíše výnimku.

```yaml
services:
	tracerProvider: App\Services::tracerProvider()

api:
	observability:
		tracing:
			tracer: opentelemetry
			provider: @tracerProvider   # voliteľné, predvolený je globálny provider
```

Spany vášho handlera, napríklad z databázového klienta, sú potomkami spanu požiadavky, lebo ho adaptér urobí aktívnym.

Vlastný tracer implementuje `RequestTracerInterface`, ktorého `start()` vráti `RequestSpanInterface`.

## Bez balíkov

Nette API nenačíta nič z Prometheus ani OpenTelemetry, kým to nenastavíte. S `collector: prometheus` alebo `tracer: opentelemetry` a chýbajúcim balíkom sa kontajner neskompiluje a povie, ktorý `composer require` spustiť. ID požiadavky, `MetricsCollectorInterface` a vlastný collector nepotrebujú žiadny balík.

## Zlyhania

Collector alebo tracer, ktorý vyhodí výnimku, odpoveď nikdy nezmení. Výnimka ide do logu Tracy, bez Tracy do `error_log`, a požiadavka pokračuje.

## Príklad

[examples/observability](/sk/examples/observability) spúšťa všetko a CI ho volá.
