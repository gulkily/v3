<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use PDO;

/**
 * Which posts count as marked agent. A post is marked when an approved member tagged it
 * #agent, when it is a guest post that says `Agent: yes`, or when its author identity is
 * an agent: that identity's own latest `Agent:` value is yes, or the latest value among the
 * approved keys of its username is yes. Nothing else is inferred. See docs/concepts/agent_marker.md.
 */
final class AgentMarker
{
    public const TAG = 'agent';

    /**
     * Identity IDs whose posts are all marked, as one uncorrelated subquery (SQLite runs it once
     * per statement). "Latest" is by Created-At, then read-model order; retracted posts don't count.
     */
    public const IDENTITIES_SQL = 'SELECT d.author_identity_id FROM posts d
            WHERE d.agent_declared = 1 AND d.author_identity_id IS NOT NULL AND d.retracted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM posts e
                WHERE e.author_identity_id = d.author_identity_id AND e.agent_declared IS NOT NULL AND e.retracted_at IS NULL
                  AND (e.created_at > d.created_at OR (e.created_at = d.created_at AND e.sequence_number > d.sequence_number)))
        UNION
        SELECT p.identity_id FROM profiles p WHERE p.username_token IN (
            SELECT q.username_token FROM posts d JOIN profiles q ON q.identity_id = d.author_identity_id
            WHERE q.is_approved = 1 AND d.agent_declared = 1 AND d.retracted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM posts e JOIN profiles r ON r.identity_id = e.author_identity_id
                WHERE r.is_approved = 1 AND r.username_token = q.username_token AND e.agent_declared IS NOT NULL AND e.retracted_at IS NULL
                  AND (e.created_at > d.created_at OR (e.created_at = d.created_at AND e.sequence_number > d.sequence_number))))';

    /** @return list<string> */
    public static function markedIdentityIds(PDO $pdo): array
    {
        return array_values(array_map('strval', $pdo->query(
            'SELECT DISTINCT author_identity_id FROM (' . self::IDENTITIES_SQL . ') ORDER BY 1'
        )->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** SQL condition that is true for marked posts, for a posts table aliased as `$alias`. */
    public static function markedSql(string $alias = 'posts'): string
    {
        return "({$alias}.agent_tagged = 1 OR ({$alias}.author_identity_id IS NULL AND {$alias}.agent_declared = 1)"
            . " OR {$alias}.author_identity_id IN (" . self::IDENTITIES_SQL . '))';
    }

    /**
     * Same rule for a post row already loaded (needs author_identity_id, agent_declared, agent_tagged).
     *
     * @param array<string, mixed> $post
     * @param list<string> $markedIdentityIds from markedIdentityIds()
     */
    public static function isMarked(array $post, array $markedIdentityIds): bool
    {
        if ((int) ($post['agent_tagged'] ?? 0) === 1) {
            return true;
        }
        $identity = $post['author_identity_id'] ?? null;
        if ($identity === null || $identity === '') {
            return (int) ($post['agent_declared'] ?? 0) === 1;
        }

        return in_array((string) $identity, $markedIdentityIds, true);
    }
}
