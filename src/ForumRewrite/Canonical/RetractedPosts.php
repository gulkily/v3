<?php

declare(strict_types=1);

namespace ForumRewrite\Canonical;

/**
 * Single definition of when an author retraction applies, shared by the read-model builder
 * and the raw-record routes so they cannot disagree about which posts are suppressed.
 */
final class RetractedPosts
{
    /** Authority posts are never retractable: trust state is derived from their bodies. */
    private const AUTHORITY_TAGS = ['identity', 'approval', 'invitation'];

    public static function applies(PostRecord $post, ?PostRetractionRecord $retraction): bool
    {
        if ($retraction === null) {
            return false;
        }
        // A guest post has no author to sign; only an operator retraction naming the guest author applies.
        $targetAuthor = $post->authorIdentityId ?? PostRetractionRecord::GUEST_AUTHOR;
        if ($retraction->postId !== $post->postId || $retraction->authorIdentityId !== $targetAuthor) {
            return false;
        }

        return ($retraction->classification !== 'operator' || $retraction->operatorAccepted)
            && self::retractable($post, $retraction->classification === 'operator');
    }

    /**
     * Identity, approval and invitation records are never retracted, with one exception:
     * an operator may retract a key bootstrap record, which withdraws its session-vouched approval.
     */
    public static function retractable(PostRecord $post, bool $byOperator): bool
    {
        if (!self::isAuthorityPost($post)) {
            return true;
        }
        return $byOperator && in_array(\ForumRewrite\Security\KeyBootstrapReplay::TAG, $post->boardTags, true);
    }

    public static function isAuthorityPost(PostRecord $post): bool
    {
        return array_intersect($post->boardTags, self::AUTHORITY_TAGS) !== [];
    }

    /**
     * Ids of posts whose retraction is effective in the repository's current files.
     *
     * @return array<string, string>
     */
    public static function effectivePostIds(string $repositoryRoot): array
    {
        return self::effectiveValues($repositoryRoot, false);
    }

    /** @return array<string, string> Display attribution, never used to grant suppression authority. */
    public static function effectiveAttributions(string $repositoryRoot): array
    {
        return self::effectiveValues($repositoryRoot, true);
    }

    private static function effectiveValues(string $repositoryRoot, bool $attribution): array
    {
        $ids = [];
        foreach (AcceptedRemoval::all($repositoryRoot) as $id => $record) {
            if ($record['operation'] !== 'delete') continue;
            $ids[$id] = isset($record['signed_request'])
                ? ($attribution ? $record['attribution'] : $record['classification']) : 'operator';
        }
        return $ids;
    }

    /** True for a post record file (flat or dated path) of an effectively retracted post. */
    public static function isRetractedPostPath(string $relativePath, array $effectivePostIds): bool
    {
        if (preg_match('#^records/posts/(?:\d{4}/\d{2}/\d{2}/)?([A-Za-z0-9][A-Za-z0-9._-]*)\.txt$#', $relativePath, $matches) !== 1) {
            return false;
        }

        return isset($effectivePostIds[$matches[1]]);
    }
}
