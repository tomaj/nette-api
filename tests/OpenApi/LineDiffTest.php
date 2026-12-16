<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\OpenApi\LineDiff;

/**
 * The diff api:openapi:export --check prints (issue #206)
 */
final class LineDiffTest extends TestCase
{
    public function testEqualTextsHaveNoDiff(): void
    {
        $this->assertSame('', LineDiff::unified("a\nb\n", "a\nb\n", 'old', 'new'));
    }

    /**
     * @return \Iterator<string, array{string, string, string}>
     */
    public static function provideDiffs(): \Iterator
    {
        yield 'a changed line with three lines of context' => [
            "a\nb\nc\nd\ne\nf\ng\nh\n",
            "a\nb\nc\nX\ne\nf\ng\nh\n",
            "--- old\n+++ new\n@@ -1,7 +1,7 @@\n a\n b\n c\n-d\n+X\n e\n f\n g\n",
        ];
        yield 'an added line' => [
            "a\n",
            "a\nb\n",
            "--- old\n+++ new\n@@ -1,1 +1,2 @@\n a\n+b\n",
        ];
        yield 'a removed first line' => [
            "a\nb\n",
            "b\n",
            "--- old\n+++ new\n@@ -1,2 +1,1 @@\n-a\n b\n",
        ];
        yield 'changes that interleave with kept lines' => [
            "a\nb\nc\nd\n",
            "a\nx\nc\ny\nd\n",
            "--- old\n+++ new\n@@ -1,4 +1,5 @@\n a\n-b\n+x\n c\n+y\n d\n",
        ];
        yield 'the longest run of common lines is kept when a shorter one is possible' => [
            "P\na\nb\nc\nQ\n",
            "R\nc\na\nb\nS\n",
            "--- old\n+++ new\n@@ -1,5 +1,5 @@\n-P\n+R\n+c\n a\n b\n-c\n-Q\n+S\n",
        ];
        yield 'a kept line is the last one of equal candidates' => [
            "a\nc\nd\nd\n",
            "b\nb\nb\nd\na\n",
            "--- old\n+++ new\n@@ -1,4 +1,5 @@\n-a\n-c\n+b\n+b\n+b\n d\n-d\n+a\n",
        ];
        yield 'new lines before and after the kept line' => [
            "a\nd\n",
            "b\nb\nb\nd\na\na\n",
            "--- old\n+++ new\n@@ -1,2 +1,6 @@\n-a\n+b\n+b\n+b\n d\n+a\n+a\n",
        ];
        yield 'a removal comes before the additions it is shortest with' => [
            "b\na\nb\n",
            "a\nc\nb\na\n",
            "--- old\n+++ new\n@@ -1,3 +1,4 @@\n-b\n a\n+c\n b\n+a\n",
        ];
        yield 'a missing final newline is not a change' => [
            "a\nb",
            "a\nc\n",
            "--- old\n+++ new\n@@ -1,2 +1,2 @@\n a\n-b\n+c\n",
        ];
    }

    #[DataProvider('provideDiffs')]
    public function testDiff(string $from, string $to, string $expected): void
    {
        $this->assertSame($expected, LineDiff::unified($from, $to, 'old', 'new'));
    }

    public function testFarApartChangesAreTwoHunks(): void
    {
        $from = implode("\n", array_map(static fn (int $i): string => 'l' . $i, range(1, 20))) . "\n";
        $to = str_replace(["l2\n", "l19\n"], ["X\n", "Y\n"], $from);

        $this->assertSame(
            "--- old\n+++ new\n"
            . "@@ -1,5 +1,5 @@\n l1\n-l2\n+X\n l3\n l4\n l5\n"
            . "@@ -16,5 +16,5 @@\n l16\n l17\n l18\n-l19\n+Y\n l20\n",
            LineDiff::unified($from, $to, 'old', 'new'),
        );
    }

    public function testChangesJustFartherThanTheDoubleContextAreTwoHunks(): void
    {
        $from = implode("\n", array_map(static fn (int $i): string => 'l' . $i, range(1, 14))) . "\n";
        // l3 and l11 have 7 kept lines between them, one more than twice the context
        $to = str_replace(["l3\n", "l11\n"], ["X\n", "Y\n"], $from);

        $this->assertSame(
            "--- old\n+++ new\n"
            . "@@ -1,6 +1,6 @@\n l1\n l2\n-l3\n+X\n l4\n l5\n l6\n"
            . "@@ -8,7 +8,7 @@\n l8\n l9\n l10\n-l11\n+Y\n l12\n l13\n l14\n",
            LineDiff::unified($from, $to, 'old', 'new'),
        );
    }

    public function testChangesCloserThanTheDoubleContextShareOneHunk(): void
    {
        $from = implode("\n", array_map(static fn (int $i): string => 'l' . $i, range(1, 12))) . "\n";
        // l3 and l10 have 6 kept lines between them, exactly twice the context
        $to = str_replace(["l3\n", "l10\n"], ["X\n", "Y\n"], $from);

        $this->assertSame(
            "--- old\n+++ new\n@@ -1,12 +1,12 @@\n l1\n l2\n-l3\n+X\n l4\n l5\n l6\n l7\n l8\n l9\n-l10\n+Y\n l11\n l12\n",
            LineDiff::unified($from, $to, 'old', 'new'),
        );
    }

    public function testTextsThatDifferOnlyByTheFinalNewlineAreEqual(): void
    {
        $this->assertSame('', LineDiff::unified("a\nb\n", "a\nb", 'old', 'new'));
        $this->assertSame('', LineDiff::unified("a\nb", "a\nb\n", 'old', 'new'));
    }

    public function testChangesAThousandLinesApartAreTwoSmallHunks(): void
    {
        $from = implode("\n", array_map(static fn (int $i): string => 'l' . $i, range(1, 3000))) . "\n";
        $to = str_replace(["l1\n", "l2990\n"], ["X\n", "Y\n"], $from);

        $this->assertSame(
            "--- old\n+++ new\n"
            . "@@ -1,4 +1,4 @@\n-l1\n+X\n l2\n l3\n l4\n"
            . "@@ -2987,7 +2987,7 @@\n l2987\n l2988\n l2989\n-l2990\n+Y\n l2991\n l2992\n l2993\n",
            LineDiff::unified($from, $to, 'old', 'new'),
        );
    }

    public function testALineRemovedAtTheEndOfTextsThatEndAlikeIsFound(): void
    {
        $this->assertSame("--- old\n+++ new\n@@ -1,3 +1,2 @@\n a\n b\n-b\n", LineDiff::unified("a\nb\nb\n", "a\nb\n", 'old', 'new'));
    }

    public function testSharedLastLinesStayContextEvenWhenTooManyLinesChanged(): void
    {
        [$from, $to] = self::interleaved(501);

        $diff = LineDiff::unified($from . "s1\ns2\ns3\ns4\n", $to . "s1\ns2\ns3\ns4\n", 'old', 'new');

        $this->assertStringEndsWith("+p\n s1\n s2\n s3\n", $diff);
        $this->assertStringNotContainsString('-s1', $diff);
    }

    public function testMoreThanAThousandChangedLinesAreShownWholeAsRemovedAndAdded(): void
    {
        [$from, $to] = self::interleaved(501);

        $lines = explode("\n", LineDiff::unified($from, $to, 'old', 'new'));

        $this->assertSame('@@ -1,502 +1,502 @@', $lines[2]);
        $this->assertSame('-p', $lines[3]);
        $this->assertSame('-f500', $lines[504]);
        $this->assertSame('+t0', $lines[505]);
        $this->assertSame('+p', $lines[1006]);
    }

    public function testAThousandChangedLinesAreStillCompared(): void
    {
        [$from, $to] = self::interleaved(500);

        $diff = LineDiff::unified($from, $to, 'old', 'new');

        // the shared line p is kept: 500 removed lines and 500 added lines are exactly 1000 changes
        $this->assertStringContainsString("\n p\n", $diff);
    }

    /**
     * @return array{string, string} the first text is p and $count lines f, the second $count lines t and p
     */
    private static function interleaved(int $count): array
    {
        $from = ['p'];
        $to = [];
        for ($i = 0; $i < $count; $i++) {
            $from[] = 'f' . $i;
            $to[] = 't' . $i;
        }
        $to[] = 'p';

        return [implode("\n", $from) . "\n", implode("\n", $to) . "\n"];
    }
}
