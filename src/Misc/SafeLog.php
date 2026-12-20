<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Misc;

use Tracy\Logger;
use Tomaj\NetteApi\Observability\CurrentRequestId;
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
            $logger !== null ? $logger->log(is_string($value) ? self::prefix() . $value : $value, $level) : self::tracy($value, $level);
        } catch (\Throwable $logError) {
            error_log(self::prefix() . $context . ($value instanceof \Throwable ? $value->getMessage() : $value) . ' (the logger failed: ' . $logError->getMessage() . ')');
        }
    }

    /**
     * Debugger::log() when Tracy is installed, error_log() otherwise. While ApiPresenter runs a request, the entry names its ID.
     */
    public static function tracy(mixed $value, string $level): void
    {
        $requestId = CurrentRequestId::get();
        $prefix = self::prefix();
        if (class_exists(Debugger::class)) {
            if ($requestId === null) {
                Debugger::log($value, $level);
            } elseif ($value instanceof \Throwable) {
                $file = Debugger::log($value, $level);
                // Tracy writes an exception to a file of its own that names no request, so this line is what links the two;
                // another logger (Sentry, Monolog) would get a second event of a message that is unique per request
                if (Debugger::getLogger() instanceof Logger) {
                    Debugger::log($prefix . $value::class . ': ' . $value->getMessage() . (is_string($file) ? ' (' . basename($file) . ')' : ''), $level);
                }
            } else {
                Debugger::log($prefix . self::text($value), $level);
            }
            return;
        }

        // error_log() stops at a NUL byte, which the name of an anonymous class has
        error_log($level . ': ' . $prefix . str_replace("\0", '', self::text($value)));
    }

    /**
     * "[request ID] " while a request runs, otherwise nothing
     */
    private static function prefix(): string
    {
        $requestId = CurrentRequestId::get();
        return $requestId === null ? '' : '[request ' . $requestId . '] ';
    }

    /**
     * A Throwable as a string has its trace, which is all the project gets without Tracy
     */
    private static function text(mixed $value): string
    {
        return (string) (is_string($value) || $value instanceof \Stringable ? $value : var_export($value, true));
    }
}
