<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Security;

use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Tomaj\NetteApi\Authorization\IdentityResolverInterface;

/**
 * The people of the newsroom by their API token. The token of the printer is valid and belongs to nobody.
 */
final class NewsroomIdentities implements IdentityResolverInterface
{
    public const array TOKENS = [
        'token-of-anna-the-admin' => '*',
        'token-of-olga-the-owner' => '*',
        'token-of-emil-the-editor' => '*',
        'token-of-clara-the-chief' => '*',
        'token-of-rudo-the-reader' => '*',
        'token-of-nora-without-roles' => '*',
        'token-of-the-printer' => '*',
    ];

    /** @var list<string> tokens resolveIdentity() was asked for */
    public array $asked = [];

    #[\Override]
    public function resolveIdentity(string $token): ?IIdentity
    {
        $this->asked[] = $token;
        return match ($token) {
            'token-of-anna-the-admin' => new SimpleIdentity(1, ['admin'], ['name' => 'Anna']),
            'token-of-olga-the-owner' => new SimpleIdentity(6, ['admin', 'editor'], ['name' => 'Olga']),
            'token-of-emil-the-editor' => new SimpleIdentity(2, ['editor'], ['name' => 'Emil']),
            'token-of-clara-the-chief' => new SimpleIdentity(3, ['editor', 'chief'], ['name' => 'Clara']),
            'token-of-rudo-the-reader' => new SimpleIdentity(4, ['reader'], ['name' => 'Rudo']),
            'token-of-nora-without-roles' => new SimpleIdentity(5, [], ['name' => 'Nora']),
            default => null,
        };
    }
}
