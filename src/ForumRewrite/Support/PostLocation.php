<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Images\ImageReference;

/**
 * A location on any post: one `Post-Location: LAT LON` line in the signed body, in the
 * format of a photo's `Photo-Location` (decimal degrees, latitude then longitude).
 * Only a whole line in that exact form, within range, counts, and only the first one;
 * anything else stays ordinary text. Shown as text, the way photo details show a location.
 */
final class PostLocation
{
    public const PREFIX = 'Post-Location:';

    /** @return array{line: string, value: string, display: string}|null */
    public static function fromBody(string $body): ?array
    {
        if (!str_contains($body, self::PREFIX)) {
            return null;
        }
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (preg_match('/^Post-Location: (-?\d{1,2}\.\d+ -?\d{1,3}\.\d+)$/D', $line, $m) !== 1) {
                continue;
            }
            $display = ImageReference::coordinatesDisplay($m[1]);
            if ($display !== null) {
                return ['line' => $line, 'value' => $m[1], 'display' => $display];
            }
        }

        return null;
    }

    /** The body without its location line, for titles and excerpts. */
    public static function withoutLine(string $body): string
    {
        $location = self::fromBody($body);
        if ($location === null) {
            return $body;
        }
        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
        $index = array_search($location['line'], $lines, true);
        if ($index !== false) {
            unset($lines[$index]);
        }

        return implode("\n", $lines);
    }

    /** The line quill.py and others append, from a `LAT LON` value; null when the value is not valid. */
    public static function line(string $value): ?string
    {
        $value = trim((string) preg_replace('/[\s,]+/', ' ', $value));

        return preg_match('/^-?\d{1,2}\.\d+ -?\d{1,3}\.\d+$/D', $value) === 1 && ImageReference::coordinatesDisplay($value) !== null
            ? self::PREFIX . ' ' . $value
            : null;
    }
}
