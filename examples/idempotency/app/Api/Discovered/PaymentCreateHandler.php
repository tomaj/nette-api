<?php

declare(strict_types=1);

namespace App\Api\Discovered;

use App\Model\Ledger;
use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * A payment must never run twice, so its endpoint refuses a request without the Idempotency-Key header with 400.
 */
#[Post(1, 'payments')]
#[Idempotent(required: true)]
final class PaymentCreateHandler extends BaseHandler
{
    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Pay an order';
    }

    public function params(): array
    {
        return [
            (new PostInputParam('order'))->setRequired(),
            (new PostInputParam('amount'))->setRequired(),
        ];
    }

    public function outputs(): array
    {
        return [
            new JsonOutput(201, '{"type": "object", "required": ["payment", "order", "amount"], "properties": {"payment": {"type": "integer"}, "order": {"type": "string"}, "amount": {"type": "string"}}}', 'The payment'),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        // the payment gateway takes its time; a second request with the same key gets 409 meanwhile
        usleep(1_500_000);
        $payment = $this->ledger->add('payments', ['order' => $params['order'], 'amount' => $params['amount']]);

        return new JsonApiResponse(201, ['payment' => $payment, 'order' => $params['order'], 'amount' => $params['amount']]);
    }
}
