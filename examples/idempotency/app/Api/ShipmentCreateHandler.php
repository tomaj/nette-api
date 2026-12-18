<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * The first attempt to ship an order fails, like a carrier that is down for a moment.
 */
final class ShipmentCreateHandler extends BaseHandler
{
    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'Ship an order';
    }

    public function params(): array
    {
        return [
            (new PostInputParam('order'))->setRequired(),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $attempt = $this->ledger->add('shipmentAttempts', ['order' => $params['order']]);
        if ($attempt === 1) {
            // answered with 500, which is not kept: the key is free for the retry
            throw new \RuntimeException('The carrier does not answer');
        }

        $shipment = $this->ledger->add('shipments', ['order' => $params['order']]);

        return new JsonApiResponse(201, ['shipment' => $shipment, 'order' => $params['order'], 'attempt' => $attempt]);
    }
}
