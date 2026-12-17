<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\JsonInputParam;
use Tomaj\NetteApi\Params\PutInputParam;
use Tomaj\NetteApi\Params\RawInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

final class BodyHandler extends BaseHandler
{
    public function __construct(private readonly string $kind)
    {
        parent::__construct();
    }

    #[\Override]
    public function params(): array
    {
        return [match ($this->kind) {
            'json' => new JsonInputParam('body', '{"type": "object"}'),
            'raw' => new RawInputParam('body'),
            default => new PutInputParam('name'),
        }];
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['params' => $params]);
    }
}
