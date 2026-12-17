<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;

/**
 * Articles with a version that grows with every change, kept in a JSON file in place of a database
 */
final class Articles
{
    public function __construct(private readonly string $file)
    {
    }

    /**
     * @return array{id: int, title: string, version: int, updated_at: string}|null
     */
    public function find(int $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * @return list<array{id: int, title: string, version: int, updated_at: string}>
     */
    public function list(): array
    {
        return array_values($this->all());
    }

    /**
     * Writes only over the version the caller has read, like UPDATE ... WHERE id = ? AND version = ?
     */
    public function rename(int $id, string $title, int $version): bool
    {
        $handle = fopen($this->file . '.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock the articles');
        }
        try {
            $articles = $this->all();
            if (($articles[$id]['version'] ?? null) !== $version) {
                return false;
            }
            $articles[$id] = ['id' => $id, 'title' => $title, 'version' => $version + 1, 'updated_at' => new DateTimeImmutable()->format(DATE_ATOM)];
            FileSystem::write($this->file, Json::encode($articles));
            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<int, array{id: int, title: string, version: int, updated_at: string}>
     */
    private function all(): array
    {
        if (is_file($this->file)) {
            return Json::decode(FileSystem::read($this->file), forceArrays: true);
        }

        return [1 => ['id' => 1, 'title' => 'Conditional requests', 'version' => 1, 'updated_at' => '2026-01-15T10:00:00+00:00']];
    }
}
