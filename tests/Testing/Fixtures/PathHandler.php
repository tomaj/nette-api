<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\PathInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class PathHandler extends BaseHandler
{
    #[\Override]
    public function params(): array
    {
        return [new PathInputParam('id')];
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['id' => $params['id']]);
    }
}
