<?php

declare(strict_types=1);
namespace ForumRewrite\Http;

use ForumRewrite\Images\ImageStore;
use ForumRewrite\Images\ListThumbnails;
use ForumRewrite\Pagination\PageNavigation;
use ForumRewrite\ReadModel\RecentPostRepository;
use ForumRewrite\ReadModel\ZenStrip;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ThreadTitle;

final class RecentPageController
{
    private const GALLERY_PAGE_SIZE = 48;

    public function __construct(private readonly RouteServices $routeServices) {}

    public function board(mixed $page = null): string
    {
        $number = PageNavigation::pageNumber($page);
        $page = $this->page($number, 50, false);
        $page['items'] = ListThumbnails::attach(
            $this->routeServices->pdoWithoutTagSetup(),
            $this->routeServices->repositoryRoot(),
            $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED),
            $page['items'],
            'post_id',
        );
        $pagination = PageNavigation::numbered('/recent/', [], $number, $page['has_next'], $page['items'] === []);
        return $this->routeServices->renderPageTemplate('recent.php', ['items'=>$page['items'], 'pagination'=>$pagination, 'paginationError'=>null, 'listingQuery' => $this->listingQuery(false)], 'Recent', 'recent');
    }

    /**
     * Posts with an attached image, newest first, as image tiles. Same posts as
     * Recent; a post whose image file is missing is left out.
     */
    public function gallery(mixed $page = null, ?string $title = null): string
    {
        $number = PageNavigation::pageNumber($page);
        $page = $this->page($number, self::GALLERY_PAGE_SIZE, true);
        $pdo = $this->routeServices->pdoWithoutTagSetup();
        try {
            $images = ListThumbnails::forPosts($pdo, new ImageStore($this->routeServices->repositoryRoot()), array_column($page['items'], 'post_id'));
        } catch (\RuntimeException) {
            $images = [];
        }
        $tiles = [];
        foreach ($page['items'] as $item) {
            $image = $images[$item['post_id']] ?? null;
            if ($image === null) continue;
            // A caption only for a real title: the thread's subject or text, not the
            // "Image" stand-in for a post that is just a picture, nor an unavailable thread.
            $untitled = $item['context_id'] === null
                || (trim((string) $item['context_subject']) === '' && $item['context_title'] === 'Image');
            $tiles[] = $item + ['image' => $image, 'caption' => $untitled ? '' : (string) $item['context_title']];
        }
        $pagination = PageNavigation::numbered('/gallery/', [], $number, $page['has_next'], $page['items'] === []);
        return $this->routeServices->renderPageTemplate('gallery.php', ['tiles'=>$tiles, 'pagination'=>$pagination, 'paginationError'=>null, 'listingQuery' => $this->listingQuery(true)], $title ?? 'Gallery', 'gallery', $tiles === [] ? [] : ['/assets/gallery_zoom.js']);
    }

    /** @param list<string> $tags */
    public function zenGallery(array $tags, mixed $page = null): string
    {
        $number = PageNavigation::pageNumber($page);
        $pdo = $this->routeServices->pdo();
        $offset = ($number - 1) * self::GALLERY_PAGE_SIZE;
        $threads = ZenStrip::load($pdo, $tags, self::GALLERY_PAGE_SIZE + 1, $offset);
        $hasNext = count($threads) > self::GALLERY_PAGE_SIZE;
        if ($hasNext) {
            array_pop($threads);
        }
        $threads = ListThumbnails::attach($pdo, $this->routeServices->repositoryRoot(), true, $threads, 'root_post_id', true);
        $pagination = PageNavigation::numbered('/gallery/', ['view' => 'zen'], $number, $hasNext, $threads === []);

        return $this->routeServices->renderPageTemplate(
            'gallery.php',
            ['zenThreads' => $threads, 'pagination' => $pagination, 'paginationError' => null,
                'listingQuery' => $tags !== [] && \ForumRewrite\View\LayerSetting::enabled($this->routeServices->featureFlags()) && \ForumRewrite\SiteProfileRegistry::listingQuery()
                    ? \ForumRewrite\Tools\ListingQuery::context('zen-memes', 'Zen memes', ...\ForumRewrite\ReadModel\ZenStrip::listSql($tags))
                    : null],
            'Zen memes',
            'gallery',
        );
    }

    /** View query in the list's π layer (dialog_pi): the query page() runs. */
    private function listingQuery(bool $imagesOnly): ?array
    {
        return \ForumRewrite\View\LayerSetting::enabled($this->routeServices->featureFlags()) && \ForumRewrite\SiteProfileRegistry::listingQuery()
            ? \ForumRewrite\Tools\ListingQuery::context($imagesOnly ? 'gallery' : 'recent', $imagesOnly ? 'Gallery' : 'Recent', RecentPostRepository::listSql($imagesOnly))
            : null;
    }

    /** The page holding a `with` post on Recent or Gallery; null shows the list normally. */
    public function withLocation(string $list, mixed $with): ?string
    {
        $id = PageNavigation::withId($with);
        if ($id === null) return null;
        $gallery = $list === 'gallery';
        $page = RecentPostRepository::pageOf($this->routeServices->pdoWithoutTagSetup(), $id, $gallery ? self::GALLERY_PAGE_SIZE : 50, $gallery);
        return $page === null ? null : PageNavigation::withLocation($gallery ? '/gallery/' : '/recent/', [], $page, $id);
    }

    /** @return array{items:array,has_next:bool} */
    private function page(int $number, int $limit, bool $imagesOnly): array
    {
        $page = RecentPostRepository::page($this->routeServices->pdoWithoutTagSetup(), $number, $limit, $imagesOnly);
        $page['items'] = self::present($page['items']);
        return $page;
    }

    /**
     * Adds what a Recent row shows: the link to the exact post, the thread title, the post's own text
     * and whether the row continues a run of posts from the same thread.
     *
     * @param list<array<string, mixed>> $items rows from RecentPostRepository
     * @return list<array<string, mixed>>
     */
    public static function present(array $items): array
    {
        $previousThread = null;
        foreach ($items as &$item) {
            $item['is_reply'] = $item['post_id'] !== $item['thread_id'];
            // Open the thread, anchored to the reply's card; a post whose thread is unavailable keeps its own page.
            $item['href'] = $item['context_id'] === null ? '/posts/' . rawurlencode($item['post_id'])
                : '/threads/' . rawurlencode($item['thread_id']) . ($item['is_reply'] ? '#post-' . rawurlencode($item['post_id']) : '');
            $item['context_title'] = $item['context_id'] === null ? 'Unavailable thread'
                : ThreadTitle::displayTitle((string)$item['context_subject'], \ForumRewrite\Support\PostText::plainPreview((string)$item['context_body'], $item['context_body_format'] ?? null), '', 100);
            $item['excerpt'] = ThreadTitle::displayTitle('', \ForumRewrite\Support\PostText::plainPreview((string)$item['body'], $item['body_format'] ?? null), '', 280);
            if (trim((string)$item['body']) === '') {
                $item['excerpt'] = trim((string)$item['subject']) !== '' ? $item['subject'] : 'Post';
            }
            $item['thread_href'] = $item['context_id'] === null ? null : '/threads/' . rawurlencode($item['thread_id']);
            // A reply right after another post of the same thread names the thread only once, on the first row.
            $item['continues_thread'] = $item['is_reply'] && $item['context_id'] !== null && $previousThread === $item['thread_id'];
            $previousThread = $item['context_id'] === null ? null : $item['thread_id'];
            if (!$item['is_reply'] && trim((string)$item['context_subject']) === '') {
                $item['excerpt'] = self::afterTitle((string)$item['context_title'], (string)$item['excerpt']);
            }
        }
        unset($item);
        return $items;
    }

    /**
     * An untitled thread's title is the start of its body; its text line picks up where the title
     * stopped, so the opening is not shown twice. Empty when the title already holds all of it.
     */
    private static function afterTitle(string $title, string $excerpt): string
    {
        $stem = str_ends_with($title, '...') ? rtrim(substr($title, 0, -3)) : $title;
        if ($stem === '' || !str_starts_with($excerpt, $stem)) {
            return $excerpt === $title ? '' : $excerpt;
        }
        $rest = ltrim(substr($excerpt, strlen($stem)), " \t.,:;-");
        return $rest === '' ? '' : '…' . $rest;
    }
}
