<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class OrdersHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'The orders of the customer';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['orders' => []]);
    }
}
