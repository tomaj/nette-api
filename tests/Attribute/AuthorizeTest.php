<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Attribute;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler;
use Tomaj\NetteApi\Test\Security\Handlers\BanReaderHandler;
use Tomaj\NetteApi\Test\Security\Handlers\PrivilegeWithoutResourceHandler;
use Tomaj\NetteApi\Test\Security\Handlers\PublishArticleHandler;
use Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler;

/**
 * Issue 208: the repeatable #[Authorize] attribute with a role, a resource and a privilege.
 */
final class AuthorizeTest extends TestCase
{
    public function testARuleKeepsWhatItWasGiven(): void
    {
        $rule = new Authorize('editor', 'article', 'edit');

        $this->assertSame(['editor', 'article', 'edit'], [$rule->role, $rule->resource, $rule->privilege]);
        $this->assertSame(['role' => 'editor', 'resource' => 'article', 'privilege' => 'edit'], $rule->toArray());
    }

    public function testThePartsARuleLeavesOutAreNotWritten(): void
    {
        $this->assertSame(['role' => 'admin'], new Authorize(role: 'admin')->toArray());
        $this->assertSame(['resource' => 'article'], new Authorize(resource: 'article')->toArray());
        $this->assertSame(['resource' => 'article', 'privilege' => 'edit'], new Authorize(resource: 'article', privilege: 'edit')->toArray());
    }

    /**
     * @return \Iterator<string, array{array<string, string>, string}>
     */
    public static function rulesThatSayNothing(): \Iterator
    {
        yield 'nothing' => [[], 'An authorization rule needs a role or a resource.'];
        yield 'only a privilege' => [['privilege' => 'edit'], "An authorization rule needs a role or a resource, the privilege 'edit' alone says nothing."];
        yield 'a privilege of a role' => [['role' => 'editor', 'privilege' => 'edit'], "An authorization rule has the privilege 'edit' and no resource, and a privilege belongs to a resource."];
        yield 'empty role' => [['role' => ''], 'An authorization rule has an empty role. Leave it out or name it.'];
        yield 'empty resource' => [['role' => 'admin', 'resource' => ''], 'An authorization rule has an empty resource. Leave it out or name it.'];
        yield 'empty privilege' => [['resource' => 'article', 'privilege' => ''], 'An authorization rule has an empty privilege. Leave it out or name it.'];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[DataProvider('rulesThatSayNothing')]
    public function testARuleThatWouldLetEveryoneInIsRefused(array $arguments, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new Authorize(...$arguments);
    }

    public function testTheRulesOfAClassAreReadInTheOrderTheyAreWritten(): void
    {
        $this->assertEquals(
            [new Authorize(role: 'editor'), new Authorize(resource: 'article', privilege: 'publish')],
            Authorize::ofClass(PublishArticleHandler::class),
        );
        $this->assertEquals([new Authorize(role: 'admin')], Authorize::ofClass(AdminReportHandler::class));
        $this->assertSame([], Authorize::ofClass(WhoAmIHandler::class));
    }

    public function testTheRulesOfAParentClassApplyToTheChild(): void
    {
        $this->assertEquals(
            [new Authorize(resource: 'report'), new Authorize(role: 'admin')],
            Authorize::ofClass(BanReaderHandler::class),
        );
    }

    public function testAnInvalidRuleOnAClassIsNotSkipped(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("the privilege 'edit' alone says nothing");
        Authorize::ofClass(PrivilegeWithoutResourceHandler::class);
    }
}
