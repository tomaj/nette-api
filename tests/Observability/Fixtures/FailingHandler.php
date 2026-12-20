<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\ResponseInterface;

final class FailingHandler extends BaseHandler
{
    /**
     * @param array<string, mixed> $params
     */
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        throw new \RuntimeException('The database is down');
    }
}
