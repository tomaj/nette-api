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
    /**
     * @param string $context says in error_log what failed, error_log gets only the message of a Throwable, not its trace
     */
    public static function write(string|\Throwable $value, string $level, ?ILogger $logger = null, string $context = ''): void
    {
        try {
            $logger !== null ? $logger->log($value, $level) : Debugger::log($value, $level);
        } catch (\Throwable $logError) {
            error_log($context . ($value instanceof \Throwable ? $value->getMessage() : $value) . ' (the logger failed: ' . $logError->getMessage() . ')');
        }
    }
}
