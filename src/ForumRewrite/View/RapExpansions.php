<?php

declare(strict_types=1);

namespace ForumRewrite\View;

/**
 * The bucket of things RAP stands for ("rhythm and poetry"), which SiteWordmark
 * stacks where "rap" goes on the MIT Rap Club home page. The lines come from
 * resources/rap_expansions.txt; callers don't know that, so another source
 * (posts) can be added here alone.
 */
final class RapExpansions
{
    /** How many the home page shows at a time. */
    public const SHOWN = 6;

    /** The line in lower case when it is exactly three words starting with r, a and p, else null. */
    public static function normalize(string $line): ?string
    {
        $line = strtolower((string) preg_replace('/\s+/', ' ', trim($line)));

        return preg_match("/^r[a-z'-]* a[a-z'-]* p[a-z'-]*$/", $line) === 1 ? $line : null;
    }

    /** @return list<string> every line in the bucket, in file order, without repeats */
    public static function all(?string $path = null): array
    {
        $lines = @file($path ?? dirname(__DIR__, 3) . '/resources/rap_expansions.txt', FILE_IGNORE_NEW_LINES);

        return array_values(array_unique(array_filter(array_map(self::normalize(...), $lines === false ? [] : $lines))));
    }

    /**
     * The lines to show on a day. A bucket larger than $shown moves on by $shown
     * each day and wraps around, so every line gets its turn.
     *
     * @param list<string> $bucket
     * @return list<string>
     */
    public static function forDay(array $bucket, \DateTimeInterface $day, int $shown = self::SHOWN): array
    {
        $count = count($bucket);
        if ($count <= $shown) {
            return $bucket;
        }
        $dayNumber = intdiv((int) gmmktime(0, 0, 0, (int) $day->format('n'), (int) $day->format('j'), (int) $day->format('Y')), 86400);
        $lines = [];
        for ($i = 0; $i < $shown; $i++) {
            $lines[] = $bucket[($dayNumber * $shown + $i) % $count];
        }

        return $lines;
    }
}
