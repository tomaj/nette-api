---
title: 'Príklad: panel Tracy'
description: 'Spustiteľný príklad panela Tracy v Nette API: stránka, ktorá volá API cez fetch, nájdený endpoint, odmietnutý token, zlý vstup, neznámy endpoint a prihlásenie s maskovanými tajnými hodnotami, a v produkcii žiadny panel.'
---

# Príklad: panel Tracy

API s dvoma endpointmi a [panelom Tracy](/sk/guide/tracy-panel) a stránka, ktorej tlačidlá ho volajú.

<ProjectSource name="tracy-panel" :files="['config/common.neon', 'app/Bootstrap.php', 'public/index.php', 'public/page.html', 'e2e.sh']" />

::: tip Od verzie 4.0.0
Panel Tracy je nový vo verzii 4.0.0.
:::

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

Otvorte `http://127.0.0.1:8000/`, stlačte tlačidlo a v riadku `AJAX` lišty Tracy otvorte záložku **API**.

| Tlačidlo | Čo ukáže panel |
| --- | --- |
| List users | nájdený endpoint, `authorized`, parametre a obmedzenie požiadaviek |
| Wrong token | `refused` a hlášku autorizácie |
| Wrong input | chyby validácie |
| Unknown endpoint | `no match` a registrované endpointy |
| Log in | heslo z formulára a token z odpovede ako `***` |

## Nastavenie

<<< @/../examples/tracy-panel/config/common.neon{yaml}

## Vývojový režim

<<< @/../examples/tracy-panel/app/Bootstrap.php

## Test

<<< @/../examples/tracy-panel/e2e.sh{bash}

## Časté otázky

### Ako panel vypnem?

Nastavte `APP_ENV=production`, čo v tomto príklade vypne vývojový režim, alebo nastavte `api: debug: panel: false`.
