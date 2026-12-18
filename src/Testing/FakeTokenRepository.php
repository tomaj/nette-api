<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Testing;

use Nette\Security\IIdentity;
use Tomaj\NetteApi\Authorization\IdentityResolverInterface;
use Tomaj\NetteApi\Exception\InvalidTokenException;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

/**
 * The tokens a test decides on. It is also the identity resolver of its tokens, for endpoints with role and ACL rules.
 */
final class FakeTokenRepository implements TokenRepositoryInterface, IdentityResolverInterface
{
    /** @var array<array-key, array{ip: string, identity: ?IIdentity, rejection: ?string}> */
    private array $tokens = [];

    /**
     * @param string $ipRestrictions the addresses the token works from, '*' for any
     */
    public function add(string $token, ?IIdentity $identity = null, string $ipRestrictions = '*'): self
    {
        $this->tokens[$token] = ['ip' => $ipRestrictions, 'identity' => $identity, 'rejection' => null];
        return $this;
    }

    /**
     * A token that is refused with this message, for example an expired one
     */
    public function reject(string $token, string $message): self
    {
        $this->tokens[$token] = ['ip' => '*', 'identity' => null, 'rejection' => $message];
        return $this;
    }

    #[\Override]
    public function validToken(string $token): bool
    {
        $rejection = $this->tokens[$token]['rejection'] ?? null;
        if ($rejection !== null) {
            throw new InvalidTokenException($rejection);
        }

        return isset($this->tokens[$token]);
    }

    #[\Override]
    public function ipRestrictions(string $token): ?string
    {
        return $this->tokens[$token]['ip'] ?? null;
    }

    #[\Override]
    public function resolveIdentity(string $token): ?IIdentity
    {
        return $this->tokens[$token]['identity'] ?? null;
    }
}
