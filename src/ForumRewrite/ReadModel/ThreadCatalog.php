<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

use PDO;

/**
 * The thread catalog (`/discover.txt`): listed threads an agent can look through to
 * pick a few for its person. By default only threads with something to read: a title,
 * and an opening post of some length or a ported discussion, without talk about the
 * site itself and events already over. Same board eligibility as the board and search.
 * See docs/concepts/thread_catalog.md.
 */
final class ThreadCatalog
{
    public const SHOWS = ['reads', 'all'];
    public const SORTS = ['active', 'newest', 'top'];
    public const MAX_LIMIT = 100;
    /** Characters an opening post needs to count as something to read. */
    public const MIN_OPENING = 280;
    /** Tags that mean "about this site", left out unless asked for. */
    public const SITE_TAGS = ['meta', 'issue', 'bug', 'feature'];

    private const MAX_NOT_TAGS = 20;
    private const TAG_PATTERN = '/^[\p{L}\p{N}_-]{1,64}$/u';

    /**
     * The words a request asked for, with defaults; what could not be used is in `ignored`.
     *
     * @param array<string, mixed> $query
     * @return array{show:string,sort:string,tag:string,not:list<string>,limit:int,page:int,ignored:list<string>}
     */
    public static function words(array $query): array
    {
        $words = ['show' => 'reads', 'sort' => 'active', 'tag' => '', 'not' => [], 'limit' => self::MAX_LIMIT, 'page' => 1, 'ignored' => []];
        $given = [];
        foreach ($query as $name => $value) {
            $name = (string) $name;
            $value = is_string($value) ? trim($value) : null;
            if ($value === '') {
                continue;
            }
            $used = $value === null ? null : match ($name) {
                'show' => in_array($value, self::SHOWS, true) ? $value : null,
                'sort' => in_array($value, self::SORTS, true) ? $value : null,
                'tag' => self::tag($value),
                'not' => self::tags($value),
                'limit' => preg_match('/^[1-9]\d{0,5}$/D', $value) === 1 ? min((int) $value, self::MAX_LIMIT) : null,
                'page' => preg_match('/^[1-9]\d{0,5}$/D', $value) === 1 ? (int) $value : null,
                default => null,
            };
            if ($used === null) {
                $words['ignored'][] = $name;
                continue;
            }
            $words[$name] = $used;
            $given[$name] = true;
        }
        // Naming a tag asks for its threads, whatever else they carry.
        if (!isset($given['not']) && $words['show'] === 'reads' && $words['tag'] === '') {
            $words['not'] = self::SITE_TAGS;
        }

        return $words;
    }

    /**
     * @param array{show:string,sort:string,tag:string,not:list<string>,limit:int,page:int,ignored:list<string>} $words
     * @param string $today YYYY-MM-DD; events that ended before it are not reads
     * @return array{items:list<array<string, mixed>>,total:int}
     */
    public static function page(PDO $pdo, array $words, string $today): array
    {
        $base = ThreadKeysetPage::listedRootsSql();
        $params = [];
        if ($words['show'] === 'reads') {
            $base .= " AND TRIM(COALESCE(threads.subject, '')) <> ''"
                . ' AND (length(posts.body) >= ' . self::MIN_OPENING . " OR COALESCE(posts.ported_from, '') <> '')"
                . " AND (COALESCE(threads.event_date, '') = '' OR COALESCE(NULLIF(threads.event_end_date, ''), threads.event_date) >= :today)";
            $params['today'] = $today;
        }
        if ($words['tag'] !== '') {
            $base .= ' AND ' . ThreadKeysetPage::carriesTagSql('tag');
            $params['tag'] = $words['tag'];
        }
        foreach ($words['not'] as $index => $tag) {
            $base .= ' AND NOT ' . ThreadKeysetPage::carriesTagSql('not_' . $index);
            $params['not_' . $index] = $tag;
        }

        $count = $pdo->prepare('SELECT count(*)' . $base);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $count->closeCursor();

        $order = match ($words['sort']) {
            'newest' => 'threads.root_post_created_at DESC',
            'top' => 'threads.score_total DESC, threads.last_activity_at DESC',
            default => 'threads.last_activity_at DESC',
        };
        $statement = $pdo->prepare('SELECT threads.root_post_id' . $base . ' ORDER BY ' . $order . ', threads.root_post_id DESC'
            . ' LIMIT ' . $words['limit'] . ' OFFSET ' . (($words['page'] - 1) * $words['limit']));
        $statement->execute($params);
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);
        $statement->closeCursor();

        $items = [];
        foreach ($ids as $id) {
            $thread = ThreadRepository::byId($pdo, (string) $id);
            if ($thread !== null) {
                $items[] = $thread;
            }
        }

        return ['items' => $items, 'total' => $total];
    }

    private static function tag(string $value): ?string
    {
        $tag = mb_strtolower(ltrim($value, '#'));

        return preg_match(self::TAG_PATTERN, $tag) === 1 ? $tag : null;
    }

    /** @return list<string>|null null when a name in the list can't be a tag */
    private static function tags(string $value): ?array
    {
        if (strtolower($value) === 'none') {
            return [];
        }
        $tags = [];
        foreach (preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $name) {
            $tag = self::tag($name);
            if ($tag === null) {
                return null;
            }
            $tags[$tag] = $tag;
        }

        return count($tags) > self::MAX_NOT_TAGS ? null : array_values($tags);
    }
}
