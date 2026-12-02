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

    /** @var \WeakMap<PDO, list<string>>|null */
    private static ?\WeakMap $cache = null;

    /**
     * Identity IDs whose posts are all marked. One query per read-model connection.
     *
     * @return list<string>
     */
    public static function markedIdentityIds(PDO $pdo): array
    {
        self::$cache ??= new \WeakMap();
        if (isset(self::$cache[$pdo])) {
            return self::$cache[$pdo];
        }

        $rows = $pdo->query(
            'SELECT p.author_identity_id AS identity_id, p.agent_declared AS declared, pr.username_token AS username_token, COALESCE(pr.is_approved, 0) AS is_approved
             FROM posts p LEFT JOIN profiles pr ON pr.identity_id = p.author_identity_id
             WHERE p.agent_declared IS NOT NULL AND p.author_identity_id IS NOT NULL AND p.retracted_at IS NULL
             ORDER BY p.created_at, p.sequence_number'
        )->fetchAll(PDO::FETCH_ASSOC);

        $byIdentity = [];
        $byUsername = [];
        foreach ($rows as $row) {
            $byIdentity[(string) $row['identity_id']] = (int) $row['declared'] === 1;
            if ((int) $row['is_approved'] === 1 && (string) ($row['username_token'] ?? '') !== '') {
                $byUsername[(string) $row['username_token']] = (int) $row['declared'] === 1;
            }
        }

        $marked = array_keys(array_filter($byIdentity));
        $agentUsernames = array_keys(array_filter($byUsername));
        if ($agentUsernames !== []) {
            $placeholders = implode(',', array_fill(0, count($agentUsernames), '?'));
            $stmt = $pdo->prepare('SELECT identity_id FROM profiles WHERE username_token IN (' . $placeholders . ')');
            $stmt->execute($agentUsernames);
            $marked = array_merge($marked, array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        }
        $marked = array_values(array_unique($marked));
        sort($marked);

        return self::$cache[$pdo] = $marked;
    }

    /** Forget cached identity sets, for tests and long-running workers after writes. */
    public static function reset(): void
    {
        self::$cache = null;
    }

    /**
     * SQL condition that is true for marked posts, for a posts table aliased as `$alias`.
     */
    public static function markedCondition(PDO $pdo, string $alias = 'posts'): string
    {
        $ids = self::markedIdentityIds($pdo);
        $condition = "({$alias}.agent_tagged = 1 OR ({$alias}.author_identity_id IS NULL AND {$alias}.agent_declared = 1)";
        if ($ids !== []) {
            $condition .= " OR {$alias}.author_identity_id IN (" . implode(',', array_map([$pdo, 'quote'], $ids)) . ')';
        }

        return $condition . ')';
    }

    /**
     * Same rule for a post row already loaded (needs author_identity_id, agent_declared, agent_tagged).
     *
     * @param array<string, mixed> $post
     * @param list<string> $markedIdentityIds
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
