<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\Authorizator;

/**
 * The newsroom during an audit: nobody may do anything
 */
final class ClosedPermission implements Authorizator
{
    #[\Override]
    public function isAllowed(?string $role, ?string $resource, ?string $privilege): bool
    {
        return false;
    }
}
