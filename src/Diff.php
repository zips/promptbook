<?php

declare(strict_types=1);

namespace Promptbook;

/** Line-by-line differences between two versions of a prompt. */
final class Diff
{
    private const MAX_CELLS = 4_000_000;

    /** @return list<array{0: string, 1: string}> pairs of [' ' | '-' | '+', line] */
    public static function lines(string $old, string $new): array
    {
        $a = $old === '' ? [] : explode("\n", str_replace("\r\n", "\n", $old));
        $b = $new === '' ? [] : explode("\n", str_replace("\r\n", "\n", $new));

        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }

        $out = [];
        for ($i = 0; $i < $start; $i++) {
            $out[] = [' ', $a[$i]];
        }
        $midA = array_slice($a, $start, $endA - $start);
        $midB = array_slice($b, $start, $endB - $start);
        array_push($out, ...self::middle($midA, $midB));
        for ($i = $endA; $i < count($a); $i++) {
            $out[] = [' ', $a[$i]];
        }
        return $out;
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{0: string, 1: string}>
     */
    private static function middle(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        if ($n * $m > self::MAX_CELLS) {
            return array_merge(array_map(fn ($l) => ['-', $l], $a), array_map(fn ($l) => ['+', $l], $b));
        }
        // Longest common subsequence, filled from the end so the walk below goes forwards.
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $out = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = [' ', $a[$i++]];
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $out[] = ['-', $a[$i++]];
            } else {
                $out[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['-', $a[$i++]];
        }
        while ($j < $m) {
            $out[] = ['+', $b[$j++]];
        }
        return $out;
    }
}
