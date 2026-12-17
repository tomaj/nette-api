<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\Ledger;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class LedgerHandler extends BaseHandler
{
    public function __construct(private readonly Ledger $ledger)
    {
        parent::__construct();
    }

    public function summary(): string
    {
        return 'How many orders, updates, payments, quotes, shipments and notes were made';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, $this->ledger->counts() + ['orders' => 0, 'updates' => 0, 'payments' => 0, 'quotes' => 0, 'shipmentAttempts' => 0, 'shipments' => 0, 'notes' => 0]);
    }
}
