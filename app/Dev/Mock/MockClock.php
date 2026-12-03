<?php

namespace App\Dev\Mock;

/**
 * Moves fixed mock timestamps so the newest one is a few minutes before now:
 * "2 min ago" and date filters then make sense whenever the preview is opened.
 * Preview-only.
 */
final class MockClock
{
    /**
     * @param  list<array<string, mixed>>  $rows  newest first
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    public static function shift(array $rows, array $keys, int $newestAgoSeconds = 150): array
    {
        if ($rows === []) {
            return [];
        }

        $newest = max(array_map(fn (array $row): int => (int) strtotime($row[$keys[0]]), $rows));
        $offset = now()->getTimestamp() - $newestAgoSeconds - $newest;

        return array_map(function (array $row) use ($keys, $offset): array {
            foreach ($keys as $key) {
                if ($row[$key] !== null) {
                    $row[$key] = gmdate('Y-m-d\TH:i:s\Z', strtotime($row[$key]) + $offset);
                }
            }

            return $row;
        }, $rows);
    }
}
