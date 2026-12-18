<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\Idempotent;

use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Post(1, 'refunds', 'create')]
#[Idempotent(ttl: '1 hour', required: true)]
final class RefundsHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
