<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Pagination\PageNavigation;
use ForumRewrite\ReadModel\TagPage;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\View\MediaEmbedDetector;

/**
 * The Music page (/music/) on sites whose profile sets `musicSection`: the
 * threads tagged #music, newest activity first, exactly as /tags/music lists
 * them. Rendered live like /gallery/.
 */
final class MusicPageController
{
    public const TAG = 'music';
    /** The set without a `since` date: the last week, so the Friday meeting gets everything since the last one. */
    public const DEFAULT_DAYS = 7;
    /** Slides in the tile row around the current one. */
    private const TILE_WINDOW = 9;

    public function __construct(private readonly RouteServices $routeServices) {}

    public function page(mixed $page = null): string
    {
        $number = PageNavigation::pageNumber($page);
        $selected = TagPage::page($this->routeServices->pdo(), self::TAG, $number);
        $pagination = PageNavigation::numbered('/music/', [], $number, $selected['has_next'], $selected['items'] === []);
        // Each row plays the opening post's first recognized link; a row without one shows no player.
        $detector = new MediaEmbedDetector();
        $threads = array_map(static function (array $thread) use ($detector): array {
            $first = $detector->detect((string) ($thread['body_preview'] ?? ''))[0] ?? null;
            return $thread + ['music_link' => $first === null ? null : $first['url']];
        }, $selected['items']);

        // Friday listen: the default slides set, named by its size; absent when empty or switched off.
        $listen = null;
        if ($this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_SLIDES_ENABLED)) {
            $since = self::defaultSince();
            $count = count(TagPage::since($this->routeServices->pdo(), self::TAG, $since));
            if ($count > 0) {
                $listen = ['href' => self::slidesHref(null, $since->format('Y-m-d')), 'count' => $count, 'since' => $since->format('M j')];
            }
        }

        return $this->routeServices->renderPageTemplate(
            'music.php',
            [
                'listen' => $listen,
                'threads' => $threads,
                'pagination' => $pagination,
                'paginationError' => null,
                // The share box: the Board's compact composer with the tag preset; Post returns here.
                'boardTags' => self::TAG,
                'subject' => '',
                'body' => '',
                'notice' => null,
                'error' => null,
            ],
            'Music',
            'music',
            // The Board's composer and its scripts: one line that grows on focus.
            ['/assets/inline_reply_form.js', '/assets/lazy_compose_signing.js', '/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js', '/assets/outbox_sender.js'],
        );
    }

    /**
     * One slide of the set: every #music thread first posted on or after the
     * `since` day (a local day in the site's calendar time zone), oldest first.
     * Without a thread ID the set opens on its first track.
     *
     * @return array{status:int, html?:string, location?:string}
     */
    public function slides(?string $threadId, mixed $since): array
    {
        $zone = SiteProfileRegistry::calendarTimeZone() ?? new \DateTimeZone('UTC');
        $day = self::sinceDay($since, $zone);
        if ($day === null) {
            return ['status' => 400, 'html' => $this->renderSlides([
                'error' => [
                    'message' => 'That date isn\'t one we can read. Pick a day like 2026-11-21.',
                    'details' => "Step: music slides since\nValue: " . substr(is_string($since) ? $since : gettype($since), 0, 80) . "\nExpected: YYYY-MM-DD",
                ],
                'since' => self::defaultSince($zone)->format('Y-m-d'),
                'slide' => null,
            ])];
        }
        $pdo = $this->routeServices->pdo();
        $ids = TagPage::since($pdo, self::TAG, $day);
        $sinceValue = $day->format('Y-m-d');
        if ($threadId !== null && !in_array($threadId, $ids, true)) {
            // A track that left the set (untagged, retracted, older): back to the set's start.
            return ['status' => 303, 'location' => self::slidesHref(null, $sinceValue)];
        }
        $index = $threadId === null ? 0 : (int) array_search($threadId, $ids, true);
        $slide = null;
        if ($ids !== []) {
            $thread = ThreadRepository::byId($pdo, $ids[$index]);
            if ($thread !== null) {
                $first = (new MediaEmbedDetector())->detect((string) ($thread['body_preview'] ?? ''))[0] ?? null;
                $slide = [
                    'thread' => $thread + ['music_link' => $first === null ? null : $first['url']],
                    'position' => $index + 1,
                    'total' => count($ids),
                    'previous_href' => $index > 0 ? self::slidesHref($ids[$index - 1], $sinceValue) : null,
                    'next_href' => $index < count($ids) - 1 ? self::slidesHref($ids[$index + 1], $sinceValue) : null,
                    'tiles' => $this->tiles($pdo, $ids, $index, $sinceValue),
                ];
            }
        }

        return ['status' => 200, 'html' => $this->renderSlides(['error' => null, 'since' => $sinceValue, 'slide' => $slide])];
    }

    /** The slides address: readable, with the set's day always spelled out so it never drifts. */
    public static function slidesHref(?string $threadId, string $since): string
    {
        return '/music/slides/' . ($threadId === null ? '' : rawurlencode($threadId)) . '?since=' . rawurlencode($since);
    }

    /** The first day of the default set: a week ago, in the site's time zone. */
    public static function defaultSince(?\DateTimeZone $zone = null): \DateTimeImmutable
    {
        $zone ??= SiteProfileRegistry::calendarTimeZone() ?? new \DateTimeZone('UTC');

        return (new \DateTimeImmutable('today', $zone))->modify('-' . self::DEFAULT_DAYS . ' days');
    }

    /** Midnight at the start of the `since` day in the site's zone; the default set when absent; null when unreadable. */
    private static function sinceDay(mixed $since, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if ($since === null || $since === '') {
            return self::defaultSince($zone);
        }
        if (!is_string($since) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $since, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return new \DateTimeImmutable($since . ' 00:00:00', $zone);
    }

    /**
     * The tile row: up to TILE_WINDOW slides around the current one, so a long set never overflows.
     *
     * @param list<string> $ids
     * @return list<array{number:int, href:string, current:bool, thread:array<string, mixed>}>
     */
    private function tiles(\PDO $pdo, array $ids, int $index, string $since): array
    {
        $start = max(0, min($index - intdiv(self::TILE_WINDOW, 2), count($ids) - self::TILE_WINDOW));
        $tiles = [];
        foreach (array_slice($ids, $start, self::TILE_WINDOW, true) as $position => $id) {
            $thread = ThreadRepository::byId($pdo, $id);
            if ($thread === null) continue;
            $tiles[] = ['number' => $position + 1, 'href' => self::slidesHref($id, $since), 'current' => $position === $index, 'thread' => $thread];
        }

        return $tiles;
    }

    /** @param array<string, mixed> $data */
    private function renderSlides(array $data): string
    {
        return $this->routeServices->renderPageTemplate('music_slides.php', $data, 'Music slides', 'music', ['/assets/music_slides.js']);
    }
}
