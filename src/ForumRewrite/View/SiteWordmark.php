<?php

declare(strict_types=1);

namespace ForumRewrite\View;

/**
 * The site's name in the page header. A profile's `wordmark` is the name in four
 * parts (mit, rap, club, .com) that read as one word; a theme can tell the parts
 * apart by color. With `wordmarkExpansions` on, the home page also carries the
 * RapExpansions stack, hidden until a theme shows it in place of the second part
 * (Underground does). Every other site gets its display name.
 */
final class SiteWordmark
{
    /** @param array<string, mixed> $profile */
    public static function html(array $profile, bool $home): string
    {
        $parts = $profile['wordmark'] ?? null;
        if (!is_array($parts)) {
            return self::escape((string) $profile['displayName']);
        }
        [$first, $second, $third, $suffix] = array_map(self::escape(...), $parts);
        $stack = '';
        if ($home && ($profile['wordmarkExpansions'] ?? false) === true) {
            $today = new \DateTimeImmutable('now', new \DateTimeZone($profile['calendarTimeZone'] ?? 'UTC'));
            $stack = self::stackSvg(RapExpansions::forDay(RapExpansions::all(), $today));
        }

        return '<span class="wordmark' . ($stack === '' ? '' : ' wordmark--stacked') . '">'
            . '<span>' . $first . '</span>'
            . ($stack === '' ? '' : '<span class="wordmark__stack" aria-hidden="true" hidden>' . $stack . '</span>')
            . '<span class="wordmark__alt wordmark__middle">' . $second . '</span>'
            . '<span>' . $third . '<span class="wordmark__alt">' . $suffix . '</span></span>'
            . '</span>';
    }

    /**
     * One line of text per row, each sized so the rows come out equally wide.
     * The server can't know the reader's font, so a row's height comes from
     * estimated letter widths and textLength makes the browser fit it exactly.
     *
     * @param list<string> $lines lower-case words separated by single spaces
     */
    public static function stackSvg(array $lines): string
    {
        $width = 1000;
        $top = 0.0;
        $rows = '';
        foreach ($lines as $line) {
            $size = $width / self::estimatedEms($line);
            $words = array_map(
                static fn (string $word): string => '<tspan class="wordmark__initial">' . self::escape($word[0]) . '</tspan>' . self::escape(substr($word, 1)),
                explode(' ', $line),
            );
            $rows .= sprintf('<text y="%.1F" font-size="%.1F" textLength="%d" lengthAdjust="spacingAndGlyphs">', $top + $size * 0.8, $size, $width)
                . implode(' ', $words) . '</text>';
            $top += $size;
        }

        return $rows === '' ? '' : sprintf('<svg viewBox="0 0 %d %.1F" focusable="false">%s</svg>', $width, $top, $rows);
    }

    /** Roughly how wide a line is in a heavy sans-serif, in ems. */
    private static function estimatedEms(string $line): float
    {
        $ems = 0.0;
        foreach (str_split($line) as $letter) {
            $ems += match (true) {
                str_contains(" 'ijl", $letter) => 0.28,
                str_contains('frt-', $letter) => 0.41,
                str_contains('mw', $letter) => 0.9,
                default => 0.6,
            };
        }

        return max(1.0, $ems);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
