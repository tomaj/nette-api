<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Fixtures;

use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\OpenApi\SpecBuilder;

final class MarkedSpecBuilder extends SpecBuilder
{
    #[\Override]
    public function build(array $apis, ?string $version, string $baseUrl, ApiLink $apiLink, array $initData = [], array $allowedEndpoints = []): array
    {
        return ['x-marked' => true] + parent::build($apis, $version, $baseUrl, $apiLink, $initData, $allowedEndpoints);
    }
}
