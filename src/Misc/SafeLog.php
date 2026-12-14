<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Misc;

use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Logs without failing: Tracy without a log directory or a broken logger must not turn a warning into a 500.
 *
 * @internal
 */
final class SafeLog
{
    public static function write(string|\Throwable $value, string $level, ?ILogger $logger = null): void
    {
        try {
            $logger !== null ? $logger->log($value, $level) : Debugger::log($value, $level);
        } catch (\Throwable $logError) {
            error_log(($value instanceof \Throwable ? $value->getMessage() : $value) . ' (the logger failed: ' . $logError->getMessage() . ')');
        }
    }
}
