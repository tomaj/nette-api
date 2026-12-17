<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * The ACL decides: every role that may view an article gets in, also the ones that inherit it.
 */
#[Get(1, 'articles')]
#[Authorize(resource: 'article', privilege: 'view')]
final class ArticlesListHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'List the articles';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['articles' => [['id' => 1, 'title' => 'Roles and ACL on endpoints']]]);
    }
}
