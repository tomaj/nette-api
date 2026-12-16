---
title: Generovanie klientov (TypeScript, PHP)
description: 'Vygenerujte z OpenAPI špecifikácie vášho Nette API klienta v TypeScripte cez openapi-typescript a openapi-fetch a klienta v PHP cez OpenAPI Generator a volajte nimi API.'
---

# Generovanie klientov (TypeScript, PHP)

::: tip Od verzie 4.0.0
Špecifikácia pre generátory pochádza z [`api:openapi:export`](/sk/guide/openapi-export), novinky vo verzii 4.0.0. Samotní klienti fungujú s ľubovoľným dokumentom OpenAPI 3.0, aj s tým, ktorý vracia `OpenApiHandler` v 3.x.
:::

Exportovaný OpenAPI dokument je vstupom pre generátory kódu. Vygenerovaný klient má metódu alebo typ pre každý endpoint, takže zmena API, ktorá láme volajúceho, sa zmení na chybu kompilácie namiesto zlyhanej požiadavky.

Špecifikáciu exportujte raz a generujte zo súboru, aby klienti sledovali [commitnutý snapshot](/sk/guide/openapi-export#kontrola-snapshotu-v-ci). [Príklad](/sk/examples/client-generation) robí oboje v CI a každým klientom zavolá bežiace API.

## TypeScript

`openapi-typescript` zapíše typy špecifikácie a `openapi-fetch` je malý obal nad `fetch`, ktorý ich používa:

```bash
npm install openapi-fetch
npm install --save-dev openapi-typescript typescript
npx openapi-typescript openapi.yaml -o generated/schema.d.ts
```

<<< @/../examples/client-generation/clients/typescript/smoke.ts{ts}

Cestu, query, telo a odpoveď kontroluje kompilátor voči `paths` zo špecifikácie. Neznáma cesta alebo chýbajúce povinné pole sa neskompiluje.

OpenAPI Generator má generátor `typescript-fetch`, keď chcete namiesto typov triedy a metódy: `openapi-generator-cli generate -i openapi.yaml -g typescript-fetch -o generated`.

## PHP

OpenAPI Generator zapíše klienta nad Guzzle s modelovou triedou pre každú schému. Je to program v Jave, ktorý stiahne a spustí balík `@openapitools/openapi-generator-cli`. Potrebujete Javu 11 alebo novšiu:

```bash
npm install --save-dev @openapitools/openapi-generator-cli
npx openapi-generator-cli generate -i openapi.yaml -g php -o generated \
  --additional-properties=invokerPackage=BookshelfClient,composerPackageName=acme/bookshelf-client
cd generated && composer install
```

<<< @/../examples/client-generation/clients/php/smoke.php

Menný priestor zvolíte cez `--additional-properties=invokerPackage=Your\\Namespace`. Vygenerovaného klienta commitnite alebo publikujte ako balík a pri zmene snapshotu ho vygenerujte znova.

[Jane PHP](https://github.com/janephp/janephp) (`jane-php/open-api-3`) je alternatíva čisto v PHP, ktorá Javu nepotrebuje. Generuje klientov PSR-18 s normalizérmi. V príklade nie je, ale číta ten istý dokument.

## Servery a autorizácia

Špecifikácia má hostiteľa z `api.openapi.baseUrl` ako položku `servers`. Obaja klienti vyššie prijmú inú adresu za behu (`baseUrl` v `createClient`, `Configuration::setHost()`), čo smoke testy používajú na volanie servera na localhoste.

Endpoint s bearer tokenom má v špecifikácii `security: [Bearer]`. `openapi-fetch` berie hlavičku pri každom volaní alebo z middleware, klient v PHP berie `Configuration::setAccessToken()`.

## Obmedzenia

::: warning Jeden príklad na odpoveď
Odpoveď s dvoma alebo viacerými príkladmi, z viacerých volaní `addExample()` na jednom výstupe, vytvorí neplatný dokument, ktorý validátory a generátory môžu odmietnuť, pozri [#212](https://github.com/tomaj/nette-api/issues/212). Príklad API používa jeden príklad na odpoveď a API, z ktorého generujete klientov, by malo tiež, kým sa to neopraví.
:::

Vygenerovaný klient vie, čo hovorí špecifikácia. Query parameter typu `InputType::INTEGER` je v dokumente dnes `string`, takže ho klienti berú ako reťazec.

## Časté otázky

### Potrebujem Node.js pre klienta v PHP?

Iba na spustenie generátora cez npm. JAR si môžete stiahnuť aj z [OpenAPI Generator](https://openapi-generator.tech/docs/installation) alebo použiť jeho Docker image.

### Ktorý generátor zvoliť?

| Na | Použite |
| --- | --- |
| Frontend v prehliadači alebo Node s fetch | `openapi-typescript` a `openapi-fetch`: za behu žiadny vygenerovaný kód, iba typy |
| Triedy a metódy v TypeScripte | OpenAPI Generator `typescript-fetch` |
| Klient v PHP bez Javy | Jane PHP |
| Klient v PHP s najviac voľbami | OpenAPI Generator `php` |

### Ako udržím klienta v súlade s API?

Generujte ho v CI z commitnutého `openapi.yaml` a nechajte [kontrolu snapshotu](/sk/guide/openapi-export#kontrola-snapshotu-v-ci) zlyhať, keď sa API zmenilo bez snapshotu.
