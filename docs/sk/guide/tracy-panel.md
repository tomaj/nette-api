---
title: Ladenie s Tracy
description: Panel Nette API v lište Tracy ukazuje nájdený endpoint, autorizáciu, parametre, chyby validácie, obmedzenie požiadaviek, CORS, časy, požiadavku a odpoveď volania API, s maskovanými tajnými hodnotami. Zapnutý je len vo vývojovom režime.
---

# Ladenie s Tracy

Vo vývojovom režime ukazuje panel v lište Tracy, čo sa stalo v požiadavke na API: ktorý endpoint sa našiel, prečo bola požiadavka odmietnutá, aké boli parametre a čo sa poslalo naspäť.

::: tip Od verzie 4.0.0
Panel je nový vo verzii 4.0.0 a [tracy/tracy](https://tracy.nette.org) je od nej voliteľná.
:::

![Panel API pri úspešnom GET /api/v1/users: endpoint, autorizácia s maskovanou identitou, parametre, obmedzenie požiadaviek, CORS, časy, požiadavka s maskovaným tokenom a odpoveď](/tracy-panel.png)

## Zapnutie

S [DI rozšírením](/sk/guide/di-extension) je panel zapnutý, keď je aplikácia vo vývojovom režime. Menia to dva kľúče:

```yaml
api:
	debug:
		panel: %debugMode%   # predvolené; false panel vypne
		bodyPreview: 4 kB    # koľko z tela požiadavky alebo odpovede sa ukáže, 0 neukáže nič
```

Bez rozšírenia dajte panel presenteru:

```yaml
services:
	apiPresenter:
		factory: Tomaj\NetteApi\Presenters\ApiPresenter
		setup:
			- setDebugPanel(Tomaj\NetteApi\Tracy\ApiPanel())
```

Panel zbiera údaje len vtedy, keď je Tracy zapnutá, nie je v produkčnom režime a ukazuje lištu. Inak sa nezbiera nič, bez ohľadu na nastavenie.

## Kde ho uvidíte

Tracy pridáva lištu do HTML stránok, nie do JSON odpovede. Panel uvidíte:

- na stránke s lištou Tracy, ktorá volá API cez `fetch` alebo `XMLHttpRequest` z rovnakého originu: volanie dostane v lište vlastný riadok `AJAX` so záložkou **API**,
- v bluescreene pri výnimke, ako sekciu **API request**.

Volanie z `curl` alebo z inej aplikácie nemá lištu, v ktorej by sa ukázalo. [Príklad panela Tracy](/sk/examples/tracy-panel) má stránku s tlačidlami, ktoré volajú API.

## Čo ukazuje

| Sekcia | Obsah |
| --- | --- |
| Endpoint | metóda, verzia, cesta a handler; keď sa nič nenašlo, registrované endpointy |
| Authorization | trieda, výsledok, chybová hláška a identita; pri [pravidlách s rolami a ACL](/sk/guide/nette-security) aj pravidlá endpointu a rozhodnutie: povolené, zamietnuté ktorým pravidlom, alebo neoverené, lebo volajúceho autorizácia nepustila |
| Params | overené parametre, ktoré dostal handler |
| Validation errors | prečo bol vstup odmietnutý |
| Exceptions | čo vyhodil ktorýkoľvek krok |
| Rate limit | každá politika, či požiadavku prijala a koľko zostáva |
| CORS | nastavenie, origin požiadavky a rozhodnutie |
| Timing | parametre, autorizácia, handler, kontrola výstupu a spolu |
| Request | ID požiadavky, URL, hlavičky, query, polia formulára, súbory alebo surové telo |
| Response | stav, hlavičky a náhľad tela |

Náhľad surového tela a tela odpovede sa ukáže len pre JSON a formulárové dáta, iné formáty sa nedajú maskovať.

`304 Not Modified` ukáže hlavičky `ETag`, `Last-Modified` a `Cache-Control`, ktoré odpoveď posiela, a žiadne telo; `412 Precondition Failed` ukáže svoju chybovú odpoveď. Pozri [Cachovanie a podmienené požiadavky](/sk/guide/caching).

## Tajné hodnoty

Panel maskuje podľa rovnakých pravidiel ako [log požiadaviek](/sk/guide/logging#maskovanie): maskované hlavičky a query parametre, mená, ktoré čítajú vaše autorizácie s API kľúčom, a režim maskovania. Parametre, polia formulára a kľúče v tele s takým menom sa maskujú tiež, a maskovaná hodnota so štyrmi a viac znakmi sa skryje aj tam, kde sa objaví inde, napríklad v hláške výnimky.

::: warning Maskovaný je len tento panel
Ostatné panely Tracy a jej bluescreen stále ukazujú surové hlavičky, `$_GET`, parametre a premenné. Vývojový režim nikdy nepoužívajte tam, kam sa dostanú iní. Tajná hodnota v poli s menom, ktoré maskovanie nepozná, sa ukáže: pridajte jej meno medzi [maskované mená](/sk/guide/logging#maskovanie).
:::

## Bez Tracy

Knižnica `tracy/tracy` len odporúča. Ak chcete panel, `DebuggerConfigurator` alebo logovanie do Tracy, pridajte ju do svojho projektu:

```bash
composer require tracy/tracy
```

Bez nej panel nie je, `DebuggerConfigurator` skrýva detaily chýb a preskakuje kontrolu výstupu ako v produkcii a chyby, ktoré loguje knižnica, idú do PHP `error_log`.

## Časté otázky

### Prečo tam nie je záložka API?

Skontrolujte, že je zapnutý vývojový režim, že volanie vzniklo na stránke s lištou Tracy na rovnakom origine a že `api.debug.panel` nie je `false`. Bez DI rozšírenia treba zavolať `setDebugPanel()`.

### Spomaľuje produkciu?

Nie. V produkčnom režime sa záznam nevytvorí a kroky požiadavky nič nezapisujú.
