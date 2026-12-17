<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency;

/**
 * The response of the first request with an idempotency key, as it is kept and sent again to a repeated request
 */
final readonly class StoredResponse
{
    /**
     * @param array<string, list<string>> $headers by the header name as the response sent it
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }
}
