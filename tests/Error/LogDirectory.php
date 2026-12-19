<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Error;

use Tracy\Logger;
use Tracy\Debugger;

/**
 * Points the log to a temporary directory and reads what was logged: the Tracy logger, or error_log when tracy/tracy
 * is not installed (issue 207)
 */
trait LogDirectory
{
    private string $logDirectory;

    private ?string $previousLogDirectory = null;

    private string $previousErrorLog = '';

    protected function setUp(): void
    {
        $this->logDirectory = sys_get_temp_dir() . '/nette-api-log-' . bin2hex(random_bytes(4));
        mkdir($this->logDirectory);
        if (class_exists(Debugger::class)) {
            $this->previousLogDirectory = Debugger::$logDirectory;
            Debugger::$logDirectory = $this->logDirectory;
            Debugger::setLogger(new Logger($this->logDirectory));
        } else {
            $this->previousErrorLog = (string) ini_set('error_log', $this->logDirectory . '/php.log');
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->logDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->logDirectory);
        if (class_exists(Debugger::class)) {
            Debugger::$logDirectory = $this->previousLogDirectory;
        } else {
            ini_set('error_log', $this->previousErrorLog);
        }
    }

    private function logged(string $level): string
    {
        if (class_exists(Debugger::class)) {
            $file = $this->logDirectory . '/' . $level . '.log';
            return is_file($file) ? (string) file_get_contents($file) : '';
        }
        $file = $this->logDirectory . '/php.log';
        $log = is_file($file) ? (string) file_get_contents($file) : '';
        return str_contains($log, "] $level: ") ? $log : '';
    }
}
