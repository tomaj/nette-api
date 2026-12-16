<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;

/**
 * A page of a list: the items, the numbers of the page and the links to the other pages, in the body
 * {"data": [...], "meta": {...}, "links": {...}} and in the Link header of RFC 8288.
 * The names of the three keys are configurable with PaginationKeys.
 */
final class PaginatedResponse extends JsonApiResponse
{
    /** The order of the rels in the header and in the body */
    private const array RELS = ['first', 'prev', 'next', 'last'];

    /**
     * @param array<string, string> $links the URL of every page that exists, by its rel
     * @param array<mixed> $payload
     */
    private function __construct(array $payload, private readonly array $links)
    {
        parent::__construct(200, $payload);
    }

    /**
     * @param list<mixed> $items the items of the page
     * @param int $total the number of items on all pages
     * @param PaginationLinks|null $links without it the response has no links and no Link header
     */
    public static function offset(array $items, OffsetPagination $pagination, int $total, ?PaginationLinks $links = null, PaginationKeys $keys = new PaginationKeys()): self
    {
        $pages = $pagination->pages($total);
        $urls = [];
        if ($links !== null) {
            $page = static fn (int $number): string => $links->url([OffsetPagination::PAGE => $number, OffsetPagination::LIMIT => $pagination->limit]);
            $urls = [
                'first' => $page(1),
                'prev' => $pagination->page > 1 ? $page(min($pagination->page - 1, $pages)) : null,
                'next' => $pagination->page < $pages ? $page($pagination->page + 1) : null,
                'last' => $page($pages),
            ];
        }

        return self::create($keys, $items, [
            'limit' => $pagination->limit,
            'total' => $total,
            'page' => $pagination->page,
            'pages' => $pages,
        ], $urls);
    }

    /**
     * @param list<mixed> $items the items of the page
     * @param mixed $nextCursor the value that starts the next page, for example the id of the last item, null when there is none
     * @param mixed $prevCursor the value that starts the previous page, null when there is none
     * @param PaginationLinks|null $links without it the response has no links and no Link header
     */
    public static function cursor(array $items, CursorPagination $pagination, mixed $nextCursor = null, mixed $prevCursor = null, ?PaginationLinks $links = null, PaginationKeys $keys = new PaginationKeys()): self
    {
        $next = $nextCursor === null ? null : $pagination->encode($nextCursor);
        $prev = $prevCursor === null ? null : $pagination->encode($prevCursor);
        $urls = [];
        if ($links !== null) {
            $page = static fn (?string $cursor): ?string => $cursor === null ? null : $links->url([CursorPagination::CURSOR => $cursor, CursorPagination::LIMIT => $pagination->limit]);
            $urls = [
                'first' => $links->url([CursorPagination::CURSOR => null, CursorPagination::LIMIT => $pagination->limit]),
                'prev' => $page($prev),
                'next' => $page($next),
            ];
        }

        return self::create($keys, $items, [
            'limit' => $pagination->limit,
            'next_cursor' => $next,
            'prev_cursor' => $prev,
        ], $urls);
    }

    /**
     * The URL of every page that exists, by its rel: first, prev, next, last
     *
     * @return array<string, string>
     */
    public function getLinks(): array
    {
        return $this->links;
    }

    /**
     * The value of the Link header, empty without links
     */
    public function linkHeader(): string
    {
        $parts = [];
        foreach ($this->links as $rel => $url) {
            $parts[] = sprintf('<%s>; rel="%s"', $url, $rel);
        }

        return implode(', ', $parts);
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        if ($this->links !== []) {
            $httpResponse->setHeader('Link', $this->linkHeader());
        }

        parent::send($httpRequest, $httpResponse);
    }

    /**
     * @param list<mixed> $items
     * @param array<string, mixed> $meta
     * @param array<string, string|null> $urls
     */
    private static function create(PaginationKeys $keys, array $items, array $meta, array $urls): self
    {
        $links = [];
        foreach (self::RELS as $rel) {
            if (($urls[$rel] ?? null) !== null) {
                $links[$rel] = $urls[$rel];
            }
        }

        $payload = [$keys->data => $items, $keys->meta => $meta];
        if ($links !== []) {
            $payload[$keys->links] = $links;
        }

        return new self($payload, $links);
    }
}
