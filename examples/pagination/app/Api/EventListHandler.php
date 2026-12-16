<?php

declare(strict_types=1);

namespace App\Api;

use App\Api\Input\EventListInput;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Cursor pagination with a typed input DTO. The cursor holds the id the page starts after or ends before,
 * and the API signs it, so a client cannot make up one.
 */
#[Get(1, 'events')]
final class EventListHandler extends TypedHandler
{
    private const int TOTAL = 12;

    public function __construct(private readonly PaginationConfig $pagination, private readonly ApiLink $apiLink)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'List events with a cursor';
    }

    public function outputs(): array
    {
        return [
            $this->pagination->cursorOutput([
                'type' => 'object',
                'required' => ['id', 'title'],
                'properties' => ['id' => ['type' => 'integer'], 'title' => ['type' => 'string']],
            ]),
        ];
    }

    public function handleDto(EventListInput $input): ResponseInterface
    {
        // a limit out of bounds or a cursor that is not signed by this API throws, and ApiPresenter answers 400
        $pagination = $this->pagination->cursorFromValues($input->cursor, $input->limit);

        $cursor = $pagination->cursor;
        if (is_array($cursor) && isset($cursor['before']) && is_int($cursor['before'])) {
            $to = $cursor['before'] - 1;
            $from = max(1, $to - $pagination->limit + 1);
        } else {
            $from = is_array($cursor) && isset($cursor['after']) && is_int($cursor['after']) ? $cursor['after'] + 1 : 1;
            $to = min(self::TOTAL, $from + $pagination->limit - 1);
        }

        $items = [];
        for ($id = $from; $id <= $to; $id++) {
            $items[] = ['id' => $id, 'title' => "Event $id"];
        }

        return $this->pagination->cursorResponse(
            $items,
            $pagination,
            nextCursor: $to < self::TOTAL && $items !== [] ? ['after' => $to] : null,
            prevCursor: $from > 1 && $items !== [] ? ['before' => $from] : null,
            links: $this->paginationLinks($this->apiLink),
        );
    }
}
