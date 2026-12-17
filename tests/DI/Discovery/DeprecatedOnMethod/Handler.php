<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\DeprecatedOnMethod;

use Tomaj\NetteApi\Attribute\DeprecatedEndpoint;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Get(1, 'users')]
final class Handler extends BaseHandler
{
    #[DeprecatedEndpoint(since: '2026-11-01')]
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
