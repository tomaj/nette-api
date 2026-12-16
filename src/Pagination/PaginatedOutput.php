<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use Tomaj\NetteApi\Output\JsonOutput;

/**
 * The output of a handler that answers a PaginatedResponse. OpenAPI shows the wrapper around the item schema
 * and the Link header.
 */
final class PaginatedOutput extends JsonOutput
{
    /**
     * @param array<string, mixed>|string $itemSchema the JSON schema of one item, as an array or as JSON text
     */
    public static function offset(array|string $itemSchema, PaginationKeys $keys = new PaginationKeys(), string $description = 'A page of the list'): self
    {
        return self::wrapper($itemSchema, $keys, $description, [
            'limit' => ['type' => 'integer', 'minimum' => 1],
            'total' => ['type' => 'integer', 'minimum' => 0],
            'page' => ['type' => 'integer', 'minimum' => 1],
            'pages' => ['type' => 'integer', 'minimum' => 1],
        ], ['first', 'prev', 'next', 'last']);
    }

    /**
     * @param array<string, mixed>|string $itemSchema the JSON schema of one item, as an array or as JSON text
     */
    public static function cursor(array|string $itemSchema, PaginationKeys $keys = new PaginationKeys(), string $description = 'A page of the list'): self
    {
        return self::wrapper($itemSchema, $keys, $description, [
            'limit' => ['type' => 'integer', 'minimum' => 1],
            'next_cursor' => ['type' => ['string', 'null']],
            'prev_cursor' => ['type' => ['string', 'null']],
        ], ['first', 'prev', 'next']);
    }

    /**
     * @param array<string, mixed>|string $itemSchema
     * @param array<string, array<string, mixed>> $meta
     * @param list<string> $rels the links the response can have: a cursor list has no last page
     */
    private static function wrapper(array|string $itemSchema, PaginationKeys $keys, string $description, array $meta, array $rels): self
    {
        $item = is_string($itemSchema) ? json_decode($itemSchema, true, flags: JSON_THROW_ON_ERROR) : $itemSchema;
        $link = ['type' => 'string'];

        return new self(200, (string) json_encode([
            'type' => 'object',
            'required' => [$keys->data, $keys->meta],
            'properties' => [
                $keys->data => ['type' => 'array', 'items' => $item],
                $keys->meta => ['type' => 'object', 'required' => array_keys($meta), 'properties' => $meta],
                $keys->links => [
                    'type' => 'object',
                    'properties' => array_fill_keys($rels, $link),
                ],
            ],
        ], JSON_UNESCAPED_SLASHES), $description);
    }
}
