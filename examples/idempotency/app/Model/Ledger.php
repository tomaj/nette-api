<?php

declare(strict_types=1);

namespace App\Model;

/**
 * What the handlers did, as lists of rows in one JSON file. The PHP web server answers with several processes,
 * so the file is locked for every read and write. In a real app this is the database.
 */
final class Ledger
{
    public function __construct(private readonly string $file)
    {
    }

    /**
     * Adds a row to a list and returns its number, the first row is 1
     *
     * @param array<string, mixed> $row
     */
    public function add(string $list, array $row): int
    {
        return $this->locked(static function (array &$lists) use ($list, $row): int {
            $lists[$list][] = $row;
            return count($lists[$list]);
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $list, int $number): ?array
    {
        return $this->locked(static fn (array &$lists): ?array => $lists[$list][$number - 1] ?? null);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function replace(string $list, int $number, array $row): void
    {
        $this->locked(static function (array &$lists) use ($list, $number, $row): null {
            $lists[$list][$number - 1] = $row;
            return null;
        });
    }

    /**
     * @return array<string, int> the number of rows of every list
     */
    public function counts(): array
    {
        return $this->locked(static fn (array &$lists): array => array_map(count(...), $lists));
    }

    /**
     * @template T
     * @param callable(array<string, list<array<string, mixed>>>): T $use
     * @return T
     */
    private function locked(callable $use): mixed
    {
        $handle = fopen($this->file, 'c+') ?: throw new \RuntimeException("Cannot open $this->file");
        flock($handle, LOCK_EX);
        try {
            $lists = json_decode(stream_get_contents($handle) ?: '{}', true, flags: JSON_THROW_ON_ERROR);
            $result = $use($lists);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($lists, JSON_THROW_ON_ERROR));
            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
