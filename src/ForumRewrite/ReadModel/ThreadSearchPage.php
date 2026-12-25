<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * Board search over top-level threads: the effective title or opening post
 * body contains the query, using the QDB literal match rule, or the thread
 * carries the whole query as a tag or label, with or without a leading #.
 * Results follow board eligibility and latest-activity order in numbered pages.
 */
final class ThreadSearchPage
{
    /** @return array{items:array,has_next:bool} */
    public static function page(PDO $pdo, string $term, int $page = 1): array
    {
        $base = self::base($pdo, $term);
        return $base === null ? ['items' => [], 'has_next' => false] : ThreadKeysetPage::select($pdo, $base[0], $base[1], $page);
    }

    public static function pageOf(PDO $pdo, string $term, string $threadId): ?int
    {
        $base = self::base($pdo, $term);
        return $base === null ? null : ThreadKeysetPage::pageOf($pdo, $base[0], $base[1], $threadId);
    }

    /** @return array{0:string,1:array<string,string>}|null */
    private static function base(PDO $pdo, string $term): ?array
    {
        $term = trim($term);
        if ($term === '') return null;
        LiteralTextMatch::register($pdo, 'thread_search_matches', $term);
        // Text matches anywhere; a tag must match whole, so "art" does not list everything tagged "smart".
        return [
            ThreadKeysetPage::listedRootsSql()
                . " AND (thread_search_matches(COALESCE(threads.subject, '')) OR thread_search_matches(posts.body)"
                . ' OR ' . ThreadKeysetPage::carriesTagSql('tag') . ')',
            ['tag' => strtolower(str_starts_with($term, '#') ? substr($term, 1) : $term)],
        ];
    }
}
