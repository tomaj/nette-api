<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Pagination\PaginationKeys;

final class PaginationKeysTest extends TestCase
{
    public function testTheDefaultsAreDataMetaAndLinks(): void
    {
        $keys = new PaginationKeys();

        $this->assertSame('data', $keys->data);
        $this->assertSame('meta', $keys->meta);
        $this->assertSame('links', $keys->links);
    }

    /**
     * @return \Iterator<string, array{string, string, string, string}>
     */
    public static function badKeys(): \Iterator
    {
        yield 'empty data' => ['', 'meta', 'links', 'A key of a paginated response cannot be empty.'];
        yield 'empty meta' => ['data', '', 'links', 'A key of a paginated response cannot be empty.'];
        yield 'empty links' => ['data', 'meta', '', 'A key of a paginated response cannot be empty.'];
        yield 'data as meta' => ['x', 'x', 'links', "The keys of a paginated response must differ, got data 'x', meta 'x' and links 'links'."];
        yield 'data as links' => ['x', 'meta', 'x', "The keys of a paginated response must differ, got data 'x', meta 'meta' and links 'x'."];
        yield 'meta as links' => ['data', 'x', 'x', "The keys of a paginated response must differ, got data 'data', meta 'x' and links 'x'."];
    }

    #[DataProvider('badKeys')]
    public function testKeysThatCannotWorkAreRefused(string $data, string $meta, string $links, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new PaginationKeys($data, $meta, $links);
    }
}
