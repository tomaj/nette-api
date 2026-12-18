<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\IdempotentOffWithOptions;

use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Post(1, 'off', 'create')]
#[Idempotent(false, ttl: 60)]
final class OffHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
