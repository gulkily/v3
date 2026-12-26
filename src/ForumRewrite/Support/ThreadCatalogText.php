<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\ReadModel\TagGrouping;

/**
 * Threads as `Key: value` blocks for agents choosing what to open: enough of each to
 * judge it, and nothing for fields that are empty or zero. Rows are
 * ThreadRepository::byId() rows.
 */
final class ThreadCatalogText
{
    public const OPENING_LENGTH = 200;
    /** Every thread has the first, and the second is shown as Score. */
    private const PLAIN_TAGS = ['general', 'like'];

    /**
     * @param list<string> $header lines of the first block
     * @param list<array<string, mixed>> $threads
     * @param \Closure(array<string, mixed>): string $title
     */
    public static function render(array $header, array $threads, \Closure $title): string
    {
        $blocks = [implode("\n", $header)];
        foreach ($threads as $thread) {
            $blocks[] = self::block($thread, $title($thread));
        }

        return implode("\n\n", $blocks) . "\n";
    }

    /** @param array<string, mixed> $thread */
    private static function block(array $thread, string $title): string
    {
        $titled = trim((string) ($thread['subject'] ?? '')) !== '';
        $body = PostText::plainPreview((string) ($thread['root_post_body'] ?? ''), $thread['root_post_body_format'] ?? null);
        // The same excerpt an untitled thread is named by, so image, audio and location lines stay out.
        $opening = ThreadTitle::displayTitle('', $body, '', self::OPENING_LENGTH);
        $fields = [
            'Thread-ID' => (string) $thread['root_post_id'],
            'Title' => $titled ? $title : '',
            'Opening' => $opening,
            'Author' => (string) ($thread['author_label'] ?? ''),
            'Tags' => implode(' ', array_values(array_diff(TagGrouping::threadTags($thread), self::PLAIN_TAGS))),
            'Replies' => (int) $thread['reply_count'] > 0 ? (string) (int) $thread['reply_count'] : '',
            'Score' => (int) $thread['score_total'] !== 0 ? (string) (int) $thread['score_total'] : '',
            'Event-Date' => (string) ($thread['event_date'] ?? ''),
            'Event-Location' => (string) ($thread['event_location'] ?? ''),
            'Ported-From' => (string) ($thread['ported_from'] ?? ''),
            'Last-Activity' => substr((string) $thread['last_activity_at'], 0, 10),
        ];
        $lines = [];
        foreach ($fields as $name => $value) {
            $value = trim((string) preg_replace('/\s+/u', ' ', $value));
            if ($value !== '') {
                $lines[] = $name . ': ' . $value;
            }
        }

        return implode("\n", $lines);
    }
}
