<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\Security\IIdentity;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;

/**
 * Takes the place of the authorization of an endpoint for a request sent with asUser()
 *
 * @internal
 */
final readonly class ActingAs implements IdentityAuthorizationInterface
{
    public function __construct(private string $id, private ?IIdentity $identity)
    {
    }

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

    #[\Override]
    public function getIdentity(): string
    {
        return $this->id;
    }

    #[\Override]
    public function getSecurityIdentity(): ?IIdentity
    {
        return $this->identity;
    }
}
