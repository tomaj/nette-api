<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\RateLimit\Storage;

/**
 * A stream wrapper whose path never has the inode of the file opened from it, as if the lock file
 * were deleted and created again between every open and lock (a temp cleaner in a loop, or a file system
 * where the inode of a path and of an open file differ)
 */
final class InodeChangingFileSystem
{
    public const string PROTOCOL = 'inode-changing';

    public static int $opens = 0;

    /** @var resource|null set by PHP for every stream wrapper */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$opens++;
        return true;
    }

    public function stream_lock(int $operation): bool
    {
        return true;
    }

    /**
     * @return array{ino: int}
     */
    public function stream_stat(): array
    {
        return ['ino' => 2];
    }

    /**
     * @return array{mode: int, ino: int}
     */
    public function url_stat(string $path, int $flags): array
    {
        return ['mode' => str_ends_with($path, '.lock') ? 0o100600 : 0o40700, 'ino' => 1];
    }

    public function stream_close(): void
    {
    }
}
