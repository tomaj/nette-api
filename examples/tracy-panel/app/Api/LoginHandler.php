<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class LoginHandler extends BaseHandler
{
    public function params(): array
    {
        return [
            (new PostInputParam('email'))->setRequired(),
            (new PostInputParam('password'))->setRequired(),
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        // the panel masks access_token in the response and the password of the request
        return new JsonApiResponse(200, ['email' => $params['email'], 'access_token' => 'demo-access-token']);
    }
}
