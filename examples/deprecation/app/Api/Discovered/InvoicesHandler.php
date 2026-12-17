<?php

declare(strict_types=1);

namespace App\Api\Discovered;

use Tomaj\NetteApi\Attribute\Authorization;
use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Past its sunset date: with api.deprecation.gone it answers 410 and this code does not run
 */
#[Get(1, 'invoices')]
#[Authorization(false)]
#[DeprecatedEndpoint(since: '2020-01-01', sunset: '2021-06-30', replacement: 'GET /api/v2/orders')]
final class InvoicesHandler extends BaseHandler
{
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['invoices' => []]);
    }
}
