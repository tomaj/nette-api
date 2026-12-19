---
title: Testovanie API
description: 'Testovanie endpointov Nette API cez PHPUnit bez webového servera: ApiTester a trait ApiTesting, pomocné metódy požiadavky, asUser(), asercie na status, JSON, hlavičky, problem details, validačné chyby, limity a OpenAPI a náhrady pre tokeny, úložisko limitov a hodiny.'
---

# Testovanie API

Od verzie 4.0.0 pošle `ApiTester` požiadavku tým istým spracovaním ako webová požiadavka (router, CORS, autorizácia, obmedzenie požiadaviek, parametre, handler, kontrola výstupu, error handler) priamo v procese PHPUnit. Webový server netreba.

<Diagram name="examples-testing-1" alt="Test zostaví požiadavku, ApiTester z nej urobí HTTP požiadavku pre router a ApiPresenter a odpoveďou je TestResponse s aserciami; tests.neon dosadí náhradné tokeny, hodiny a úložisko" />

PHPUnit sa s knižnicou neinštaluje:

```bash
composer require --dev phpunit/phpunit
```

## Prvý test

```php
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Testing\ApiTesting;

final class UsersTest extends TestCase
{
    use ApiTesting;

    protected function createApi(): Nette\DI\Container
    {
        return App\Bootstrap::boot()->createContainer();
    }

    public function testDetail(): void
    {
        $this->api()->get('/api/v1/users/5')
            ->withToken('secret')
            ->withHeader('Accept-Language', 'sk')
            ->withQuery(['expand' => 'roles'])
            ->send()
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertJsonPath('id', 5)
            ->assertJsonMatchesSchema(App\Api\UserHandler::class)
            ->assertMatchesOpenApi();
    }
}
```

`createApi()` vráti váš DI kontajner, `ApiDecider` alebo `ApiTester`, ktorý si zostavíte. `$this->api()` vytvorí tester raz pre každý test.

Kontajner potrebuje router a mapovanie `Api: Tomaj\NetteApi\Presenters\*Presenter`, ktoré vaša aplikácia už má. Tester v tomto kontajneri nahradí službu `http.request`, preto pre každý test vytvorte nový kontajner.

### Bez kontajnera

```php
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Testing\ApiTester;

$decider = new ApiDecider(new Nette\DI\Container());
$decider->addApi(new EndpointIdentifier('GET', 1, 'users'), new UsersHandler(), $authorization);

$response = ApiTester::fromApiDecider($decider)->get('/v1/users')->send();
```

Tu nie je router, takže cesta je `/v<version>/<package>[/<apiAction>][/<params>]`. Ak nepoužívate predvolený error handler a konfigurátor výstupu, odovzdajte svoje ako druhý a tretí argument. Idempotentné kľúče idempotentného endpointu si tester drží v pamäti, takže opakovaný `send()` dostane takú odpoveď ako na serveri.

## Požiadavka

Požiadavku začína `get()`, `post()`, `put()`, `patch()`, `delete()`, `options()` alebo `request($method, $path)`. Cesta môže obsahovať query. Každá metóda `with` vráti novú požiadavku, takže jednu môžete použiť viackrát.

| Metóda | Čo posiela |
| --- | --- |
| `withToken($token)` | `Authorization: Bearer $token` |
| `withBasicAuth($user, $password)` | `Authorization: Basic` |
| `withHeader($name, $value)`, `withHeaders([...])` | hlavičky požiadavky |
| `withQuery([...])` | parametre v query |
| `withCookie($name, $value)` | cookie |
| `withIp($ip)` | adresu klienta, predvolene `127.0.0.1` |
| `withJson($data)` | telo vo formáte JSON |
| `withForm([...])` | telo formulára |
| `withBody($body, $contentType)` | surové telo |
| `withFile($field, $path)` | nahrávaný súbor, iba s `post()`; pole s `[]` na konci prijme viac súborov |
| `asUser($user, $roles)` | volajúceho bez tokenu |

### asUser()

`asUser()` nahradí autorizáciu endpointu v testoch, ktoré sú o niečom inom. Zadajte id, prípadne aj roly, alebo `IIdentity`. [Pravidlá rolí a ACL](/sk/guide/nette-security) sa stále kontrolujú a limit podľa identity počíta tohto volajúceho. Endpoint bez autorizácie zostáva bez zmeny.

## Asercie

Každá asercia vráti odpoveď, takže sa dajú reťaziť. Neúspešná ukáže požiadavku, status, telo a výnimku, ktorá spôsobila `500`.

| Asercia | Prejde, keď |
| --- | --- |
| `assertStatus($code)`, `assertOk()` | status je tento, `200` |
| `assertJson($expected)` | telo je JSON aspoň s týmito položkami; zoznamy majú rovnaké prvky |
| `assertJsonPath('items.0.id', $value)` | hodnota na ceste je identická |
| `assertJsonCount($count, $path)` | zoznam alebo objekt má toľko položiek |
| `assertHeader($name, $value)` | hlavička existuje, a ak je zadaná hodnota, má ju |
| `assertProblem($status, $type, $title, $detail)` | odpoveď je [problem details](/sk/guide/problem-details) |
| `assertRateLimited($retryAfter)` | `429`, a ak je zadaný, s týmto `Retry-After` |
| `assertValidationError('email')` | `400`, lebo tento parameter neprešiel, aj keď odpoveď detaily skrýva |
| `assertJsonMatchesSchema($schema)` | telo zodpovedá JSON schéme: reťazcu, poľu, `JsonOutput` alebo triede s konštantou `SCHEMA` |
| `assertMatchesOpenApi()` | status, typ obsahu a telo sú v [OpenAPI špecifikácii](/sk/guide/openapi) endpointu |

`status()`, `body()`, `json()`, `header($name)` a `headers()` vrátia hodnoty pre vaše vlastné asercie.

## Náhrady pre testy

| Trieda | Namiesto čoho |
| --- | --- |
| `FakeTokenRepository` | vášho repozitára tokenov; zistí aj identitu tokenu |
| `InMemoryRateLimitStorage` | úložiska [limitov](/sk/guide/rate-limit), takže test nevidí požiadavky iného testu |
| `FrozenClock` | hodín limiterov; posúva sa cez `set()` a `advance()` |

[Idempotentný endpoint](/sk/guide/idempotency) si predvolene drží kľúče v Nette cache vašej aplikácie, takže neskorší test, ktorý zopakuje `Idempotency-Key`, dostane uloženú odpoveď a handler sa nespustí. V `tests.neon` nastavte `api: idempotency: storage: memory`.

Všetky sú v `Tomaj\NetteApi\Testing`. S kontajnerom ich dosaďte namiesto svojich služieb:

```yaml
# config/common.neon: name what a test replaces
services:
	tokens: Tomaj\NetteApi\Misc\StaticTokenRepository(%apiTokens%)
	clock: Tomaj\NetteApi\RateLimit\SystemClock
```

Testy potom po ňom načítajú druhý súbor:

```yaml
# tests/tests.neon
services:
	tokens: Tomaj\NetteApi\Testing\FakeTokenRepository
	clock: Tomaj\NetteApi\Testing\FrozenClock('2026-01-01 00:00:00 UTC')
```

V teste potom určíte, čo majú odpovedať:

```php
$tokens->add('secret', new Nette\Security\SimpleIdentity(5, ['admin']))
    ->add('office', ipRestrictions: '10.0.0.1')
    ->reject('old', 'The token expired');

$request = $this->api()->get('/api/v1/users')->withToken('secret');
$request->send()->assertOk();
$request->send()->assertRateLimited(60);   // with a limit of one request per minute
$clock->advance('1 minute');
$request->send()->assertOk();
```

## Bez Tracy

Bez `tracy/tracy` knižnica loguje do PHP `error_log`: napríklad výnimku handlera alebo odpoveď mimo jeho výstupov. Keď PHP nemá `error_log` nastavený, príkazový riadok vypíše tieto riadky na stderr a PHPUnit ich pri `processIsolation` nahlási ako chybu testu. Nasmerujte `error_log` v `phpunit.xml` do súboru:

```xml
<php>
    <ini name="error_log" value="phpunit-error.log"/>
</php>
```

## Rozdiely oproti webovému serveru

* Parametre čítajú to, čo pošle tester. Váš vlastný kód, ktorý sám volá `filter_input()`, `getallheaders()` alebo číta `php://input`, z toho nič neuvidí.
* Odpoveď na `HEAD` si v testeri necháva telo, pri `GET` endpointe telo odpovede na `GET`, hoci webový server žiadne neposiela.
* Odpoveď obsahuje hlavičky odpovede API. Hlavičky, ktoré PHP pridáva samo, napríklad predvolený `Content-Type`, v nej nie sú, rovnako ako hlavičky zapísané priamo do služby `http.response`: `Access-Control-Allow-Headers` z globálneho CORS preflightu (`enableGlobalPreflight()`, `api: cors: preflight`), hlavičky zo sekcie `http:` z Nette alebo hlavičky handlera, ktorý si vyžiada `IResponse`.
* Schéma `401` v OpenAPI špecifikácii vymenúva len niektoré správy ([#217](https://github.com/tomaj/nette-api/issues/217)), takže `assertMatchesOpenApi()` zlyhá na `401` s inou správou, napríklad pri neznámom tokene.

Celý projekt nájdete v [príklade testovania](/sk/examples/testing).
