<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Caching\CachingConfig;

/**
 * Issue 202: api: caching: {defaultCacheControl, autoETag}, both off unless the project sets them
 */
final class CachingExtensionTest extends TestCase
{
    public function testWithoutTheSectionNothingIsSetAndThePresenterIsNotToldAbout(): void
    {
        $container = ContainerFactory::create('api:');
        $config = $container->getByType(CachingConfig::class);

        $this->assertNull($config->defaultCacheControl);
        $this->assertFalse($config->autoETag);
        $this->assertStringNotContainsStringIgnoringCase('setCaching', $this->presenterSetup('api:'));
    }

    public function testTheSectionIsReadFromNeon(): void
    {
        $config = ContainerFactory::create("api:\n    caching: {defaultCacheControl: 'private, max-age=60', autoETag: true}")->getByType(CachingConfig::class);

        $this->assertSame('private, max-age=60', (string) $config->defaultCacheControl);
        $this->assertTrue($config->autoETag);
    }

    #[DataProvider('oneSetting')]
    public function testOneSettingIsEnoughForThePresenterToGetTheConfig(string $setting): void
    {
        $this->assertStringContainsString('setCaching', $this->presenterSetup("api:\n    caching: {" . $setting . '}'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oneSetting(): iterable
    {
        yield 'default' => ['defaultCacheControl: no-store'];
        yield 'automatic ETag' => ['autoETag: true'];
    }

    public function testAMistakeInTheDefaultFailsTheCompilationWithAHint(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.caching.defaultCacheControl: 'no store' is not a Cache-Control value. Write directives separated by commas, for example 'no-store' or 'private, max-age=60'. Example: caching: {defaultCacheControl: no-store}.");

        ContainerFactory::compile("api:\n    caching: {defaultCacheControl: no store}");
    }

    /** the compiled code that sets up the presenter */
    private function presenterSetup(string $neon): string
    {
        return ContainerFactory::compile($neon);
    }
}
