<?php

declare(strict_types=1);

namespace App\Api;

use RuntimeException;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\ResponseInterface;

final class BrokenHandler extends BaseHandler
{
    public function params(): array
    {
        return [];
    }

    public function handle(array $params): ResponseInterface
    {
        throw new RuntimeException('The database is down');
    }
}
