<?php

declare(strict_types=1);

namespace App\Api;

use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Attribute\Get;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * A role rule asks for the role itself: the caller's identity has to list admin, the ACL is not asked.
 */
#[Get(1, 'reports')]
#[Authorize(role: 'admin')]
final class ReportHandler extends BaseHandler
{
    public function summary(): string
    {
        return 'Read the report of the newsroom';
    }

    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['articles' => 1, 'readers' => 1280]);
    }
}
