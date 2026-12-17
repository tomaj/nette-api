---
title: 'Príklad: testovanie'
description: 'Spustiteľný príklad Nette API s PHPUnit testami, ktoré volajú endpoint cez ApiTester bez webového servera: úspech, parametre, výstupné schémy, autorizácia a obmedzenie požiadaviek.'
---

# Príklad: testovanie

Endpoint pre článok a testy, ktoré ho volajú cez [`ApiTester`](/sk/guide/testing), takže router, autorizácia, limit aj parametre bežia ako pri skutočnej požiadavke.

<ProjectSource name="testing" :files="['tests/ApiTestCase.php', 'tests/HandlerTest.php', 'tests/ParamsTest.php', 'tests/OutputTest.php', 'tests/AuthorizationTest.php', 'tests/RateLimitTest.php', 'tests/tests.neon', 'config/common.neon', 'app/Api/ArticleDetailHandler.php', 'e2e.sh']" />

<Diagram name="examples-testing-1" alt="Test zostaví požiadavku, ApiTester z nej urobí HTTP požiadavku pre router a ApiPresenter a odpoveďou je TestResponse s aserciami; tests.neon dosadí náhradné tokeny, hodiny a úložisko" />

| Test | Čo overuje |
| --- | --- |
| `HandlerTest` | nájdený a chýbajúci článok |
| `ParamsTest` | chýbajúce `id` a `id`, ktoré nie je číslo, neprejdú |
| `OutputTest` | odpoveď zodpovedá svojej schéme a OpenAPI špecifikácii |
| `AuthorizationTest` | bez tokenu, token z inej IP, `asUser()` |
| `RateLimitTest` | `429` po prekročení limitu a ďalšie okno |

## Základná trieda testov

`createApi()` vráti kontajner aplikácie s pridaným `tests.neon`.

<<< @/../examples/testing/tests/ApiTestCase.php

## Náhrady

<<< @/../examples/testing/tests/tests.neon{yaml}

## Aplikácia

Služby, ktoré test nahrádza, majú mená.

<<< @/../examples/testing/config/common.neon{yaml}

## Testovaný handler

<<< @/../examples/testing/app/Api/ArticleDetailHandler.php

## Odpovede

<<< @/../examples/testing/tests/HandlerTest.php

## Parametre

<<< @/../examples/testing/tests/ParamsTest.php

## Výstupy

<<< @/../examples/testing/tests/OutputTest.php

## Autorizácia

<<< @/../examples/testing/tests/AuthorizationTest.php

## Obmedzenie požiadaviek

<<< @/../examples/testing/tests/RateLimitTest.php

## Testovací skript

<<< @/../examples/testing/e2e.sh{bash}

## Časté otázky

### Potrebujem na tieto testy webový server?

Nie. `e2e.sh` pridá jednu HTTP požiadavku, aby bolo vidno, že aplikácia odpovedá aj cez HTTP.

### Prečo testovať výstupy?

V produkcii sa výstupy nekontrolujú, takže zmenenú odpoveď zachytí práve test. Pozrite si [Výstupy](/sk/guide/outputs).

### Môžem stále volať `handle()` priamo?

Áno. Je to obyčajná metóda, ale potom sa netestujú parametre, autorizácia ani router.

### Ktorá verzia PHPUnit?

12 alebo 13, nainštalovaná ako dev závislosť príkladu.
