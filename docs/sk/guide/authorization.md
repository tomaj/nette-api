---
title: Autorizácia
description: Ochrana endpointov Nette API pomocou bearer tokenov, API kľúčov v hlavičke, query alebo cookie, obmedzenia IP, HTTP Basic alebo vlastného ApiAuthorizationInterface.
---

# Autorizácia

Každý endpoint má objekt autorizácie, tretí argument `addApi()`. Implementuje `ApiAuthorizationInterface` s dvoma metódami: `authorized(): bool` a `getErrorMessage(): ?string`.

<Diagram name="authorization-1" alt="ApiPresenter zavolá authorized(); false vráti 401 s getErrorMessage(), true pokračuje k parametrom a handleru" />

Keď `authorized()` vráti false, `error handler` odpovie `401` s `{"status":"error","message":"..."}` a hláškou z `getErrorMessage()`. Od verzie 4.0.0 dostane volajúci, ktorý je známy, ale nemá oprávnenie, namiesto toho `403`: odpovedajú tak [pravidlá s rolami a ACL](/sk/guide/nette-security) z `nette/security` a môže tak odpovedať aj [vaša vlastná autorizácia](/sk/guide/nette-security#_403-bez-nette-security). Výnimka vyhodená z `authorized()` vráti `500 Internal server error` a zaloguje sa do Tracy, alebo bez `tracy/tracy` do PHP `error_log`; text výnimky sa pošle ako `detail` len keď sú zapnuté detaily chýb. V 3.x sa klientovi pošle samotná správa výnimky.

## Vstavané triedy

| Trieda | Token číta z | Konštruktor |
| --- | --- | --- |
| `NoAuthorization` | nič, prejde vždy | žiadny |
| `BearerTokenAuthorization` | `Authorization: Bearer <token>` | `(TokenRepositoryInterface, IpDetectorInterface)` |
| `HeaderApiKeyAuthentication` | hlavičky, napríklad `X-API-Key` | `(string $headerName, TokenRepositoryInterface, IpDetectorInterface)` |
| `QueryApiKeyAuthentication` | query parametra, napríklad `?api_key=` | `(string $queryParamName, TokenRepositoryInterface, IpDetectorInterface)` |
| `CookieApiKeyAuthentication` | cookie | `(string $cookieName, TokenRepositoryInterface, IpDetectorInterface)` |
| `BasicAuthentication` | hlavičky `Authorization: Basic` (v 3.x URL požiadavky, pozrite nižšie) | `(array $users, IRequest $httpRequest)` |
| `NetteUserAuthorization` (4.0.0, potrebuje `nette/security`) | prihlásenia v `Nette\Security\User` | `(Nette\Security\User $user)` |

Tokenové triedy zdieľajú `TokenAuthorization`: token musí byť platný v repozitári a potom IP klienta musí prejsť obmedzením IP tokenu. Od verzie 4.0.0 berú ako posledný argument voliteľný `IdentityResolverInterface`, ktorý povie, komu token patrí; pozrite si [Roly a ACL](/sk/guide/nette-security#kto-vola).

## Tokeny a obmedzenie IP

`TokenRepositoryInterface` má `validToken(string $token): bool` a `ipRestrictions(string $token): ?string`. `StaticTokenRepository` berie pole token => obmedzenie:

<<< @/../examples/auth/config/common.neon{yaml}

| Obmedzenie | Znamená |
| --- | --- |
| `*` alebo prázdny reťazec | ľubovoľná IP |
| `1.2.3.4` | presne táto IP |
| `1.2.3.4, 5.6.7.8` | ktorákoľvek z uvedených, oddelené čiarkami, medzerami alebo novými riadkami |
| `10.0.0.0/8` | IPv4 rozsah |
| `null` | nikdy, `Invalid IP` |

V reálnej aplikácii implementujte `TokenRepositoryInterface` nad vašou databázou.

::: warning Známe obmedzenia v 3.x
- **Správa výnimky z `authorized()` sa dostane ku klientovi.** `DefaultErrorHandler` v 3.x odpovie `500` so správou výnimky, ktorá môže prezradiť hostiteľov databázy alebo interné cesty. 4.0 odpovie `Internal server error` a správu pridá ako `detail` len keď sú zapnuté detaily chýb.
- **Detekciu IP sa dá podvrhnúť.** `IpDetector` z 3.x uprednostňuje hlavičky `Client-IP` a `X-Forwarded-For`, ktoré môže poslať ktorýkoľvek klient. Od 4.0 berie adresu z `Nette\Http\IRequest::getRemoteAddress()`, ktorá verí preposlaným hlavičkám len od proxy v `http: proxy:`, takže **za reverse proxy ju tam uveďte**, inak má každý klient adresu proxy. **Token obmedzený na adresu proxy (`127.0.0.1` za lokálnym nginx, rozsah vášho load balancera) potom prejde každému klientovi, ktorý token má.** Pozrite si [návod na upgrade](https://github.com/tomaj/nette-api/blob/master/UPGRADE-4.0.md).
- **Počíta sa len prvý rozsah.** V zozname kontrola skončí pri prvej položke s `/`, takže `10.0.0.0/8, 192.168.0.0/16` sa s druhým rozsahom nikdy nezhoduje. Dajte rozsah na koniec, alebo jeden rozsah na token.
- **BasicAuthentication číta meno z URL požiadavky**, ktorú `nette/http` 3.2 a novší nechá prázdnu, takže v 3.x tam nikdy neprejde. Napíšte triedu, ktorá číta `$request->getBasicCredentials()`. 4.0 číta hlavičku `Authorization: Basic`.
- **Číselné tokeny sa nikdy nezhodujú** v `StaticTokenRepository`: PHP zmení kľúč ako `'12345'` na celé číslo, ktoré sa s reťazcovým tokenom nikdy nerovná. Používajte kľúče s písmenom.

Od verzie 3.6.0 porovnávajú `BasicAuthentication` a `StaticTokenRepository` heslá a tokeny cez `hash_equals()`, v konštantnom čase, takže čas odpovede neprezradí, aká časť tokenu bola správna. Ktoré hodnoty sa zhodujú, je rovnaké ako predtým. Vo vlastnom [repozitári tokenov](#vlastna-autorizacia) alebo autorizácii porovnávajte tajomstvá tiež cez `hash_equals()`.
:::

### Vlastná chybová správa

`validToken()` môže namiesto `false` hodiť `InvalidTokenException`. Jej správa sa stane `message` v odpovedi 401, takže klientovi viete povedať, prečo token neprešiel, napríklad aké oprávnenie chýba:

```php
use Tomaj\NetteApi\Exception\InvalidTokenException;

public function validToken(string $token): bool
{
    $apiToken = $this->tokens->findActive($token);
    if ($apiToken === null) {
        return false; // predvolená správa: Token doesn't exists or isn't active
    }
    if (!$apiToken->hasPermission('articles.write')) {
        throw new InvalidTokenException('Token is missing permission "articles.write"');
    }
    return true;
}
```

::: warning
Správa ide klientovi tak, ako je. Nedávajte do nej nič citlivé.
:::

## Vlastná autorizácia

```php
<?php

declare(strict_types=1);

namespace App\Api;

use Nette\Security\User;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;

final class AdminOnlyAuthorization implements ApiAuthorizationInterface
{
    public function __construct(private User $user) {}

    public function authorized(): bool
    {
        return $this->user->isInRole('admin');
    }

    public function getErrorMessage(): ?string
    {
        return 'Admins only';
    }
}
```

::: tip Roly z Nette Security
Pre roly a oprávnenia, ktoré má aplikácia v `nette/security`, takúto triedu nepotrebujete. Od verzie 4.0.0 napíšte na handler `#[Authorize(role: 'admin')]`, pozrite si [Roly a ACL](/sk/guide/nette-security).
:::

Pre obmedzenie s `key: identity` implementujte aj `AuthorizationIdentityInterface`: `getIdentity()` vráti, kto volá (id používateľa, token), alebo `null` pred úspešným `authorized()`. Vstavané tokenové autorizácie vracajú token a `BasicAuthentication` meno používateľa. Potomok, ktorý prepíše ich `authorized()` bez volania rodiča, musí prepísať aj `getIdentity()`. Pozrite si [Obmedzenie požiadaviek](/sk/guide/rate-limit#pred-autorizaciou-a-po-nej).

## Časté otázky

### Ako vyzerá telo odpovede 401?

`{"status":"error","message":"Token doesn't exists or isn't active"}` alebo iná hláška z `getErrorMessage()`. Zmeniť ju môžete vo vlastnom [`error handleri`](/sk/guide/errors).

### Ako pustím len niektoré roly?

Atribútom `#[Authorize(role: 'admin')]` alebo `#[Authorize(resource: 'article', privilege: 'edit')]` na handleri, ktorý sa overí proti rolám a ACL z `nette/security`. Volajúci bez roly dostane `403`. Pozrite si [Roly a ACL](/sk/guide/nette-security).

### Môže jeden endpoint prijať bearer token aj API kľúč?

Napíšte triedu, ktorá skúsi oboje: zavolá `authorized()` na každej a zapamätá si, ktorú hlášku vrátiť. [Príklad autorizácie](/sk/examples/auth) ukazuje každú metódu na vlastnom endpointe.

### Pošle konzola môj token?

Áno, [webová konzola](/sk/guide/console) má pole pre bearer token, API kľúč v hlavičke, query aj cookie a meno s heslom pre Basic.

### Ako povedať OpenAPI, že endpoint potrebuje token?

`OpenApiHandler` prečíta triedu autorizácie a pridá zodpovedajúcu bezpečnostnú schému. Pozrite si [OpenAPI](/sk/guide/openapi).

### Kde obmedzím, ako často môže token volať API?

To je [obmedzenie požiadaviek](/sk/guide/rate-limit), nastavuje sa pre každý endpoint vedľa autorizácie.
