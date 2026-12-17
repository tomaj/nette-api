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
 * Still working: the sunset date is far away. It is not PHP's #[\Deprecated], which warns a developer who calls a function:
 * this attribute tells the clients of the HTTP API.
 */
#[Get(1, 'customers')]
#[Authorization(false)]
#[DeprecatedEndpoint(since: '2026-11-01', sunset: '2099-06-30', link: 'https://api.example.com/docs/migrate-v2', replacement: 'GET /api/v2/customers')]
final class CustomersHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'The customers, deprecated in favour of version 2';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['customers' => []]);
    }
}
