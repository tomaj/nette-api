<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\IIdentity;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;

/**
 * An authorization with the result it is given, so a test of the rules says who called
 */
final class GivenCaller implements IdentityAuthorizationInterface
{
    public int $asked = 0;

    public function __construct(private bool $authorized, private ?IIdentity $identity, private readonly ?string $errorMessage = 'Token is not valid')
    {
    }

    public function calledBy(bool $authorized, ?IIdentity $identity): void
    {
        $this->authorized = $authorized;
        $this->identity = $identity;
    }

    #[\Override]
    public function authorized(): bool
    {
        $this->asked++;
        return $this->authorized;
    }

    #[\Override]
    public function getErrorMessage(): ?string
    {
        return $this->authorized ? null : $this->errorMessage;
    }

    #[\Override]
    public function getSecurityIdentity(): ?IIdentity
    {
        return $this->authorized ? $this->identity : null;
    }

    #[\Override]
    public function getIdentity(): ?string
    {
        return $this->authorized && $this->identity !== null ? 'user-' . $this->identity->getId() : null;
    }
}
