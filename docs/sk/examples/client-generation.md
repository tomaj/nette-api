---
title: 'Príklad: generovanie klientov'
description: 'Spustiteľný príklad, ktorý exportuje OpenAPI špecifikáciu Nette API, vygeneruje klienta v TypeScripte cez openapi-typescript a openapi-fetch a klienta v PHP cez OpenAPI Generator a oboma volá API.'
---

# Príklad: generovanie klientov

::: tip Potrebuje 4.0.0
Špecifikácia pochádza z `api:openapi:export`, novinky vo verzii 4.0.0.
:::

To isté API knižnice ako v [snapshote OpenAPI](/sk/examples/openapi-snapshot), s dvoma vygenerovanými klientmi: TypeScript (`openapi-typescript` a `openapi-fetch`) a PHP (OpenAPI Generator). Každý klient vypíše knihy vydané od roku 1980 a s bearer tokenom pridá knihu do bežiaceho API.

<ProjectSource name="client-generation" :files="['config/common.neon', 'clients/typescript/smoke.ts', 'clients/php/smoke.php', 'e2e.sh']" />

## Klient v TypeScripte

<<< @/../examples/client-generation/clients/typescript/package.json{json}

<<< @/../examples/client-generation/clients/typescript/smoke.ts{ts}

`npm run generate` zapíše `generated/schema.d.ts` z `openapi.yaml`, `npm run build` skompiluje smoke test voči nemu, takže zmena API, ktorú smoke test nenasleduje, tu zlyhá.

## Klient v PHP

<<< @/../examples/client-generation/clients/php/package.json{json}

<<< @/../examples/client-generation/clients/php/smoke.php

`npm run generate` spustí generátor `php` z OpenAPI Generator, ktorý potrebuje Javu. Klient má menný priestor `BookshelfClient`, triedu `BooksApi` s metódou pre každý endpoint s tagom `books` a modelovú triedu pre každú schému.

## Test

<<< @/../examples/client-generation/e2e.sh{bash}

`e2e.sh` najprv skontroluje, že `openapi.yaml` zodpovedá API, takže klienti sa nikdy nevygenerujú zo zastaraného súboru. Potom spustí vstavaný PHP server na porte 8102 a oba smoke testy spustí s `API_URL` mieriacim naň.

Voľbu generátorov nájdete v [Generovaní klientov](/sk/guide/client-generation).

## Časté otázky

### Prečo je pri každej odpovedi iba jeden príklad?

Odpoveď s dvoma alebo viacerými príkladmi dnes vytvorí neplatný dokument, pozri [#212](https://github.com/tomaj/nette-api/issues/212). Príklad API používa najviac jeden.

### Prečo test potrebuje Javu?

Generátor `php` z OpenAPI Generator je program v Jave. CI pred testom nainštaluje Javu a Node.js.

### Sú vygenerované súbory commitnuté?

Nie, vygeneruje ich test a git ich ignoruje. Skutočný projekt klienta commituje alebo publikuje ako balík.
