---
title: Idempotentné kľúče
description: 'Bezpečné opakovanie POST alebo PATCH v Nette API: hlavička Idempotency-Key, #[Idempotent] a kľúče v neone, prvá odpoveď poslaná znova s Idempotent-Replayed, 409 a 422, úložisko v Nette cache alebo atomicky v Redise a výstup do OpenAPI.'
---

# Idempotentné kľúče

Klient, ktorý poslal `POST` a nedostal odpoveď (timeout, stratené spojenie), nevie, či objednávka vznikla. Od verzie 4.0.0 môže požiadavku poslať znova s rovnakou hlavičkou `Idempotency-Key`: handler sa spustí raz a opakovaná požiadavka dostane prvú odpoveď ([#201](https://github.com/tomaj/nette-api/issues/201)). Funkcia je vypnutá, kým ju pre endpoint nezapnete.

| Časť | Vstavané | Rozhranie |
| --- | --- | --- |
| Úložisko | `cache` (Nette cache), `memory`, `redis` | `IdempotencyStorageInterface` |
| Redis klient | ext-redis (`\Redis`, `\RedisCluster`), Predis | `RedisClientInterface` z [obmedzenia požiadaviek](/sk/guide/rate-limit) |
| `409` a `422` | formát z `api: errors` | `IdempotencyErrorHandlerInterface` |
| OpenAPI | hlavička, `409`, `422`, `Idempotent-Replayed` | `IdempotencyResponseBuilderInterface` |

## Rýchly štart

```yaml
extensions:
	api: Tomaj\NetteApi\DI\NetteApiExtension

services:
	- Tomaj\NetteApi\Misc\StaticTokenRepository([my-token: '*'])   # váš TokenRepositoryInterface pre autorizáciu nižšie

api:
	endpoints:
		- {method: POST, version: 1, package: orders, handler: App\Api\OrderCreateHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization, idempotency: true}
```

Odpovede sa uchovávajú v Nette cache 24 hodín, takže nič ďalšie netreba. Handler zostáva, aký je:

```bash
curl -i -X POST -H "Authorization: Bearer my-token" -H "Idempotency-Key: 6f1c2a9e-7d43-4b0a-9a51-0c3b1d2e4f5a" \
    -d '{"item":"book"}' https://api.example.com/api/v1/orders
# HTTP/1.1 201 Created
# {"id":1,"item":"book"}

# ten istý príkaz znova
# HTTP/1.1 201 Created
# Idempotent-Replayed: true
# {"id":1,"item":"book"}
```

## Čo klient dostane

| Požiadavka | Odpoveď |
| --- | --- |
| prvá s kľúčom | handler sa spustí; jeho odpoveď sa uchová na `ttl`, ak to nie je `5xx` |
| rovnaký kľúč a rovnaká požiadavka znova | uchovaný stav, hlavičky a telo a k nim `Idempotent-Replayed: true`; handler sa nespustí |
| rovnaký kľúč, kým prvá požiadavka ešte beží | `409` |
| rovnaký kľúč s inou požiadavkou | `422` |
| bez hlavičky | handler sa spustí ako na každom endpointe; s `required: true` je to `400` |
| prázdny kľúč alebo kľúč dlhší ako 255 bajtov | `400` |

Kľúč patrí klientovi: je to hodnota, ktorú vytvorí raz pre jednu operáciu, napríklad UUID, a pošle ju s každým pokusom. Použije sa tak, ako prišla, takže `Abc` a `abc` sú dva kľúče.

## Zapnutie

Endpoint v neone má `idempotency: true`, `false` alebo vlastné nastavenia:

```yaml
api:
	authorizations:
		token: Tomaj\NetteApi\Authorization\BearerTokenAuthorization

	defaults:
		authorization: token

	endpoints:
		# hlavička je nepovinná, odpoveď sa uchová na api.idempotency.ttl
		- {method: POST, version: 1, package: orders, handler: App\Api\OrderCreateHandler, idempotency: true}
		# požiadavka bez hlavičky dostane 400, odpoveď sa uchová na hodinu
		- {method: POST, version: 1, package: payments, handler: App\Api\PaymentCreateHandler, idempotency: {ttl: 1 hour, required: true}}
		# bez idempotency: hlavička sa ignoruje
		- {method: POST, version: 1, package: notes, handler: App\Api\NoteCreateHandler}
```

Na [endpointe z atribútov](/sk/guide/attributes) je to `#[Idempotent]` na triede handlera:

```php
use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;

#[Post(1, 'payments')]
#[Idempotent(ttl: '1 hour', required: true)]
final class PaymentCreateHandler extends BaseHandler
```

```php
#[Idempotent]                                    // hlavička je nepovinná, uchová sa na api.idempotency.ttl
#[Idempotent(ttl: '1 hour', required: true)]     // vlastné nastavenia
#[Idempotent(false)]                             // vypnuté, aj keď je api.defaults.idempotency zapnuté
```

`#[Idempotent]` platí pre každú routu svojej triedy. Trieda, ktorá má aj routu `#[Get]`, zastaví kompiláciu, takú routu dajte do iného handlera.

Pre celé API ju zapnete predvolenou hodnotou. Platí pre endpointy s metódami z `api.idempotency.methods`, ostatné zostanú, aké sú. Endpoint s autorizáciou potrebuje takú, ktorá povie, kto volá. Platí aj pre endpointy bez autorizácie a všetci ich klienti zdieľajú kľúče: prečítajte si varovanie o verejných endpointoch v časti [Komu kľúč patrí](#komu-kluc-patri) a na verejnom endpointe, ktorého odpoveď je súkromná, nastavte `idempotency: false`:

```yaml
api:
	defaults:
		idempotency: true

	endpoints:
		# endpointy POST a PATCH sú teraz idempotentné; tento nie
		- {method: POST, version: 1, package: search, handler: App\Api\SearchHandler, idempotency: false}
```

### Nastavenia

```yaml
api:
	idempotency:
		storage: cache          # predvolené
		# storage: memory
		# storage: redis
		# redis: @redis         # potrebuje storage: redis; \Redis, \RedisCluster, Predis\ClientInterface alebo RedisClientInterface
		# prefix: 'myapp:idempotency:'
		ttl: 24 hours           # ako dlho sa odpoveď uchováva
		lockTtl: 5 minutes      # ako dlho drží kľúč požiadavka, ktorá nikdy neskončila
		required: false         # true: požiadavka bez hlavičky dostane 400
		methods: [POST, PATCH]  # metódy, s ktorými môže byť endpoint idempotentný
```

| Nastavenie | Predvolené | Význam |
| --- | --- | --- |
| `storage` | `cache` | `cache`, `memory`, `redis`, `@service` alebo trieda s `IdempotencyStorageInterface`, pozrite si [Úložiská](#uloziska) |
| `redis`, `prefix` | žiadny, `nette-api:idempotency:` | Redis klient a predpona jeho kľúčov, len so `storage: redis` |
| `ttl` | `24 hours` | ako dlho sa odpoveď posiela znova; sekundy alebo text ako `30 minutes`, `7 days`. Endpoint môže mať vlastné |
| `lockTtl` | `5 minutes` | ako dlho sa drží kľúč požiadavky, ktorá nikdy neskončila (zabitý proces). Nastavte ho dlhší než vašu najpomalšiu požiadavku, pozrite si [Keď prvá požiadavka nikdy neskončí](#ked-prva-poziadavka-nikdy-neskonci) |
| `required` | `false` | či požiadavka bez hlavičky dostane `400`. Endpoint môže mať vlastné |
| `methods` | `[POST, PATCH]` | zoznam nahradí predvolený. Pridať možno `PUT` a `DELETE`; `GET`, `HEAD` a `OPTIONS` je bezpečné opakovať a sú odmietnuté |

## Komu kľúč patrí

Kľúč sa uchováva pod volajúcim, metódou, cestou a samotným kľúčom. Volajúci je identita z autorizácie (`AuthorizationIdentityInterface`, napríklad token z `BearerTokenAuthorization`), tá istá, podľa ktorej počíta [obmedzenie požiadaviek](/sk/guide/rate-limit#pred-autorizaciou-a-po-nej). Preto:

- dvaja volajúci, ktorí pošlú rovnaký kľúč, dostanú každý svoju odpoveď, nikdy odpoveď toho druhého a nikdy `422` pre požiadavku toho druhého,
- rovnaký kľúč na inom endpointe alebo s `PATCH` namiesto `POST` je iný kľúč.

[Pravidlá rolí a ACL](/sk/guide/nette-security) na endpointe nemenia, komu kľúč patrí: volajúci je identita z autorizácie, ku ktorej sú pravidlá pridané, a volajúci, ktorého pravidlo odmietne s `403`, si kľúč nevezme.

Idempotentný endpoint, ktorého autorizácia je známa trieda bez `AuthorizationIdentityInterface`, zastaví kompiláciu kontajnera: uchovaná odpoveď jedného volajúceho by sa nedala odlíšiť od odpovede iného. Keď trieda pri kompilácii známa nie je (služba s typom rozhrania) a identitu nedá, požiadavka dostane `500` a handler sa nespustí.

::: warning Identity sa nesmú opakovať
Identita je jediné, čo oddeľuje dvoch volajúcich. Autorizácia, ktorá vráti rovnakú identitu pre dvoch používateľov, napríklad id používateľa, ktoré sa opakuje v každom tenante, dovolí jednému prečítať uchovanú odpoveď druhého. Vracajte hodnotu jedinečnú v celej aplikácii, napríklad `tenant:user`.
:::

::: warning Nový token je iný volajúci
Vstavané tokenové autorizácie (`BearerTokenAuthorization` a autorizácie API kľúčom) vracajú ako identitu token. Klient, ktorý dostane nový token (obnovenie, výmena kľúča) a potom požiadavku zopakuje, je iný volajúci: jeho kľúč sa nenájde a handler sa spustí znova. Ak má opakovanie prežiť nový token, použite autorizáciu, ktorej `getIdentity()` vracia stále id používateľa.
:::

::: warning Verejné endpointy
Endpoint bez autorizácie (`authorization: false`, `NoAuthorization`) nemá volajúceho, takže kľúče zdieľajú všetci jeho klienti: kto pošle kľúč, dostane odpoveď, ktorá je pod ním uchovaná. Používajte kľúče, ktoré sa nedajú uhádnuť (UUID), a nezapínajte idempotenciu na verejnom endpointe, ktorého odpoveď je súkromná.
:::

## Čo je rovnaká požiadavka

S kľúčom knižnica uchováva hash toho, čo klient poslal: query string, typ média, telo, polia formulára a nahrané súbory (pole, názov súboru a obsah). Opakovanie s iným hashom dostane `422` a uchovaná odpoveď zostane, aká bola. Hlavičky a cookies do neho nepatria, takže opakovanie s novým trace id je stále tá istá požiadavka. Ani hlavička `Authorization` do hashu nepatrí, rozhoduje však o tom, kto je volajúci: opakovanie s iným tokenom je požiadavka [iného volajúceho](#komu-kluc-patri).

Uchováva sa len hash, nie požiadavka.

## Čo sa uchováva

Stav, hlavičky a telo prvej odpovede tak, ako boli poslané. Opakovanie ich dostane s pridanou hlavičkou `Idempotent-Replayed: true`.

| Odpoveď | Uchová sa |
| --- | --- |
| `2xx`, `3xx` a `4xx` handlera | áno, `404` alebo `422` handlera sa posiela znova ako úspech |
| `5xx` alebo výnimka handlera | nie, kľúč je voľný a opakovanie spustí handler znova |
| požiadavka odmietnutá pred handlerom: `400` neplatného vstupu, `401`, `403`, `410` endpointu [po dátume sunsetu](/sk/guide/deprecation#_410-gone-po-datume-sunsetu), `415`, `429` | nie, požiadavka si kľúč nevezme; klient ju opraví a pošle s rovnakým kľúčom |
| hlavičky `Set-Cookie` | nie, zvyšok odpovede sa uchová bez nich |

Opakovaná požiadavka prejde obmedzením požiadaviek, autorizáciou a validáciou vstupu ako každá iná a [zaloguje sa](/sk/guide/logging). Preskočí sa len handler a kontrola výstupu.

Celé telo odpovede sa načíta do pamäte, aby sa dalo uchovať. Nezapínajte idempotenciu na endpointe, ktorý streamuje veľký súbor.

## Úložiská

| Úložisko | Atomické | Použitie |
| --- | --- | --- |
| `cache` | áno na jednom serveri, zámok súboru; nie medzi servermi | jeden server; používa Nette cache úložisko aplikácie |
| `memory` | áno, v rámci jedného procesu | testy a dlho bežiace workery; s PHP-FPM začína každá požiadavka prázdna, takže sa nikdy nič nepošle znova |
| `redis` | áno, jeden Lua skript na krok | viac serverov |

::: warning Nette cache je atomická len na jednom serveri
Nette cache nevie zapísať hodnotu len vtedy, keď chýba, preto `NetteCacheIdempotencyStorage` číta a zapisuje kľúč v dvoch krokoch pod zámkom súboru. Na jednom serveri na seba súbežné požiadavky počkajú a handler spustí práve jedna. Dva servery, ktoré zdieľajú jednu cache (Memcached, sieťový disk), súbory zámkov nezdieľajú, takže dve požiadavky, ktoré prídu v rovnakom okamihu na dva servery, môžu handler spustiť obe. Tam použite `redis`. Súbory zámkov sú v `%tempDir%/nette-api-idempotency` (64 súborov zdieľaných všetkými kľúčmi).
:::

Úložisko `cache` uchováva odpovede aj držané kľúče v Nette cache aplikácie. Vymazanie tejto cache, napríklad zmazanie `temp/cache` pri nasadení, zabudne všetky a požiadavka zopakovaná po ňom spustí handler znova. Ak majú opakovania prežiť nasadenie, použite `redis`.

Redis berie tých istých klientov ako obmedzenie požiadaviek. Nainštalujte `ext-redis` alebo `predis/predis` a klienta zaregistrujte ako službu:

```yaml
services:
	redis:
		factory: Redis
		setup:
			- connect('127.0.0.1', 6379, 1.0, null, 0, 1.0)   # 1 sekunda na pripojenie, 1 sekunda na čítanie
		autowired: false

api:
	idempotency:
		storage: redis
		redis: @redis
	# obmedzenie požiadaviek môže použiť toho istého klienta
	rateLimiting:
		storage: redis
		redis: @redis
```

Úložisko sa vytvorí pri prvej požiadavke, ktorá má hlavičku `Idempotency-Key`, takže endpointy bez idempotencie a požiadavky bez hlavičky sa k Redisu nikdy nepripájajú.

### Vlastné úložisko

Implementujte `Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface`, napríklad nad vašou databázou:

```php
interface IdempotencyStorageInterface
{
    // null, keď bol kľúč voľný a požiadavka ho teraz drží, inak to, čo je pod ním uchované;
    // z dvoch požiadaviek s rovnakým kľúčom v rovnakom okamihu smie null dostať len jedna
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord;

    // uchová odpoveď na $ttl sekúnd, len keď kľúč stále drží $token
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void;

    // uvoľní kľúč, len keď ho drží $token
    public function release(string $key, string $token): void;
}
```

Uveďte ho v `api.idempotency.storage` (trieda alebo `@service`). Keď kľúč vynecháte a kontajner má jednu službu s týmto rozhraním, použije sa ona.

### Keď úložisko zlyhá

Na rozdiel od [obmedzenia požiadaviek](/sk/guide/rate-limit#ked-ulozisko-zlyha) idempotencia zlyháva uzavreto (fail-closed). Keď je úložisko nedostupné (Redis nebeží, adresár cache je len na čítanie), požiadavka s kľúčom dostane `500` cez error handler a handler sa nespustí: bez úložiska by ho opakovanie spustilo dvakrát. Cache úložisko, ktoré neuchová, čo sa doň zapíše (plný disk, `DevNullStorage`), sa berie ako nedostupné: každý zápis sa prečíta späť. Požiadaviek bez hlavičky sa to netýka. Keď úložisko zlyhá až po behu handlera, klient odpoveď aj tak dostane, do Tracy logu (bez `tracy/tracy` do PHP `error_log`) ide varovanie a kľúč zostane držaný, kým neuplynie `lockTtl`.

### Keď prvá požiadavka nikdy neskončí

Prvá požiadavka drží svoj kľúč, kým beží. Proces zabitý uprostred ho nikdy neuvoľní, preto sa kľúč uvoľní po `lockTtl` (predvolene 5 minút); dovtedy opakovanie dostáva `409`. Nastavte `lockTtl` dlhší než najpomalšiu požiadavku vašich idempotentných endpointov: požiadavka, ktorá beží dlhšie než jej zámok, dovolí svojmu opakovaniu spustiť handler tiež a jej vlastná odpoveď sa potom neuchová.

## Chyby

`409`, `422` a `400` chýbajúceho alebo neplatného kľúča posiela [error handler](/sk/guide/errors) vo formáte z `api: errors`:

```json
{"status": "error", "message": "A request with this Idempotency-Key is still being processed."}
{"status": "error", "message": "This Idempotency-Key was already used with a different request."}
{"status": "error", "message": "wrong input", "detail": {"Idempotency-Key": ["The Idempotency-Key header is required."]}}
```

S [Problem Details](/sk/guide/problem-details) sú typy `idempotency-conflict` (`409`) a `idempotency-key-reused` (`422`); `400` je problém `validation-error`.

`400` ide cez `ErrorHandlerInterface::handleInputParams()`. `409` a `422` majú vlastné rozhranie, takže `ErrorHandlerInterface` sa nezmenilo. Váš vlastný error handler na ne odpovedá, keď implementuje aj toto rozhranie; bez neho sa pošlú v predvolenom formáte vyššie:

```php
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\IdempotencyErrorHandlerInterface;

final class MyErrorHandler implements ErrorHandlerInterface, IdempotencyErrorHandlerInterface
{
    public function handleIdempotencyConflict(): ResponseInterface
    {
        return new JsonApiResponse(409, ['error' => 'still running']);
    }

    public function handleIdempotencyMismatch(): ResponseInterface
    {
        return new JsonApiResponse(422, ['error' => 'the key was used with another request']);
    }

    // ... metódy ErrorHandlerInterface
}
```

## OpenAPI

[OpenAPI dokument](/sk/guide/openapi) idempotentného endpointu dostane:

- parameter hlavičky `Idempotency-Key`, `required`, keď ho endpoint vyžaduje,
- odpovede `409` a `422`, a `400`, keď handler nemá vlastné parametre,
- hlavičku `Idempotent-Replayed` na odpovediach, ktoré handler deklaruje v `outputs()` s kódom pod `500`.

Endpointy bez idempotencie sa nemenia. Handler, ktorý deklaruje vlastný výstup `409` alebo `422`, si ho ponechá, oba sú uvedené spolu. Vlastný `ResponseBuilderInterface` ich pridá, keď implementuje aj `Tomaj\NetteApi\OpenApi\IdempotencyResponseBuilderInterface`; bez neho sa pridá aspoň parameter hlavičky.

## Bez DI rozšírenia

Odovzdajte `IdempotencyPolicy` ako posledný argument `addApi()` a úložisko zaregistrujte ako službu, presenter si ho vezme z kontajnera:

```yaml
services:
	- Tomaj\NetteApi\Idempotency\Storage\NetteCacheIdempotencyStorage(lockDirectory: %tempDir%/nette-api-idempotency)

	apiDecider:
		factory: Tomaj\NetteApi\ApiDecider
		setup:
			- addApi(Tomaj\NetteApi\EndpointIdentifier('POST', 1, 'orders'), App\Api\OrderCreateHandler, @bearer, idempotency: Tomaj\NetteApi\Idempotency\IdempotencyPolicy(ttl: '24 hours', required: false, lockTtl: '5 minutes'))
```

`ApiPresenter::setIdempotencyStorage()` nastaví úložisko priamo, aj ako closure, ktorá ho vytvorí pri prvej požiadavke s kľúčom. Tu za vás nikto nekontroluje metódu ani autorizáciu endpointu: používajte ju s `POST` a `PATCH` a s autorizáciou, ktorá implementuje `AuthorizationIdentityInterface`.

## Časté otázky

### Ktoré metódy môžu byť idempotentné?

Predvolene `POST` a `PATCH`. `PUT` a `DELETE` sú idempotentné už svojou definíciou, ale môžete ich pridať do `api.idempotency.methods`, keď majú vaše handlery vedľajšie účinky, ktoré sa nesmú opakovať, napríklad e-mail. `GET`, `HEAD` a `OPTIONS` nemôžu.

### Čo má klient poslať ako kľúč?

Náhodnú hodnotu vytvorenú raz pre jednu operáciu, napríklad UUID v4, najviac 255 bajtov. Rovnaká hodnota ide s každým opakovaním tejto operácie a nikdy s inou.

### Počíta sa opakovaná požiadavka do obmedzenia požiadaviek?

Áno. Je to požiadavka ako každá iná až po okamih, keď by sa spustil handler: obmedzenie ju započíta, autorizácia ju skontroluje a v logu je s uchovaným stavom.

### Prečo opakovanie neúspešnej požiadavky spustilo handler znova?

`5xx` a výnimka sa neuchovávajú, aby klient mohol opakovať, kým požiadavka neuspeje. `4xx` handlera sa uchová: rovnaká požiadavka by dostala rovnakú odpoveď.

### Vie handler zistiť, že požiadavka je opakovanie?

Nie, opakovanie sa k nemu nedostane. O to ide: handler o hlavičke nemusí vedieť.

### Aké dlhé má byť `ttl`?

Také, ako dlho môžu vaši klienti opakovať. Predvolených 24 hodín pokryje klienta, ktorý opakuje celý deň; kratšie `ttl` drží v úložisku menej.

### Funguje to z prehliadača na inom origine?

Prehliadač sa najprv preflight požiadavkou spýta, či smie poslať hlavičku `Idempotency-Key`. Predvolená odpoveď na [preflight](/sk/guide/cors#preflight-poziadavky) povoľuje len `Authorization` a `X-Requested-With`, preto hlavičku uveďte v `api: cors: preflight:`, napríklad `preflight: {Access-Control-Allow-Headers: [Content-Type, Authorization, Idempotency-Key]}`. Skript prečíta `Idempotent-Replayed` len z odpovede, ktorá má `Access-Control-Expose-Headers: Idempotent-Replayed`. Knižnica túto hlavičku neposiela, pridajte ju v [middleware](/sk/guide/middlewares).

### Uchová sa odpoveď, keď sa klient odpojí?

Áno. Odpoveď sa uchová, keď handler skončí, ešte pred odoslaním, takže klient, ktorý stratil spojenie, ju dostane pri opakovaní.

### Ako to funguje s `If-Match` a ETagmi?

Na kľúč sa odpovie skôr, než handler porovná verzie. `PATCH` s `If-Match`, ktorý prešiel, dostane znova svoju prvú odpoveď s `ETag`, `Last-Modified` a `Cache-Control`, ktoré mala, nie `412`, aj keď sa zdroj medzitým zmenil. Hlavičky požiadavky nepatria do [rovnakej požiadavky](#co-je-rovnaka-poziadavka), teda ani `If-Match`.

`412` z [`preconditionFailed()`](/sk/guide/caching#_412-a-optimisticke-zamykanie) je `4xx` handlera a uchová sa. Po ňom prečítajte zdroj znova a zmenu pošlite s novým `If-Match` a novým kľúčom; so starým kľúčom dostanete znova uchované `412`.

`304` je odpoveď na `GET` a `HEAD`, ktoré idempotentné byť nemôžu.
