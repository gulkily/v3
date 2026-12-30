<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

/**
 * A post that carries someone else's words often opens with a speaker line: one word and a
 * colon alone on the first line, then a blank line ("bfeld:"). The thread page shows such a
 * post's byline under the body, so the card opens with the speaker and the poster reads as
 * "posted by" (docs/concepts/speaker_line.md). The line stays in the body as written; this
 * class only reads it.
 *
 * Label words such as "Update" or "Вопрос" are not speakers: resources/speaker_exceptions.txt
 * lists them. A line with a value (`theme: gloss`), a link, or two words never matches,
 * because the word and the colon must be alone on the line.
 *
 * Search aliases: byline at bottom, quote byline, speaker byline, bfeld rule.
 */
final class SpeakerLine
{
    /** Longest word worth reading as a name. */
    private const MAX_LENGTH = 40;

    /** @var array<string, array<string, true>> exception sets, by file path */
    private static array $exceptionSets = [];

    /** The speaker word as written, or null when the body does not open with a speaker line. */
    public static function speakerOf(string $body, ?string $exceptionsPath = null): ?string
    {
        $lines = preg_split('/\r\n|\r|\n/', $body, 3) ?: [];
        if (count($lines) < 3 || trim($lines[1]) !== '' || trim($lines[2]) === '') {
            return null;
        }
        if (preg_match('/^\s*([^\s:]+):\s*$/u', $lines[0], $match) !== 1) {
            return null;
        }
        $word = $match[1];
        $key = self::normalize($word);
        if ($key === '' || mb_strlen($word, 'UTF-8') > self::MAX_LENGTH) {
            return null;
        }

        return isset(self::exceptions($exceptionsPath)[$key]) ? null : $word;
    }

    public static function has(string $body, ?string $exceptionsPath = null): bool
    {
        return self::speakerOf($body, $exceptionsPath) !== null;
    }

    /** Lower case, letters and digits only, so "TL;DR" and "tldr" compare equal. */
    public static function normalize(string $word): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($word, 'UTF-8'));
    }

    /** @return array<string, true> */
    public static function exceptions(?string $path = null): array
    {
        $path ??= dirname(__DIR__, 3) . '/resources/speaker_exceptions.txt';
        if (!isset(self::$exceptionSets[$path])) {
            $set = [];
            $lines = @file($path, FILE_IGNORE_NEW_LINES);
            foreach ($lines === false ? [] : $lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $key = self::normalize($line);
                if ($key !== '') {
                    $set[$key] = true;
                }
            }
            self::$exceptionSets[$path] = $set;
        }

        return self::$exceptionSets[$path];
    }
}
