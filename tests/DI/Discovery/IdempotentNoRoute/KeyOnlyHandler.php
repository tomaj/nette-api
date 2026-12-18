<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\IdempotentNoRoute;

use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Idempotent]
final class KeyOnlyHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
