<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Authorization;

use Nette\Security\Authorizator;
use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\AuthorizationForbiddenInterface;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Test\Security\GivenCaller;
use Tomaj\NetteApi\Test\Security\NewsroomPermission;

/**
 * Issue 208: role and ACL rules on top of another authorization. Nobody known is 401 (not forbidden),
 * a known caller that a rule refuses is 403 (forbidden), and every rule must pass.
 */
final class AclAuthorizationTest extends TestCase
{
    /**
     * @param list<string> $roles
     * @param list<Authorize> $rules
     */
    private static function acl(array $roles, array $rules): AclAuthorization
    {
        return new AclAuthorization(new GivenCaller(true, new SimpleIdentity(7, $roles)), $rules, new NewsroomPermission());
    }

    public function testACallerWithTheRoleIsLetIn(): void
    {
        $acl = self::acl(['reader', 'admin'], [new Authorize(role: 'admin')]);

        $this->assertTrue($acl->authorized());
        $this->assertFalse($acl->isForbidden());
        $this->assertNull($acl->getErrorMessage());
        $this->assertNull($acl->getDeniedRule());
    }

    public function testACallerWithoutTheRoleIsForbidden(): void
    {
        $rule = new Authorize(role: 'admin');
        $acl = self::acl(['editor'], [$rule]);

        $this->assertFalse($acl->authorized());
        $this->assertTrue($acl->isForbidden());
        $this->assertSame('Access denied', $acl->getErrorMessage());
        $this->assertSame($rule, $acl->getDeniedRule());
    }

    /**
     * Like Nette\Security\User::isInRole(): a chief inherits what an editor may do, but is not an editor.
     */
    public function testARoleRuleAsksForExactlyThatRole(): void
    {
        $this->assertFalse(self::acl(['chief'], [new Authorize(role: 'editor')])->authorized());
        $this->assertTrue(self::acl(['chief'], [new Authorize(role: 'chief')])->authorized());
    }

    /**
     * @return \Iterator<string, array{list<string>, string, string|null, bool}>
     */
    public static function resourceRules(): \Iterator
    {
        yield 'the reader views' => [['reader'], 'article', 'view', true];
        yield 'the reader does not edit' => [['reader'], 'article', 'edit', false];
        yield 'the editor edits' => [['editor'], 'article', 'edit', true];
        yield 'the editor views as a reader' => [['editor'], 'article', 'view', true];
        yield 'the editor does not publish' => [['editor'], 'article', 'publish', false];
        yield 'one of two roles is enough' => [['reader', 'chief'], 'article', 'publish', true];
        yield 'the later role is asked too' => [['chief', 'reader'], 'article', 'publish', true];
        yield 'the admin does everything' => [['admin'], 'report', null, true];
        yield 'every privilege needs all of them' => [['editor'], 'article', null, false];
        yield 'nobody without a role' => [[], 'article', 'view', false];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('resourceRules')]
    public function testAResourceRuleAsksTheAuthorizatorForEveryRoleOfTheCaller(array $roles, string $resource, ?string $privilege, bool $allowed): void
    {
        $acl = self::acl($roles, [new Authorize(resource: $resource, privilege: $privilege)]);

        $this->assertSame($allowed, $acl->authorized());
        $this->assertSame(!$allowed, $acl->isForbidden());
    }

    public function testARuleWithARoleAndAResourceNeedsBoth(): void
    {
        $rule = [new Authorize(role: 'editor', resource: 'article', privilege: 'publish')];

        $this->assertTrue(self::acl(['editor', 'chief'], $rule)->authorized());
        $this->assertFalse(self::acl(['chief'], $rule)->authorized(), 'may publish, but is no editor');
        $this->assertFalse(self::acl(['editor'], $rule)->authorized(), 'an editor that may not publish');
    }

    public function testEveryRuleMustPassAndTheFirstRefusedOneIsKept(): void
    {
        $editor = new Authorize(role: 'editor');
        $publish = new Authorize(resource: 'article', privilege: 'publish');

        $both = self::acl(['editor', 'chief'], [$editor, $publish]);
        $this->assertTrue($both->authorized());

        $onlyEditor = self::acl(['editor'], [$editor, $publish]);
        $this->assertFalse($onlyEditor->authorized());
        $this->assertSame($publish, $onlyEditor->getDeniedRule());

        $neither = self::acl(['reader'], [$editor, $publish]);
        $this->assertFalse($neither->authorized());
        $this->assertSame($editor, $neither->getDeniedRule());
    }

    public function testACallerTheInnerAuthorizationRefusesIsNotForbidden(): void
    {
        $inner = new GivenCaller(false, new SimpleIdentity(1, ['admin']), 'Token is not valid');
        $acl = new AclAuthorization($inner, [new Authorize(role: 'admin')]);

        $this->assertFalse($acl->authorized());
        $this->assertFalse($acl->isForbidden(), 'nobody is known, so the answer is 401');
        $this->assertSame('Token is not valid', $acl->getErrorMessage());
        $this->assertNull($acl->getDeniedRule());
        $this->assertNull($acl->getIdentity());
        $this->assertNull($acl->getSecurityIdentity());
    }

    /**
     * The extension wraps an AclAuthorization of the application in its own when the endpoint has rules too:
     * a caller that a rule of the inner one refuses is forbidden as with a single one, not unknown.
     */
    public function testACallerARuleOfAnInnerAclAuthorizationRefusesIsForbidden(): void
    {
        $staff = new Authorize(role: 'editor');
        $acl = new AclAuthorization(self::acl(['reader'], [$staff]), [new Authorize(role: 'reader')]);

        $this->assertFalse($acl->authorized());
        $this->assertTrue($acl->isForbidden(), 'a known caller that a rule refuses is answered 403');
        $this->assertSame('Access denied', $acl->getErrorMessage());
        $this->assertSame($staff, $acl->getDeniedRule());
        $this->assertNull($acl->getIdentity());
        $this->assertNull($acl->getSecurityIdentity());
    }

    public function testACallerAnInnerAclAuthorizationDoesNotKnowIsNotForbidden(): void
    {
        $inner = new AclAuthorization(new GivenCaller(false, null, 'Token is not valid'), [new Authorize(role: 'editor')]);
        $acl = new AclAuthorization($inner, [new Authorize(role: 'admin')]);

        $this->assertFalse($acl->authorized());
        $this->assertFalse($acl->isForbidden(), 'nobody is known, so the answer is 401');
        $this->assertSame('Token is not valid', $acl->getErrorMessage());
        $this->assertNull($acl->getDeniedRule());
    }

    /**
     * AuthorizationForbiddenInterface: an own authorization that knows the caller and refuses it answers 403,
     * also inside the AclAuthorization that the rules of its endpoint add
     */
    public function testACallerAnOwnInnerAuthorizationRefusesAsForbiddenIsForbidden(): void
    {
        $nightDesk = new class implements IdentityAuthorizationInterface, AuthorizationForbiddenInterface {
            public bool $onShift = false;

            public function authorized(): bool
            {
                return $this->onShift;
            }

            public function isForbidden(): bool
            {
                return !$this->onShift;
            }

            public function getErrorMessage(): ?string
            {
                return $this->onShift ? null : 'The night shift starts at 22:00';
            }

            public function getSecurityIdentity(): ?IIdentity
            {
                return new SimpleIdentity(8, ['editor']);
            }

            public function getIdentity(): ?string
            {
                return 'user-8';
            }
        };
        $acl = new AclAuthorization($nightDesk, [new Authorize(role: 'editor')]);

        $this->assertFalse($acl->authorized());
        $this->assertTrue($acl->isForbidden());
        $this->assertSame('The night shift starts at 22:00', $acl->getErrorMessage());
        $this->assertNull($acl->getDeniedRule(), 'no rule refused the caller');

        $nightDesk->onShift = true;
        $this->assertTrue($acl->authorized());
        $this->assertFalse($acl->isForbidden(), 'the answer of the request before is forgotten');
    }

    public function testAValidCallerWithoutAnIdentityIsNotForbidden(): void
    {
        $acl = new AclAuthorization(new GivenCaller(true, null), [new Authorize(role: 'admin')]);

        $this->assertFalse($acl->authorized());
        $this->assertFalse($acl->isForbidden());
        $this->assertSame('Caller identity is not known', $acl->getErrorMessage());
    }

    public function testTheIdentityIsGivenOnlyToACallerThatPassed(): void
    {
        $anna = new SimpleIdentity(1, ['admin']);
        $inner = new GivenCaller(true, $anna);
        $acl = new AclAuthorization($inner, [new Authorize(role: 'admin')]);
        $this->assertNull($acl->getSecurityIdentity(), 'nobody was asked yet');
        $this->assertNull($acl->getIdentity());

        $this->assertTrue($acl->authorized());
        $this->assertSame($anna, $acl->getSecurityIdentity());
        $this->assertSame('user-1', $acl->getIdentity());

        $inner->calledBy(true, new SimpleIdentity(4, ['reader']));
        $this->assertFalse($acl->authorized());
        $this->assertNull($acl->getSecurityIdentity(), 'a refused caller leaves no identity of the request before');
        $this->assertNull($acl->getIdentity());
        $this->assertTrue($acl->isForbidden());

        $inner->calledBy(false, null);
        $this->assertFalse($acl->authorized());
        $this->assertFalse($acl->isForbidden(), 'the answer of the request before is forgotten');
        $this->assertNull($acl->getDeniedRule());

        $inner->calledBy(true, $anna);
        $this->assertTrue($acl->authorized());
        $this->assertNull($acl->getErrorMessage());
        $this->assertSame(4, $inner->asked, 'the inner authorization is asked once per authorized()');
    }

    public function testRoleRulesNeedNoAuthorizator(): void
    {
        $acl = new AclAuthorization(new GivenCaller(true, new SimpleIdentity(1, ['admin'])), [new Authorize(role: 'admin')]);

        $this->assertTrue($acl->authorized());
    }

    public function testTheAuthorizatorGetsTheRoleTheResourceAndThePrivilege(): void
    {
        $authorizator = new class implements Authorizator {
            /** @var list<array{string|null, string|null, string|null}> */
            public array $asked = [];

            public function isAllowed(?string $role, ?string $resource, ?string $privilege): bool
            {
                $this->asked[] = [$role, $resource, $privilege];
                return $role === 'chief';
            }
        };
        $acl = new AclAuthorization(new GivenCaller(true, new SimpleIdentity(3, ['editor', 'chief', 'reader'])), [new Authorize(resource: 'article', privilege: 'publish')], $authorizator);

        $this->assertTrue($acl->authorized());
        $this->assertSame([['editor', 'article', 'publish'], ['chief', 'article', 'publish']], $authorizator->asked);
    }

    public function testWithoutRulesItIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('AclAuthorization needs at least one rule. Without rules use the inner authorization alone.');
        new AclAuthorization(new GivenCaller(true, null), []);
    }

    public function testAResourceRuleWithoutAnAuthorizatorIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("AclAuthorization has a rule for the resource 'article' and no Nette\\Security\\Authorizator to ask. Pass the authorizator (for example a Nette\\Security\\Permission).");
        new AclAuthorization(new GivenCaller(true, null), [new Authorize(role: 'admin'), new Authorize(resource: 'article')]);
    }

    public function testSomethingThatIsNoRuleIsRefused(): void
    {
        $this->expectException(\TypeError::class);
        /** @phpstan-ignore argument.type */
        new AclAuthorization(new GivenCaller(true, new SimpleIdentity(1, ['admin'])), [['role' => 'admin']]);
    }

    public function testItTellsWhatItWraps(): void
    {
        $inner = new GivenCaller(true, null);
        $rules = [new Authorize(role: 'admin'), new Authorize(role: 'editor')];
        $acl = new AclAuthorization($inner, $rules);

        $this->assertSame($inner, $acl->getAuthorization());
        $this->assertSame($rules, $acl->getRules());
        $this->assertSame($inner, AclAuthorization::unwrap($acl));
        $this->assertSame($inner, AclAuthorization::unwrap($inner), 'another authorization is itself');
        $none = new NoAuthorization();
        $this->assertSame($none, AclAuthorization::unwrap($none));
    }
}
