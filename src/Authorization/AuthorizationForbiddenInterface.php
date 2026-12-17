<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Authorization;

/**
 * An authorization that tells a caller it does not know (401) from one it knows and does not let in (403).
 *
 * Built-in: AclAuthorization. Your own authorization can implement it too, it needs no nette/security.
 */
interface AuthorizationForbiddenInterface extends ApiAuthorizationInterface
{
    /**
     * True when the last authorized() refused a caller it knows: the response is 403 from
     * ErrorHandlerInterface::handleForbidden() instead of 401 from handleAuthorization().
     */
    public function isForbidden(): bool;
}
