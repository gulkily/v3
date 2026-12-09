<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * Select membership and page numbers before loading any thread bodies. A tag
 * page can name several tags (/tags/zen+meme); a thread must carry all of them,
 * each as a board tag or a label.
 */
final class TagPage
{
    /** @return array{items:array,has_next:bool,exists:bool} */
    /** @param string|list<string> $tag */
    public static function page(PDO $pdo, string|array $tag, int $page = 1): array
    {
        [$base, $params] = self::base($tag);
        $exists = $pdo->prepare('SELECT 1' . $base . ' LIMIT 1');
        $exists->execute($params);
        $known = $exists->fetchColumn() !== false;
        $exists->closeCursor();

        return ThreadKeysetPage::select($pdo, $base, $params, $page) + ['exists' => $known];
    }

    /**
     * The whole list page() pages through, with its parameters: what View query shows.
     *
     * @param string|list<string> $tag
     * @return array{0: string, 1: array<string, string>}
     */
    public static function listSql(string|array $tag): array
    {
        [$base, $params] = self::base($tag);
        return [ThreadKeysetPage::listSql($base), $params];
    }

    /** @param string|list<string> $tag */
    public static function pageOf(PDO $pdo, string|array $tag, string $threadId): ?int
    {
        [$base, $params] = self::base($tag);
        return ThreadKeysetPage::pageOf($pdo, $base, $params, $threadId);
    }

    /**
     * The listed threads carrying the tag, newest shared first (the Music slides'
     * queue), with each opening post's preview so callers can keep the playable ones.
     *
     * @param string|list<string> $tag
     * @return list<array{root_post_id:string, body_preview:string}>
     */
    public static function newestShared(PDO $pdo, string|array $tag, int $limit = 2000): array
    {
        [$base, $params] = self::base($tag);
        $statement = $pdo->prepare('SELECT threads.root_post_id, threads.body_preview, threads.root_post_created_at' . $base
            . ' ORDER BY threads.root_post_created_at DESC, threads.root_post_id DESC LIMIT ' . max(1, $limit));
        $statement->execute($params);
        $rows = array_map(static fn (array $row): array => ['root_post_id' => (string) $row['root_post_id'], 'body_preview' => (string) $row['body_preview'], 'root_post_created_at' => (string) $row['root_post_created_at']], $statement->fetchAll(PDO::FETCH_ASSOC));
        $statement->closeCursor();
        return $rows;
    }

    /**
     * What joined the tag after a UTC instant, oldest first: threads first shared
     * after it ("share"), and replies after it whose text mentions `#playnext`
     * ("playnext", with the reply's row for the caller's hashtag-only check).
     * Candidates only: callers keep playable shares and hashtag-only marks.
     *
     * @param string|list<string> $tag
     * @return list<array{kind:string, root_post_id:string, added_at:string, body_preview:string, post:?array<string, mixed>}>
     */
    public static function addedSince(PDO $pdo, string|array $tag, string $afterUtc, int $limit = 200): array
    {
        [$base, $params] = self::base($tag);
        $shares = $pdo->prepare('SELECT threads.root_post_id, threads.body_preview, threads.root_post_created_at AS added_at' . $base
            . ' AND threads.root_post_created_at > :after ORDER BY threads.root_post_created_at ASC LIMIT ' . max(1, $limit));
        $shares->execute($params + ['after' => $afterUtc]);
        $added = array_map(static fn (array $row): array => ['kind' => 'share', 'root_post_id' => (string) $row['root_post_id'], 'added_at' => (string) $row['added_at'], 'body_preview' => (string) $row['body_preview'], 'post' => null], $shares->fetchAll(PDO::FETCH_ASSOC));
        $shares->closeCursor();
        // The base joins `posts` as the root post; the mark is another row of the same table.
        $marks = $pdo->prepare('SELECT threads.root_post_id, threads.body_preview, mark.created_at AS added_at, mark.body, mark.subject, mark.thread_type, mark.agent_response_json, mark.retracted_at'
            . str_replace(' FROM threads JOIN posts ON posts.post_id = threads.root_post_id', ' FROM threads JOIN posts ON posts.post_id = threads.root_post_id JOIN posts AS mark ON mark.thread_id = threads.root_post_id AND mark.post_id <> threads.root_post_id', $base)
            . " AND mark.created_at > :after AND mark.body LIKE '%#playnext%' ORDER BY mark.created_at ASC LIMIT " . max(1, $limit));
        $marks->execute($params + ['after' => $afterUtc]);
        foreach ($marks->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $added[] = ['kind' => 'playnext', 'root_post_id' => (string) $row['root_post_id'], 'added_at' => (string) $row['added_at'], 'body_preview' => (string) $row['body_preview'], 'post' => $row];
        }
        $marks->closeCursor();
        usort($added, static fn (array $a, array $b): int => [$a['added_at'], $a['root_post_id']] <=> [$b['added_at'], $b['root_post_id']]);

        return $added;
    }

    /**
     * @param string|list<string> $tags
     * @return array{0:string,1:array<string,string>}
     */
    private static function base(string|array $tags): array
    {
        $board = ThreadKeysetPage::listJson('threads.board_tags_json');
        $labels = ThreadKeysetPage::listJson('threads.thread_labels_json');
        $sql = ThreadKeysetPage::listedRootsSql();
        $params = [];
        foreach (array_values(array_unique(array_map('strtolower', (array) $tags))) as $index => $tag) {
            $param = $index === 0 ? 'tag' : 'tag' . $index;
            $params[$param] = $tag;
            $sql .= "
            AND (EXISTS (SELECT 1 FROM json_each($board) WHERE type = 'text' AND lower(value) = :$param)
              OR EXISTS (SELECT 1 FROM json_each($labels) WHERE type = 'text' AND lower(value) = :$param))";
        }
        return [$sql, $params];
    }
}
