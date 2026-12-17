<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\Application\Request;
use Nette\DI\InvalidConfigurationException;
use Nette\Security\IIdentity;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Response\JsonApiResponse;

/**
 * nette/security stays a suggested package: an application without it runs its token endpoints as before,
 * and only what needs the package (rules, api.security) says so when the container is compiled.
 *
 * The package is installed for the tests, so its classes are hidden from the autoloader here. Every test runs
 * in its own process, in which nothing has loaded a class of Nette\Security yet.
 */
final class WithoutNetteSecurityTest extends TestCase
{
    private const string TOKENS = "services:\n    - Tomaj\\NetteApi\\Misc\\StaticTokenRepository(['token-of-emil-the-editor': '*'])\n";

    /** @var list<callable(string): void> */
    private array $loaders = [];

    /** @var \Closure(string): void */
    private \Closure $filter;

    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->loaders = spl_autoload_functions();
        foreach ($this->loaders as $loader) {
            spl_autoload_unregister($loader);
        }
        $this->filter = function (string $class): void {
            if (str_starts_with($class, 'Nette\Security\\')) {
                return;
            }
            foreach ($this->loaders as $loader) {
                $loader($class);
                if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false) || enum_exists($class, false)) {
                    return;
                }
            }
        };
        spl_autoload_register($this->filter);
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->filter);
        foreach ($this->loaders as $loader) {
            spl_autoload_register($loader);
        }
        $_SERVER = $this->server;
    }

    public function testATokenEndpointWorksWithoutThePackage(): void
    {
        $container = ContainerFactory::create(self::TOKENS . <<<'NEON'
            api:
                endpoints:
                    - {method: GET, version: 1, package: hello, handler: Tomaj\NetteApi\Test\DI\Fixtures\GreetingHandler('Hi'), authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization}
            NEON);
        $this->assertFalse(interface_exists(IIdentity::class), 'nette/security is hidden from this process');
        $presenter = $container->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);
        $request = new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'hello', 'apiAction' => null]);

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token-of-emil-the-editor';
        $response = $presenter->run($request);
        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame([200, ['message' => 'Hi']], [$response->getCode(), $response->getPayload()]);

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token-that-nobody-has';
        $response = $presenter->run($request);
        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame([401, ['status' => 'error', 'message' => "Token doesn't exists or isn't active"]], [$response->getCode(), $response->getPayload()]);
    }

    public function testAnOwnForbiddenAuthorizationWorksWithoutThePackage(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            api:
                endpoints:
                    - {method: GET, version: 1, package: hello, handler: Tomaj\NetteApi\Test\DI\Fixtures\GreetingHandler('Hi'), authorization: Tomaj\NetteApi\Test\Security\ShiftAuthorization(true, false)}
            NEON);
        $presenter = $container->getService('api.presenter');
        $this->assertInstanceOf(ApiPresenter::class, $presenter);

        $response = $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'hello', 'apiAction' => null]));
        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame([403, ['status' => 'error', 'message' => 'The night shift starts at 22:00']], [$response->getCode(), $response->getPayload()]);
    }

    public function testRulesSayThatThePackageIsMissing(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Endpoint GET /v1/reports (api.endpoints[0]) has role and ACL rules (#[Authorize] or the authorize key), which need the nette/security package, and it is not installed. Run composer require nette/security.');
        ContainerFactory::compile(self::TOKENS . <<<'NEON'
            api:
                endpoints:
                    - {method: GET, version: 1, package: reports, handler: Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization}
            NEON);
    }

    public function testNeonRulesSayThatThePackageIsMissing(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('which need the nette/security package, and it is not installed. Run composer require nette/security.');
        ContainerFactory::compile(self::TOKENS . <<<'NEON'
            api:
                endpoints:
                    - {method: GET, version: 1, package: hello, handler: Tomaj\NetteApi\Test\DI\Fixtures\GreetingHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization, authorize: {role: admin}}
            NEON);
    }

    public function testTheIdentityResolverSaysThatThePackageIsMissing(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.security needs the nette/security package, which is not installed. Run composer require nette/security.');
        ContainerFactory::compile("api:\n    security: {identityResolver: App\\Api\\People}");
    }

    public function testTheAuthorizatorSaysThatThePackageIsMissing(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.security needs the nette/security package, which is not installed. Run composer require nette/security.');
        ContainerFactory::compile("api:\n    security: {authorizator: App\\Api\\Acl}");
    }

    public function testAnEmptySecuritySectionNeedsNoPackage(): void
    {
        $container = ContainerFactory::create("api:\n    security: {identityResolver: null, authorizator: null}");

        $this->assertInstanceOf(ApiPresenter::class, $container->getService('api.presenter'));
    }
}
