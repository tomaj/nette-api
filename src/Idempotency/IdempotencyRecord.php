<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency;

/**
 * What a storage keeps under an idempotency key
 */
final readonly class IdempotencyRecord
{
    /**
     * @param string $fingerprint the hash of the payload of the first request
     * @param StoredResponse|null $response null while the first request still runs
     */
    public function __construct(
        public string $fingerprint,
        public ?StoredResponse $response = null,
    ) {
    }
}
