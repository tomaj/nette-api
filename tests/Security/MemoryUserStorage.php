<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\IIdentity;
use Nette\Security\UserStorage;

/**
 * The login state of Nette\Security\User kept in memory instead of the session
 */
final class MemoryUserStorage implements UserStorage
{
    private bool $authenticated = false;

    private ?IIdentity $identity = null;

    #[\Override]
    public function saveAuthentication(IIdentity $identity): void
    {
        $this->authenticated = true;
        $this->identity = $identity;
    }

    #[\Override]
    public function clearAuthentication(bool $clearIdentity): void
    {
        $this->authenticated = false;
        if ($clearIdentity) {
            $this->identity = null;
        }
    }

    #[\Override]
    public function getState(): array
    {
        return [$this->authenticated, $this->identity, null];
    }

    #[\Override]
    public function setExpiration(?string $expire, bool $clearIdentity): void
    {
    }
}
