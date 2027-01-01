<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Images\ImageReference;

/**
 * What a toy is given of the site: the replies of the thread an operator chose for it
 * ({@see ToyThread::resolveData}), as texts, oldest first. A toy's pack asks for this with a
 * `Data: <toy> | thread` line, and the site gives it only with FORUM_TOY_DATA_ENABLED on.
 *
 * Only text reaches a toy: no names, no dates, no IDs. The posts come from the same read the
 * thread page and /api/get_thread use, so a hidden post is never among them; retracted ones are
 * dropped here. See docs/concepts/toy_pack.md.
 */
final class ToyData
{
    /** The newest replies, at most this many. */
    public const MAX_ITEMS = 200;

    /** A longer reply is cut here (characters). */
    public const ITEM_MAX_CHARACTERS = 2000;

    /** The whole list, at most this many bytes of text; the oldest replies go first. */
    public const MAX_BYTES = 262144;

    /** The first line of every list, so a reader can tell a list from a sign-in or wait page. */
    public const HEADER = 'Toy-Data: 1';

    /**
     * @param list<array<string, mixed>> $posts the thread's visible posts, in order (Application::fetchThreadPosts)
     * @return list<string>
     */
    public static function items(string $threadId, array $posts): array
    {
        $items = [];
        foreach ($posts as $post) {
            // The opening post says what the thread is for; it is not an item.
            if ((string) $post['post_id'] === $threadId || ($post['parent_id'] ?? null) === null) continue;
            if (($post['retracted_at'] ?? null) !== null) continue;
            $text = self::text((string) ($post['body'] ?? ''));
            if ($text !== '') $items[] = $text;
        }
        $items = array_slice($items, -self::MAX_ITEMS);
        $bytes = array_sum(array_map('strlen', $items));
        while ($items !== [] && $bytes > self::MAX_BYTES) {
            $bytes -= strlen((string) array_shift($items));
        }

        return $items;
    }

    /**
     * One list as plain text: the header line, then one reply per line. Inside a reply a line
     * break is written \n and a backslash \\, so a reply can't start a new item.
     *
     * @param list<string> $items
     */
    public static function render(array $items): string
    {
        $lines = [self::HEADER];
        foreach ($items as $item) {
            $lines[] = str_replace(['\\', "\n"], ['\\\\', '\\n'], $item);
        }

        return implode("\n", $lines) . "\n";
    }

    /** A reply's words: no attached-image lines, and nothing at all when only tags are left. */
    private static function text(string $body): string
    {
        $lines = [];
        foreach (preg_split('/\r\n?|\n/', $body) ?: [] as $line) {
            if (!str_starts_with($line, ImageReference::PREFIX)) $lines[] = rtrim($line);
        }
        $text = trim(implode("\n", $lines));
        // A reply of only tags, such as the operator's "#toy-data-<name>", is not something to show.
        if ($text === '' || preg_match('/^(?:#[^\s#]+\s*)+$/u', $text) === 1) return '';

        return mb_strlen($text) > self::ITEM_MAX_CHARACTERS ? rtrim(mb_substr($text, 0, self::ITEM_MAX_CHARACTERS)) : $text;
    }
}
