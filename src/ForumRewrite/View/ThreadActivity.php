<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\Canonical\PostRecordList;
use ForumRewrite\ReadModel\TagOnlyLeafFilter;
use ForumRewrite\Support\ThreadLabels;
use ForumRewrite\Support\TitleDirective;

/**
 * Entries for a thread page's Activity drawer: one "tagged" entry per tag-only (or title-only) reply that left the
 * conversation, then one group per post that has likes or flags. Built only from data the thread
 * page already loaded; the actors are the same SignalActors lists the signal lines show.
 */
final class ThreadActivity
{
    /**
     * Splits a thread's replies for the drawer and builds its entries. If anything fails, the
     * thread renders as it did before the drawer: every reply in place and no entries.
     *
     * @param array<string,mixed>|null $rootPost
     * @param list<array<string,mixed>> $replies replies after RetractedLeafFilter, in thread order
     * @param array<string,mixed>|null $signalActors
     * @param array<string,array{record_id: string, created_at: string}|string> $recordIds PostRecordList::reactionRecords() result; a reactor with a record gets a date linking to it
     * @param bool $titleLines move replies that are only a `title:` line (Title directive in replies is on)
     * @param list<string> $threadTags the thread's board tags and labels; only these count as tagged
     * @return array{shown: list<array<string,mixed>>, moved: list<array<string,mixed>>, entries: list<array<string,mixed>>}
     */
    public static function partition(?array $rootPost, array $replies, ?array $signalActors, bool $recordsEnabled, array $recordIds = [], bool $titleLines = false, array $threadTags = []): array
    {
        try {
            ['kept' => $shown, 'moved' => $moved] = TagOnlyLeafFilter::split($replies, $titleLines);

            return ['shown' => $shown, 'moved' => $moved, 'entries' => self::build($rootPost, $moved, $shown, $signalActors, $recordsEnabled, $recordIds, $threadTags)];
        } catch (\Throwable) {
            return ['shown' => $replies, 'moved' => [], 'entries' => []];
        }
    }

    /**
     * @param array<string,mixed>|null $rootPost
     * @param list<array<string,mixed>> $movedReplies tag-only and title-only replies taken out of the conversation
     * @param list<array<string,mixed>> $shownReplies replies still in the conversation
     * @param array<string,mixed>|null $signalActors SignalActors::load() result
     * @param array<string,array{record_id: string, created_at: string}|string> $recordIds PostRecordList::reactionRecords() result
     * @param list<string> $threadTags the thread's board tags and labels
     * @return list<array<string,mixed>>
     */
    public static function build(?array $rootPost, array $movedReplies, array $shownReplies, ?array $signalActors, bool $recordsEnabled, array $recordIds = [], array $threadTags = []): array
    {
        $entries = [];
        foreach ($movedReplies as $reply) {
            $hashtags = ThreadLabels::fromBody((string) ($reply['body'] ?? ''));
            $entries[] = [
                'kind' => 'tagged',
                'post_id' => (string) $reply['post_id'],
                'author' => self::author($reply),
                'labels' => array_values(array_intersect($hashtags, $threadTags)),
                // Hashtags the thread does not carry: a colour or number, a removed label, or an older rule.
                'other_hashtags' => array_values(array_diff($hashtags, $threadTags)),
                'title' => TitleDirective::extract((string) ($reply['body'] ?? '')),
                'created_at' => (string) ($reply['created_at'] ?? ''),
                'href' => self::postHref((string) $reply['post_id'], false),
            ];
        }

        $posts = $signalActors['posts'] ?? [];
        if ($rootPost !== null) {
            $rootId = (string) $rootPost['post_id'];
            $entries = self::addReactions($entries, $rootId, 'Root post', $signalActors['thread_likes'] ?? [], $posts[$rootId]['flag'] ?? [], $recordsEnabled, $recordIds);
        }
        $replies = [...$shownReplies, ...$movedReplies];
        usort($replies, static fn (array $a, array $b): int => [(int) ($a['sequence_number'] ?? 0), (string) $a['post_id']] <=> [(int) ($b['sequence_number'] ?? 0), (string) $b['post_id']]);
        foreach ($replies as $reply) {
            $id = (string) $reply['post_id'];
            $label = 'Reply by ' . self::author($reply)['username'];
            $entries = self::addReactions($entries, $id, $label, $posts[$id]['like'] ?? [], $posts[$id]['flag'] ?? [], $recordsEnabled, $recordIds);
        }

        return $entries;
    }

    /**
     * @param list<array<string,mixed>> $entries
     * @param list<array<string,mixed>> $likes @param list<array<string,mixed>> $flags
     * @return list<array<string,mixed>>
     */
    private static function addReactions(array $entries, string $postId, string $label, array $likes, array $flags, bool $recordsEnabled, array $recordIds): array
    {
        if ($likes !== [] || $flags !== []) {
            $withRecord = static fn (array $actors, string $tag): array => array_map(static function (array $actor) use ($postId, $tag, $recordIds): array {
                $record = $recordIds[PostRecordList::reactionKey($postId, $tag, (string) ($actor['identity_id'] ?? ''))] ?? null;
                if ($record === null) return $actor;
                // A bare string is a record ID without a date (reactionRecordIds() shape).
                return is_array($record)
                    ? $actor + ['record_id' => $record['record_id'], 'record_created_at' => $record['created_at']]
                    : $actor + ['record_id' => $record, 'record_created_at' => ''];
            }, $actors);
            [$likes, $flags] = [$withRecord($likes, 'like'), $withRecord($flags, 'flag')];
            $entries[] = ['kind' => 'reactions', 'post_id' => $postId, 'label' => $label, 'like' => $likes, 'flag' => $flags,
                'href' => self::postHref($postId, $recordsEnabled)];
        }

        return $entries;
    }

    /** @param array<string,mixed> $post @return array{username: string, profile_slug: ?string} */
    private static function author(array $post): array
    {
        $slug = (string) ($post['author_profile_slug'] ?? '');

        return ['username' => (string) ($post['author_label'] ?? 'guest'), 'profile_slug' => $slug !== '' ? $slug : null];
    }

    private static function postHref(string $postId, bool $records): string
    {
        return '/posts/' . rawurlencode($postId) . ($records ? '#records' : '');
    }
}
