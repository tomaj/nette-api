<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers with the number of times it ran, so a test sees whether a request ran it again
 */
final class CountingHandler extends BaseHandler
{
    public static int $runs = 0;

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(201, ['run' => ++self::$runs]);
    }
}
