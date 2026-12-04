<?php

declare(strict_types=1);

namespace ForumRewrite\Audio;

use RuntimeException;

/**
 * An audio attachment as portable text inside the signed post body, like Image-v1; never a storage URL.
 *
 * Line format: `Audio-v1: <sha256> <mp3|m4a> <bytes> <milliseconds>[ <title, rawurlencoded>]`.
 * One per post. Only MP3 and M4A (AAC), the formats every current browser plays, at most
 * three minutes and 8 MiB (Ilya, 2026-12-04).
 */
final class AudioReference
{
    public const PREFIX = 'Audio-v1:';
    public const TYPES = ['mp3', 'm4a'];
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_MILLISECONDS = 180_000;
    public const MAX_TITLE_BYTES = 200;
    /** Shown whenever a file is refused, in the browser and on the server. */
    public const REFUSAL = 'Export as MP3 or M4A, three minutes or less.';

    /**
     * @param array<string, mixed> $value
     * @return array{sha256:string, type:string, bytes:int, milliseconds:int, title:string}
     */
    public static function validate(array $value): array
    {
        $hash = (string) ($value['sha256'] ?? '');
        $type = (string) ($value['type'] ?? '');
        $title = (string) ($value['title'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash) || !in_array($type, self::TYPES, true)
            || strlen($title) > self::MAX_TITLE_BYTES || preg_match('/[\x00-\x1f\x7f]/', $title) === 1
            || !mb_check_encoding($title, 'UTF-8')) {
            throw new RuntimeException('Invalid audio reference or title (at most 200 bytes).');
        }
        foreach (['bytes' => self::MAX_BYTES, 'milliseconds' => self::MAX_MILLISECONDS] as $key => $max) {
            if (!isset($value[$key]) || filter_var($value[$key], FILTER_VALIDATE_INT) === false || (int) $value[$key] < 1 || (int) $value[$key] > $max) {
                throw new RuntimeException(self::REFUSAL);
            }
        }

        return ['sha256' => $hash, 'type' => $type, 'bytes' => (int) $value['bytes'], 'milliseconds' => (int) $value['milliseconds'], 'title' => $title];
    }

    /** @param array<string, mixed> $value */
    public static function line(array $value): string
    {
        $v = self::validate($value);

        return self::PREFIX . ' ' . implode(' ', [$v['sha256'], $v['type'], $v['bytes'], $v['milliseconds']]) . ($v['title'] === '' ? '' : ' ' . rawurlencode($v['title']));
    }

    /** @return array{sha256:string, type:string, bytes:int, milliseconds:int, title:string}|null */
    public static function fromBody(string $body): ?array
    {
        $found = null;
        foreach (explode("\n", $body) as $line) {
            if (!str_starts_with($line, self::PREFIX)) {
                continue;
            }
            if ($found !== null || !preg_match('/^Audio-v1: ([a-f0-9]{64}) (mp3|m4a) ([0-9]+) ([0-9]+)(?: (\S+))?$/D', $line, $m)) {
                throw new RuntimeException('A post supports one well-formed Audio-v1 reference.');
            }
            $found = self::validate(['sha256' => $m[1], 'type' => $m[2], 'bytes' => $m[3], 'milliseconds' => $m[4], 'title' => rawurldecode($m[5] ?? '')]);
            if (self::line($found) !== $line) {
                throw new RuntimeException('Audio reference must use canonical encoding.');
            }
        }

        return $found;
    }

    /** The body without its audio reference line, for titles and excerpts. */
    public static function withoutReference(string $body): string
    {
        try { $audio = self::fromBody($body); } catch (RuntimeException) { return $body; }
        if ($audio === null) { return $body; }

        return implode("\n", array_values(array_filter(explode("\n", $body), static fn (string $line): bool => $line !== self::line($audio))));
    }

    /** @param array<string, mixed> $reference */
    public static function filename(array $reference): string
    {
        $r = self::validate($reference);

        return $r['sha256'] . '.' . $r['type'];
    }

    /** The MIME type browsers expect for each stored type. */
    public static function contentType(string $type): string
    {
        return $type === 'm4a' ? 'audio/mp4' : 'audio/mpeg';
    }
}
