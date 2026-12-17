<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security\Handlers;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Authorize(resource: 'article', privilege: 'edit')]
final class EditArticleHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['status' => 'edited']);
    }
}
