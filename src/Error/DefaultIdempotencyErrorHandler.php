<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Error;

use Nette\Http\Response;
use Tomaj\NetteApi\Response\JsonApiResponse;

/**
 * The idempotency errors in the legacy format {"status": "error", "message": ...}: for DefaultErrorHandler and for an own
 * error handler that does not implement IdempotencyErrorHandlerInterface.
 */
final readonly class DefaultIdempotencyErrorHandler implements IdempotencyErrorHandlerInterface
{
    public const string CONFLICT = 'A request with this Idempotency-Key is still being processed.';

    public const string MISMATCH = 'This Idempotency-Key was already used with a different request.';

    /**
     * The handler itself when it answers the idempotency errors, otherwise the legacy format
     */
    public static function of(ErrorHandlerInterface $handler): IdempotencyErrorHandlerInterface
    {
        return $handler instanceof IdempotencyErrorHandlerInterface ? $handler : new self();
    }

    #[\Override]
    public function handleIdempotencyConflict(): JsonApiResponse
    {
        return new JsonApiResponse(Response::S409_Conflict, ['status' => 'error', 'message' => self::CONFLICT]);
    }

    #[\Override]
    public function handleIdempotencyMismatch(): JsonApiResponse
    {
        return new JsonApiResponse(Response::S422_UnprocessableEntity, ['status' => 'error', 'message' => self::MISMATCH]);
    }
}
