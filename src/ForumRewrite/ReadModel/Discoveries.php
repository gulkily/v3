<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use DateTimeImmutable;
use ForumRewrite\Support\ThreadLabels;
use PDO;

/**
 * The discoveries page's threads: listed threads that carry every one of the site
 * profile's discovery tags (on zenmemes.com, #discovery), each tag from an approved
 * member (ApprovedThreadTags), newest first. A thread becomes a discovery when an
 * approved member first gives it the tag: at its posting when the opening post has it,
 * or at the reply that adds it (a question answered days later). The newest leads for
 * 24 hours from that moment; after that no discovery leads until a newer one arrives.
 */
final class Discoveries
{
    public const LEAD_SECONDS = 86400;
    public const LIMIT = 6;
    /** Marks a thread as a question waiting for research (docs/agents/research_questions.md). */
    public const QUESTION_TAG = 'nextdiscovery';

    /**
     * @param list<string> $tags lower-case tags, all required
     * @return array{lead: array<string, mixed>|null, earlier: list<array<string, mixed>>}
     */
    public static function load(PDO $pdo, array $tags, DateTimeImmutable $now, int $limit = self::LIMIT): array
    {
        if ($tags === [] || $limit < 1) {
            return ['lead' => null, 'earlier' => []];
        }
        [$condition, $params] = ApprovedThreadTags::condition($tags);
        $statement = $pdo->prepare(
            'SELECT threads.root_post_id, threads.root_post_created_at, threads.subject, threads.body_preview, threads.reply_count'
            . ThreadKeysetPage::listedRootsSql()
            . ' AND ' . $condition
        );
        $statement->execute($params);
        $found = $statement->fetchAll(PDO::FETCH_ASSOC);
        $taggedAt = self::taggedAt($pdo, $found, $tags);
        $rows = array_map(static fn (array $row): array => [
            'root_post_id' => (string) $row['root_post_id'],
            'root_post_created_at' => (string) $row['root_post_created_at'],
            'discovered_at' => $taggedAt[(string) $row['root_post_id']],
            'subject' => (string) $row['subject'],
            'body_preview' => (string) $row['body_preview'],
            'reply_count' => (int) $row['reply_count'],
        ], $found);
        usort($rows, static fn (array $a, array $b): int => [$b['discovered_at'], $b['root_post_id']] <=> [$a['discovered_at'], $a['root_post_id']]);
        $rows = array_slice($rows, 0, $limit);

        $lead = null;
        if ($rows !== [] && self::isLeading($rows[0]['discovered_at'], $now)) {
            $lead = array_shift($rows);
        }

        return ['lead' => $lead, 'earlier' => $rows];
    }

    /**
     * When each thread had all its discovery tags: per tag, the first post by an approved
     * member that gives it, so a later reply repeating the tag changes nothing. Read from
     * the posts, because a label's own activity row names only whoever added it first,
     * who may be a guest. With no such post (tagged some other way) it is the posting time.
     *
     * @param list<array<string, mixed>> $threads
     * @param list<string> $tags
     * @return array<string, string> thread ID => time
     */
    private static function taggedAt(PDO $pdo, array $threads, array $tags): array
    {
        $tags = array_values(array_unique(array_map(static fn (string $tag): string => strtolower($tag), $tags)));
        $posts = $pdo->prepare(
            "SELECT posts.post_id, posts.created_at, posts.body, posts.board_tags_json FROM posts
             JOIN profiles ON profiles.identity_id = posts.author_identity_id
             WHERE posts.thread_id = :thread AND posts.retracted_at IS NULL AND posts.attribution_counted = 1
               AND CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END = 1
             ORDER BY posts.created_at, posts.sequence_number"
        );
        $result = [];
        foreach ($threads as $thread) {
            $id = (string) $thread['root_post_id'];
            $first = [];
            $posts->execute(['thread' => $id]);
            foreach ($posts->fetchAll(PDO::FETCH_ASSOC) as $post) {
                $given = ThreadLabels::selfTags((string) $post['body']);
                $isRoot = (string) $post['post_id'] === $id;
                if ($isRoot) {
                    // Only the opening post's board tags are the thread's.
                    $given = array_merge($given, array_filter((array) json_decode((string) $post['board_tags_json'], true), is_string(...)));
                }
                foreach (array_intersect($tags, array_map(strtolower(...), $given)) as $tag) {
                    $first[$tag] ??= (string) ($isRoot ? $thread['root_post_created_at'] : $post['created_at']);
                }
                if (count($first) === count($tags)) {
                    break;
                }
            }
            $result[$id] = count($first) === count($tags) ? max($first) : (string) $thread['root_post_created_at'];
        }

        return $result;
    }

    /** Whether a thread that became a discovery at $discoveredAt still leads at $now. */
    public static function isLeading(string $discoveredAt, DateTimeImmutable $now): bool
    {
        try {
            $posted = new DateTimeImmutable($discoveredAt);
        } catch (\Exception) {
            return false;
        }
        $age = $now->getTimestamp() - $posted->getTimestamp();

        return $age >= 0 && $age < self::LEAD_SECONDS;
    }
}
