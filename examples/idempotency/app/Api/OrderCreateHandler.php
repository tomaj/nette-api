<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Params\JsonInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Knows nothing about the Idempotency-Key: a repeated request does not get here, the kept response is sent instead.
 */
final class OrderCreateHandler extends BaseHandler
{
    private const string SCHEMA = '{"type": "object", "required": ["item", "quantity"], "additionalProperties": false, "properties": {"item": {"type": "string"}, "quantity": {"type": "integer", "minimum": 1}}}';

    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Create an order';
    }

    public function params(): array
    {
        return [
            (new JsonInputParam('order', self::SCHEMA))->setRequired()->addExample('default', ['item' => 'book', 'quantity' => 2]),
        ];
    }

    public function outputs(): array
    {
        return [
            new JsonOutput(201, '{"type": "object", "required": ["id", "item", "quantity"], "properties": {"id": {"type": "integer"}, "item": {"type": "string"}, "quantity": {"type": "integer"}}}', 'The new order'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $order = $params['order'];
        $id = $this->ledger->add('orders', $order);

        return new JsonApiResponse(201, ['id' => $id] + $order);
    }
}
