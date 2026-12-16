<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use PHPUnit\Framework\Attributes\DataProvider;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Middleware\ProblemDetailsMiddleware;
use Tomaj\NetteApi\Middleware\RateLimitMiddleware;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Test\DI\Fixtures\TagMiddleware;

/**
 * Issue 209: api.middlewares as a list (global) or with versions, and middlewares: on an endpoint.
 */
final class MiddlewaresExtensionTest extends TestCase
{
    private const string TAG = TagMiddleware::class;

    /**
     * @return list<string>
     */
    private static function tags(array $middlewares): array
    {
        return array_map(static fn (TagMiddleware $middleware): string => $middleware->tag, $middlewares);
    }

    public function testAListIsGlobalAndKeepsItsOrder(): void
    {
        $container = ContainerFactory::create("api:\n    middlewares:\n        - " . self::TAG . "('a')\n        - " . self::TAG . "('b')\n");

        $presenter = $container->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);
        $this->assertSame(['a', 'b'], self::tags(new ReflectionProperty($presenter, 'middlewares')->getValue($presenter)));
    }

    public function testGlobalVersionAndEndpointMiddlewaresReachTheirPlaces(): void
    {
        $container = ContainerFactory::create(<<<NEON
            services:
                shared: Tomaj\NetteApi\Test\DI\Fixtures\TagMiddleware('shared')
            api:
                middlewares:
                    global:
                        - @shared
                    versions:
                        1:
                            - Tomaj\NetteApi\Test\DI\Fixtures\TagMiddleware('v1')
                        '2.1':
                            - Tomaj\NetteApi\Test\DI\Fixtures\TagMiddleware('v2.1')
                endpoints:
                    - {method: GET, version: 1, package: users, handler: Tomaj\NetteApi\Handlers\EchoHandler, middlewares: [@shared, Tomaj\NetteApi\Test\DI\Fixtures\TagMiddleware('own')]}
                    - {method: GET, version: 1, package: plain, handler: Tomaj\NetteApi\Handlers\EchoHandler}
            NEON);

        $presenter = $container->getService('api.presenter');
        $decider = $container->getByType(ApiDecider::class);
        $this->assertInstanceOf(ApiPresenter::class, $presenter);
        $this->assertSame([$container->getService('shared')], new ReflectionProperty($presenter, 'middlewares')->getValue($presenter));
        $this->assertSame(['v1'], self::tags($decider->getVersionMiddlewares('1')));
        $this->assertSame(['v2.1'], self::tags($decider->getVersionMiddlewares('2.1')));
        $this->assertSame([], $decider->getVersionMiddlewares('3'));
        $apis = $decider->getApis();
        $this->assertSame(['shared', 'own'], self::tags($apis[0]->getMiddlewares()));
        $this->assertSame([], $apis[1]->getMiddlewares());
        $this->assertInstanceOf(EchoHandler::class, $apis[0]->getHandler());
    }

    /**
     * The two forms the page "Middlewares (PSR-15)" shows for the built-in middlewares.
     */
    public function testTheBuiltInMiddlewaresCanBeListedByTheirClass(): void
    {
        $container = ContainerFactory::create(<<<NEON
            api:
                rateLimiting: {storage: memory}
                rateLimits:
                    everyone: {limit: 600, interval: 1 minute, key: ip}
                middlewares:
                    - Tomaj\NetteApi\Middleware\ProblemDetailsMiddleware
                    - Tomaj\NetteApi\Middleware\RateLimitMiddleware(limiter: @api.rateLimit.everyone)
            NEON);

        $presenter = $container->getService('api.presenter');
        $this->assertSame(
            [ProblemDetailsMiddleware::class, RateLimitMiddleware::class],
            array_map(get_class(...), new ReflectionProperty($presenter, 'middlewares')->getValue($presenter)),
        );
    }

    public function testWithoutMiddlewaresNothingIsRegistered(): void
    {
        $container = ContainerFactory::create('api:');

        $presenter = $container->getService('api.presenter');
        $this->assertSame([], new ReflectionProperty($presenter, 'middlewares')->getValue($presenter));
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function wrongMiddlewares(): \Iterator
    {
        $handler = EchoHandler::class;
        yield 'global class' => ["middlewares:\n        - $handler", "Class '$handler' in api.middlewares[0] must implement Psr\\Http\\Server\\MiddlewareInterface"];
        yield 'version class' => ["middlewares:\n        versions:\n            1:\n                - $handler", "Class '$handler' in api.middlewares.versions[1][0] must implement Psr\\Http\\Server\\MiddlewareInterface"];
        yield 'endpoint class' => ["endpoints:\n        - {method: GET, version: 1, package: users, handler: $handler, middlewares: [$handler]}", "must implement Psr\\Http\\Server\\MiddlewareInterface"];
    }

    #[DataProvider('wrongMiddlewares')]
    public function testAClassThatIsNoMiddlewareFailsAtCompileTime(string $section, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        ContainerFactory::compile("api:\n    " . $section);
    }

    public function testATypoInTheMiddlewaresKeysIsHinted(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("did you mean 'versions'? Allowed keys in api.middlewares: global, versions.");
        ContainerFactory::compile("api:\n    middlewares:\n        verzions: {}");
    }
}
