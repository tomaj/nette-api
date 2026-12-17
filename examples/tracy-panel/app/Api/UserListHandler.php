<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class UserListHandler extends BaseHandler
{
    public function params(): array
    {
        return [
            (new GetInputParam('role'))->setRequired()->setAvailableValues(['admin', 'editor']),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['role' => $params['role'], 'users' => [['id' => 1, 'name' => 'Ada']]]);
    }
}
