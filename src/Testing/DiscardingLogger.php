<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Tracy\ILogger;

/**
 * For a test suite without a log directory: nothing is written, the failure message of the response shows the exception
 *
 * @internal
 */
final class DiscardingLogger implements ILogger
{
    #[\Override]
    public function log(mixed $value, string $level = self::INFO): void
    {
    }
}
