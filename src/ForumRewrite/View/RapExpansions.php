<?php

declare(strict_types=1);

namespace ForumRewrite\View;

/**
 * The bucket of things RAP stands for ("rhythm and poetry"), which SiteWordmark
 * stacks where "rap" goes on the MIT Rap Club home page: the starter lines in
 * resources/rap_expansions.txt, then the ones people post (RapExpansionPosts).
 */
final class RapExpansions
{
    /** How many the home page shows at a time. */
    public const SHOWN = 6;

    /** Longest text worth checking: three 16-letter words, their spaces and some punctuation. */
    public const MAX_LENGTH = 80;

    /**
     * The line in lower case when it is exactly three words starting with r, a and p, else null.
     * Capitals and punctuation at the end don't matter. A word is at most 16 letters, so one
     * long word can't shrink its line until nobody can read it.
     */
    public static function normalize(string $line): ?string
    {
        $line = strtolower(str_replace('’', "'", (string) preg_replace(['/[\s.,;:!?…]+$/u', '/\s+/u'], ['', ' '], trim($line))));

        return preg_match("/^r[a-z'-]{1,15} a[a-z'-]{0,15} p[a-z'-]{1,15}$/D", $line) === 1 ? $line : null;
    }

    /**
     * The day's lines: any posted that day first, so their authors see them, then the
     * whole bucket's turn.
     *
     * @param array<string, string> $posted line => when it was posted (RapExpansionPosts)
     * @return list<string>
     */
    public static function shown(array $posted, \DateTimeImmutable $day): array
    {
        $new = array_keys(array_filter($posted, static function (string $at) use ($day): bool {
            $time = date_create_immutable($at);

            return $time !== false && $time->setTimezone($day->getTimezone())->format('Y-m-d') === $day->format('Y-m-d');
        }));
        $bucket = array_values(array_unique([...self::starters(), ...array_keys($posted)]));

        return array_slice(array_values(array_unique([...array_reverse($new), ...self::forDay($bucket, $day)])), 0, self::SHOWN);
    }

    /** @return list<string> the starter lines, in file order, without repeats */
    public static function starters(?string $path = null): array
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
