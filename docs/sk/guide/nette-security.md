---
title: Roly a ACL (Nette Security)
description: Obmedzenie endpointov Nette API rolami a ACL, ktoré aplikácia už má v nette/security, atribútom Authorize alebo kľúčom authorize, s identitou z tokenu alebo prihláseného používateľa, 401 pre neznámeho a 403 pre volajúceho bez oprávnenia.
---

# Roly a ACL (Nette Security)

Aplikácia, ktorá používa `nette/security`, už má svoje roly a oprávnenia. Endpointy sa môžu pýtať na tie isté, takže nevzniká druhý zoznam toho, kto čo smie ([#208](https://github.com/tomaj/nette-api/issues/208)).

::: tip Od verzie 4.0.0
Všetko na tejto stránke je nové vo verzii 4.0.0. Potrebuje balík `nette/security`: `composer require nette/security`. Balík ostáva voliteľný, API bez rolí funguje bez neho.
:::

```php
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Post;

#[Post(1, 'articles', 'publish')]
#[Authorize(role: 'editor')]
#[Authorize(resource: 'article', privilege: 'publish')]
final class ArticlePublishHandler extends BaseHandler
{
}
```

[Autorizácia](/sk/guide/authorization) endpointu povie, kto volá. Pravidlá potom povedia, či ten volajúci smie. Celá aplikácia je v [príklade Nette Security](/sk/examples/nette-security-acl).

## 401 alebo 403

| Volajúci | Odpoveď | Správa |
| --- | --- | --- |
| neposlal prihlasovacie údaje alebo poslal zlé | `401` | správa autorizácie, napríklad `Token doesn't exists or isn't active` |
| má platné údaje, ktoré nepatria žiadnej identite | `401` | `Caller identity is not known` |
| je známy a pravidlo ho odmietne | `403` | `Access denied` |
| je známy a prejde každým pravidlom | spustí sa handler | |

`401` znamená „povedz, kto si“, `403` znamená „viem, kto si, a nesmieš“. Klient, ktorý dostane `403`, nič nezíska tým, že pošle tie isté údaje znova.

Autorizácia endpointu s pravidlami môže byť aj vaša vlastná `AclAuthorization`. Rozšírenie ju obalí ďalšou: volajúci musí prejsť pravidlami oboch a pravidlo ktorejkoľvek z nich, ktoré odmietne známeho volajúceho, odpovie `403`.

## Pravidlá

| Pravidlo | Volajúci prejde, keď |
| --- | --- |
| `#[Authorize(role: 'admin')]` | jeho identita má rolu `admin` |
| `#[Authorize(resource: 'article', privilege: 'edit')]` | ACL dovoľuje `edit` na `article` niektorej z jeho rolí |
| `#[Authorize(resource: 'article')]` | ACL dovoľuje niektorej z jeho rolí každé oprávnenie zdroja `article` |
| `#[Authorize(role: 'editor', resource: 'article')]` | platí oboje |

Atribút sa dá opakovať a prejsť musí každé pravidlo. Pravidlá na rodičovskej triede platia pre handlery, ktoré z nej dedia. Atribút patrí na triedu; s atribútom na metóde sa kontajner neskompiluje a chyba metódu pomenuje.

Pravidlo s rolou sa pýta na rolu samotnú, tak ako `Nette\Security\User::isInRole()`. Keď vo vašom `Permission` rola `chief` dedí z `editor`, identita iba s rolou `chief` neprejde pravidlom `role: 'editor'`, ale prejde každým pravidlom so zdrojom, ktorým prejde `editor`. Tam, kde roly dedia, používajte pravidlá so zdrojom.

Pravidlo so zdrojom zavolá `Nette\Security\Authorizator::isAllowed($role, $resource, $privilege)` pre každú rolu identity a stačí jedna rola, ktorej je to dovolené. Identita bez rolí neprejde žiadnym pravidlom.

Oprávnenie bez zdroja, prázdny názov alebo pravidlo bez roly aj bez zdroja zastaví kompiláciu kontajnera.

## Nastavenie

<<< @/../examples/nette-security-acl/config/common.neon{yaml}

Treba tri veci:

1. **Autorizátor** pre pravidlá so zdrojom: použije sa jediná služba typu `Nette\Security\Authorizator` v kontajneri, zvyčajne `Nette\Security\Permission`. Keď ich je viac alebo chcete inú, pomenujte ju v `api: security: authorizator:`. Pravidlá iba s rolou autorizátor nepotrebujú.
2. **Autorizáciu, ktorá pozná identitu**, pozrite nižšie.
3. **Pravidlá** ako `#[Authorize]` na handleri alebo ako kľúč `authorize` endpointu v neon.

### Pravidlá v neon

```neon
api:
	endpoints:
		- {method: DELETE, version: 1, package: articles, handler: App\Api\ArticleDeleteHandler, authorize: {resource: article, privilege: delete}}
		- {method: GET, version: 1, package: reports, handler: App\Api\ReportHandler, authorize: [{role: admin}, {resource: report}]}
```

`authorize` je jedno pravidlo alebo zoznam pravidiel s kľúčmi `role`, `resource` a `privilege`. Pravidlá z neon a atribúty triedy handlera sa sčítajú, prejsť musia všetky.

## Kto volá

Pravidlá potrebujú `Nette\Security\IIdentity` s rolami. Autorizácia, ktorá ju vie dať, implementuje `IdentityAuthorizationInterface`. Dá sa k nej dostať troma spôsobmi:

### Token, ktorý patrí používateľovi

Tokenové autorizácie (`BearerTokenAuthorization` a API kľúče v hlavičke, query alebo cookie) sa pýtajú služby `IdentityResolverInterface`, komu prijatý token patrí:

<<< @/../examples/nette-security-acl/app/Security/ApiUsers.php

Zaregistrujte ju ako `api: security: identityResolver:` a dostane ju každá tokenová autorizácia v kontajneri. Resolver sa volá až po tom, čo prešiel token aj obmedzenie IP. Keď vráti `null`, token je v poriadku a nepatrí nikomu: endpoint bez pravidiel ho pustí, endpoint s pravidlami odpovie `401`. Bez resolvera nepatrí nikomu žiadny token, takže pravidlá na endpointe s tokenom odpovedajú `401`, kým ho nezaregistrujete.

Ručne je resolver posledný argument konštruktora: `new BearerTokenAuthorization($tokens, $ipDetector, $resolver)`.

### Používateľ prihlásený v aplikácii

`NetteUserAuthorization` pustí používateľa prihláseného v `Nette\Security\User`, pre API, ktoré volajú stránky tej istej aplikácie:

```neon
api:
	authorizations:
		session: Tomaj\NetteApi\Authorization\NetteUserAuthorization
	defaults:
		authorization: session
```

Stav prihlásenia iba číta. Nikoho neprihlási ani neodhlási a požiadavka bez prihlásenia odpovie `401 User is not logged in`.

Prehliadač posiela session cookie aj s požiadavkami z iných webov, preto také endpointy obmedzte na JSON cez `#[Consumes('application/json')]` a nastavte cookie `SameSite`, ako vysvetľuje časť [Formuláre a endpointy autentifikované cez cookie](/sk/guide/typed-input-body#formulare-a-endpointy-autentifikovane-cez-cookie).

### Vlastná autorizácia

Implementujte `IdentityAuthorizationInterface`: `authorized()`, `getErrorMessage()`, `getIdentity()` s reťazcom pre [obmedzenie požiadaviek](/sk/guide/rate-limit) a `getSecurityIdentity()` s `IIdentity`, alebo `null` pred úspešným `authorized()`.

`BasicAuthentication` a `NoAuthorization` identitu nepoznajú. Pravidlá na endpointe s niektorou z nich zastavia kompiláciu kontajnera a chyba povie, ktorú autorizáciu použiť.

## Identita v handleri

Handler, ktorý dedí z `BaseHandler`, číta identitu požiadavky cez `getSecurityIdentity()`. Použite ju na to, čo pravidlo povedať nevie, napríklad že redaktor smie meniť len vlastný článok:

```php
public function handle(array $params): ResponseInterface
{
    $identity = $this->getSecurityIdentity();
    $article = $this->articles->get($params['id']);
    if ($article->authorId !== $identity?->getId()) {
        return new JsonApiResponse(403, ['status' => 'error', 'message' => 'This is not your article']);
    }
    // ...
}
```

Je to identita autorizácie endpointu, aj na endpointe bez pravidiel, a `null`, keď autorizácia žiadnu nepozná. Handler, ktorý berie požiadavku PSR-7 ([`PsrHandlerInterface`](/sk/guide/middlewares#handler-s-poziadavkou-psr-7)), číta ten istý objekt z atribútu požiadavky `RequestAttributes::SECURITY_IDENTITY`.

## Odpoveď 403

Vytvára ju `error handler` v metóde `handleForbidden()`:

| Error handler | Odpoveď |
| --- | --- |
| `DefaultErrorHandler` | `403 {"status":"error","message":"Access denied"}` |
| `ProblemDetailsErrorHandler` | `403` `application/problem+json` s `type` `forbidden`, titulkom `Forbidden` a správou v `detail` |

::: warning Nekompatibilná zmena vo verzii 4.0.0
`ErrorHandlerInterface` má novú metódu `handleForbidden(ApiAuthorizationInterface $auth, array $params): ResponseInterface`. Vlastný `error handler` ju musí doplniť, pozrite si [návod na upgrade](/sk/upgrade-4.0). Handler, ktorý obaľuje iný, ju deleguje ako ostatné metódy.
:::

Odpoveď nehovorí, ktoré pravidlo volajúceho odmietlo. Váš `error handler` si to prečítať môže: `$auth` je `AclAuthorization` a `getDeniedRule()` vráti to pravidlo, aj keď patrí `AclAuthorization` vnútri nej.

## OpenAPI

Endpoint s pravidlami dostane popri `401` aj odpoveď `403` a jeho pravidlá sú v rozšírení `x-acl` operácie. Bezpečnostná schéma ostáva tá, ktorú má jeho autorizácia, napríklad `Bearer`:

```json
{
  "security": [{"Bearer": []}],
  "x-acl": [{"role": "editor"}, {"resource": "article", "privilege": "publish"}],
  "responses": {"401": {}, "403": {}}
}
```

Pozrite si [OpenAPI](/sk/guide/openapi).

## 403 bez Nette Security

Odpovedať `403` vie aj vaša vlastná autorizácia, bez `nette/security`: implementujte `AuthorizationForbiddenInterface` a z `isForbidden()` vráťte `true`, keď posledné `authorized()` odmietlo volajúceho, ktorého pozná. `Error handler` potom odpovie cez `handleForbidden()` a OpenAPI uvedie `403`. Na endpointe s pravidlami odpovie takému volajúcemu `403` aj `AclAuthorization`, ktorá ju obalí.

## Endpointy registrované ručne

Bez [DI rozšírenia](/sk/guide/di-extension) autorizáciu obaľte sami:

```php
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;

$apiDecider->addApi(
    new EndpointIdentifier('POST', 1, 'articles', 'publish'),
    $publishHandler,
    new AclAuthorization($bearer, [new Authorize(resource: 'article', privilege: 'publish')], $authorizator),
);
```

`addApi()` atribúty nečíta. Aby zabudnuté obalenie neotvorilo endpoint, trieda handlera s `#[Authorize]`, ktorej autorizácia nie je `AclAuthorization`, odpovie `500` a handler sa nespustí.

## Časté otázky

### Musím nainštalovať nette/security?

Len pre pravidlá, `NetteUserAuthorization` a resolver identity. Bez balíka funguje zvyšok knižnice ako doteraz; `api: security:` alebo pravidlo vtedy zastaví kontajner so správou, že treba spustiť `composer require nette/security`.

### Prečo môj šéfredaktor dostane 403 na `role: 'editor'`?

Pravidlo s rolou sa pýta na rolu samotnú, dedenie rolí patrí do ACL. Dajte identite obe roly alebo použite pravidlo so zdrojom.

### Prečo platný token dostane 401 a nie 403?

Token nepatrí žiadnej identite: resolver identity nie je zaregistrovaný alebo vrátil `null`. Bez identity nie je nikto známy, preto je odpoveď `401 Caller identity is not known`.

### Môže sa pravidlo pozrieť na záznam, napríklad „len autor“?

Nie, pravidlo pozná volajúceho, nie záznam. Skontrolujte to v handleri cez `getSecurityIdentity()`.

### Vidí obmedzenie požiadaviek stále volajúceho?

Áno, `key: identity` dostane ten istý reťazec ako bez pravidiel: token alebo id prihláseného používateľa.

### Prihlási to používateľa do `Nette\Security\User`?

Nie. Identita žije počas požiadavky, v handleri a v atribúte požiadavky. `$user->isLoggedIn()` v službe ostáva to, čo hovorí session.
