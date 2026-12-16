---
title: Stránkovanie
description: 'Stránkovanie podľa offsetu a kurzora pre endpointy Nette API: parametre page, limit a podpísaný cursor, odpoveď s data, meta a links, hlavička Link podľa RFC 8288 cez ApiLink, parametre a obalová schéma v OpenAPI, kľúče api: pagination: v neon a typované DTO.'
---

# Stránkovanie

Od verzie 4.0.0 dostane endpoint rovnaké parametre stránkovania, tvar odpovede, hlavičku `Link` a popis v OpenAPI bez vlastného kódu. Sú dva druhy:

| | Offset | Kurzor |
| --- | --- | --- |
| Parametre | `page`, `limit` | `cursor`, `limit` |
| Trieda | `OffsetPagination` | `CursorPagination` |
| Použite na | zoznam, ktorý môže klient otvoriť na ľubovoľnej stránke, s celkovým počtom | dlhý alebo sa meniaci zoznam, ktorý klient číta stránku za stránkou |
| Meta odpovede | `limit`, `total`, `page`, `pages` | `limit`, `next_cursor`, `prev_cursor` |

Triedy sú v `Tomaj\NetteApi\Pagination`. Nastavenia sú v `api: pagination:` [DI rozšírenia](/sk/guide/di-extension) a do handlera prídu ako služba `PaginationConfig`.

## Nastavenia

```yaml
api:
	pagination:
		defaultLimit: 20                        # použije sa, keď požiadavka nemá limit, predvolene 20
		maxLimit: 100                           # najväčší limit, ktorý môže požiadavka žiadať, predvolene 100
		cursorSecret: %env.API_CURSOR_SECRET%   # podpisuje kurzory, aspoň 16 znakov, treba ho len pri stránkovaní kurzorom
		keys: {data: data, meta: meta, links: links}   # názvy troch kľúčov odpovede

services:
	apiLink: Tomaj\NetteApi\Link\ApiLink      # handlery nižšie ho preberajú na tvorbu odkazov
```

Rozšírenie `ApiLink` neregistruje, takže ho pridajte ako vyššie, keď handler tvorí odkazy. Pozrite si [Odkazy](/sk/guide/links).

Kontajner sa neskompiluje, keď je `defaultLimit` menší ako 1, `maxLimit` menší ako `defaultLimit`, tajomstvo kratšie ako 16 znakov alebo majú dva kľúče rovnaký názov. Tajomstvo čítané z env je známe až pri spustení kontajnera, takže príliš krátke zlyhá pri vytvorení služby `PaginationConfig`, nie pri kompilácii kontajnera.

## Stránkovanie podľa offsetu

```php
use Tomaj\NetteApi\Pagination\PaginationConfig;

final class ProductListHandler extends BaseHandler
{
    public function __construct(private readonly PaginationConfig $pagination, private readonly ApiLink $apiLink)
    {
        parent::__construct();
    }

    public function params(): array
    {
        return $this->pagination->offsetParams();   // page a limit
    }

    public function outputs(): array
    {
        return [$this->pagination->offsetOutput($itemSchema)];
    }

    public function handle(array $params): ResponseInterface
    {
        $page = $this->pagination->offsetFromParams($params);
        $items = $repository->find(limit: $page->limit, offset: $page->offset());

        return $this->pagination->offsetResponse($items, $page, total: $repository->count(), links: $this->paginationLinks($this->apiLink));
    }
}
```

`GET /api/v1/products?page=2&limit=20` odpovie:

```json
{
  "data": [{"id": 21, "name": "Product 21"}],
  "meta": {"limit": 20, "total": 134, "page": 2, "pages": 7},
  "links": {
    "first": "https://example.com/api/v1/products?page=1&limit=20",
    "prev": "https://example.com/api/v1/products?page=1&limit=20",
    "next": "https://example.com/api/v1/products?page=3&limit=20",
    "last": "https://example.com/api/v1/products?page=7&limit=20"
  }
}
```

Na prvej stránke chýba `prev` a na poslednej `next`. Stránka za koncom odpovie prázdnym zoznamom s odkazom `prev` na poslednú stránku.

Bez `PaginationConfig` je to statické volanie s limitmi ako argumentmi: `OffsetPagination::params(defaultLimit: 20, maxLimit: 100)`, `OffsetPagination::fromParams($params, 20, 100)` a `PaginatedResponse::offset($items, $page, $total, $links)`.

## Stránkovanie kurzorom

Kurzor hovorí, kde začína ďalšia stránka, napríklad id poslednej položky. Je to ľubovoľná hodnota JSON. API ho podpíše pomocou HMAC-SHA256 a klient ho pošle späť bez zmeny, takže je nepriehľadný a nedá sa zmeniť:

```php
public function params(): array
{
    return $this->pagination->cursorParams();   // cursor a limit
}

public function handle(array $params): ResponseInterface
{
    $page = $this->pagination->cursorFromParams($params);
    $afterId = is_int($page->cursor) ? $page->cursor : 0;   // null na prvej stránke, skontrolujte typ kurzora
    $items = $repository->findAfter($afterId, $page->limit + 1);

    $hasMore = count($items) > $page->limit;
    $items = array_slice($items, 0, $page->limit);

    return $this->pagination->cursorResponse(
        $items,
        $page,
        nextCursor: $hasMore ? end($items)->id : null,      // null: ďalšia stránka nie je
        prevCursor: null,
        links: $this->paginationLinks($this->apiLink),
    );
}
```

```json
{
  "data": [{"id": 6}],
  "meta": {"limit": 5, "next_cursor": "MTA.Qn3hV1...", "prev_cursor": null},
  "links": {
    "first": "https://example.com/api/v1/events?limit=5",
    "next": "https://example.com/api/v1/events?cursor=MTA.Qn3hV1...&limit=5"
  }
}
```

Kurzor sa prenáša v tvare `base64url(json).base64url(hmac)`. Podpis sa overí skôr, ako sa prečíta obsah. Kurzor, ktorý sa zmenil, je podpísaný iným tajomstvom, je dlhší ako 2048 znakov alebo nie je reťazec, sa odmietne. Zmena tajomstva zneplatní všetky kurzory v obehu, takže klienti začnú znova od prvej stránky.

Podpis pokrýva len hodnotu, nie endpoint. Dva endpointy s rovnakým tajomstvom prijmú kurzory toho druhého, preto handler kontroluje typ hodnoty, ktorú číta, ako to robí ukážka cez `is_int()`. Príliš dlhá alebo príliš zanorená hodnota (2048 znakov, 15 úrovní) sa nepodpíše: `encode()` vyhodí `LogicException`, keď váš kód takýto kurzor vytvorí, preto do neho dajte krátky kľúč poslednej položky, nie celú položku.

## Zlé hodnoty odpovedajú 400

`fromParams()` a `fromValues()` vyhodia `InvalidPaginationException` pre stránku alebo limit, ktorý nie je celé číslo od 1, limit nad `maxLimit` a kurzor, ktorý nie je platný. `ApiPresenter` na ňu odpovie `400` s názvom parametra v chybe, v rovnakom formáte ako ostatné chyby vstupu:

```json
{"status": "error", "message": "wrong input", "detail": {"limit": ["limit must be at most 100."]}}
```

Chýbajúca hodnota použije predvolenú. Parametre z `params()` zámerne nemajú typ hodnoty: hodnota ako `page=abc` sa dostane do `fromParams()` a tam sa odmietne, kým parameter `INTEGER` by ju zmenil na `null`.

## Hlavička Link

Odpoveď vytvorená s odkazmi pošle hlavičku `Link` podľa [RFC 8288](https://www.rfc-editor.org/rfc/rfc8288) s rovnakými URL ako `links`:

```http
Link: <https://example.com/api/v1/products?page=1&limit=20>; rel="first", <https://example.com/api/v1/products?page=1&limit=20>; rel="prev", <https://example.com/api/v1/products?page=3&limit=20>; rel="next", <https://example.com/api/v1/products?page=7&limit=20>; rel="last"
```

`BaseHandler::paginationLinks($apiLink, $query)` vytvorí URL pomocou [`ApiLink`](/sk/guide/links) z endpointu handlera. Ostatné parametre query požiadavky, napríklad filter, odovzdajte ako `$query`, aby ich každý odkaz zachoval. Bez odkazov odpoveď nemá kľúč `links` ani hlavičku. Stránky s kurzorom majú `first`, `prev` a `next`.

## OpenAPI

Parametre sú `GetInputParam` so schémou OpenAPI, takže [špecifikácia](/sk/guide/openapi) ukáže `page` (celé číslo od 1, predvolene 1), `limit` (celé číslo od 1 do `maxLimit`, predvolene `defaultLimit`) alebo `cursor` (reťazec). `offsetOutput()` a `cursorOutput()` vrátia `PaginatedOutput`: odpoveď `200` s obalom okolo schémy položky, ktorú zadáte, pod nastavenými názvami kľúčov a zdokumentovanou hlavičkou `Link`. Odpoveď sa podľa neho aj kontroluje, ako každý iný [výstup](/sk/guide/outputs).

## Typovaný vstup

Handler s [typovaným vstupným DTO](/sk/guide/typed-input) deklaruje parametre ako vlastnosti a hodnoty odovzdá do `offsetFromValues()` alebo `cursorFromValues()`, ktoré použijú rovnaké limity a vyhodia rovnakú výnimku:

```php
final readonly class EventListInput
{
    public function __construct(
        #[Query] public ?string $cursor = null,
        #[Query] #[Range(min: 1)] public ?int $limit = null,
    ) {
    }
}

public function handleDto(EventListInput $input): ResponseInterface
{
    $page = $this->pagination->cursorFromValues($input->cursor, $input->limit);
    // ...
}
```

Hodnota `null` je predvolená, takže vlastnosť môže byť `?int` bez vlastnej predvolenej hodnoty. Maximum pochádza z `maxLimit` a `fromValues()` naň odpovie `400`; na DTO deklarujte len dolnú hranicu.

## Kde to uvidíte

[Príklad stránkovania](/sk/examples/pagination) spúšťa oba druhy, vrátane zmeneného kurzora, hlavičky `Link` a špecifikácie OpenAPI.
