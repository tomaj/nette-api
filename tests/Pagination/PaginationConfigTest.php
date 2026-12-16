<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Pagination\InvalidPaginationException;
use Tomaj\NetteApi\Pagination\PaginationConfig;
use Tomaj\NetteApi\Pagination\PaginationKeys;

final class PaginationConfigTest extends TestCase
{
    private const string SECRET = 'a-secret-of-32-characters-or-more';

    public function testTheOffsetHelpersUseTheConfiguredLimits(): void
    {
        $config = new PaginationConfig(defaultLimit: 5, maxLimit: 8);

        $this->assertSame(5, $config->offsetFromParams([])->limit);
        $this->assertSame(8, $config->offsetFromValues('2', '8')->limit);
        $this->assertSame(2, $config->offsetFromValues('2', '8')->page);
        $this->assertSame(8, $config->offsetParams()[1]->getOpenApiSchema()['maximum']);
        $this->assertSame(5, $config->offsetParams()[1]->getDefault());
        $this->expectException(InvalidPaginationException::class);
        $config->offsetFromParams(['limit' => '9']);
    }

    public function testTheCursorHelpersUseTheConfiguredLimitsAndSecret(): void
    {
        $config = new PaginationConfig(defaultLimit: 5, maxLimit: 8, cursorSecret: self::SECRET);
        $cursor = $config->cursorFromParams([])->encode(['a' => 1]);

        $this->assertSame(5, $config->cursorFromParams([])->limit);
        $this->assertSame(['a' => 1], $config->cursorFromValues($cursor, '8')->cursor);
        $this->assertSame(8, $config->cursorFromValues($cursor, '8')->limit);
        $this->assertSame(8, $config->cursorParams()[1]->getOpenApiSchema()['maximum']);
        $this->assertSame(5, $config->cursorParams()[1]->getDefault());
    }

    public function testACursorWithoutASecretSaysWhereToSetIt(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('set api.pagination.cursorSecret');
        new PaginationConfig()->cursorFromParams([]);
    }

    public function testTheResponsesAndOutputsUseTheConfiguredKeys(): void
    {
        $config = new PaginationConfig(cursorSecret: self::SECRET, keys: new PaginationKeys('items', 'paging', 'urls'));

        $offset = $config->offsetResponse([], $config->offsetFromParams([]), 0);
        $cursor = $config->cursorResponse([], $config->cursorFromParams([]));

        $this->assertSame(['items', 'paging'], array_keys($offset->getPayload()));
        $this->assertSame(['items', 'paging'], array_keys($cursor->getPayload()));
        $this->assertSame(['items', 'paging'], json_decode($config->offsetOutput(['type' => 'object'])->getSchema(), true)['required']);
        $this->assertSame(['items', 'paging'], json_decode($config->cursorOutput(['type' => 'object'])->getSchema(), true)['required']);
    }

    /**
     * @return \Iterator<string, array{int, int, ?string, string}>
     */
    public static function bad(): \Iterator
    {
        yield 'default zero' => [0, 100, null, 'The default limit must be at least 1, got 0.'];
        yield 'max under default' => [20, 10, null, 'The max limit 10 cannot be lower than the default limit 20.'];
        yield 'short secret' => [20, 100, 'short', 'The cursor secret must have at least 16 characters, so that nobody can guess it.'];
    }

    #[DataProvider('bad')]
    public function testSettingsThatCannotWorkAreRefused(int $default, int $max, ?string $secret, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new PaginationConfig($default, $max, $secret);
    }

    public function testASecretOfExactlyTheMinimumLengthIsAllowed(): void
    {
        $this->assertSame(str_repeat('s', 16), new PaginationConfig(cursorSecret: str_repeat('s', 16))->cursorSecret);
    }
}
