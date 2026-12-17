<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\OpenApi\SpecBuilderInterface;

/**
 * The spec a project's own builder returns, whatever the endpoints are
 */
final readonly class StubSpecBuilder implements SpecBuilderInterface
{
    public function __construct(private string $spec)
    {
    }

    #[\Override]
    public function build(array $apis, ?string $version, string $baseUrl, ApiLink $apiLink, array $initData = [], array $allowedEndpoints = []): array
    {
        return json_decode($this->spec, true);
    }
}
