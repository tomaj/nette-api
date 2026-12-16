<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Pagination\PaginationConfig;

final class PaginationExtensionTest extends TestCase
{
    public function testWithoutTheSectionTheDefaultsApply(): void
    {
        $config = ContainerFactory::create('api:')->getByType(PaginationConfig::class);

        $this->assertSame(20, $config->defaultLimit);
        $this->assertSame(100, $config->maxLimit);
        $this->assertNull($config->cursorSecret);
        $this->assertSame(['data', 'meta', 'links'], [$config->keys->data, $config->keys->meta, $config->keys->links]);
    }

    public function testTheSectionIsReadFromNeon(): void
    {
        $config = ContainerFactory::create(<<<'NEON'
            api:
                pagination:
                    defaultLimit: 10
                    maxLimit: 50
                    cursorSecret: a-secret-of-32-characters-or-more
                    keys: {data: items, meta: paging, links: urls}
            NEON)->getByType(PaginationConfig::class);

        $this->assertSame(10, $config->defaultLimit);
        $this->assertSame(50, $config->maxLimit);
        $this->assertSame('a-secret-of-32-characters-or-more', $config->cursorSecret);
        $this->assertSame(['items', 'paging', 'urls'], [$config->keys->data, $config->keys->meta, $config->keys->links]);
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function invalid(): \Iterator
    {
        yield 'unknown key' => ['pagination: {defaltLimit: 5}', "Unexpected item 'api › pagination › defaltLimit', did you mean 'defaultLimit'? Allowed keys in api.pagination: defaultLimit, maxLimit, cursorSecret, keys."];
        yield 'unknown key of keys' => ['pagination: {keys: {item: x}}', "Unexpected item 'api › pagination › keys › item'. Allowed keys in api.pagination.keys: data, meta, links."];
        yield 'default limit text' => ['pagination: {defaultLimit: many}', "The item 'api › pagination › defaultLimit' expects to be int, 'many' given. Use a whole number from 1, for example defaultLimit: 20."];
        yield 'secret number' => ['pagination: {cursorSecret: 5}', "The item 'api › pagination › cursorSecret' expects to be null or string, 5 given. Use a secret of at least 16 characters, for example cursorSecret: %env.API_CURSOR_SECRET%."];
        yield 'pagination scalar' => ['pagination: 5', "The item 'api › pagination' expects to be array, 5 given. pagination is a map, for example pagination: {defaultLimit: 20, maxLimit: 100, cursorSecret: %env.API_CURSOR_SECRET%}."];
        yield 'default limit zero' => ['pagination: {defaultLimit: 0}', 'api.pagination: The default limit must be at least 1, got 0. Example: pagination: {defaultLimit: 20, maxLimit: 100, cursorSecret: %env.API_CURSOR_SECRET%}.'];
        yield 'max under default' => ['pagination: {defaultLimit: 50, maxLimit: 10}', 'api.pagination: The max limit 10 cannot be lower than the default limit 50. Example:'];
        yield 'short secret' => ['pagination: {cursorSecret: short}', 'api.pagination: The cursor secret must have at least 16 characters, so that nobody can guess it. Example:'];
        yield 'same keys' => ['pagination: {keys: {data: x, meta: x}}', "api.pagination: The keys of a paginated response must differ, got data 'x', meta 'x' and links 'links'. Example:"];
        yield 'empty key' => ["pagination: {keys: {links: ''}}", 'api.pagination: A key of a paginated response cannot be empty. Example:'];
    }

    #[DataProvider('invalid')]
    public function testAMistakeInTheSectionFailsTheCompilationWithAHint(string $option, string $message): void
    {
        try {
            ContainerFactory::compile("api:\n    " . $option);
            $this->fail('The section was accepted.');
        } catch (InvalidConfigurationException $exception) {
            // nette/schema separates the path of an item with no-break spaces
            $this->assertStringContainsString($message, str_replace("\u{a0}", ' ', $exception->getMessage()));
        }
    }

    public function testTheSecretCanComeFromADynamicEnvParameter(): void
    {
        $neon = "api:\n    pagination: {cursorSecret: %env.API_CURSOR_SECRET%}";

        $config = ContainerFactory::create($neon, dynamic: ['env' => ['API_CURSOR_SECRET' => 'a-secret-of-32-characters-or-more']])->getByType(PaginationConfig::class);

        $this->assertSame('a-secret-of-32-characters-or-more', $config->cursorSecret);
    }

    public function testAShortSecretFromEnvFailsWhenTheServiceIsCreated(): void
    {
        $container = ContainerFactory::create("api:\n    pagination: {cursorSecret: %env.API_CURSOR_SECRET%}", dynamic: ['env' => ['API_CURSOR_SECRET' => 'short']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least 16 characters');
        $container->getByType(PaginationConfig::class);
    }
}
