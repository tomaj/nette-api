<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency;

/**
 * Keeps the responses of the requests sent with an Idempotency-Key header.
 * Implementations: NetteCacheIdempotencyStorage, RedisIdempotencyStorage and InMemoryIdempotencyStorage.
 */
interface IdempotencyStorageInterface
{
    /**
     * Takes the key for the first request in one atomic step: of two requests that come with the same key at the same moment,
     * only one gets null.
     *
     * @param string $key the idempotency key in its scope: a hash of the identity, the method, the path and the key of the client
     * @param string $fingerprint the hash of the payload of the request, kept with the key
     * @param string $token names the request that takes the key, only that request can save() or release() it
     * @param int $lockTtl seconds after which a key whose request never finished is free again
     * @return IdempotencyRecord|null null when the key was free and the request holds it now, otherwise what is kept under the key
     * @throws IdempotencyStorageException when the storage is not available
     */
    public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord;

    /**
     * Keeps the response of the request that holds the key for $ttl seconds.
     * Does nothing when the key is not held by $token any more, for example because the request ran longer than its lock.
     *
     * @throws IdempotencyStorageException when the storage is not available
     */
    public function save(string $key, string $token, StoredResponse $response, int $ttl): void;

    /**
     * Frees the key held by $token, so the next request with the key runs the handler again.
     * Does nothing when the key is not held by $token.
     *
     * @throws IdempotencyStorageException when the storage is not available
     */
    public function release(string $key, string $token): void;
}
