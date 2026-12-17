<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

use Nette\Security\IIdentity;

/**
 * An authorization that knows the caller as a Nette Security identity with roles, which AclAuthorization checks
 * against the rules of an endpoint (#[Authorize], the authorize key).
 *
 * getIdentity() of AuthorizationIdentityInterface stays the string the identity rate limit key counts by.
 *
 * Built-in: the token authorizations with an IdentityResolverInterface and NetteUserAuthorization. Needs nette/security.
 */
interface IdentityAuthorizationInterface extends ApiAuthorizationInterface, AuthorizationIdentityInterface
{
    /**
     * The caller after a successful authorized(), null before it, after a failed one or when nobody is known for the credentials.
     */
    public function getSecurityIdentity(): ?IIdentity;
}
