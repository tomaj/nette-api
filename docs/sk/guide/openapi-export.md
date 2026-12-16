---
title: Export OpenAPI a kontrola v CI
description: 'Zapíšte OpenAPI špecifikáciu vášho Nette API do súboru príkazom api:openapi:export, commitnite ju a nechajte CI zlyhať, keď sa API zmení bez snapshotu.'
---

# Export OpenAPI a kontrola v CI

::: tip Od verzie 4.0.0
Príkaz `api:openapi:export` a kľúče `api.openapi` DI rozšírenia sú nové vo verzii 4.0.0.
:::

OpenAPI dokument je zmluva vášho API, ale nič vám nepovie, keď ju zmena kódu upraví. `api:openapi:export` zapíše do súboru ten istý dokument, aký vracia [`OpenApiHandler`](/sk/guide/openapi). Súbor commitnite a pull request, ktorý zmení API, ukáže zmenu ako diff. S `--check` príkaz porovná aktuálny dokument s commitnutým súborom a pri rozdiele skončí s kódom `1` a vypíše diff, takže CI zlyhá, kým niekto snapshot zámerne neaktualizuje.

Príkaz potrebuje `symfony/console`, ktorý Nette API iba odporúča:

```bash
composer require symfony/console
composer require symfony/yaml   # iba pre --format=yaml
```

## Registrácia príkazu

Nastavte `api.openapi.export` v [DI rozšírení](/sk/guide/di-extension). Zaregistruje sa príkaz ako služba `api.openapi.command` s tagom `console.command`, takže ho nájdu mosty Symfony Console, napríklad Contributte Console.

```yaml
api:
	openapi:
		export: %rootDir%/openapi.yaml
		baseUrl: https://api.example.com
		version: 1
		initData:
			info:
				title: Bookshelf API
```

S čistou aplikáciou Symfony `Application` pridajte službu sami, ako to robí [príklad](/sk/examples/openapi-snapshot) v `bin/console`:

<<< @/../examples/openapi-snapshot/bin/console{php}

Bez rozšírenia zostavte príkaz z častí: `new OpenApiExportCommand(new OpenApiExporter($apiDecider, $apiLink, baseUrl: 'https://api.example.com', version: '1'))`. `ApiLink` potrebuje `LinkGenerator` s referenčnou URL vášho hostiteľa, lebo v konzole nie je HTTP požiadavka. Rozšírenie ho zostaví zo smerovača a `baseUrl`.

## Zápis špecifikácie

```bash
php bin/console api:openapi:export                    # do súboru api.openapi.export, bez neho na stdout
php bin/console api:openapi:export --output=openapi.json
php bin/console api:openapi:export --format=yaml --output=-   # na stdout
```

| Voľba | Význam |
| --- | --- |
| `--format`, `-f` | `json` alebo `yaml`. Predvolene: prípona výstupného súboru, potom `api.openapi.format`, potom `json`. `yaml` potrebuje `symfony/yaml`. |
| `--output`, `-o` | Súbor na zápis, `-` pre stdout. Predvolene `api.openapi.export`, a keď nie je nastavený, stdout. Chýbajúce priečinky sa vytvoria. |
| `--check[=FILE]` | Nič nezapisuje. Porovná špecifikáciu so súborom `FILE`, predvolene s `--output` alebo `api.openapi.export`. |
| `--api-version` | Verzia endpointov na export. Treba ju iba keď má API viac verzií a `api.openapi.version` nie je nastavená. |

Výstup je pre rovnaké endpointy rovnaký: JSON so štyrmi medzerami odsadenia a koncovým riadkom, YAML tak, ako ho píše `OpenApiHandler?format=yaml`. Dva behy dajú identické súbory, takže diff ukáže iba skutočné zmeny.

Dokument má `servers[0].url` z `api.openapi.baseUrl` (`http://localhost`, keď nie je nastavená). Nastavte ju na adresu API, inak klienti, ktorých zo snapshotu [vygenerujete](/sk/guide/client-generation), mieria na localhost.

## Kontrola snapshotu v CI

```bash
php bin/console api:openapi:export --check
```

| Návratový kód | Význam |
| --- | --- |
| `0` | Súbor je aktuálny. |
| `1` | Špecifikácia sa od súboru líši (vypíše sa unified diff) alebo súbor neexistuje. |
| `2` | Chybné použitie: nie je súbor na kontrolu, neznámy formát, nejasná verzia. |

Výstup, keď sa zmenil súhrn:

```diff
--- openapi.yaml
+++ the current spec
@@ -58,7 +58,7 @@
 paths:
   /api/v1/books:
     get:
-      summary: 'List books'
+      summary: 'List all books'
       description: 'Returns books published in the given year or later.'
       tags:
         - books
The OpenAPI spec differs from openapi.yaml. If the change is intended, update the snapshot with: api:openapi:export --output=openapi.yaml
```

Kontrola číta konce riadkov súboru ako `\n`, takže snapshot z Windows s `core.autocrlf` sa stále zhoduje.

Job v GitHub Actions:

```text
name: OpenAPI snapshot
on: pull_request

jobs:
  openapi:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
      - run: composer install --no-interaction --no-progress
      - run: php bin/console api:openapi:export --check
```

Vývojár, ktorý zmení API, spustí `php bin/console api:openapi:export` a nový súbor commitne spolu s kódom. Recenzent uvidí oboje.

### Zmeny, ktoré lámu klientov

Diff ukáže každú zmenu, nie ktoré lámu klientov. Snapshot z pull requestu porovnajte so snapshotom z hlavnej vetvy nástrojom [oasdiff](https://github.com/oasdiff/oasdiff):

```bash
git fetch --depth=1 origin master   # checkout v CI má iba commit pull requestu
git show origin/master:openapi.yaml > /tmp/base.yaml
oasdiff breaking /tmp/base.yaml openapi.yaml --fail-on ERR
```

## Konfigurácia

| Kľúč | Predvolene | Význam |
| --- | --- | --- |
| `api.openapi.export` | `null` | Súbor so snapshotom. Príkaz sa zaregistruje iba keď je nastavený. |
| `api.openapi.format` | `null` | `json` alebo `yaml` pre súbor bez známej prípony a pre stdout. |
| `api.openapi.version` | `null` | Exportovaná verzia. `null` je jediná verzia API. |
| `api.openapi.baseUrl` | `http://localhost` | URL, z ktorej API beží, základ `servers` v dokumente. Ak API beží v podadresári, pridajte cestu aplikácie, napríklad `https://example.com/app`. |
| `api.openapi.initData` | `[]` | Pole pridané do dokumentu, `initData` z `OpenApiHandler`. |
| `api.openapi.allowedEndpoints` | `[]` | `allowedEndpoints` z `OpenApiHandler`. |
| `api.openapi.specBuilder` | `null` | Služba implementujúca `SpecBuilderInterface`, ako v [OpenAPI](/sk/guide/openapi#buildery). |

`initData` a `allowedEndpoints` používa iba príkaz. Ak zaregistrujete aj `OpenApiHandler` ako endpoint, dajte mu rovnaké hodnoty, napríklad z jedného parametra neonu ako [príklad](/sk/examples/openapi-snapshot), aby sa vrátený dokument a snapshot zhodovali.

## Časté otázky

### Prečo `--check` zlyhá na stroji, kde u mňa prejde?

Dokument závisí od kódu a konfigurácie, nie od stroja. Bežné príčiny: iná `baseUrl`, iné premenné prostredia čítané v `initData`, `composer install` s inými verziami závislostí alebo snapshot zapísaný s iným `--format`.

### Volá príkaz moje endpointy?

Nie. Číta parametre, výstupy a autorizáciu handlerov, rovnako ako `OpenApiHandler`.

### Viem exportovať jednu verziu API s viacerými verziami?

Áno: `--api-version=2` alebo `api.openapi.version: 2`. Príkaz spustite raz pre každú verziu, každú s vlastným `--output`.

### Prečo nie je `--check FILE` s medzerou?

Je: `--check openapi.yaml` funguje, lebo hodnota je voliteľná. `--check` nasledovaný ďalšou voľbou, napríklad `--check --output=openapi.yaml`, použije súbor tej voľby.
