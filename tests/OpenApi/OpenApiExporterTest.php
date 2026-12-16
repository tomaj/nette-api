<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use Nette\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\OpenApiHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\OpenApi\OpenApiExportException;
use Tomaj\NetteApi\OpenApi\OpenApiExporter;
use Tomaj\NetteApi\OpenApi\SpecBuilder;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\PingHandler;

/**
 * The spec of api:openapi:export is the one OpenApiHandler serves (issue #206), so the snapshots of
 * OpenApiSnapshotTest, written from the served spec, are the expected values.
 */
final class OpenApiExporterTest extends TestCase
{
    private const string SNAPSHOTS = __DIR__ . '/snapshots/';

    public function testJsonIsTheSpecOfTheHandler(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), baseUrl: ApiFixtures::HOST_URL, version: '1');

        $this->assertSame((string) file_get_contents(self::SNAPSHOTS . 'v1-json.json'), $exporter->render('json'));
    }

    public function testJsonKeepsUnicodeAndSlashesReadable(): void
    {
        $builder = new class extends SpecBuilder {
            #[\Override]
            public function build(array $apis, ?string $version, string $baseUrl, ApiLink $apiLink, array $initData = [], array $allowedEndpoints = []): array
            {
                return ['title' => 'Knižnica /v1'];
            }
        };

        $json = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), $builder, version: '1')->render('json');

        $this->assertSame("{\n    \"title\": \"Knižnica /v1\"\n}\n", $json);
    }

    public function testYamlIsTheSpecOfTheHandler(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), baseUrl: ApiFixtures::HOST_URL, version: '1');

        $this->assertSame((string) file_get_contents(self::SNAPSHOTS . 'v1-yaml.yaml'), $exporter->render('yaml'));
    }

    public function testInitDataAndAllowedEndpointsAreApplied(): void
    {
        $exporter = new OpenApiExporter(
            self::decider(),
            ApiFixtures::apiLink(),
            baseUrl: ApiFixtures::HOST_URL,
            version: '1',
            initData: ['info' => ['title' => 'My API', 'description' => 'Custom'], 'servers' => [['url' => 'https://api.example.com']]],
            allowedEndpoints: ['users' => ['get', 'PUT'], 'import/*' => 'post', 'ping'],
        );

        $this->assertSame((string) file_get_contents(self::SNAPSHOTS . 'v1-init-data-and-allowed-endpoints.json'), $exporter->render('json'));
    }

    public function testASpecBuilderOfYourOwnIsUsed(): void
    {
        $builder = new class extends SpecBuilder {
            #[\Override]
            public function build(array $apis, ?string $version, string $baseUrl, ApiLink $apiLink, array $initData = [], array $allowedEndpoints = []): array
            {
                return ['openapi' => '3.0.0', 'x-called-with' => [$version, $baseUrl, count($apis)]];
            }
        };

        $spec = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), $builder, 'https://api.example.com/', '2')->spec();

        $this->assertSame(['2', 'https://api.example.com', 10], $spec['x-called-with']);
    }

    public function testTheVersionOfTheCallBeatsTheConfiguredOne(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), version: '1');

        $this->assertSame('2', $exporter->spec('2')['info']['version']);
        $this->assertSame('1', $exporter->spec()['info']['version']);
    }

    public function testTheOnlyVersionIsUsedWithoutAsking(): void
    {
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', '7', 'ping'), new PingHandler(), new NoAuthorization());

        $this->assertSame('7', new OpenApiExporter($decider, ApiFixtures::apiLink())->spec()['info']['version']);
    }

    public function testMoreVersionsNeedTheVersionToBeChosen(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink());

        $this->expectException(OpenApiExportException::class);
        $this->expectExceptionMessage('The API has more versions (1, 2), the spec is made for one. Pass --api-version=1 or set api.openapi.version in the neon config.');
        $exporter->spec();
    }

    public function testAnApiWithoutEndpointsHasNothingToExport(): void
    {
        $exporter = new OpenApiExporter(new ApiDecider(new Container()), ApiFixtures::apiLink());

        $this->expectException(OpenApiExportException::class);
        $this->expectExceptionMessage('The API has no endpoints, there is nothing to export.');
        $exporter->spec();
    }

    public function testUnknownVersionListsTheKnownOnes(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink());

        $this->expectException(OpenApiExportException::class);
        $this->expectExceptionMessage("No endpoint has version '3'. The versions of the API are: 1, 2.");
        $exporter->spec('3');
    }

    public function testUnknownVersionOfAnEmptyApi(): void
    {
        $exporter = new OpenApiExporter(new ApiDecider(new Container()), ApiFixtures::apiLink());

        $this->expectException(OpenApiExportException::class);
        $this->expectExceptionMessage("No endpoint has version '1'. The versions of the API are: none.");
        $exporter->spec('1');
    }

    public function testVersionsAreSortedNaturally(): void
    {
        $decider = new ApiDecider(new Container());
        foreach (['v10', 'v9', 'v2'] as $version) {
            $decider->addApi(new EndpointIdentifier('GET', $version, 'ping'), new PingHandler(), new NoAuthorization());
        }

        $this->expectExceptionMessage('(v2, v9, v10)');
        new OpenApiExporter($decider, ApiFixtures::apiLink())->spec();
    }

    public function testUnknownFormatListsTheKnownOnes(): void
    {
        $exporter = new OpenApiExporter(self::decider(), ApiFixtures::apiLink(), version: '1');

        $this->expectException(OpenApiExportException::class);
        $this->expectExceptionMessage("Unknown format 'xml'. Use json or yaml.");
        $exporter->render('xml');
    }

    #[DataProvider('provideFiles')]
    public function testFormatOfFile(string $file, ?string $format): void
    {
        $this->assertSame($format, OpenApiExporter::formatOfFile($file));
    }

    /**
     * @return \Iterator<string, array{string, string|null}>
     */
    public static function provideFiles(): \Iterator
    {
        yield 'json' => ['build/openapi.json', 'json'];
        yield 'yaml' => ['openapi.yaml', 'yaml'];
        yield 'yml' => ['openapi.yml', 'yaml'];
        yield 'upper case' => ['OPENAPI.YAML', 'yaml'];
        yield 'other extension' => ['openapi.txt', null];
        yield 'no extension' => ['openapi', null];
    }

    private static function decider(): ApiDecider
    {
        $decider = ApiFixtures::apiDecider();
        foreach (['1', '2'] as $version) {
            $decider->addApi(
                new EndpointIdentifier('GET', $version, 'docs', 'open-api'),
                new OpenApiHandler($decider, ApiFixtures::apiLink(), ApiFixtures::request()),
                new NoAuthorization(),
            );
        }
        return $decider;
    }
}
