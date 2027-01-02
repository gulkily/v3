<?php

declare(strict_types=1);

require_once __DIR__ . '/RecentPostFixture.php';

/**
 * A real read model for the archive's Recent list (offline_public_navigation): RecentPostFixture's
 * posts, their thread rows, a negative-score reply and a ported thread with one comment.
 */
final class OfflineRecentFixture
{
    /** @return array{string, string, PDO} the source path, a free target path, and the open source */
    public static function source(): array
    {
        $suffix = bin2hex(random_bytes(6));
        $sourcePath = sys_get_temp_dir() . '/forum-offline-recent-source-' . $suffix . '.sqlite3';
        $pdo = new PDO('sqlite:' . $sourcePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach (\ForumRewrite\ReadModel\ReadModelSchema::statements() as $statement) $pdo->exec($statement);
        RecentPostFixture::seed($pdo);
        $post = $pdo->prepare('INSERT INTO posts (post_id,thread_id,parent_id,created_at,subject,body,board_tags_json,sequence_number,author_label,is_hidden,attribution_counted,post_score_total,ported_from) VALUES (?,?,?,?,?,?,?,?,?,0,1,?,?)');
        $post->execute(['flagged-reply', 'old-thread', 'old-thread', '2026-10-31T00:00:00Z', null, 'Flagged text', '[]', 9, 'guest', -1, null]);
        $post->execute(['ported-root', 'ported-root', null, '2026-10-31T01:00:00Z', 'Ported thread', 'Ported body', '[]', 1, 'pg on Hacker News', 0, 'https://news.ycombinator.com/item?id=1']);
        $post->execute(['ported-comment', 'ported-root', 'ported-root', '2026-10-31T02:00:00Z', null, 'Ported comment', '[]', 2, 'x on Hacker News', 0, 'https://news.ycombinator.com/item?id=2']);
        $pdo->exec("UPDATE posts SET sequence_number = rowid");
        $pdo->exec("INSERT INTO threads (root_post_id, root_post_created_at, last_activity_at, subject, body_preview, reply_count, last_post_id, board_tags_json, thread_labels_json)
            SELECT post_id, created_at, created_at, subject, substr(body, 1, 200), 0, post_id, board_tags_json, '[]' FROM posts WHERE post_id = thread_id");

        return [$sourcePath, sys_get_temp_dir() . '/forum-offline-recent-target-' . $suffix . '.sqlite3', $pdo];
    }
}
