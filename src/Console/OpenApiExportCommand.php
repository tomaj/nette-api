<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Console;

use Nette\Utils\FileSystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Tomaj\NetteApi\OpenApi\LineDiff;
use Tomaj\NetteApi\OpenApi\OpenApiExportException;
use Tomaj\NetteApi\OpenApi\OpenApiExporter;

/**
 * api:openapi:export writes the OpenAPI spec to --output (or api.openapi.export, or stdout), and with --check compares it with
 * a committed snapshot: it prints a diff and exits with 1 when the spec has changed, so a CI job fails.
 * It needs symfony/console, which is only suggested by nette-api.
 */
#[AsCommand(name: 'api:openapi:export', description: 'Writes the OpenAPI spec of the API, or checks that a snapshot of it is up to date')]
final class OpenApiExportCommand extends Command
{
    /**
     * @param string|null $defaultOutput api.openapi.export, the file used when --output and --check name none
     * @param string|null $defaultFormat api.openapi.format, used when neither --format nor the file extension tell it
     */
    public function __construct(
        private readonly OpenApiExporter $exporter,
        private readonly ?string $defaultOutput = null,
        private readonly ?string $defaultFormat = null,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'json or yaml, default is the extension of the file, then api.openapi.format, then json')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write the spec to this file, - is stdout, default is api.openapi.export and without it stdout')
            ->addOption('check', null, InputOption::VALUE_OPTIONAL, 'Write nothing, compare the spec with this snapshot file (default is --output or api.openapi.export) and exit with 1 and a diff when it differs')
            ->addOption('api-version', null, InputOption::VALUE_REQUIRED, 'Version of the endpoints to export, needed when the API has more versions');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $checking = $input->hasParameterOption('--check', true);
        $check = $this->stringOption($input, 'check');
        $file = $checking && $check !== null ? $check : ($this->stringOption($input, 'output') ?? $this->defaultOutput);
        if ($file === '-') {
            $file = null;
        }
        if ($checking && $file === null) {
            $output->writeln('<error>--check needs a snapshot file: pass --check=openapi.yaml, --output=openapi.yaml or set api.openapi.export.</error>');
            return Command::INVALID;
        }

        $format = $this->stringOption($input, 'format')
            ?? ($file === null ? null : OpenApiExporter::formatOfFile($file))
            ?? $this->defaultFormat
            ?? 'json';

        try {
            $spec = $this->exporter->render($format, $this->stringOption($input, 'api-version'));
        } catch (OpenApiExportException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));
            return Command::INVALID;
        }

        if ($checking) {
            return $this->check($file, $spec, $output);
        }

        if ($file === null) {
            $output->write($spec, false, OutputInterface::OUTPUT_RAW);
            return Command::SUCCESS;
        }

        FileSystem::write($file, $spec);
        $output->writeln(sprintf('Wrote the %s spec to %s.', $format, $file));
        return Command::SUCCESS;
    }

    private function check(string $file, string $spec, OutputInterface $output): int
    {
        if (!is_file($file)) {
            $output->writeln(sprintf('<error>The snapshot %s does not exist. Create it with: api:openapi:export --output=%s</error>', $file, $file));
            return Command::FAILURE;
        }

        // a snapshot checked out on Windows can have CRLF line ends
        $snapshot = str_replace("\r\n", "\n", FileSystem::read($file));
        $diff = LineDiff::unified($snapshot, $spec, $file, 'the current spec');
        if ($diff === '') {
            $output->writeln(sprintf('The OpenAPI spec is up to date with %s.', $file));
            return Command::SUCCESS;
        }

        $output->write($diff, false, OutputInterface::OUTPUT_RAW);
        $output->writeln(sprintf('<error>The OpenAPI spec differs from %s. If the change is intended, update the snapshot with: api:openapi:export --output=%s</error>', $file, $file));
        return Command::FAILURE;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);
        return is_string($value) && $value !== '' ? $value : null;
    }
}
