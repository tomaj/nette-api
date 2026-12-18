<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\Application\Request;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\Presenters\ApiPresenter;

/**
 * Issue 202: api: caching: {defaultCacheControl, autoETag}, both off unless the project sets them
 */
final class CachingExtensionTest extends TestCase
{
    public function testWithoutTheSectionNothingIsSet(): void
    {
        $config = ContainerFactory::create('api:')->getByType(CachingConfig::class);

        $this->assertNull($config->defaultCacheControl);
        $this->assertFalse($config->autoETag);
    }

    public function testTheSectionIsReadFromNeon(): void
    {
        $config = ContainerFactory::create("api:\n    caching: {defaultCacheControl: 'private, max-age=60', autoETag: true}")->getByType(CachingConfig::class);

        $this->assertSame('private, max-age=60', (string) $config->defaultCacheControl);
        $this->assertTrue($config->autoETag);
    }

    #[DataProvider('oneSetting')]
    #[RequiresFunction('xdebug_get_headers')]
    public function testThePresenterOfTheContainerAppliesEachSetting(string $setting, string $header): void
    {
        $container = ContainerFactory::create(<<<NEON
            api:
                outputConfigurator: debugger
                caching: {{$setting}}
                endpoints:
                    - {method: GET, version: 1, package: hello, handler: Tomaj\NetteApi\Test\DI\Fixtures\GreetingHandler('Hi')}
            NEON);
        $presenter = $container->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);

        header_remove();
        $response = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'hello', 'apiAction' => null]));
        $sent = xdebug_get_headers();
        header_remove();

        $this->assertSame(200, $response->getCode());
        $this->assertContains($header, $sent);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function oneSetting(): iterable
    {
        yield 'automatic ETag' => ['autoETag: true', 'ETag: "' . hash('sha256', '{"message":"Hi"}') . '"'];
        yield 'default Cache-Control' => ['defaultCacheControl: no-store', 'Cache-Control: no-store'];
        yield 'both' => ['defaultCacheControl: no-store, autoETag: true', 'Cache-Control: no-store'];
    }

    #[RequiresFunction('xdebug_get_headers')]
    public function testTheSectionAppliesAlsoWhenTheProjectHasACachingConfigServiceOfItsOwn(): void
    {
        $container = ContainerFactory::create(<<<NEON
            services:
                - Tomaj\NetteApi\Caching\CachingConfig('public')
            api:
                outputConfigurator: debugger
                caching: {defaultCacheControl: no-store}
                endpoints:
                    - {method: GET, version: 1, package: hello, handler: Tomaj\NetteApi\Test\DI\Fixtures\GreetingHandler('Hi')}
            NEON);
        $presenter = $container->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);

        header_remove();
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'hello', 'apiAction' => null]));
        $sent = xdebug_get_headers();
        header_remove();

        $this->assertContains('Cache-Control: no-store', $sent);
    }

    public function testAMistakeInTheDefaultFailsTheCompilationWithAHint(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.caching.defaultCacheControl: 'no store' is not a Cache-Control value. Write directives separated by commas, for example 'no-store' or 'private, max-age=60'. Example: caching: {defaultCacheControl: no-store}.");

        ContainerFactory::compile("api:\n    caching: {defaultCacheControl: no store}");
    }
}
