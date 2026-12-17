<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use PHPUnit\Framework\Assert;

/**
 * Runs 8 processes that try to take the same 25 keys at the same moment, returns how many times a key was taken
 */
final class ParallelRequests
{
    public const int KEYS = 25;

    /**
     * @param string $type phpredis, predis or file
     * @param string $target host:port of Redis or the directory of the FileStorage
     */
    public static function run(string $type, string $target, string $prefix): int
    {
        $startAt = sprintf('%.6F', microtime(true) + 0.5);
        $processes = [];
        for ($i = 0; $i < 8; $i++) {
            $command = [PHP_BINARY, __DIR__ . '/idempotency-worker.php', $type, $target, $prefix, (string) self::KEYS, $startAt];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            Assert::assertIsResource($process);
            $processes[] = [$process, $pipes];
        }
        $acquired = 0;
        foreach ($processes as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            proc_close($process);
            Assert::assertMatchesRegularExpression('~^\d+$~', $output, $errors);
            $acquired += (int) $output;
        }

        return $acquired;
    }
}
