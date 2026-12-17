<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security\Handlers;

use Tomaj\NetteApi\Attribute\Authorization;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Get(1, 'archive')]
#[Authorization('bearer')]
#[Authorize(resource: 'article', privilege: 'view')]
final class ArchiveHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['status' => 'archive']);
    }
}
