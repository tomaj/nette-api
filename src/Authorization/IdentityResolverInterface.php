<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Nette\Security\IIdentity;

/**
 * Finds who a token belongs to, so endpoints behind a token authorization can be limited by role and ACL.
 *
 * Register one as api.security.identityResolver, the token authorizations get it by autowiring. Needs nette/security.
 */
interface IdentityResolverInterface
{
    /**
     * The identity of a token the token repository has accepted, null when nobody is known for it.
     * An endpoint with rules answers 401 to such a token.
     */
    public function resolveIdentity(string $token): ?IIdentity;
}
