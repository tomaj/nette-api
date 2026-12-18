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
    /** The values of the Tracy\ILogger levels, whose constants cannot be read without tracy/tracy */
    public const string ERROR = 'error';

    public const string EXCEPTION = 'exception';

    public const string WARNING = 'warning';

    /**
     * @param string $context says in error_log what failed, error_log gets only the message of a Throwable, not its trace
     */
    public static function write(string|\Throwable $value, string $level, ?ILogger $logger = null, string $context = ''): void
    {
        try {
            $logger !== null ? $logger->log($value, $level) : self::tracy($value, $level);
        } catch (\Throwable $logError) {
            error_log($context . ($value instanceof \Throwable ? $value->getMessage() : $value) . ' (the logger failed: ' . $logError->getMessage() . ')');
        }
    }

    /**
     * Debugger::log() when Tracy is installed, error_log() otherwise
     */
    public static function tracy(mixed $value, string $level): void
    {
        if (class_exists(Debugger::class)) {
            Debugger::log($value, $level);
            return;
        }
        // a Throwable as a string has its trace, which is all the project gets without Tracy
        $text = (string) (is_string($value) || $value instanceof \Stringable ? $value : var_export($value, true));
        // error_log() stops at a NUL byte, which the name of an anonymous class has
        error_log($level . ': ' . str_replace("\0", '', $text));
    }
}
