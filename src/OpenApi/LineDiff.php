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
    private const int CONTEXT = 3;

    /** with more changed lines than this the changed middle is shown as removed and added whole, to cap time and memory */
    private const int MAX_EDITS = 1000;

    /**
     * @return string empty when the texts have the same lines, a missing final newline is not a change
     */
    public static function unified(string $from, string $to, string $fromName, string $toName): string
    {
        $fromLines = self::lines($from);
        $toLines = self::lines($to);
        if ($fromLines === $toLines) {
            return '';
        }

        $operations = self::operations($fromLines, $toLines);

        $out = ['--- ' . $fromName, '+++ ' . $toName];
        $count = count($operations);
        $start = 0;
        while ($start < $count) {
            if ($operations[$start][0] === ' ') {
                $start++;
                continue;
            }
            $begin = max(0, $start - self::CONTEXT);
            $end = $start;
            for ($i = $start; $i < $count; $i++) {
                if ($operations[$i][0] !== ' ') {
                    $end = $i;
                } elseif ($i - $end > 2 * self::CONTEXT) {
                    break;
                }
            }
            $end += self::CONTEXT;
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
     * Myers' O(ND) shortest edit script, N the lines and D the changed lines.
     *
     * @param list<string> $from
     * @param list<string> $to
     * @return list<array{string, string}>
     */
    private static function middle(array $from, array $to): array
    {
        $rows = count($from);
        $columns = count($to);
        $furthest = [1 => 0];
        $trace = [];
        for ($edits = 0; $edits <= min($rows + $columns, self::MAX_EDITS); $edits++) {
            $trace[] = $furthest;
            for ($k = -$edits; $k <= $edits; $k += 2) {
                $x = $k === -$edits || ($k !== $edits && $furthest[$k - 1] < $furthest[$k + 1])
                    ? $furthest[$k + 1]
                    : $furthest[$k - 1] + 1;
                $y = $x - $k;
                while ($x < $rows && $y < $columns && $from[$x] === $to[$y]) {
                    $x++;
                    $y++;
                }
                $furthest[$k] = $x;
                if ($x >= $rows && $y >= $columns) {
                    return self::script($trace, $from, $to, $edits);
                }
            }
        }

        return [
            ...array_map(static fn (string $line): array => ['-', $line], $from),
            ...array_map(static fn (string $line): array => ['+', $line], $to),
        ];
    }

    /**
     * @param list<array<int, int>> $trace the furthest x of every diagonal before each number of edits
     * @param list<string> $from
     * @param list<string> $to
     * @return list<array{string, string}>
     */
    private static function script(array $trace, array $from, array $to, int $edits): array
    {
        $operations = [];
        $x = count($from);
        $y = count($to);
        for ($d = $edits; $d >= 0; $d--) {
            $k = $x - $y;
            if ($d === 0) {
                $previousX = 0;
                $previousY = 0;
            } else {
                $previousK = $k === -$d || ($k !== $d && $trace[$d][$k - 1] < $trace[$d][$k + 1]) ? $k + 1 : $k - 1;
                $previousX = $trace[$d][$previousK];
                $previousY = $previousX - $previousK;
            }
            while ($x > $previousX && $y > $previousY) {
                $operations[] = [' ', $from[--$x]];
                $y--;
            }
            if ($d > 0) {
                $operations[] = $x === $previousX ? ['+', $to[--$y]] : ['-', $from[--$x]];
            }
        }

        return array_reverse($operations);
    }
}
