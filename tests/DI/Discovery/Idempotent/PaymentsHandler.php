<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Discovery\Idempotent;

use Tomaj\NetteApi\Attribute\Idempotent;
use Tomaj\NetteApi\Attribute\Patch;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Post(1, 'payments', 'create')]
#[Patch(1, 'payments', 'update')]
#[Idempotent]
final class PaymentsHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, []);
    }
}
