<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\DeprecatedBadDate;

use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Get(1, 'users')]
#[DeprecatedEndpoint(since: '2026-11-01', sunset: '2026-10-01')]
final class Handler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
