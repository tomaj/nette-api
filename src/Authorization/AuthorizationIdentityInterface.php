<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

/**
 * An authorization that knows who called. The identity rate limit key (IdentityKey) counts by the caller, and an idempotent
 * endpoint keeps the responses of every caller apart by it.
 *
 * Built-in: the token authorizations (BearerTokenAuthorization, HeaderApiKeyAuthentication, QueryApiKeyAuthentication,
 * CookieApiKeyAuthentication) return the token, BasicAuthentication returns the user name.
 */
interface AuthorizationIdentityInterface
{
    /**
     * The caller after a successful authorized(), null before it or after a failed one.
     * A stable string that no two callers of the application share (a user id, a token, 'tenant:user' where user ids repeat):
     * a response kept for an Idempotency-Key is sent again only to the identity it was kept for. The rate limit and the
     * idempotency keys hash it before storing.
     */
    public function getIdentity(): ?string;
}
