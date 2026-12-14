<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * The Zen strip at the top of the board: listed threads that carry every one
 * of the site profile's strip tags (on zenmemes.com, #zen and #meme), highest
 * thread score first (the score Top sort uses), newest first among equals, so
 * the first row is the featured meme. Each tag must come from an approved member: the root's own board tag
 * when its signed author is approved, or a label an approved member wrote
 * (ApprovedThreadTags, shared with the discoveries page). A guest's or
 * pending key's tag still shows on the thread and on tag pages; it just
 * doesn't put the thread in the strip.
 */
final class ZenStrip
{
    public const LIMIT = 12;

    /**
     * @param list<string> $tags lower-case tags, all required
     * @return list<array{root_post_id:string, root_post_created_at:string, subject:string, body_preview:string, score_total:int}>
     */
    public static function load(PDO $pdo, array $tags, int $limit = self::LIMIT, int $offset = 0): array
    {
        $tags = array_values(array_unique(array_map(static fn (string $tag): string => strtolower($tag), $tags)));
        if ($tags === [] || $limit < 1) {
            return [];
        }
        [$sql, $params] = self::listSql($tags);
        $statement = $pdo->prepare($sql . ' LIMIT ' . $limit . ' OFFSET ' . $offset);
        $statement->execute($params);

        return array_map(static fn (array $row): array => [
            'root_post_id' => (string) $row['root_post_id'],
            'root_post_created_at' => (string) $row['root_post_created_at'],
            'subject' => (string) $row['subject'],
            'body_preview' => (string) $row['body_preview'],
            'score_total' => (int) $row['score_total'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * The whole ordered list load() pages through, with its parameters: what the Zen memes
     * view's View query shows.
     *
     * @param list<string> $tags non-empty
     * @return array{0: string, 1: array<string, string>}
     */
    public static function listSql(array $tags): array
    {
        [$condition, $params] = ApprovedThreadTags::condition($tags);
        $sql = 'SELECT threads.root_post_id, threads.root_post_created_at, threads.subject, threads.body_preview, threads.score_total'
            . ThreadKeysetPage::listedRootsSql()
            . ' AND ' . $condition
            . ' ORDER BY threads.score_total DESC, threads.root_post_created_at DESC, threads.root_post_id DESC';

        return [$sql, $params];
    }
}
