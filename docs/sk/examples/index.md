---
title: Príklady
description: 'Dvadsaťšesť spustiteľných projektov Nette API testovaných v CI: parametre, typovaný vstup, JSON telo, súbory, stránkovanie, ETag, autorizácia, roly a ACL, limity, idempotencia, CORS, verzie, OpenAPI, logovanie, DI rozšírenie, endpointy z atribútov, snapshot OpenAPI a generovanie klientov a PSR-15 middlewary a zastarávanie endpointov a panel Tracy a ID požiadavky, metriky a tracing.'
---

# Príklady

Každý príklad je malá Nette aplikácia v [`examples/`](https://github.com/tomaj/nette-api/tree/master/examples). Jej `e2e.sh` spustí vstavaný PHP server a curl-om skontroluje každú odpoveď; CI ich všetky spúšťa proti aktuálnemu kódu knižnice.

```bash
git clone https://github.com/tomaj/nette-api.git
cd nette-api/examples/hello-world
composer install
./e2e.sh
```

## Verzia knižnice

Osem príkladov vyžaduje `tomaj/nette-api` `^3.6` a PHP 8.3 alebo novšie, takže `composer install` nainštaluje posledné vydanie 3.x; niektoré používajú funkcie pridané vo verzii 3.6.0. Osemnásť príkladov potrebuje 4.0, ktorá zatiaľ nevyšla: [Typovaný vstup](/sk/examples/typed-input), [Snapshot OpenAPI](/sk/examples/openapi-snapshot), [Generovanie klientov](/sk/examples/client-generation), [Autorizácia a obmedzenie požiadaviek](/sk/examples/auth), [Logovanie a chyby](/sk/examples/logging-errors), [Problem Details](/sk/examples/problem-details), [DI rozšírenie](/sk/examples/di-extension), [Endpointy z atribútov](/sk/examples/attributes), [Obmedzenie požiadaviek](/sk/examples/rate-limit), [Idempotencia](/sk/examples/idempotency), [ETag](/sk/examples/etag), [PSR-15 middlewary](/sk/examples/psr15-middlewares), [Roly a ACL z Nette Security](/sk/examples/nette-security-acl), [Zastarávanie](/sk/examples/deprecation), [Stránkovanie](/sk/examples/pagination), [Testovanie](/sk/examples/testing) [Panel Tracy](/sk/examples/tracy-panel) a [ID požiadavky, metriky a tracing](/sk/examples/observability). Vyžadujú `^4.0` a PHP 8.4 alebo novšie a e2e skript v CI ich spúšťa proti tomuto checkoutu.

Ak chcete príklad spustiť proti lokálnemu klonu ako CI, použite z koreňa repozitára `examples/ci/example.sh hello-world`.

<LinkCards :items="[
  { title: 'Hello world', text: 'Jeden GET endpoint, najmenšie funkčné nastavenie.', link: '/sk/examples/hello-world' },
  { title: 'Parametre a validácia', text: 'Query parametre, povolené hodnoty, viac hodnôt a JSON telo so schémou.', link: '/sk/examples/params-validation' },
  { title: 'Autorizácia a obmedzenie požiadaviek', text: 'Bearer token, API kľúč, HTTP Basic a 3 požiadavky za minútu (potrebuje 4.0).', link: '/sk/examples/auth' },
  { title: 'CORS', text: 'Pevný origin a preflight pre frontend v prehliadači.', link: '/sk/examples/cors' },
  { title: 'OpenAPI a konzola', text: 'OpenAPI JSON a YAML, zoznam endpointov, webová konzola, {apiLink}.', link: '/sk/examples/openapi-console' },
  { title: 'Logovanie a chyby', text: 'Log požiadaviek s maskovanými hlavičkami a query parametrami (potrebuje 4.0.0), vlastný error handler, produkčný režim.', link: '/sk/examples/logging-errors' },
  { title: 'Problem Details', text: 'Chyby podľa RFC 9457 pre 400, 401, 404, 409, 429 a 500, výber podľa Accept, schéma v OpenAPI (potrebuje 4.0.0).', link: '/sk/examples/problem-details' },
  { title: 'DI rozšírenie', text: 'Celé API v jednej neon sekcii api:, predvolený token, obmedzenie požiadaviek, CORS (potrebuje 4.0.0).', link: '/sk/examples/di-extension' },
  { title: 'Endpointy z atribútov', text: '#[Get], #[Post], #[Authorization] a #[RateLimit] priamo na triedach handlerov, nájde ich DI rozšírenie (potrebuje 4.0.0).', link: '/sk/examples/attributes' },
  { title: 'Snapshot OpenAPI', text: 'api:openapi:export --check zlyhá, keď sa API zmení bez commitnutej špecifikácie, stránky Scalar a Redoc (potrebuje 4.0.0).', link: '/sk/examples/openapi-snapshot' },
  { title: 'Generovanie klientov', text: 'Klienti v TypeScripte a PHP vygenerovaní z exportovanej špecifikácie, každý volá API (potrebuje 4.0.0).', link: '/sk/examples/client-generation' },
  { title: 'Vlastná autorizácia', text: 'Vlastný ApiAuthorizationInterface s rolami, používateľ v handleri, token alebo API kľúč.', link: '/sk/examples/custom-authorization' },
  { title: 'JSON a surové telo', text: 'JSON telo overené schémou a CSV telo.', link: '/sk/examples/json-body' },
  { title: 'Nahrávanie súborov', text: 'Jeden aj viac súborov, overená veľkosť a skutočný typ.', link: '/sk/examples/file-upload' },
  { title: 'Typovaný vstup', text: 'Readonly DTO pre query, path, header, JSON alebo formulár a súbor (potrebuje 4.0.0).', link: '/sk/examples/typed-input' },
  { title: 'Stránkovanie', text: 'Stránky podľa offsetu a kurzora, podpísané kurzory, data, meta a links, hlavička Link (potrebuje 4.0).', link: '/sk/examples/pagination' },
  { title: 'ETag a podmienené požiadavky', text: '304 pre GET a HEAD, 412 pri zastaranom If-Match, predvolený Cache-Control (vyžaduje 4.0).', link: '/sk/examples/etag' },
  { title: 'Verzie API', text: 'v1 a v2 jedného endpointu, hlavičky zastarania, OpenAPI pre každú verziu.', link: '/sk/examples/versions' },
  { title: 'Obmedzenie požiadaviek', text: 'Predvolený limit na IP, kvóta na API kľúč, #[RateLimit] a endpoint bez limitu (potrebuje 4.0).', link: '/sk/examples/rate-limit' },
  { title: 'Idempotencia', text: 'Opakovaný POST a PATCH dostane prvú odpoveď, 409, 422, povinný kľúč, #[Idempotent] a dvaja volajúci s jedným kľúčom (potrebuje 4.0).', link: '/sk/examples/idempotency' },
  { title: 'PSR-15 middlewary', text: 'Middleware tretej strany a vlastný, globálne, pre verziu API a pre endpoint (vyžaduje 4.0).', link: '/sk/examples/psr15-middlewares' },
  { title: 'Zastarávanie', text: 'Hlavičky Deprecation, Sunset a Link v každej odpovedi endpointu, ktorý končí, a 410 Gone po dátume sunsetu (potrebuje 4.0).', link: '/sk/examples/deprecation' },
  { title: 'Roly a ACL z Nette Security', text: '#[Authorize] s rolami a ACL z nette/security, identita z tokenu, 401 a 403 (vyžaduje 4.0).', link: '/sk/examples/nette-security-acl' },
  { title: 'Panel Tracy', text: 'Panel API v lište Tracy pre nájdený endpoint, odmietnutý token, zlý vstup a neznámy endpoint (vyžaduje 4.0).', link: '/sk/examples/tracy-panel' },
  { title: 'ID požiadavky, metriky a tracing', text: 'X-Request-Id a traceparent, metriky Prometheus za tokenom a spany OpenTelemetry (vyžaduje 4.0).', link: '/sk/examples/observability' },
  { title: 'Testovanie', text: 'PHPUnit testy, ktoré volajú endpoint cez ApiTester (potrebuje 4.0).', link: '/sk/examples/testing' },
]" />

Všetky príklady potrebujú Composer. Ich `composer.json` požaduje `tomaj/nette-api` `^3.6` (PHP 8.3) alebo, pri tých uvedených vyššie, `^4.0` (PHP 8.4).

## Časté otázky

### Ktorým príkladom začať?

[Hello world](/sk/examples/hello-world), potom tým, ktorý pokrýva funkciu, ktorú potrebujete.

### Používajú príklady databázu?

Nie, dáta sú v pamäti alebo v súboroch, takže jediné nastavenie je `composer install`.

### Môžem príklad skopírovať ako základ?

Áno, konfigurácia, router a bootstrap tvoria kompletnú aplikáciu. Čo ktorá časť robí, vysvetľuje [Začíname](/sk/guide/getting-started).

### Ako ich testuje CI?

`examples/ci/example.sh NAME` skopíruje projekt, nasmeruje Composer na checkoutnutú knižnicu a spustí `e2e.sh`.

### Ktoré porty používajú?

8081 až 8087, 8090 až 8098 a 8101 až 8105, jeden na príklad (logovanie a chyby a idempotencia používajú dva), takže môžu bežať vedľa seba.
