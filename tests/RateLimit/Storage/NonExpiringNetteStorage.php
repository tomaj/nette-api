<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\RateLimit\Storage;

use Nette\Caching\Cache;
use Nette\Caching\Storage;

/**
 * Saves the values to a storage of Nette Caching without their expiration, so the storage never expires the counters of a test.
 *
 * The tests count by a simulated clock, FileStorage and SQLiteStorage expire a value by the real clock. A run stalled longer
 * than the TTL (a loaded machine, a few seconds for the short intervals) would find a fresh counter that the simulated time still counts.
 */
final readonly class NonExpiringNetteStorage implements Storage
{
    public function __construct(private Storage $storage)
    {
    }

    #[\Override]
    public function read(string $key): mixed
    {
        return $this->storage->read($key);
    }

    #[\Override]
    public function lock(string $key): void
    {
        $this->storage->lock($key);
    }

    #[\Override]
    public function write(string $key, mixed $data, array $dependencies): void
    {
        unset($dependencies[Cache::Expire]);
        $this->storage->write($key, $data, $dependencies);
    }

    #[\Override]
    public function remove(string $key): void
    {
        $this->storage->remove($key);
    }

    #[\Override]
    public function clean(array $conditions): void
    {
        $this->storage->clean($conditions);
    }
}
