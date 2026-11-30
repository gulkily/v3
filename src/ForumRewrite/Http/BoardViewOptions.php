<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Pure view/sort toggle option builders shared by the board and the tags
 * pages (both show the same "All/Liked" and "Newest/Oldest/Top" controls).
 * See docs/plans/codebase_cleanup_audit_findings_v1.md, Phase 2 slice 3.
 */
final class BoardViewOptions
{
    public static function normalizeView(string $view): string
    {
        return in_array($view, ['all', 'liked'], true) ? $view : 'all';
    }

    public static function normalizeSort(string $sort): string
    {
        // 'leetness' is a qdb-instance-only sort (routed directly, never
        // surfaced in sortOptions()'s pills) - allowed through here so
        // BoardPageController::board() doesn't coerce it back to 'newest'.
        return in_array($sort, ['newest', 'oldest', 'top', 'leetness'], true) ? $sort : 'newest';
    }

    public static function normalizeTag(mixed $tag): string
    {
        return is_string($tag) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/iD', $tag) === 1
            ? strtolower($tag) : '';
    }

    public static function threadsHref(string $view, string $sort, string $tag = ''): string
    {
        $query = ['view' => $view, 'sort' => $sort];
        if ($tag !== '') {
            $query['tag'] = $tag;
        }
        return '/threads/?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param list<string> $commonTags */
    public static function tagOptions(string $view, string $sort, string $tag, array $commonTags): array
    {
        if ($tag !== '' && !in_array($tag, $commonTags, true)) {
            array_unshift($commonTags, $tag);
        }
        $options = array_map(static fn (string $key): array => [
            'label' => $key === '' ? 'Any tag' : '#' . $key,
            'href' => self::threadsHref($view, $sort, $key),
            'is_active' => $key === $tag,
        ], ['', ...$commonTags]);
        $options[] = ['label' => 'Browse all tags', 'href' => '/tags/', 'is_active' => false];
        return $options;
    }

    /**
     * @return array<int, array{label:string,href:string,is_active:bool,key:string}>
     */
    public static function viewOptions(string $activeView, string $activeSort, string $tag = ''): array
    {
        return [
            [
                'key' => 'all',
                'label' => 'All',
                'href' => self::threadsHref('all', $activeSort, $tag),
                'is_active' => $activeView === 'all',
            ],
            [
                'key' => 'liked',
                'label' => 'Liked',
                'href' => self::threadsHref('liked', $activeSort, $tag),
                'is_active' => $activeView === 'liked',
            ],
        ];
    }

    /**
     * @return array<int, array{label:string,href:string,is_active:bool,key:string}>
     */
    public static function sortOptions(string $activeView, string $activeSort, string $tag = ''): array
    {
        return [
            [
                'key' => 'newest',
                'label' => 'Newest',
                'href' => self::threadsHref($activeView, 'newest', $tag),
                'is_active' => $activeSort === 'newest',
            ],
            [
                'key' => 'oldest',
                'label' => 'Oldest',
                'href' => self::threadsHref($activeView, 'oldest', $tag),
                'is_active' => $activeSort === 'oldest',
            ],
            [
                'key' => 'top',
                'label' => 'Top',
                'href' => self::threadsHref($activeView, 'top', $tag),
                'is_active' => $activeSort === 'top',
            ],
        ];
    }

    /**
     * @param array<int, array{label:string,href:string,is_active:bool,key:string}> $options
     */
    public static function activeLabel(array $options, string $activeKey): string
    {
        foreach ($options as $option) {
            if ($option['key'] === $activeKey) {
                return $option['label'];
            }
        }

        return $activeKey;
    }

    /**
     * Classic qdb.us-style numbered pagination: page 1 and the last page
     * always shown, a window of nearby pages around the current one (two
     * before, four after - matches the shape of the archived qdb.us "..."
     * truncation), with "<Prev"/"Next>" at the ends. Page 1's href is the
     * bare base path (e.g. "/latest"), every other page appends "/<n>".
     * Query-string base paths retain their query and append `page=<n>`.
     *
     * @return list<array{type:string, href?:string, label?:string, is_active?:bool}>
     */
    public static function pagination(string $basePath, int $currentPage, int $totalPages): array
    {
        if ($totalPages <= 1) {
            return [];
        }

        $href = static fn (int $page): string => $page <= 1
            ? $basePath
            : $basePath . (str_contains($basePath, '?') ? '&page=' : '/') . $page;
        $pageItem = static fn (int $page): array => [
            'type' => 'page',
            'href' => $href($page),
            'label' => (string) $page,
            'is_active' => $page === $currentPage,
        ];

        $items = [];

        if ($currentPage > 1) {
            $items[] = ['type' => 'prev', 'href' => $href($currentPage - 1), 'label' => '<Prev'];
        }

        $items[] = $pageItem(1);

        $windowStart = max(2, $currentPage - 2);
        $windowEnd = min($totalPages - 1, $currentPage + 4);

        if ($windowStart > 2) {
            $items[] = ['type' => 'ellipsis'];
        }

        for ($page = $windowStart; $page <= $windowEnd; $page++) {
            $items[] = $pageItem($page);
        }

        if ($windowEnd < $totalPages - 1) {
            $items[] = ['type' => 'ellipsis'];
        }

        $items[] = $pageItem($totalPages);

        if ($currentPage < $totalPages) {
            $items[] = ['type' => 'next', 'href' => $href($currentPage + 1), 'label' => 'Next>'];
        }

        return $items;
    }
}
