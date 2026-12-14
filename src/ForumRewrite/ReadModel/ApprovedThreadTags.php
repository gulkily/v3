<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

/**
 * The rule that puts a thread in a site feature by its tags: each tag must come
 * from an approved member. The root's own board tag counts when its signed author
 * is approved (or was, if retired); a label counts when an approved member wrote it
 * and it is still on the thread. A guest's or pending key's tag still shows on the
 * thread and on tag pages; it just doesn't count here.
 *
 * Used by the Zen strip (ZenStrip) and the discoveries page (Discoveries). It is
 * the same rule as PromptLibrary's #prompt, applied to each tag.
 */
final class ApprovedThreadTags
{
    /**
     * A condition on `threads` joined to its root `posts` row, true when every tag
     * counts, with its named parameters.
     *
     * @param list<string> $tags non-empty; matched case-insensitively
     * @return array{0: string, 1: array<string, string>}
     */
    public static function condition(array $tags, string $paramPrefix = 'tag'): array
    {
        $tags = array_values(array_unique(array_map(static fn (string $tag): string => strtolower($tag), $tags)));
        $board = ThreadKeysetPage::listJson('threads.board_tags_json');
        $labels = ThreadKeysetPage::listJson('threads.thread_labels_json');
        $authorIsApproved = '(SELECT CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END FROM profiles WHERE profiles.identity_id = posts.author_identity_id)';
        $authorApproved = 'posts.attribution_counted = 1 AND COALESCE(' . $authorIsApproved . ', 0) = 1';
        $conditions = [];
        $params = [];
        foreach ($tags as $index => $tag) {
            $param = $paramPrefix . $index;
            $params[$param] = $tag;
            // viewer_tags keeps retracted label records, so the label must still be on the thread.
            $conditions[] = "((EXISTS (SELECT 1 FROM json_each($board) WHERE type = 'text' AND lower(value) = :$param) AND $authorApproved)
                OR (EXISTS (SELECT 1 FROM json_each($labels) WHERE type = 'text' AND lower(value) = :$param)
                    AND EXISTS (SELECT 1 FROM viewer_tags JOIN profiles AS labelers ON labelers.identity_id = viewer_tags.author_identity_id
                        WHERE viewer_tags.record_family = 'thread-labels' AND viewer_tags.target_id = threads.root_post_id
                          AND viewer_tags.tag = :$param AND labelers.is_approved = 1 AND labelers.retired_at IS NULL)))";
        }

        return [implode(' AND ', $conditions), $params];
    }
}
