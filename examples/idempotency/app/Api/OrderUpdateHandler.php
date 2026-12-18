<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Params\JsonInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class OrderUpdateHandler extends BaseHandler
{
    private const string SCHEMA = '{"type": "object", "required": ["id", "add"], "additionalProperties": false, "properties": {"id": {"type": "integer"}, "add": {"type": "integer", "minimum": 1}}}';

    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Add pieces to an order';
    }

    public function params(): array
    {
        return [
            (new JsonInputParam('change', self::SCHEMA))->setRequired()->addExample('default', ['id' => 1, 'add' => 3]),
        ];
    }

    public function outputs(): array
    {
        return [
            new JsonOutput(200, '{"type": "object", "required": ["id", "item", "quantity"], "properties": {"id": {"type": "integer"}, "item": {"type": "string"}, "quantity": {"type": "integer"}}}', 'The order with the added pieces'),
            new JsonOutput(404, '{"type": "object", "required": ["status", "message"], "properties": {"status": {"type": "string"}, "message": {"type": "string"}}}', 'No such order'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        ['id' => $id, 'add' => $add] = $params['change'];
        $order = $this->ledger->find('orders', $id);
        if ($order === null) {
            // a 4xx of the handler is kept like a success: the same request would get the same answer
            return new JsonApiResponse(404, ['status' => 'error', 'message' => "Order $id does not exist"]);
        }

        // adding twice would be wrong, which is why the client sends an Idempotency-Key
        $order['quantity'] += $add;
        $this->ledger->replace('orders', $id, $order);
        $this->ledger->add('updates', ['order' => $id, 'add' => $add]);

        return new JsonApiResponse(200, ['id' => $id] + $order);
    }
}
