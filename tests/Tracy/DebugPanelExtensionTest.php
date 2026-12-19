<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Tracy;

use Tracy\Debugger;
use PHPUnit\Framework\Attributes\RequiresMethod;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Test\DI\ContainerFactory;
use Tomaj\NetteApi\Tracy\ApiPanel;

/**
 * Issue 207: api.debug turns the Tracy panel on and sets how much of a body it shows
 */
#[RequiresMethod(Debugger::class, 'log')]
final class DebugPanelExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function switches(): iterable
    {
        yield 'no debugMode parameter' => ['api:', false];
        yield 'debug mode' => ["parameters:\n    debugMode: true\napi:", true];
        yield 'production' => ["parameters:\n    debugMode: false\napi:", false];
        yield 'turned off in debug mode' => ["parameters:\n    debugMode: true\napi:\n    debug:\n        panel: false", false];
        yield 'turned on' => ["api:\n    debug:\n        panel: true", true];
    }

    #[DataProvider('switches')]
    public function testThePanelFollowsDebugModeUnlessSet(string $neon, bool $on): void
    {
        $panel = $this->panelOf($neon);

        $this->assertSame($on, $panel instanceof ApiPanel);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function sizes(): iterable
    {
        yield 'default' => ['', 4096];
        yield 'bytes' => ['bodyPreview: 100', 100];
        yield 'none' => ['bodyPreview: 0', 0];
        yield 'bytes as text' => ['bodyPreview: "12"', 12];
        yield 'with a unit of bytes' => ['bodyPreview: 12 B', 12];
        yield 'kilobytes' => ['bodyPreview: 4 kB', 4096];
        yield 'kilobytes without a space' => ['bodyPreview: 2KB', 2048];
        yield 'megabytes' => ['bodyPreview: 3 MB', 3145728];
        yield 'spaces around' => ['bodyPreview: " 1 kB "', 1024];
    }

    #[DataProvider('sizes')]
    public function testTheBodyPreviewSize(string $option, int $bytes): void
    {
        $panel = $this->panelOf("api:\n    debug:\n        panel: true\n        " . $option);

        $this->assertInstanceOf(ApiPanel::class, $panel);
        $this->assertSame($bytes, new ReflectionProperty($panel, 'bodyPreview')->getValue($panel));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notSizes(): iterable
    {
        yield 'a word' => ['lots'];
        yield 'a fraction' => ['1.5 kB'];
        yield 'text before' => ['about 4 kB'];
        yield 'text after' => ['4 kB or so'];
    }

    #[DataProvider('notSizes')]
    public function testAnotherBodyPreviewIsRefused(string $size): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.debug.bodyPreview '$size' is not a size.");

        ContainerFactory::compile("api:\n    debug:\n        bodyPreview: '$size'");
    }

    public function testANegativeBodyPreviewIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('bodyPreview');

        ContainerFactory::compile("api:\n    debug:\n        bodyPreview: -1");
    }

    private function panelOf(string $neon): ?object
    {
        $presenter = ContainerFactory::create($neon)->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);

        $panel = new ReflectionProperty($presenter, 'debugPanel')->getValue($presenter);
        $this->assertTrue($panel === null || is_object($panel));

        return $panel;
    }
}
