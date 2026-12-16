<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Console;

use Nette\DI\Container;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Console\OpenApiExportCommand;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\OpenApiHandler;
use Tomaj\NetteApi\OpenApi\OpenApiExporter;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\PingHandler;

/**
 * api:openapi:export of issue #206: --format, --output and --check with a diff and a non-zero exit
 */
final class OpenApiExportCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/nette-api-export-' . bin2hex(random_bytes(4));
        FileSystem::createDir($this->dir);
    }

    protected function tearDown(): void
    {
        FileSystem::delete($this->dir);
    }

    public function testItIsRegisteredUnderItsName(): void
    {
        $command = self::command();

        $this->assertSame('api:openapi:export', $command->getName());
        $this->assertSame('Writes the OpenAPI spec of the API, or checks that a snapshot of it is up to date', $command->getDescription());
        $this->assertSame(['format', 'output', 'check', 'api-version'], array_keys($command->getDefinition()->getOptions()));
    }

    public function testWithoutOptionsTheJsonSpecGoesToStdout(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1']));

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'), $tester->getDisplay());
    }

    public function testFormatYamlGoesToStdout(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1', '--format' => 'yaml']));

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-yaml.yaml'), $tester->getDisplay());
    }

    public function testOutputWritesTheFileInTheFormatOfItsExtension(): void
    {
        $file = $this->dir . '/nested/openapi.yaml';
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1', '--output' => $file]));

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-yaml.yaml'), file_get_contents($file));
        $this->assertSame("Wrote the yaml spec to $file.\n", $tester->getDisplay());
    }

    public function testFormatBeatsTheExtensionAndTheDefaultFormat(): void
    {
        $file = $this->dir . '/openapi.yaml';
        $tester = new CommandTester(self::command(defaultFormat: 'yaml'));

        $tester->execute(['--api-version' => '1', '--output' => $file, '--format' => 'json']);

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'), file_get_contents($file));
    }

    public function testTheExtensionBeatsTheDefaultFormat(): void
    {
        $file = $this->dir . '/openapi.json';
        $tester = new CommandTester(self::command(defaultFormat: 'yaml'));

        $tester->execute(['--api-version' => '1', '--output' => $file]);

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'), file_get_contents($file));
    }

    public function testAnEmptyOutputIsNoOutput(): void
    {
        $file = $this->dir . '/openapi.json';
        $tester = new CommandTester(self::command(defaultOutput: $file));

        $tester->execute(['--api-version' => '1', '--output' => '']);

        $this->assertFileExists($file);
    }

    public function testDefaultFormatIsUsedForAFileWithoutKnownExtension(): void
    {
        $file = $this->dir . '/openapi.spec';
        $tester = new CommandTester(self::command(defaultFormat: 'yaml'));

        $tester->execute(['--api-version' => '1', '--output' => $file]);

        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-yaml.yaml'), file_get_contents($file));
    }

    public function testConfiguredExportFileIsTheDefaultOutput(): void
    {
        $file = $this->dir . '/openapi.json';
        $tester = new CommandTester(self::command(defaultOutput: $file));

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1']));

        $this->assertFileExists($file);
        $this->assertSame("Wrote the json spec to $file.\n", $tester->getDisplay());
    }

    public function testDashWritesToStdoutEvenWithAConfiguredExportFile(): void
    {
        $file = $this->dir . '/openapi.json';
        $tester = new CommandTester(self::command(defaultOutput: $file));

        $tester->execute(['--api-version' => '1', '--output' => '-']);

        $this->assertFileDoesNotExist($file);
        $this->assertStringStartsWith('{', $tester->getDisplay());
    }

    public function testCheckPassesOnAnUnchangedSpec(): void
    {
        $file = $this->dir . '/openapi.yaml';
        FileSystem::write($file, (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-yaml.yaml'));
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1', '--check' => $file]));

        $this->assertSame("The OpenAPI spec is up to date with $file.\n", $tester->getDisplay());
        $this->assertSame((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-yaml.yaml'), file_get_contents($file));
    }

    public function testCheckAcceptsASnapshotWithoutTheFinalNewline(): void
    {
        $file = $this->dir . '/openapi.json';
        FileSystem::write($file, rtrim((string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'), "\n"));

        $this->assertSame(Command::SUCCESS, new CommandTester(self::command())->execute(['--api-version' => '1', '--check' => $file]));
    }

    public function testCheckAcceptsWindowsLineEndsInTheSnapshot(): void
    {
        $file = $this->dir . '/openapi.json';
        FileSystem::write($file, str_replace("\n", "\r\n", (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json')));

        $this->assertSame(Command::SUCCESS, new CommandTester(self::command())->execute(['--api-version' => '1', '--check' => $file]));
    }

    public function testCheckFailsWithADiffOnAChangedSpec(): void
    {
        $file = $this->dir . '/openapi.json';
        $snapshot = (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json');
        FileSystem::write($file, str_replace('"summary": "List users"', '"summary": "Old summary"', $snapshot));
        $this->assertNotSame($snapshot, (string) file_get_contents($file), 'the fixture has the summary that the test changes');
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::FAILURE, $tester->execute(['--api-version' => '1', '--check' => $file]));

        $display = $tester->getDisplay();
        $this->assertStringContainsString("--- $file\n+++ the current spec\n@@ ", $display);
        $this->assertStringContainsString("\n-                \"summary\": \"Old summary\",\n+                \"summary\": \"List users\",\n", $display);
        $this->assertMatchesRegularExpression('/[^\n]\nThe OpenAPI spec differs from /', $display, 'the message follows the diff without a blank line');
        $this->assertStringContainsString("The OpenAPI spec differs from $file. If the change is intended, update the snapshot with: api:openapi:export --output=$file\n", $display);
        $this->assertSame(str_replace('"summary": "List users"', '"summary": "Old summary"', $snapshot), file_get_contents($file), 'check writes nothing');
    }

    public function testCheckFailsWhenTheSnapshotIsMissing(): void
    {
        $file = $this->dir . '/missing.yaml';
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::FAILURE, $tester->execute(['--api-version' => '1', '--check' => $file]));

        $this->assertSame("The snapshot $file does not exist. Create it with: api:openapi:export --output=$file\n", $tester->getDisplay());
        $this->assertFileDoesNotExist($file);
    }

    public function testCheckWithoutAValueUsesOutput(): void
    {
        $file = $this->dir . '/openapi.json';
        FileSystem::write($file, (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'));
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1', '--check' => null, '--output' => $file]));
        $this->assertSame("The OpenAPI spec is up to date with $file.\n", $tester->getDisplay());
    }

    public function testCheckWithoutAValueUsesTheConfiguredExportFile(): void
    {
        $file = $this->dir . '/openapi.json';
        FileSystem::write($file, (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'));

        $this->assertSame(Command::SUCCESS, new CommandTester(self::command(defaultOutput: $file))->execute(['--api-version' => '1', '--check' => null]));
    }

    public function testCheckValueBeatsOutput(): void
    {
        $file = $this->dir . '/openapi.json';
        FileSystem::write($file, (string) file_get_contents(__DIR__ . '/../OpenApi/snapshots/v1-json.json'));
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::SUCCESS, $tester->execute(['--api-version' => '1', '--check' => $file, '--output' => $this->dir . '/other.json']));
        $this->assertFileDoesNotExist($this->dir . '/other.json');
    }

    public function testCheckNeedsAFile(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::INVALID, $tester->execute(['--api-version' => '1', '--check' => null]));

        $this->assertSame("--check needs a snapshot file: pass --check=openapi.yaml, --output=openapi.yaml or set api.openapi.export.\n", $tester->getDisplay());
    }

    public function testCheckWithDashAsOutputNeedsAFile(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::INVALID, $tester->execute(['--api-version' => '1', '--check' => null, '--output' => '-']));
    }

    public function testUnknownFormatIsAnUsageError(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::INVALID, $tester->execute(['--api-version' => '1', '--format' => 'xml']));

        $this->assertSame("Unknown format 'xml'. Use json or yaml.\n", $tester->getDisplay());
    }

    public function testAnExportErrorIsWrittenAsAnError(): void
    {
        $tester = new CommandTester(self::command());

        $tester->execute(['--api-version' => '1', '--format' => 'xml'], ['decorated' => true]);

        $this->assertSame("\033[37;41mUnknown format 'xml'. Use json or yaml.\033[39;49m\n", $tester->getDisplay());
    }

    public function testVersionThatIsNotClearIsAnUsageError(): void
    {
        $tester = new CommandTester(self::command());

        $this->assertSame(Command::INVALID, $tester->execute([]));

        $this->assertStringContainsString('Pass --api-version=1', $tester->getDisplay());
    }

    public function testTheVersionOfTheExporterIsUsedWithoutTheOption(): void
    {
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', '4', 'ping'), new PingHandler(), new NoAuthorization());
        $tester = new CommandTester(new OpenApiExportCommand(new OpenApiExporter($decider, ApiFixtures::apiLink())));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $this->assertStringContainsString('"version": "4"', $tester->getDisplay());
    }

    private static function command(?string $defaultOutput = null, ?string $defaultFormat = null): OpenApiExportCommand
    {
        $decider = ApiFixtures::apiDecider();
        foreach (['1', '2'] as $version) {
            $decider->addApi(
                new EndpointIdentifier('GET', $version, 'docs', 'open-api'),
                new OpenApiHandler($decider, ApiFixtures::apiLink(), ApiFixtures::request()),
                new NoAuthorization(),
            );
        }

        return new OpenApiExportCommand(
            new OpenApiExporter($decider, ApiFixtures::apiLink(), baseUrl: ApiFixtures::HOST_URL),
            $defaultOutput,
            $defaultFormat,
        );
    }
}
