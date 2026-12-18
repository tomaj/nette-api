<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Error;

use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * The error responses of an idempotent endpoint that have no method in ErrorHandlerInterface. Implement it in your own
 * error handler to answer them in your format; without it they are sent in the format of DefaultErrorHandler.
 * A missing or invalid Idempotency-Key header (400) is answered by ErrorHandlerInterface::handleInputParams().
 */
interface IdempotencyErrorHandlerInterface
{
    /**
     * The first request with the same Idempotency-Key is still running (409)
     */
    public function handleIdempotencyConflict(): ResponseInterface;

    /**
     * The Idempotency-Key was already used by a request with a different payload (422)
     */
    public function handleIdempotencyMismatch(): ResponseInterface;
}
