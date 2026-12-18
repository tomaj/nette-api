<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Misc;

use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Misc\SafeLog;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tracy\Debugger;

/**
 * Issue 207: tracy/tracy is only suggested, error_log() stands in for it only when it is not installed
 */
#[RequiresMethod(Debugger::class, 'log')]
final class SafeLogTest extends TestCase
{
    use LogDirectory;

    public function testWithTracyNothingGoesToErrorLog(): void
    {
        // set in the test itself, PHPUnit 12 points error_log elsewhere after setUp()
        $previous = (string) ini_set('error_log', $this->logDirectory . '/php.log');
        try {
            SafeLog::tracy('the cache is down', SafeLog::WARNING);
        } finally {
            ini_set('error_log', $previous);
        }

        $this->assertStringContainsString('the cache is down', $this->logged(SafeLog::WARNING));
        $this->assertFileDoesNotExist($this->logDirectory . '/php.log');
    }
}
