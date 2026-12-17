<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Authorization;

use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\NetteUserAuthorization;
use Tomaj\NetteApi\Test\Security\MemoryUserStorage;

/**
 * Issue 208: an endpoint for the user who is logged in to the application through Nette\Security\User.
 */
final class NetteUserAuthorizationTest extends TestCase
{
    public function testALoggedInUserIsLetInWithTheIdentity(): void
    {
        $user = new User(new MemoryUserStorage());
        $anna = new SimpleIdentity(42, ['admin'], ['name' => 'Anna']);
        $user->login($anna);
        $authorization = new NetteUserAuthorization($user);
        $this->assertNull($authorization->getSecurityIdentity(), 'nobody was asked yet');
        $this->assertNull($authorization->getIdentity());

        $this->assertTrue($authorization->authorized());
        $this->assertSame($anna, $authorization->getSecurityIdentity());
        $this->assertSame('42', $authorization->getIdentity());
        $this->assertNull($authorization->getErrorMessage());
    }

    public function testNobodyLoggedInIsRefused(): void
    {
        $authorization = new NetteUserAuthorization(new User(new MemoryUserStorage()));

        $this->assertFalse($authorization->authorized());
        $this->assertSame('User is not logged in', $authorization->getErrorMessage());
        $this->assertNull($authorization->getSecurityIdentity());
        $this->assertNull($authorization->getIdentity());
    }

    /**
     * Nette keeps the identity of a user after logout(false), such a user is not logged in.
     */
    public function testAnIdentityKeptAfterLogoutIsNotACaller(): void
    {
        $user = new User(new MemoryUserStorage());
        $user->login(new SimpleIdentity(42, ['admin']));
        $authorization = new NetteUserAuthorization($user);
        $this->assertTrue($authorization->authorized());

        $user->logout(false);
        $this->assertInstanceOf(IIdentity::class, $user->getIdentity());
        $this->assertFalse($authorization->authorized());
        $this->assertNull($authorization->getSecurityIdentity());
        $this->assertNull($authorization->getIdentity());
        $this->assertSame('User is not logged in', $authorization->getErrorMessage());

        $user->login(new SimpleIdentity('emil', ['editor']));
        $this->assertTrue($authorization->authorized());
        $this->assertSame('emil', $authorization->getIdentity());
        $this->assertNull($authorization->getErrorMessage(), 'the message of the request before is forgotten');
    }

    public function testItLogsNobodyInOrOut(): void
    {
        $storage = new MemoryUserStorage();
        $user = new User($storage);
        new NetteUserAuthorization($user)->authorized();
        $this->assertSame([false, null, null], $storage->getState());

        $user->login(new SimpleIdentity(42, ['admin']));
        $state = $storage->getState();
        new NetteUserAuthorization($user)->authorized();
        $this->assertSame($state, $storage->getState());
    }
}
