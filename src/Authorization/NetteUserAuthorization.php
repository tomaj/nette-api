<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Nette\Security\IIdentity;
use Nette\Security\User;

/**
 * Lets in the user who is logged in to the application (Nette\Security\User, usually the session of the browser).
 * It only reads the login state, it logs nobody in or out.
 *
 * The string identity for the rate limit is the id of the user.
 */
class NetteUserAuthorization implements IdentityAuthorizationInterface
{
    private ?IIdentity $identity = null;

    private ?string $errorMessage = null;

    public function __construct(private readonly User $user)
    {
    }

    #[\Override]
    public function authorized(): bool
    {
        $this->identity = null;
        $this->errorMessage = null;
        if (!$this->user->isLoggedIn()) {
            $this->errorMessage = 'User is not logged in';
            return false;
        }

        $this->identity = $this->user->getIdentity();
        return true;
    }

    #[\Override]
    public function getSecurityIdentity(): ?IIdentity
    {
        return $this->identity;
    }

    #[\Override]
    public function getIdentity(): ?string
    {
        return $this->identity === null ? null : (string) $this->identity->getId();
    }

    #[\Override]
    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }
}
