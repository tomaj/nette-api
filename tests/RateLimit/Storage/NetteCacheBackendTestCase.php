<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\RateLimit\Storage;

use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Tomaj\NetteApi\RateLimit\Storage\NetteCacheStorage;
use Tomaj\NetteApi\RateLimit\Storage\RateLimitStorageInterface;

/**
 * The shared expectations and invariants with a storage of Nette Caching that expires values by the real clock.
 * The counters of storage() never expire, the tests run on a simulated clock (see NonExpiringNetteStorage).
 */
abstract class NetteCacheBackendTestCase extends StorageTestCase
{
    abstract protected function backend(): Storage;

    #[\Override]
    protected function storage(): RateLimitStorageInterface
    {
        return new NetteCacheStorage($this->cacheStorage());
    }

    private function cacheStorage(): Storage
    {
        return new NonExpiringNetteStorage($this->backend());
    }

    /**
     * A run stalled longer than the TTL (a loaded machine) must not find fresh counters, while the simulated clock of the test still counts them
     */
    public function testCountersOfTheTestStorageDoNotExpire(): void
    {
        $storage = $this->cacheStorage();
        // the backend keeps time() plus the seconds Cache::save() passes, so -10 is a counter that expired 10 seconds ago, without waiting for it
        $storage->write('counter', [1_000_020, 2], [Cache::Expire => -10]);
        $this->assertSame([1_000_020, 2], $storage->read('counter'));
    }
}
