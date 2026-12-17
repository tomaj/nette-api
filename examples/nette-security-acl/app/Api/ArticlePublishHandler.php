<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Post;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Two rules, both must pass: the caller has the role editor itself and the ACL lets one of the roles publish.
 * The admin passes the second rule and not the first one.
 */
#[Post(1, 'articles', 'publish')]
#[Authorize(role: 'editor')]
#[Authorize(resource: 'article', privilege: 'publish')]
final class ArticlePublishHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'Publish an article';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['status' => 'published']);
    }
}
