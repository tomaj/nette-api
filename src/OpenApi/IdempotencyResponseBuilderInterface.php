<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

use Tomaj\NetteApi\Handlers\ApiHandlerInterface;

/**
 * A response builder that also describes what an endpoint with an Idempotency-Key answers. PathBuilder asks it for
 * every idempotent operation; a response builder without it leaves the responses of such an operation as build() made them.
 */
interface IdempotencyResponseBuilderInterface
{
    /**
     * Adds the 409 of a request that still runs, the 422 of a key used with another request, the 400 of a refused key
     * and the Idempotent-Replayed header of the responses that are kept.
     *
     * @param array<int, array<string, mixed>> $responses the responses of ResponseBuilderInterface::build()
     * @return array<int, array<string, mixed>>
     */
    public function buildIdempotency(array $responses, ApiHandlerInterface $handler): array;
}
