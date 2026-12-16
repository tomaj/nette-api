<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Console\OpenApiExportCommand;
use Tomaj\NetteApi\Handlers\RedocHandler;
use Tomaj\NetteApi\Handlers\ScalarHandler;
use Tomaj\NetteApi\OpenApi\OpenApiExporter;
use Tomaj\NetteApi\RateLimit\NoRateLimit;

/**
 * The api: openapi: keys of issue #206: the export command and the page with Scalar or Redoc
 */
final class OpenApiExtensionTest extends TestCase
{
    private const string ROUTER = <<<'NEON'
        router:
            factory: Nette\Application\Routers\RouteList
            setup:
                - addRoute('api/v<version>/<package>[/<apiAction>]', 'Api:Api:default')
        - Tomaj\NetteApi\Handlers\EchoHandler
        NEON;

    public function testWithoutOpenapiThereIsNoCommandAndNoPage(): void
    {
        $container = ContainerFactory::create("api:\n    endpoints:\n        - {method: GET, version: 1, package: echo, handler: Tomaj\\NetteApi\\Handlers\\EchoHandler}\n");

        $this->assertFalse($container->hasService('api.openapi.command'));
        $this->assertFalse($container->hasService('api.openapi.exporter'));
        $this->assertCount(1, $container->getByType(ApiDecider::class)->getApis());
    }

    public function testExportRegistersTheCommandWithItsDefaults(): void
    {
        $container = $this->container(<<<'NEON'
            api:
                openapi:
                    export: /tmp/openapi.yaml
                    format: yaml
                    version: 1
                    baseUrl: https://api.example.com/
                    initData: {info: {title: Bookshelf}}
                    allowedEndpoints: [echo]
                endpoints:
                    - {method: GET, version: 1, package: echo, handler: Tomaj\NetteApi\Handlers\EchoHandler}
                    - {method: GET, version: 2, package: echo, handler: Tomaj\NetteApi\Handlers\EchoHandler}
            NEON);

        $command = $container->getService('api.openapi.command');
        $this->assertInstanceOf(OpenApiExportCommand::class, $command);
        $this->assertSame(['api.openapi.command' => 'api:openapi:export'], $container->findByTag('console.command'));

        $tester = new CommandTester($command);
        $this->assertSame(Command::SUCCESS, $tester->execute(['--output' => '-']));
        $spec = (string) $tester->getDisplay();
        $this->assertStringContainsString("openapi: 3.0.0\ninfo:\n  version: '1'\n  title: Bookshelf\nservers:\n  -\n    url: 'https://api.example.com'\n", $spec);
        $this->assertStringContainsString('/api/v1/echo:', $spec);
        $this->assertStringNotContainsString('/api/v2/', $spec);
    }

    public function testYourSpecBuilderIsUsed(): void
    {
        $container = $this->container(<<<'NEON'
            api:
                openapi: {export: openapi.json, baseUrl: 'https://api.example.com/', specBuilder: @specBuilder}
                endpoints:
                    - {method: GET, version: 1, package: echo, handler: Tomaj\NetteApi\Handlers\EchoHandler}
            NEON, 'specBuilder: Tomaj\NetteApi\Test\DI\Fixtures\MarkedSpecBuilder');

        $tester = new CommandTester($container->getService('api.openapi.command'));
        $tester->execute(['--output' => '-']);

        $this->assertStringContainsString('"x-marked": true', $tester->getDisplay());
        $this->assertStringContainsString('"x-link": "https://api.example.com/api/v1/echo"', $tester->getDisplay());
    }

    #[DataProvider('provideBaseUrlsWithAPath')]
    public function testLinksKeepThePathOfTheBaseUrl(string $baseUrl): void
    {
        $container = $this->container(<<<NEON
            api:
                openapi: {export: openapi.json, baseUrl: '$baseUrl', specBuilder: @specBuilder}
                endpoints:
                    - {method: GET, version: 1, package: echo, handler: Tomaj\NetteApi\Handlers\EchoHandler}
            NEON, 'specBuilder: Tomaj\NetteApi\Test\DI\Fixtures\MarkedSpecBuilder');

        $tester = new CommandTester($container->getService('api.openapi.command'));
        $tester->execute(['--output' => '-']);

        $this->assertStringContainsString('"x-link": "https://example.com/app/api/v1/echo"', $tester->getDisplay());
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function provideBaseUrlsWithAPath(): \Iterator
    {
        yield 'without a trailing slash' => ['https://example.com/app'];
        yield 'with a trailing slash' => ['https://example.com/app/'];
    }

    public function testTheExporterIsNotAutowired(): void
    {
        $container = $this->container("api:\n    openapi: {export: openapi.json}\n    endpoints:\n        - {method: GET, version: 1, package: echo, handler: Tomaj\\NetteApi\\Handlers\\EchoHandler}\n");

        $this->assertTrue($container->hasService('api.openapi.exporter'));
        $this->assertNull($container->getByType(OpenApiExporter::class, false));
    }

    public function testSpecBuilderOfTheWrongTypeFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("Class 'Tomaj\\NetteApi\\Handlers\\EchoHandler' in api.openapi.specBuilder");
        $this->container("api:\n    openapi: {export: openapi.json, specBuilder: Tomaj\\NetteApi\\Handlers\\EchoHandler}\n");
    }

    public function testVersionWrittenAsADecimalNumberFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.openapi.version: 1.1 is read by neon as a decimal number, so for example 1.10 would become 1.1. Write the version in quotes: version: '1.1'.");
        ContainerFactory::compile("api:\n    openapi: {version: 1.1}\n");
    }

    #[DataProvider('provideUis')]
    public function testUiRegistersAPublicPageEndpoint(string $type, string $class, string $marker): void
    {
        $container = ContainerFactory::create(<<<NEON
            api:
                rateLimiting: {storage: memory}
                defaults:
                    authorization: strict
                    rateLimit: {limit: 1, interval: 1 minute}
                authorizations:
                    strict: Tomaj\NetteApi\Authorization\BearerTokenAuthorization(Tomaj\NetteApi\Misc\StaticTokenRepository())
                openapi:
                    version: 3
                    ui:
                        type: $type
                        spec: /api/v3/openapi
                        title: Bookshelf
                        scriptUrl: /assets/viewer.js
                        scriptIntegrity: sha384-xyz
            NEON);

        $apis = $container->getByType(ApiDecider::class)->getApis();
        $this->assertCount(1, $apis);
        $api = $apis[0];
        $this->assertSame('GET v3/docs/', $api->getEndpoint()->getMethod() . ' ' . $api->getEndpoint()->getUrl());
        $this->assertInstanceOf(NoAuthorization::class, $api->getAuthorization(), 'a default authorization does not apply to the page');
        $this->assertInstanceOf(NoRateLimit::class, $api->getRateLimit());
        $this->assertInstanceOf($class, $api->getHandler());
        $page = $api->getHandler()->page();
        $this->assertStringContainsString('<title>Bookshelf</title>', (string) $page);
        $this->assertStringContainsString($marker, (string) $page);
        $this->assertStringContainsString('src="/assets/viewer.js" integrity="sha384-xyz" crossorigin="anonymous"></script>', (string) $page);
    }

    /**
     * @return \Iterator<string, array{string, class-string, string}>
     */
    public static function provideUis(): \Iterator
    {
        yield 'scalar' => ['scalar', ScalarHandler::class, 'data-url="/api/v3/openapi"'];
        yield 'redoc' => ['redoc', RedocHandler::class, 'spec-url="/api/v3/openapi"'];
    }

    public function testUiEndpointCanBeMovedAndHasItsOwnVersion(): void
    {
        $container = ContainerFactory::create("api:\n    openapi:\n        version: 1\n        ui: {type: redoc, spec: /spec, version: '2.1', package: reference, action: view}\n");

        $endpoint = $container->getByType(ApiDecider::class)->getApis()[0]->getEndpoint();

        $this->assertSame('v2.1/reference/view', $endpoint->getUrl());
    }

    public function testUiWithoutASpecFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('api.openapi.ui.type is scalar, but api.openapi.ui.spec is not set. The page loads the spec from this address, use the endpoint of OpenApiHandler, for example ui: {type: scalar, spec: /api/v1/openapi}.');
        ContainerFactory::compile("api:\n    openapi:\n        version: 1\n        ui: {type: scalar}\n");
    }

    #[DataProvider('provideSettingsOfTheCommandWithoutExport')]
    public function testSettingsOfTheCommandWithoutExportFail(string $openapi, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        ContainerFactory::compile("api:\n    openapi: $openapi\n");
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function provideSettingsOfTheCommandWithoutExport(): \Iterator
    {
        $head = ' used only by the api:openapi:export command. Add the snapshot file, for example export: %rootDir%/openapi.yaml, or remove ';
        yield 'format' => ['{format: yaml}', 'api.openapi.format is set, but api.openapi.export is not, and it is' . $head . 'it.'];
        yield 'baseUrl' => ['{baseUrl: "https://example.com"}', 'api.openapi.baseUrl is set, but api.openapi.export is not, and it is' . $head . 'it.'];
        yield 'initData' => ['{initData: {info: {title: A}}}', 'api.openapi.initData is set, but api.openapi.export is not, and it is' . $head . 'it.'];
        yield 'allowedEndpoints' => ['{allowedEndpoints: [echo]}', 'api.openapi.allowedEndpoints is set, but api.openapi.export is not, and it is' . $head . 'it.'];
        yield 'specBuilder' => ['{specBuilder: Tomaj\\NetteApi\\OpenApi\\SpecBuilder}', 'api.openapi.specBuilder is set, but api.openapi.export is not, and it is' . $head . 'it.'];
        yield 'two of them' => ['{format: yaml, baseUrl: "https://example.com"}', 'api.openapi.format, api.openapi.baseUrl are set, but api.openapi.export is not, and they are' . $head . 'them.'];
    }

    public function testVersionAloneNeedsNoExport(): void
    {
        $container = ContainerFactory::create("api:\n    openapi: {version: 1}\n");

        $this->assertFalse($container->hasService('api.openapi.command'));
    }

    #[DataProvider('provideSettingsOfThePageWithoutType')]
    public function testSettingsOfThePageWithoutATypeFail(string $ui, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        ContainerFactory::compile("api:\n    openapi:\n        ui: $ui\n");
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function provideSettingsOfThePageWithoutType(): \Iterator
    {
        $tail = ' set, but api.openapi.ui.type is not, so no page is registered. Add the viewer, for example ui: {type: scalar, spec: /api/v1/openapi}, or remove ';
        yield 'title' => ['{title: Books}', 'api.openapi.ui.title is' . $tail . 'it.'];
        yield 'version' => ['{version: 1}', 'api.openapi.ui.version is' . $tail . 'it.'];
        yield 'package' => ['{package: docs2}', 'api.openapi.ui.package is' . $tail . 'it.'];
        yield 'action' => ['{action: x}', 'api.openapi.ui.action is' . $tail . 'it.'];
        yield 'scriptUrl' => ['{scriptUrl: /a.js}', 'api.openapi.ui.scriptUrl is' . $tail . 'it.'];
        yield 'scriptIntegrity' => ['{scriptIntegrity: sha384-x}', 'api.openapi.ui.scriptIntegrity is' . $tail . 'it.'];
        yield 'two of them' => ['{title: Books, action: x}', 'api.openapi.ui.title, api.openapi.ui.action are' . $tail . 'them.'];
    }

    public function testSpecWithoutAUiTypeFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.openapi.ui.spec is set to '/spec', but api.openapi.ui.type is not. Add the viewer, for example ui: {type: scalar, spec: /spec}, or remove the ui section.");
        ContainerFactory::compile("api:\n    openapi:\n        ui: {spec: /spec}\n");
    }

    public function testUiWithoutAVersionFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The documentation page needs a version for its URL. Set api.openapi.ui.version or api.openapi.version, for example ui: {type: scalar, spec: /spec, version: 1}.');
        ContainerFactory::compile("api:\n    openapi:\n        ui: {type: scalar, spec: /spec}\n");
    }

    public function testUiVersionWrittenAsADecimalNumberFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("api.openapi.ui.version: 2.5 is read by neon as a decimal number, so for example 1.10 would become 1.1. Write the version in quotes: version: '2.5'.");
        ContainerFactory::compile("api:\n    openapi:\n        ui: {type: scalar, spec: /spec, version: 2.5}\n");
    }

    public function testUnknownUiTypeSuggestsTheKnownOnes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("Use 'scalar' or 'redoc'.");
        ContainerFactory::compile("api:\n    openapi:\n        ui: {type: swagger, spec: /spec, version: 1}\n");
    }

    public function testUnknownKeyListsTheAllowedOnes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Allowed keys in api.openapi: export, format, version, baseUrl, initData, allowedEndpoints, specBuilder, ui.');
        ContainerFactory::compile("api:\n    openapi: {output: openapi.yaml}\n");
    }

    public function testUnknownUiKeyListsTheAllowedOnes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Allowed keys in api.openapi.ui: type, spec, title, version, package, action, scriptUrl, scriptIntegrity.');
        ContainerFactory::compile("api:\n    openapi:\n        ui: {path: /docs}\n");
    }

    public function testBadFormatShowsTheValues(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("Use 'json' or 'yaml'.");
        ContainerFactory::compile("api:\n    openapi: {format: xml}\n");
    }

    public function testMissingUiTypeSettingGivesTheUiHint(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('ui is a map, for example ui: {type: scalar, spec: /api/v1/openapi}.');
        ContainerFactory::compile("api:\n    openapi:\n        ui: scalar\n");
    }

    public function testOpenapiThatIsNotAMapShowsAnExample(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('openapi is a map, for example openapi: {export: %appDir%/../openapi.yaml}.');
        ContainerFactory::compile("api:\n    openapi: yes\n");
    }

    private function container(string $api, string $service = ''): Container
    {
        $services = preg_replace('~^~m', '    ', self::ROUTER . ($service === '' ? '' : "\n" . $service));

        return ContainerFactory::create("services:\n" . $services . "\n" . $api, application: true);
    }
}
