<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

/**
 * Which accounts are agents. Agent status is self-reported and public (see
 * docs/concepts/agent_account.md): a username counts when "agent" is one of its
 * hyphen-separated words (llms.txt asks agents to name themselves that way, for
 * example lisonok-claude-agent), and any username counts once the bootstrap post
 * of one of its approved keys carries `#agent`. That tag counts when the key
 * itself wrote it or an approved, unretired member did, like the `#approved`
 * label (ApprovalLabel). Retracting the tag removes its record, so the mark
 * goes with it. No stored flag: the rule reads profiles and viewer_tags.
 */
final class AgentAccount
{
    public const TAG = 'agent';

    public static function usernameMatches(string $username): bool
    {
        return in_array(self::TAG, explode('-', strtolower($username)), true);
    }

    /** SQL condition, true when the username token in $usernameTokenColumn is an agent account. */
    public static function sql(string $usernameTokenColumn): string
    {
        $tag = "'" . self::TAG . "'";

        return "(('-' || $usernameTokenColumn || '-') LIKE '%-agent-%'
            OR EXISTS (SELECT 1 FROM profiles AS agent_keys
                JOIN viewer_tags ON viewer_tags.record_family = 'post-reactions'
                    AND viewer_tags.target_id = agent_keys.bootstrap_post_id AND viewer_tags.tag = $tag
                LEFT JOIN profiles AS taggers ON taggers.identity_id = viewer_tags.author_identity_id
                WHERE agent_keys.username_token = $usernameTokenColumn AND agent_keys.is_approved = 1
                  AND (viewer_tags.author_identity_id = agent_keys.identity_id
                       OR (taggers.is_approved = 1 AND taggers.retired_at IS NULL))))";
    }
}
