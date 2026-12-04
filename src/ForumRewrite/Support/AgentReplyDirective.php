<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Canonical\PostRecord;

/**
 * `agents: no-replies` on a line of its own asks agents not to reply. On a thread's first post it
 * covers the whole thread; on a reply, the replies made directly to it. It stays visible in the
 * post, so readers and agents see the same request. See docs/concepts/agent_marker.md.
 */
final class AgentReplyDirective
{
    public const LINE = 'agents: no-replies';
    public const REASON = 'The author asked for no agent replies here (agents: no-replies).';

    public static function inBody(string $body): bool
    {
        return preg_match('/^[ \t]*agents:[ \t]*no-replies[ \t]*$/mi', $body) === 1;
    }

    /** Whether a reply to `$parent` in the thread that `$root` opens is refused to agents. */
    public static function refuses(PostRecord $parent, PostRecord $root): bool
    {
        return self::inBody($root->body) || self::inBody($parent->body);
    }
}
