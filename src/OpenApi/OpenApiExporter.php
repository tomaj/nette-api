<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

use Symfony\Component\Yaml\Yaml;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Link\ApiLink;

/**
 * Builds the OpenAPI spec outside of a request, for api:openapi:export, and writes it as text that
 * stays the same for the same endpoints, so a committed copy shows every change of the API in a diff.
 */
final readonly class OpenApiExporter
{
    public const array FORMATS = ['json', 'yaml'];

    /**
     * @param string $baseUrl the URL the API is served from, the base of servers[].url, there is no request to read it from
     * @param string|null $version the endpoints of this version are exported, null is the only version of ApiDecider
     * @param array<string, mixed> $initData same as OpenApiHandler
     * @param array<string|int, mixed> $allowedEndpoints same as OpenApiHandler
     */
    public function __construct(
        private ApiDecider $apiDecider,
        private ApiLink $apiLink,
        private ?SpecBuilderInterface $specBuilder = null,
        private string $baseUrl = 'http://localhost',
        private ?string $version = null,
        private array $initData = [],
        private array $allowedEndpoints = [],
    ) {
    }

    /**
     * @return list<string> the formats this installation can write, yaml needs symfony/yaml
     */
    public static function availableFormats(bool $yamlInstalled): array
    {
        return $yamlInstalled ? self::FORMATS : ['json'];
    }

    /**
     * @return string|null the format a file name asks for, null for another extension
     */
    public static function formatOfFile(string $path): ?string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'json' => 'json',
            'yaml', 'yml' => 'yaml',
            default => null,
        };
    }

    /**
     * @return array<array-key, mixed>
     * @throws OpenApiExportException when the version is not clear
     */
    public function spec(?string $version = null): array
    {
        $builder = $this->specBuilder ?? new SpecBuilder();

        return $builder->build(
            $this->apiDecider->getApis(),
            $this->resolveVersion($version ?? $this->version),
            rtrim($this->baseUrl, '/'),
            $this->apiLink,
            $this->initData,
            $this->allowedEndpoints,
        );
    }

    /**
     * @throws OpenApiExportException for an unknown format or a version that is not clear
     */
    public function render(string $format, ?string $version = null): string
    {
        $data = $this->spec($version);

        if ($format === 'json') {
            return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        }
        if ($format === 'yaml' && class_exists(Yaml::class)) {
            return Yaml::dump($data, PHP_INT_MAX, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
        }

        throw new OpenApiExportException(
            $format === 'yaml'
                ? "The yaml format needs symfony/yaml. Run 'composer require symfony/yaml' or use --format=json."
                : sprintf("Unknown format '%s'. Use one of: %s.", $format, implode(', ', self::availableFormats(class_exists(Yaml::class)))),
        );
    }

    private function resolveVersion(?string $version): string
    {
        $versions = array_values(array_unique(array_map(
            static fn (Api $api): string => $api->getEndpoint()->getVersion(),
            $this->apiDecider->getApis(),
        )));
        sort($versions, SORT_NATURAL);

        if ($version !== null) {
            if (!in_array($version, $versions, true)) {
                throw new OpenApiExportException(sprintf(
                    "No endpoint has version '%s'. The versions of the API are: %s.",
                    $version,
                    $versions === [] ? 'none' : implode(', ', $versions),
                ));
            }
            return $version;
        }

        if (count($versions) === 1) {
            return $versions[0];
        }

        throw new OpenApiExportException($versions === []
            ? 'The API has no endpoints, there is nothing to export.'
            : sprintf("The API has more versions (%s), the spec is made for one. Pass --api-version=%s or set api.openapi.version in the neon config.", implode(', ', $versions), $versions[0]));
    }
}
