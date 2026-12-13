<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Support\PostText;
use ForumRewrite\Support\RetractedPostNotice;
use ForumRewrite\Support\ThreadTitle;

/**
 * Forte's board list as compact rows: what one list row shows, and the one
 * sort the server window and the browser's list both follow
 * (docs/plans/forte_device_list/). The browser sorts the same values the
 * same way: strings by code unit after lower-casing, numbers by value,
 * ties in list order, and a descending sort is the ascending one reversed.
 */
final class ForteThreadList
{
    /** Sortable columns and the direction a first click uses. */
    public const SORT_COLUMNS = ['subject' => 'asc', 'from' => 'asc', 'date' => 'desc', 'replies' => 'desc', 'score' => 'desc'];

    /**
     * @param array<int, array<string, mixed>> $threads board rows in list order (ThreadRepository::fetchListThreads)
     * @return array<int, array{id: string, title: string, author: string, date: string, replies: int, score: int, tags: list<string>}>
     */
    public static function rows(array $threads, bool $mediaEmbedsEnabled): array
    {
        $rows = [];
        foreach ($threads as $thread) {
            $id = (string) ($thread['root_post_id'] ?? '');
            $author = trim((string) ($thread['author_label'] ?? ''));
            $rows[] = [
                'id' => $id,
                'title' => self::title($thread, $mediaEmbedsEnabled),
                'author' => $author === '' ? 'guest' : $author,
                'date' => (string) ($thread['root_post_created_at'] ?? ''),
                'replies' => (int) ($thread['reply_count'] ?? 0),
                'score' => (int) ($thread['score_total'] ?? 0),
                'tags' => self::tags($thread),
            ];
        }

        return $rows;
    }

    /** The row title, as `TemplateRenderer`'s `threadTitle` helper writes it. */
    public static function title(array $thread, bool $mediaEmbedsEnabled): string
    {
        if (($thread['retracted_at'] ?? null) !== null) {
            return RetractedPostNotice::TITLE;
        }

        return ThreadTitle::displayTitle(
            (string) ($thread['subject'] ?? ''),
            PostText::plainPreview((string) ($thread['body_preview'] ?? $thread['body'] ?? ''), $thread['body_format'] ?? null),
            (string) ($thread['root_post_id'] ?? ''),
            80,
            $mediaEmbedsEnabled,
        );
    }

    /**
     * Board tags then thread labels, lower-cased, first occurrence kept.
     *
     * @return list<string>
     */
    public static function tags(array $thread): array
    {
        $tags = [];
        foreach (['board_tags', 'thread_labels'] as $field) {
            $values = $thread[$field] ?? [];
            if (!is_array($values)) {
                continue;
            }

            foreach ($values as $value) {
                if (is_string($value) && $value !== '') {
                    $tag = strtolower($value);
                    if (!in_array($tag, $tags, true)) {
                        $tags[] = $tag;
                    }
                }
            }
        }

        return $tags;
    }

    /**
     * @return array{column: string, dir: string} column '' keeps list order
     */
    public static function resolveSort(string $column, string $dir): array
    {
        if (!array_key_exists($column, self::SORT_COLUMNS)) {
            return ['column' => '', 'dir' => ''];
        }

        return ['column' => $column, 'dir' => in_array($dir, ['asc', 'desc'], true) ? $dir : self::SORT_COLUMNS[$column]];
    }

    /** A /forte address in the reader's own parameter order (paned_board_reader.js urlForState). */
    public static function boardUrl(string $tag, string $sortColumn, string $sortDir, string $selectedThreadId = ''): string
    {
        $params = [];
        if ($tag !== '') {
            $params['tag'] = $tag;
        }
        if ($sortColumn !== '') {
            $params['sort'] = $sortColumn;
            $params['dir'] = $sortDir;
        }
        if ($selectedThreadId !== '') {
            $params['selected'] = $selectedThreadId;
        }

        return '/forte' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    /** The address a sort header opens: the other direction for the current column, else the column's own first direction. */
    public static function sortHeaderUrl(string $column, string $tag, string $sortColumn, string $sortDir, string $selectedThreadId): string
    {
        $dir = $column === $sortColumn
            ? ($sortDir === 'desc' ? 'asc' : 'desc')
            : (self::SORT_COLUMNS[$column] ?? 'asc');

        return self::boardUrl($tag, $column, $dir, $selectedThreadId);
    }

    /**
     * @template T of array
     * @param array<int, T> $rows compact rows from rows()
     * @return array<int, T>
     */
    public static function sort(array $rows, string $column, string $dir): array
    {
        if ($column === '' || !array_key_exists($column, self::SORT_COLUMNS)) {
            return $rows;
        }

        $keys = [];
        foreach ($rows as $index => $row) {
            $keys[$index] = self::sortKey($row, $column);
        }

        $order = array_keys($rows);
        usort($order, static function (int $left, int $right) use ($keys): int {
            $a = $keys[$left];
            $b = $keys[$right];
            $compare = is_int($a) ? $a <=> $b : strcmp((string) $a, (string) $b);

            return $compare !== 0 ? $compare : $left <=> $right;
        });
        if ($dir === 'desc') {
            $order = array_reverse($order);
        }

        return array_map(static fn (int $index): array => $rows[$index], $order);
    }

    /** @param array<string, mixed> $row */
    private static function sortKey(array $row, string $column): string|int
    {
        return match ($column) {
            'subject' => mb_strtolower((string) $row['title']),
            'from' => mb_strtolower((string) $row['author']),
            'date' => (string) $row['date'],
            'replies' => (int) $row['replies'],
            'score' => (int) $row['score'],
        };
    }

    /**
     * The list endpoint's body: one array per column, in list order, and each
     * row's tag set as an index into a shared table (qdb.us has 22 sets for
     * 15,000 threads).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    public static function payload(array $rows): array
    {
        $columns = ['ids' => [], 'titles' => [], 'authors' => [], 'dates' => [], 'replies' => [], 'scores' => [], 'tag_set' => []];
        $tagSets = [];
        $tagSetIndex = [];
        foreach ($rows as $row) {
            $key = implode("\n", $row['tags']);
            if (!isset($tagSetIndex[$key])) {
                $tagSetIndex[$key] = count($tagSets);
                $tagSets[] = $row['tags'];
            }

            $columns['ids'][] = $row['id'];
            $columns['titles'][] = $row['title'];
            $columns['authors'][] = $row['author'];
            $columns['dates'][] = $row['date'];
            $columns['replies'][] = $row['replies'];
            $columns['scores'][] = $row['score'];
            $columns['tag_set'][] = $tagSetIndex[$key];
        }

        return ['status' => 'ok', 'format' => 1, 'count' => count($rows)] + $columns + ['tag_sets' => $tagSets];
    }
}
