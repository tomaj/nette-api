<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

#[Post(1, 'articles', 'edit')]
#[Authorize(resource: 'article', privilege: 'edit')]
final class ArticleEditHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'Edit an article';
    }

    public function handle(array $params): ResponseInterface
    {
        // the rules passed, so the identity is always here
        $editor = $this->getSecurityIdentity()?->getData()['name'] ?? null;
        return new JsonApiResponse(200, ['status' => 'edited', 'by' => $editor]);
    }
}
