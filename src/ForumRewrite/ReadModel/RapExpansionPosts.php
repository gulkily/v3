<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use ForumRewrite\View\RapExpansions;
use PDO;

/**
 * Posts that say what RAP stands for: a comment that is just three words starting
 * with r, a and p, or a thread whose title is (or whose text is, when it has no
 * title). Only approved members' own posts count, because the lines go at the top
 * of the home page. Hidden, removed and flagged posts are left out as on Recent.
 */
final class RapExpansionPosts
{
    /** @return array<string, string> line => when it was first posted, oldest first */
    public static function load(PDO $pdo): array
    {
        $rows = RecentPostRepository::since(
            $pdo,
            '',
            "posts.attribution_counted = 1 AND posts.ported_from IS NULL
                AND CASE WHEN profiles.retired_at IS NOT NULL THEN profiles.was_approved ELSE profiles.is_approved END = 1
                AND ((length(posts.body) <= ? AND trim(posts.body) LIKE 'r% a% p%') OR (length(posts.subject) <= ? AND trim(posts.subject) LIKE 'r% a% p%'))",
            [(string) RapExpansions::MAX_LENGTH, (string) RapExpansions::MAX_LENGTH],
            500,
        );
        $lines = [];
        foreach ($rows as $row) {
            $title = $row['post_id'] === $row['thread_id'] ? trim((string) $row['subject']) : '';
            $line = RapExpansions::normalize($title !== '' ? $title : (string) $row['body']);
            if ($line !== null) {
                $lines[$line] ??= (string) $row['created_at'];
            }
        }

        return $lines;
    }
}
