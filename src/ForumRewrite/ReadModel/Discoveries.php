<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use DateTimeImmutable;
use PDO;

/**
 * The discoveries page's threads: listed threads that carry every one of the site
 * profile's discovery tags (on zenmemes.com, #discovery), each tag from an approved
 * member (ApprovedThreadTags), newest first. The newest leads for 24 hours from its
 * posting; after that no discovery leads until a newer one arrives.
 */
final class Discoveries
{
    public const LEAD_SECONDS = 86400;
    public const LIMIT = 6;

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
            . ' ORDER BY threads.root_post_created_at DESC, threads.root_post_id DESC LIMIT ' . $limit
        );
        $statement->execute($params);
        $rows = array_map(static fn (array $row): array => [
            'root_post_id' => (string) $row['root_post_id'],
            'root_post_created_at' => (string) $row['root_post_created_at'],
            'subject' => (string) $row['subject'],
            'body_preview' => (string) $row['body_preview'],
            'reply_count' => (int) $row['reply_count'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));

        $lead = null;
        if ($rows !== [] && self::isLeading($rows[0]['root_post_created_at'], $now)) {
            $lead = array_shift($rows);
        }

        return ['lead' => $lead, 'earlier' => $rows];
    }

    /** Whether a discovery posted at $createdAt still leads at $now. */
    public static function isLeading(string $createdAt, DateTimeImmutable $now): bool
    {
        try {
            $posted = new DateTimeImmutable($createdAt);
        } catch (\Exception) {
            return false;
        }
        $age = $now->getTimestamp() - $posted->getTimestamp();

        return $age >= 0 && $age < self::LEAD_SECONDS;
    }
}
