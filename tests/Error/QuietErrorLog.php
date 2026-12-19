<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Error;

use Tracy\Debugger;

/**
 * For tests which make the library log but assert nothing about the log: without tracy/tracy it goes to error_log, which
 * is stderr when PHP has no log set, and PHPUnit reads that as an error of an isolated test
 */
trait QuietErrorLog
{
    private ?string $errorLog = null;

    private string $previousErrorLog = '';

    protected function setUp(): void
    {
        if (!class_exists(Debugger::class)) {
            $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'nette-api-log-');
            $this->previousErrorLog = (string) ini_set('error_log', $this->errorLog);
        }
    }

    protected function tearDown(): void
    {
        if ($this->errorLog !== null) {
            ini_set('error_log', $this->previousErrorLog);
            unlink($this->errorLog);
        }
    }
}
