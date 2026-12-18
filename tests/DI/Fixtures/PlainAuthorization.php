<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI\Fixtures;

use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;

/**
 * An authorization of a project that does not say who the caller is
 */
final class PlainAuthorization implements ApiAuthorizationInterface
{
    #[\Override]
    public function authorized(): bool
    {
        return true;
    }

    #[\Override]
    public function getErrorMessage(): ?string
    {
        return null;
    }
}
