<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security\Handlers;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class WhoAmIHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        $identity = $this->getSecurityIdentity();
        return new JsonApiResponse(200, ['id' => $identity?->getId(), 'roles' => $identity?->getRoles()]);
    }
}
