<?php

declare(strict_types=1);

namespace ForumRewrite\Port;

/**
 * Finds the thread a port's root was already ported into, and which of the port's items it already holds
 * (matched by each item's source address in `posts.ported_from`), so porting again adds only the new comments.
 */
final class PortedThreadLookup
{
    /** @return array{thread_id:string, known:array<string, string>}|null known maps source address to post ID */
    public static function find(\PDO $pdo, PortFile $port): ?array
    {
        $root = $pdo->prepare('SELECT post_id FROM posts WHERE ported_from = ? AND post_id = thread_id AND retracted_at IS NULL LIMIT 1');
        $root->execute([$port->itemAddress($port->root()->id)]);
        $threadId = $root->fetchColumn();
        if (!is_string($threadId) || $threadId === '') {
            return null;
        }
        $posts = $pdo->prepare('SELECT ported_from, post_id FROM posts WHERE thread_id = ? AND ported_from IS NOT NULL AND retracted_at IS NULL');
        $posts->execute([$threadId]);
        $known = [];
        foreach ($posts->fetchAll(\PDO::FETCH_NUM) as [$from, $postId]) {
            $known[(string) $from] ??= (string) $postId;
        }
        return ['thread_id' => $threadId, 'known' => $known];
    }

    /** @param array<string, string> $known */
    public static function newItemCount(PortFile $port, array $known): int
    {
        $count = 0;
        foreach ($port->items as $item) {
            if (!isset($known[$port->itemAddress($item->id)])) {
                $count++;
            }
        }
        return $count;
    }
}
