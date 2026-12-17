<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * No attributes: the endpoint and its rule are in config/common.neon.
 */
final class ArticleDeleteHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'Delete an article';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['status' => 'deleted']);
    }
}
