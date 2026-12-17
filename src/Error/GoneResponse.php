<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Error;

use Nette\Http\IResponse;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * The 410 answer of an error handler that words it, or a JSON error when the project's own handler has no handleGone()
 *
 * @internal
 */
final class GoneResponse
{
    public static function of(ErrorHandlerInterface $handler, EndpointInterface $endpoint): ResponseInterface
    {
        return $handler instanceof GoneErrorHandlerInterface
            ? $handler->handleGone($endpoint)
            : new JsonApiResponse(IResponse::S410_Gone, ['status' => 'error', 'message' => 'This api endpoint is gone']);
    }

    private function __construct()
    {
    }
}
