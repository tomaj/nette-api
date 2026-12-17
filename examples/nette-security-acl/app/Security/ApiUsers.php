<?php

declare(strict_types=1);

namespace App\Security;

use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Tomaj\NetteApi\Authorization\IdentityResolverInterface;
use Tomaj\NetteApi\Misc\TokenRepositoryInterface;

/**
 * Who a bearer token belongs to. A real application reads the tokens and the users from its database.
 */
final class ApiUsers implements TokenRepositoryInterface, IdentityResolverInterface
{
    /** token => [user id, roles, name]; null for a token of a machine that is no user */
    private const array TOKENS = [
        'reader-token' => [1, ['reader'], 'Rudo'],
        'editor-token' => [2, ['editor'], 'Emil'],
        'chief-token' => [3, ['editor', 'chief'], 'Clara'],
        'admin-token' => [4, ['admin'], 'Anna'],
        'printer-token' => null,
    ];

    public function validToken(string $token): bool
    {
        return array_key_exists($token, self::TOKENS);
    }

    public function ipRestrictions(string $token): ?string
    {
        return '*';
    }

    /**
     * Asked only for a token that validToken() accepted. Null means the token is fine and belongs to nobody:
     * an endpoint with rules then answers 401, an endpoint without rules lets it in.
     */
    public function resolveIdentity(string $token): ?IIdentity
    {
        $user = self::TOKENS[$token] ?? null;
        if ($user === null) {
            return null;
        }
        [$id, $roles, $name] = $user;
        return new SimpleIdentity($id, $roles, ['name' => $name]);
    }
}
