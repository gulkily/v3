<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Pagination\PageNavigation;
use ForumRewrite\ReadModel\TagPage;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\View\MediaEmbedDetector;

/**
 * The Music page (/tracks/) on sites whose profile sets `musicSection`: the
 * threads tagged #music, newest activity first, exactly as /tags/music lists
 * them. Rendered live like /gallery/.
 */
final class MusicPageController
{
    public const TAG = 'music';
    /** Slides in the tile row around the current one. */
    private const TILE_WINDOW = 9;

    /** @param ?\Closure(): int $now the clock, for tests; defaults to time() */
    public function __construct(private readonly RouteServices $routeServices, private readonly ?\Closure $now = null) {}

    public function page(mixed $page = null, mixed $queued = null): string
    {
        $number = PageNavigation::pageNumber($page);
        $selected = TagPage::page($this->routeServices->pdo(), self::TAG, $number);
        $pagination = PageNavigation::numbered('/tracks/', [], $number, $selected['has_next'], $selected['items'] === []);
        // Each row plays the opening post's first recognized link; a row without one shows no player.
        $detector = new MediaEmbedDetector();
        // An attached recording plays first; otherwise the first recognized link.
        $audio = $this->audioReferences(array_map(static fn (array $thread): string => (string) $thread['root_post_id'], $selected['items']));
        $renderer = new \ForumRewrite\View\MediaEmbedRenderer();
        $threads = array_map(static function (array $thread) use ($detector, $audio, $renderer): array {
            $first = $detector->detect((string) ($thread['body_preview'] ?? ''))[0] ?? null;
            $upload = $audio[(string) $thread['root_post_id']] ?? null;
            return $thread + [
                'music_link' => $first === null ? null : $first['url'],
                'music_audio' => $upload === null ? null : $renderer->renderAudio($upload),
            ];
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
                'playNext' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_SLIDES_ENABLED)
                    && $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_QUEUE_ENABLED),
                'queuedId' => is_string($queued) && $queued !== '' ? $queued : null,
                'threads' => $threads,
                'pagination' => $pagination,
                'paginationError' => null,
                'listingQuery' => \ForumRewrite\View\LayerSetting::enabled($this->routeServices->featureFlags()) && \ForumRewrite\SiteProfileRegistry::listingQuery()
                    ? \ForumRewrite\Tools\ListingQuery::context('music', 'Music', ...TagPage::listSql(self::TAG))
                    : null,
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
                'thread' => $thread + [
                    'music_link' => $first === null ? null : $first['url'],
                    'music_audio' => ($upload = $this->audioReferences([$ids[$index]])[$ids[$index]] ?? null) === null ? null : (new \ForumRewrite\View\MediaEmbedRenderer())->renderAudio($upload),
                ],
                'position' => $index + 1,
                'total' => count($ids),
                'previous_href' => $index > 0 ? self::slidesHref($ids[$index - 1]) : null,
                'next_href' => $index < count($ids) - 1 ? self::slidesHref($ids[$index + 1]) : null,
                'tiles' => $this->tiles($pdo, $ids, $index),
            ];
        }

        $queue = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::MUSIC_QUEUE_ENABLED);

        return ['status' => 200, 'html' => $this->renderSlides(['slide' => $slide, 'queueOpenedAt' => $queue ? gmdate('Y-m-d\TH:i:s\Z') : null])];
    }

    /** How far each check reaches back past the last one, so a record that lands late is still seen once. */
    public const ADDED_OVERLAP_SECONDS = 120;

    /**
     * The Music queue's additions (/tracks/slides/added.txt?after=…): playable tracks
     * shared after the time, and tracks given a hashtag-only `#playnext` reply after
     * it, oldest first, as plain `Key: value` blocks. The slides insert each once.
     *
     * @return array{status:int, text:string}
     */
    public function added(mixed $after): array
    {
        $now = time();
        if (!is_string($after) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $after) !== 1 || strtotime($after) === false) {
            return ['status' => 400, 'text' => "Error: The after time isn't one we can read.\nDetail: Step: music queue added; Value: "
                . substr(preg_replace('/[^\x20-\x7E]/', '?', is_string($after) ? $after : gettype($after)), 0, 40) . "; Expected: YYYY-MM-DDTHH:MM:SSZ\n"];
        }
        $detector = new MediaEmbedDetector();
        $lines = [
            'Checked-At: ' . gmdate('Y-m-d\TH:i:s\Z', $now),
            // The next check's `after`: never earlier than this one's, and two minutes back from now.
            'Next-After: ' . max($after, gmdate('Y-m-d\TH:i:s\Z', $now - self::ADDED_OVERLAP_SECONDS)),
        ];
        $items = TagPage::addedSince($this->routeServices->pdo(), self::TAG, $after);
        $audio = $this->audioReferences(array_values(array_unique(array_map(static fn (array $item): string => (string) $item['root_post_id'], $items))));
        foreach ($items as $item) {
            if (!isset($audio[$item['root_post_id']]) && $detector->detect($item['body_preview']) === []) continue;
            if ($item['kind'] === 'playnext' && (!\ForumRewrite\Support\ThreadLabels::isTagOnly((array) $item['post'])
                || !in_array('playnext', \ForumRewrite\Support\ThreadLabels::fromBody((string) $item['post']['body']), true))) {
                continue;
            }
            $lines[] = '';
            $lines[] = 'Thread-ID: ' . $item['root_post_id'];
            $lines[] = 'Kind: ' . $item['kind'];
            $lines[] = 'Added-At: ' . $item['added_at'];
            $lines[] = 'Href: ' . self::slidesHref($item['root_post_id']);
        }

        return ['status' => 200, 'text' => implode("\n", $lines) . "\n"];
    }

    /** A slide's address: readable, the thread ID alone. */
    public static function slidesHref(?string $threadId): string
    {
        return '/tracks/slides/' . ($threadId === null ? '' : rawurlencode($threadId));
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
        $rows = TagPage::newestShared($this->routeServices->pdo(), self::TAG);
        $audio = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AUDIO_CONTENT_ENABLED)
            ? $this->audioReferences(array_column($rows, 'root_post_id')) : [];
        // Friday's order (Ilya, Dec 4): recordings uploaded in the past 14 days first, so the last
        // two meetings' new work is heard before older links; then everything else. Both newest first.
        $since = gmdate('Y-m-d\TH:i:s\Z', ($this->now ?? time(...))() - self::FRESH_UPLOAD_DAYS * 86400);
        $fresh = [];
        $rest = [];
        foreach ($rows as $row) {
            $id = $row['root_post_id'];
            if (isset($audio[$id]) && $row['root_post_created_at'] >= $since) {
                $fresh[$id] = true;
            } elseif (isset($audio[$id]) || $detector->detect($row['body_preview']) !== []) {
                $rest[$id] = true;
            }
        }

        return $fresh + $rest;
    }

    /** How far back an upload counts as fresh and leads the queue. */
    public const FRESH_UPLOAD_DAYS = 14;

    /**
     * Opening posts among $ids that carry an audio attachment, read from the stored post body
     * (body_preview holds only the first line). No new read-model storage.
     *
     * @param list<string> $ids
     * @return array<string, array{sha256:string, type:string, bytes:int, milliseconds:int, title:string}>
     */
    private function audioReferences(array $ids): array
    {
        if ($ids === [] || !$this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::AUDIO_CONTENT_ENABLED)) {
            return [];
        }
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $statement = $this->routeServices->pdo()->prepare('SELECT post_id, body FROM posts WHERE post_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ") AND body LIKE '%Audio-v1:%'");
            $statement->execute($chunk);
            foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                try { $reference = \ForumRewrite\Audio\AudioReference::fromBody((string) $row['body']); } catch (\RuntimeException) { continue; }
                if ($reference !== null) $found[(string) $row['post_id']] = $reference;
            }
            $statement->closeCursor();
        }

        return $found;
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
