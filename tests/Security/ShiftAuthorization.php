<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Tomaj\NetteApi\Authorization\AuthorizationForbiddenInterface;

/**
 * An own authorization without Nette Security: the night shift is known, and may not call during the day
 */
final readonly class ShiftAuthorization implements AuthorizationForbiddenInterface
{
    public function __construct(private bool $known, private bool $onShift)
    {
    }

    #[\Override]
    public function authorized(): bool
    {
        return $this->known && $this->onShift;
    }

    #[\Override]
    public function isForbidden(): bool
    {
        return $this->known && !$this->onShift;
    }

    #[\Override]
    public function getErrorMessage(): ?string
    {
        return $this->known ? 'The night shift starts at 22:00' : 'Badge is not known';
    }
}
