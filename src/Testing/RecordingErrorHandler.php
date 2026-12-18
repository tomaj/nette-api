<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Throwable;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Error\DefaultIdempotencyErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\GoneErrorHandlerInterface;
use Tomaj\NetteApi\Error\GoneResponse;
use Tomaj\NetteApi\Error\IdempotencyErrorHandlerInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers like the error handler of the application and remembers what it was given. The answer alone does not say
 * which field was wrong or which exception was thrown when the error details are off.
 *
 * @internal
 */
final class RecordingErrorHandler implements ErrorHandlerInterface, GoneErrorHandlerInterface, IdempotencyErrorHandlerInterface
{
    /** @var array<array-key, mixed> */
    private array $inputErrors = [];

    private ?Throwable $exception = null;

    public function __construct(private readonly ErrorHandlerInterface $errorHandler)
    {
    }

    /**
     * @return array<array-key, mixed> errors per param of a 400 answer
     */
    public function inputErrors(): array
    {
        return $this->inputErrors;
    }

    public function exception(): ?Throwable
    {
        return $this->exception;
    }

    public function errorHandler(): ErrorHandlerInterface
    {
        return $this->errorHandler;
    }

    #[\Override]
    public function handle(Throwable $exception, array $params): ResponseInterface
    {
        $this->exception = $exception;
        return $this->errorHandler->handle($exception, $params);
    }

    #[\Override]
    public function handleInputParams(array $errors): ResponseInterface
    {
        $this->inputErrors = $errors;
        return $this->errorHandler->handleInputParams($errors);
    }

    #[\Override]
    public function handleSchema(array $errors, array $params): ResponseInterface
    {
        $this->exception = new \UnexpectedValueException('The response matches no output of the handler: ' . json_encode($errors));
        return $this->errorHandler->handleSchema($errors, $params);
    }

    #[\Override]
    public function handleAuthorization(ApiAuthorizationInterface $auth, array $params): ResponseInterface
    {
        return $this->errorHandler->handleAuthorization($auth, $params);
    }

    #[\Override]
    public function handleForbidden(ApiAuthorizationInterface $auth, array $params): ResponseInterface
    {
        return $this->errorHandler->handleForbidden($auth, $params);
    }

    #[\Override]
    public function handleAuthorizationException(Throwable $exception, array $params): ResponseInterface
    {
        $this->exception = $exception;
        return $this->errorHandler->handleAuthorizationException($exception, $params);
    }

    #[\Override]
    public function handlePreconditionFailed(): ResponseInterface
    {
        return $this->errorHandler->handlePreconditionFailed();
    }

    #[\Override]
    public function handleNotFound(EndpointInterface $endpoint): ResponseInterface
    {
        return $this->errorHandler->handleNotFound($endpoint);
    }

    #[\Override]
    public function handleGone(EndpointInterface $endpoint): ResponseInterface
    {
        return GoneResponse::of($this->errorHandler, $endpoint);
    }

    #[\Override]
    public function handleIdempotencyConflict(): ResponseInterface
    {
        return DefaultIdempotencyErrorHandler::of($this->errorHandler)->handleIdempotencyConflict();
    }

    #[\Override]
    public function handleIdempotencyMismatch(): ResponseInterface
    {
        return DefaultIdempotencyErrorHandler::of($this->errorHandler)->handleIdempotencyMismatch();
    }

    #[\Override]
    public function handleRateLimit(RateLimitResponse $rateLimit): ResponseInterface
    {
        return $this->errorHandler->handleRateLimit($rateLimit);
    }

    #[\Override]
    public function handleUnsupportedMediaType(string $detail): ResponseInterface
    {
        return $this->errorHandler->handleUnsupportedMediaType($detail);
    }
}
