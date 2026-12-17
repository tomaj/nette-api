<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * No rules, only the token. The handler still gets the identity of the token.
 */
#[Get(1, 'me')]
final class MeHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'Tell who the token belongs to';
    }

    public function handle(array $params): ResponseInterface
    {
        $identity = $this->getSecurityIdentity();
        return new JsonApiResponse(200, [
            'id' => $identity?->getId(),
            'roles' => $identity?->getRoles(),
            'name' => $identity?->getData()['name'] ?? null,
        ]);
    }
}
