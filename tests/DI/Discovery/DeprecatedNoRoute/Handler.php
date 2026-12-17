<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\DeprecatedNoRoute;

use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[DeprecatedEndpoint(since: '2026-11-01')]
final class Handler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
