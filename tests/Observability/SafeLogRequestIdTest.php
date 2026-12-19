<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability;

use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Misc\SafeLog;
use Tomaj\NetteApi\Observability\CurrentRequestId;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Issue #204: while a request runs, what Nette API writes to the Tracy log names the request
 */
#[RequiresMethod(Debugger::class, 'log')]
final class SafeLogRequestIdTest extends TestCase
{
    private ?ILogger $previous = null;

    private ILogger $tracy;

    protected function setUp(): void
    {
        $this->previous = Debugger::getLogger();
        $this->tracy = new class implements ILogger {
            /** @var list<array{mixed, mixed}> */
            public array $logged = [];

            #[\Override]
            public function log(mixed $value, string $level = self::INFO): mixed
            {
                $this->logged[] = [$value, $level];
                return null;
            }
        };
        Debugger::setLogger($this->tracy);
    }

    protected function tearDown(): void
    {
        CurrentRequestId::set(null);
        Debugger::setLogger($this->previous);
    }

    public function testATextNamesTheRequest(): void
    {
        CurrentRequestId::set('id-7');

        SafeLog::tracy('the cache is cold', ILogger::WARNING);

        $this->assertSame([['[request id-7] the cache is cold', ILogger::WARNING]], $this->tracy->logged);
    }

    public function testATextOutsideARequestIsLoggedAsItIs(): void
    {
        SafeLog::tracy('the cache is cold', ILogger::WARNING);

        $this->assertSame([['the cache is cold', ILogger::WARNING]], $this->tracy->logged);
    }

    public function testAnExceptionIsFollowedByALineThatNamesTheRequest(): void
    {
        CurrentRequestId::set('id-7');
        $error = new \RuntimeException('database is down');

        SafeLog::tracy($error, ILogger::EXCEPTION);

        $this->assertSame([[$error, ILogger::EXCEPTION], ['[request id-7] RuntimeException: database is down', ILogger::EXCEPTION]], $this->tracy->logged);
    }

    public function testAnObjectThatIsNotTextIsExported(): void
    {
        CurrentRequestId::set('id-7');

        SafeLog::tracy(['a' => 1], ILogger::INFO);

        $this->assertSame([["[request id-7] array (\n  'a' => 1,\n)", ILogger::INFO]], $this->tracy->logged);
    }
}
