<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security\Handlers;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class RuleOnMethodHandler extends BaseHandler
{
    #[\Override]
    #[Authorize(role: 'admin')]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['status' => 'open']);
    }
}
