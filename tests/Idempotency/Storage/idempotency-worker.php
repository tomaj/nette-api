<?php

declare(strict_types=1);

use Nette\Caching\Storages\FileStorage;
use Predis\Client;
use Tomaj\NetteApi\Idempotency\Storage\NetteCacheIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;

// One of the parallel clients of ParallelRequests: tries to take every key once, prints how many it got
require __DIR__ . '/../../../vendor/autoload.php';

[, $type, $target, $prefix, $keys, $startAt] = $argv;
if ($type === 'file') {
    $storage = new NetteCacheIdempotencyStorage(new FileStorage($target), $target . '/locks', $prefix);
} else {
    [$host, $port] = explode(':', $target);
    if ($type === 'phpredis') {
        $client = new Redis();
        $client->connect($host, (int) $port, 2.0);
    } else {
        $client = new Client(['host' => $host, 'port' => (int) $port]);
    }
    $storage = new RedisIdempotencyStorage($client, $prefix);
}
// all clients start at the same moment
usleep(max(0, (int) (((float) $startAt - microtime(true)) * 1_000_000)));
$acquired = 0;
for ($i = 0; $i < (int) $keys; $i++) {
    $acquired += (int) ($storage->acquire('key-' . $i, 'fingerprint', bin2hex(random_bytes(8)), 60) === null);
}
echo $acquired;
