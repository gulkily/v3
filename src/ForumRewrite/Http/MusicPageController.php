<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Pagination\PageNavigation;
use ForumRewrite\ReadModel\TagPage;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\View\MediaEmbedDetector;

/**
 * The Music page (/music/) on sites whose profile sets `musicSection`: the
 * threads tagged #music, newest activity first, exactly as /tags/music lists
 * them. Rendered live like /gallery/.
 */
final class MusicPageController
{
    public const TAG = 'music';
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

        // Play all: the slides queue, named by its size; absent when empty or switched off.
        $listen = null;
        if ($this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_SLIDES_ENABLED)) {
            $count = count($this->playable());
            if ($count > 0) {
                $listen = ['href' => self::slidesHref(null), 'count' => $count];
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
     * One slide of the queue: every #music thread whose opening post has a
     * playable link, newest shared first, with no end. Without a thread ID the
     * queue opens on its newest track.
     *
     * @return array{status:int, html?:string, location?:string}
     */
    public function slides(?string $threadId): array
    {
        $pdo = $this->routeServices->pdo();
        $ids = array_keys($this->playable());
        if ($threadId !== null && !in_array($threadId, $ids, true)) {
            // Not playable, untagged or retracted: back to the queue's start.
            return ['status' => 303, 'location' => self::slidesHref(null)];
        }
        $index = $threadId === null ? 0 : (int) array_search($threadId, $ids, true);
        $slide = null;
        $thread = $ids === [] ? null : ThreadRepository::byId($pdo, $ids[$index]);
        if ($thread !== null) {
            $first = (new MediaEmbedDetector())->detect((string) ($thread['body_preview'] ?? ''))[0] ?? null;
            $slide = [
                'thread' => $thread + ['music_link' => $first === null ? null : $first['url']],
                'position' => $index + 1,
                'total' => count($ids),
                'previous_href' => $index > 0 ? self::slidesHref($ids[$index - 1]) : null,
                'next_href' => $index < count($ids) - 1 ? self::slidesHref($ids[$index + 1]) : null,
                'tiles' => $this->tiles($pdo, $ids, $index),
            ];
        }

        return ['status' => 200, 'html' => $this->renderSlides(['slide' => $slide])];
    }

    /** A slide's address: readable, the thread ID alone. */
    public static function slidesHref(?string $threadId): string
    {
        return '/music/slides/' . ($threadId === null ? '' : rawurlencode($threadId));
    }

    /**
     * The queue: #music threads whose opening post has a recognized player link,
     * newest shared first. Text-only posts are left out.
     *
     * @return array<string, true> thread IDs in queue order
     */
    private function playable(): array
    {
        $detector = new MediaEmbedDetector();
        $ids = [];
        foreach (TagPage::newestShared($this->routeServices->pdo(), self::TAG) as $row) {
            if ($detector->detect($row['body_preview']) !== []) $ids[$row['root_post_id']] = true;
        }

        return $ids;
    }

    /**
     * The tile row: up to TILE_WINDOW slides around the current one, so a long set never overflows.
     *
     * @param list<string> $ids
     * @return list<array{number:int, href:string, current:bool, thread:array<string, mixed>}>
     */
    private function tiles(\PDO $pdo, array $ids, int $index): array
    {
        $start = max(0, min($index - intdiv(self::TILE_WINDOW, 2), count($ids) - self::TILE_WINDOW));
        $tiles = [];
        foreach (array_slice($ids, $start, self::TILE_WINDOW, true) as $position => $id) {
            $thread = ThreadRepository::byId($pdo, $id);
            if ($thread === null) continue;
            $tiles[] = ['number' => $position + 1, 'href' => self::slidesHref($id), 'current' => $position === $index, 'thread' => $thread];
        }

        return $tiles;
    }

    /** @param array<string, mixed> $data */
    private function renderSlides(array $data): string
    {
        return $this->routeServices->renderPageTemplate('music_slides.php', $data, 'Music slides', 'music', ['/assets/music_slides.js']);
    }
}
