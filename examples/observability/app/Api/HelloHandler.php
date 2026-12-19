<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class HelloHandler extends BaseHandler
{
    public function params(): array
    {
        return [];
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['hello' => 'world']);
    }
}
