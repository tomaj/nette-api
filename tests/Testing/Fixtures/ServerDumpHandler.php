<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers with the superglobals, as code of a project that reads them sees them
 */
final class ServerDumpHandler extends BaseHandler
{
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        $server = [];
        foreach (['REQUEST_URI', 'QUERY_STRING', 'HTTP_X_STALE', 'CONTENT_TYPE', 'PHP_AUTH_USER'] as $key) {
            $server[$key] = $_SERVER[$key] ?? null;
        }

        return new JsonApiResponse(200, ['server' => $server, 'request' => $_REQUEST]);
    }
}
