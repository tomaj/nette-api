<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\Deprecated;

use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Get(1, 'users')]
#[Post(1, 'users', 'create')]
#[DeprecatedEndpoint(since: '2026-11-01', sunset: '2027-06-30', link: 'https://api.example.com/docs/migrate-v2', replacement: 'GET /v2/users')]
final class UsersV1Handler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
