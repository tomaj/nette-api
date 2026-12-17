<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\SimpleIdentity;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;

/**
 * Services whose class the container does not know: their factory declares only the interface
 */
final class InterfaceTypedFactory
{
    public static function editor(): ApiAuthorizationInterface
    {
        return new GivenCaller(true, new SimpleIdentity(2, ['editor']));
    }

    public static function withoutIdentities(): ApiAuthorizationInterface
    {
        return new ShiftAuthorization(known: true, onShift: true);
    }
}
