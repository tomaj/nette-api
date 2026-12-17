<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\IdempotentGet;

use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Post(1, 'reports', 'create')]
#[Get(1, 'reports')]
#[Idempotent]
final class ReportsHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
