<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Images\ImageReference;

/**
 * A location on any post: one `Post-Location: ...` line in the signed body. The value is
 * either coordinates in a photo's `Photo-Location` format (decimal degrees, latitude then
 * longitude; a comma between them is accepted) or a place name. Only a whole line counts,
 * and only the first valid one; anything else stays ordinary text. Shown as text with a
 * map link: a pin for coordinates, a search for a place name.
 */
final class PostLocation
{
    public const PREFIX = 'Post-Location:';
    public const MAX_VALUE_BYTES = 120;

    /** @return array{line: string, value: string, kind: 'coordinates'|'place', display: string, map: string}|null */
    public static function fromBody(string $body): ?array
    {
        if (!str_contains($body, self::PREFIX)) {
            return null;
        }
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (preg_match('/^Post-Location: (\S(?:[^\x00-\x1f\x7f]*\S)?)$/Du', $line, $m) !== 1) {
                continue;
            }
            $location = self::read($m[1]);
            if ($location !== null) {
                return ['line' => $line] + $location;
            }
        }

        return null;
    }

    /**
     * One value: coordinates when it is two numbers in range, a place name when it has a
     * letter, else null (two numbers out of range are a mistake, not a place).
     *
     * @return array{value: string, kind: 'coordinates'|'place', display: string, map: string}|null
     */
    public static function read(string $value): ?array
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > self::MAX_VALUE_BYTES || !mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            return null;
        }
        if (preg_match('/^(-?\d{1,3}(?:\.\d+)?)\s*[,\s]\s*(-?\d{1,3}(?:\.\d+)?)$/D', $value, $m) === 1) {
            $display = str_contains($m[1], '.') && str_contains($m[2], '.') ? ImageReference::coordinatesDisplay($m[1] . ' ' . $m[2]) : null;
            if ($display === null) {
                return null;
            }

            return ['value' => $m[1] . ' ' . $m[2], 'kind' => 'coordinates', 'display' => $display,
                'map' => 'https://www.openstreetmap.org/?mlat=' . $m[1] . '&mlon=' . $m[2] . '#map=14/' . $m[1] . '/' . $m[2]];
        }
        if (preg_match('/\p{L}/u', $value) !== 1) {
            return null;
        }

        return ['value' => $value, 'kind' => 'place', 'display' => $value,
            'map' => 'https://www.openstreetmap.org/search?query=' . rawurlencode($value)];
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

    /** The line to append for a value (coordinates or a place name); null when the value is not valid. */
    public static function line(string $value): ?string
    {
        $location = self::read($value);

        return $location === null ? null : self::PREFIX . ' ' . $location['value'];
    }
}
