<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * One reader's choice to hide posts marked as agent, for the current request. Read from the
 * `agent_view` cookie on the server, so it works without JavaScript and any cookie keeps the
 * reader off shared static copies. Listings apply it through ScoreVisibility::listedSql();
 * thread and post pages through ThreadAndPostPageController. See docs/concepts/agent_visibility.md.
 */
final class AgentView
{
    public const COOKIE = 'agent_view';
    public const SHOW = 'show';
    public const HIDE = 'hide';
    /** About two years; members can also change it in Preferences any time. */
    public const COOKIE_LIFETIME = 63072000;

    private static bool $enabled = false;
    private static bool $hiding = false;
    private static bool $chosen = false;

    /** @param array<string, mixed> $cookies */
    public static function forRequest(FeatureFlagEvaluator $flags, array $cookies): void
    {
        self::$enabled = $flags->isEnabled(FeatureFlagRegistry::AGENT_OPT_OUT_ENABLED);
        $value = (string) ($cookies[self::COOKIE] ?? '');
        self::$chosen = self::$enabled && in_array($value, [self::SHOW, self::HIDE], true);
        self::$hiding = self::$enabled && (self::$chosen
            ? $value === self::HIDE
            : $flags->isEnabled(FeatureFlagRegistry::AGENT_POSTS_HIDDEN_BY_DEFAULT));
    }

    public static function reset(): void
    {
        self::$enabled = false;
        self::$hiding = false;
        self::$chosen = false;
    }

    public static function enabled(): bool
    {
        return self::$enabled;
    }

    public static function hiding(): bool
    {
        return self::$hiding;
    }

    /** Whether this reader has made the choice (show or hide) yet. */
    public static function chosen(): bool
    {
        return self::$chosen;
    }

    /**
     * While this reader hides agent posts: leave out marked posts and posts in threads an agent
     * started (their thread page is hidden too). Empty otherwise.
     */
    public static function listedSqlSuffix(string $postsAlias = 'posts'): string
    {
        if (!self::$hiding) {
            return '';
        }

        return ' AND NOT ' . AgentMarker::markedSql($postsAlias)
            . " AND NOT EXISTS (SELECT 1 FROM posts agent_root WHERE agent_root.post_id = {$postsAlias}.thread_id AND " . AgentMarker::markedSql('agent_root') . ')';
    }

    /** A same-site path to return to after changing the choice; anything else goes home. */
    public static function safeReturnPath(string $value): string
    {
        return preg_match('#\A/(?![/\\\\])[^\s]*\z#', $value) === 1 ? $value : '/';
    }

    /** Link that switches the choice and comes back to `$returnPath`. */
    public static function switchHref(string $value, string $returnPath): string
    {
        return '/agent-view?set=' . rawurlencode($value) . '&return=' . rawurlencode(self::safeReturnPath($returnPath));
    }
}
