<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Idempotency;

/**
 * The storage is not available (Redis is down, the lock file cannot be written, ...) or it holds a record that cannot be read.
 * The request is then answered with 500 and the handler does not run: without the storage a repeated request would run twice.
 */
final class IdempotencyStorageException extends \RuntimeException
{
}
