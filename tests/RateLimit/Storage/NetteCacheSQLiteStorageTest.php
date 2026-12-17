<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\RateLimit\Storage;

use Nette\Caching\Storage;
use Nette\Caching\Storages\SQLiteStorage;

/**
 * The shared expectations and invariants with the SQLiteStorage of Nette Caching
 */
final class NetteCacheSQLiteStorageTest extends NetteCacheBackendTestCase
{
    #[\Override]
    protected function backend(): Storage
    {
        return new SQLiteStorage(':memory:');
    }
}
