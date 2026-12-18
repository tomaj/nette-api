<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\CookieInputParam;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Validation\InputType;

/**
 * Answers with what its params read
 */
final class RequestDumpHandler extends BaseHandler
{
    #[\Override]
    public function params(): array
    {
        return [
            new GetInputParam('page', InputType::INTEGER),
            new GetInputParam('tags')->setMulti(),
            new GetInputParam('search'),
            new PostInputParam('count', InputType::INTEGER),
            new CookieInputParam('session'),
        ];
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['params' => $params]);
    }
}
