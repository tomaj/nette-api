<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

/**
 * A unified diff of two texts, line by line, for the output of api:openapi:export --check.
 *
 * @internal
 */
final class LineDiff
{
    /** above this many cells of the table of common lines the changed middle is shown as removed and added whole, to cap memory */
    private const int MAX_CELLS = 1_000_000;

    /**
     * @return string empty when the texts are equal
     */
    public static function unified(string $from, string $to, string $fromName, string $toName, int $context = 3): string
    {
        if ($from === $to) {
            return '';
        }

        $operations = self::operations(self::lines($from), self::lines($to));

        $out = ['--- ' . $fromName, '+++ ' . $toName];
        $count = count($operations);
        $start = 0;
        while ($start < $count) {
            if ($operations[$start][0] === ' ') {
                $start++;
                continue;
            }
            $begin = max(0, $start - $context);
            $end = $start;
            for ($i = $start; $i < $count; $i++) {
                if ($operations[$i][0] !== ' ') {
                    $end = $i;
                } elseif ($i - $end > 2 * $context) {
                    break;
                }
            }
            $end = min($count - 1, $end + $context);
            $out = [...$out, ...self::hunk($operations, $begin, $end)];
            $start = $end + 1;
        }

        return implode("\n", $out) . "\n";
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        return explode("\n", rtrim($text, "\n"));
    }

    /**
     * @param list<array{string, string}> $operations
     * @return list<string>
     */
    private static function hunk(array $operations, int $begin, int $end): array
    {
        $fromLine = 1;
        $toLine = 1;
        foreach (array_slice($operations, 0, $begin) as [$type]) {
            $fromLine += $type !== '+' ? 1 : 0;
            $toLine += $type !== '-' ? 1 : 0;
        }

        $fromCount = 0;
        $toCount = 0;
        $body = [];
        foreach (array_slice($operations, $begin, $end - $begin + 1) as [$type, $line]) {
            $fromCount += $type !== '+' ? 1 : 0;
            $toCount += $type !== '-' ? 1 : 0;
            $body[] = $type . $line;
        }

        return [sprintf('@@ -%d,%d +%d,%d @@', $fromLine, $fromCount, $toLine, $toCount), ...$body];
    }

    /**
     * @param list<string> $from
     * @param list<string> $to
     * @return list<array{string, string}> ' ' kept, '-' removed, '+' added
     */
    private static function operations(array $from, array $to): array
    {
        $prefix = 0;
        $limit = min(count($from), count($to));
        while ($prefix < $limit && $from[$prefix] === $to[$prefix]) {
            $prefix++;
        }
        $suffix = 0;
        while ($suffix < $limit - $prefix && $from[count($from) - 1 - $suffix] === $to[count($to) - 1 - $suffix]) {
            $suffix++;
        }

        $head = array_map(static fn (string $line): array => [' ', $line], array_slice($from, 0, $prefix));
        $tail = array_map(static fn (string $line): array => [' ', $line], array_slice($from, count($from) - $suffix));
        $middle = self::middle(
            array_slice($from, $prefix, count($from) - $prefix - $suffix),
            array_slice($to, $prefix, count($to) - $prefix - $suffix),
        );

        return [...$head, ...$middle, ...$tail];
    }

    /**
     * @param list<string> $from
     * @param list<string> $to
     * @return list<array{string, string}>
     */
    private static function middle(array $from, array $to): array
    {
        $rows = count($from);
        $columns = count($to);
        if (($rows + 1) * ($columns + 1) > self::MAX_CELLS) {
            return [
                ...array_map(static fn (string $line): array => ['-', $line], $from),
                ...array_map(static fn (string $line): array => ['+', $line], $to),
            ];
        }

        // $table[$i][$j] is the length of the longest common run of $from[$i..] and $to[$j..]
        $table = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));
        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $run = $table[$i + 1][$j + 1];
                $table[$i][$j] = $from[$i] === $to[$j]
                    ? ++$run
                    : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $operations = [];
        $i = 0;
        $j = 0;
        while ($i < $rows && $j < $columns) {
            if ($from[$i] === $to[$j]) {
                $operations[] = [' ', $from[$i]];
                $i++;
                $j++;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $operations[] = ['-', $from[$i++]];
            } else {
                $operations[] = ['+', $to[$j++]];
            }
        }
        for (; $i < $rows; $i++) {
            $operations[] = ['-', $from[$i]];
        }
        for (; $j < $columns; $j++) {
            $operations[] = ['+', $to[$j]];
        }

        return $operations;
    }
}
