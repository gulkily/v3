<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\PresentationSlotRegistry;
use ForumRewrite\ReadModel\TagGrouping;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\Qdb\QdbBoardPolicy;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\ThreadTitle;

/**
 * Fifth Phase 2 slice of the Application.php decomposition (see
 * docs/plans/codebase_cleanup_audit_plan_v1.md and
 * docs/plans/codebase_cleanup_audit_findings_v1.md): the board itself
 * (/ and /threads/, both the HTML and RSS forms). Built on
 * ThreadRepository and BoardViewOptions, extracted earlier in this slice.
 *
 * The view-matching and sort-comparator methods (matchesView, compare*)
 * were confirmed single-caller (only reachable through this controller's
 * own board() method) before moving here wholesale, unlike the query-layer
 * pieces extracted earlier which had multiple independent callers.
 */
final class BoardPageController
{
    /**
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfileFromIdentityHint
     * @param (\Closure(string): array<int, array<string, mixed>>)|null $fetchThreadPosts the thread page's post loader, for campaign rows
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $repositoryRoot,
        private readonly \Closure $resolveViewerProfileFromIdentityHint,
        private readonly ?\Closure $fetchThreadPosts = null,
    ) {
    }

    /** Threads per board list page; pinned threads come on the first page in addition. */
    private const LIST_PAGE_SIZE = 50;
    private const TAG_MENU_SIZE = 5;

    public function board(string $view, string $sort, string $activeSection = 'board', int $page = 1, ?QdbBoardPolicy $qdbPolicy = null, mixed $listPage = null, bool $zenHome = false, string $tag = ''): string
    {
        // No view in the URL: the site's default view. For Liked (the usual default), All when
        // nothing besides pinned threads is liked yet.
        $defaultView = $view === '' && $qdbPolicy === null;
        $view = $defaultView ? \ForumRewrite\SiteProfileRegistry::boardDefaultView() : BoardViewOptions::normalizeView($view);
        $sort = BoardViewOptions::normalizeSort($sort);
        $fellBackToAll = false;
        $boardCardSlot = PresentationSlotRegistry::resolve(\ForumRewrite\SiteProfileRegistry::active(), 'boardCard');
        $listBoard = $boardCardSlot === 'list' && $qdbPolicy === null;
        $tag = $listBoard ? $tag : '';
        if ($qdbPolicy !== null && $view === 'all' && in_array($activeSection, ['latest', 'top', 'leetness', 'queue'], true)
            && $sort === (in_array($activeSection, ['latest', 'queue'], true) ? 'newest' : $activeSection)) {
            $selected = \ForumRewrite\ReadModel\QdbPage::page($this->routeServices->pdo(), $activeSection, $page);
            $threads = $selected['threads'];
            $qdbQuoteCount = $selected['count'];
            $pagination = $qdbPolicy->pagination($selected['count'], $selected['page'], '/' . $activeSection);
        } else {
            $source = ThreadRepository::fetchThreads($this->routeServices->pdo());
            $threads = $this->selectBoardThreads($source, $view, $sort, $qdbPolicy);
            if ($defaultView && $view === 'liked' && !$this->hasUnpinned($threads)) {
                $view = 'all';
                $fellBackToAll = true;
                $threads = $this->selectBoardThreads($source, $view, $sort, null);
            }
            $qdbQuoteCount = $qdbPolicy?->quoteCount($threads) ?? 0;
            $qdbPresentation = $qdbPolicy?->paginate($threads, $activeSection, $page);
            $threads = $qdbPresentation['threads'] ?? $threads;
            $pagination = $qdbPresentation['pagination'] ?? null;
        }
        $viewOptions = BoardViewOptions::viewOptions($view, $sort, $tag);
        $sortOptions = BoardViewOptions::sortOptions($view, $sort, $tag);
        $qdbPendingCount = null;
        if ($qdbPolicy !== null && \ForumRewrite\Qdb\QdbModeration::current()->isActive()) {
            // The footer counts approved and pending quotes, as the original did, on every board page.
            $pdo = $this->routeServices->pdo();
            $qdbPendingCount = $activeSection === 'queue' ? $qdbQuoteCount : \ForumRewrite\ReadModel\QdbPage::count($pdo, 'queue');
            if ($activeSection === 'queue') {
                $qdbQuoteCount = \ForumRewrite\ReadModel\QdbPage::count($pdo, 'latest');
            }
        }
        $viewerReactionState = $qdbPolicy?->viewerReactionState($threads) ?? ['voted' => [], 'flagged' => []];
        $voteCaptionPair = $qdbPolicy?->selectCaptionPair();
        $qdbVoteTags = $qdbPolicy?->voteTags() ?? [];
        if ($listBoard) {
            $commonTags = [];
            foreach (TagGrouping::previewsFromUniqueThreads($source, 0) as $group) {
                if (BoardViewOptions::normalizeTag($group['tag']) !== '') {
                    $commonTags[] = $group['tag'];
                    if (count($commonTags) === self::TAG_MENU_SIZE) break;
                }
            }
            return $this->boardList(
                $view, $sort, self::filterByTag($threads, $tag), $viewOptions, $sortOptions,
                \ForumRewrite\Pagination\PageNavigation::pageNumber($listPage),
                $fellBackToAll && \ForumRewrite\SiteProfileRegistry::gettingStarted(), $zenHome,
                $tag, BoardViewOptions::tagOptions($view, $sort, $tag, $commonTags),
            );
        }

        return $this->routeServices->renderPageTemplate(
            'board.php',
            [
                'listingQuery' => $qdbPolicy === null && \ForumRewrite\SiteProfileRegistry::listingQuery() ? \ForumRewrite\Tools\BoardListingQuery::context($view, $sort) : null,
                'boardControls' => \ForumRewrite\SiteProfileRegistry::boardControls(),
                'composerPosition' => \ForumRewrite\SiteProfileRegistry::composerPosition(),
                'threads' => $threads,
                'view' => $view,
                'sort' => $sort,
                'viewOptions' => $viewOptions,
                'sortOptions' => $sortOptions,
                'viewLabel' => BoardViewOptions::activeLabel($viewOptions, $view),
                'sortLabel' => BoardViewOptions::activeLabel($sortOptions, $sort),
                'isQdbInstance' => $qdbPolicy !== null,
                'boardCardPartial' => $boardCardSlot === 'quote' ? 'partials/quote_card.php' : 'partials/thread_card.php',
                'boardCardData' => $boardCardSlot === 'quote' ? [
                    'viewerVotedThreadIds' => $viewerReactionState['voted'],
                    'viewerFlaggedPostIds' => $viewerReactionState['flagged'],
                    'voteCaptionPair' => $voteCaptionPair,
                    'qdbVoteTags' => $qdbVoteTags,
                    'qdbModerationActors' => $activeSection === 'queue' ? \ForumRewrite\Qdb\QdbModeration::current()->operatorFingerprints() : [],
                ] : ['showPinnedMarker' => true, 'fullText' => \ForumRewrite\SiteProfileRegistry::boardFullText()],
                'boardFooterPartial' => $qdbPolicy === null ? null : 'partials/qdb_footer.php',
                'viewerVotedThreadIds' => $viewerReactionState['voted'],
                'viewerFlaggedPostIds' => $viewerReactionState['flagged'],
                'qdbVoteTags' => $qdbVoteTags,
                'qdbQuoteCount' => $qdbQuoteCount,
                'qdbPendingCount' => $qdbPendingCount,
                'pagination' => $pagination,
                'showGettingStarted' => $fellBackToAll && \ForumRewrite\SiteProfileRegistry::gettingStarted(),
                'zenStrip' => $this->zenStrip($zenHome && $qdbPolicy === null && $page === 1),
            ],
            $qdbPolicy !== null ? match ($activeSection) {
                'latest' => 'Latest Quotes',
                'top' => 'Top Quotes',
                'leetness' => '1337 Quotes',
                'queue' => 'Queue',
                default => 'Quotes',
            } : self::boardTitle(),
            $activeSection,
            array_merge([
                '/assets/inline_reply_form.js',
                '/assets/lazy_compose_signing.js',
                '/assets/outbox_store.js',
                '/assets/outbox_storage.js',
                '/assets/outbox_compose.js',
                '/assets/outbox_sender.js',
            ], $qdbPolicy !== null ? ['/assets/thread_reactions.js'] : []),
        );
    }

    /**
     * The `list` board: pinned threads grouped above the latest ones on page 1;
     * the latest ones are paged by number with the shared native links.
     *
     * @param array<int, array<string, mixed>> $threads Sorted, pinned first.
     * @param array<int, array{label:string,href:string,is_active:bool,key:string}> $viewOptions
     * @param array<int, array{label:string,href:string,is_active:bool,key:string}> $sortOptions
     */
    private function boardList(string $view, string $sort, array $threads, array $viewOptions, array $sortOptions, int $number, bool $showGettingStarted, bool $zenHome, string $tag, array $tagOptions): string
    {
        $pinned = array_values(array_filter($threads, fn (array $thread): bool => $this->isPinned($thread)));
        $latest = array_values(array_filter($threads, fn (array $thread): bool => !$this->isPinned($thread)));
        $items = array_slice($latest, ($number - 1) * self::LIST_PAGE_SIZE, self::LIST_PAGE_SIZE);
        $hasNext = $number * self::LIST_PAGE_SIZE < count($latest);
        $pagination = \ForumRewrite\Pagination\PageNavigation::numbered('/threads/', self::listState($view, $sort, $tag), $number, $hasNext, $items === []);
        $pinned = $number === 1 ? $pinned : [];
        $imagesEnabled = $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED);
        $pinned = \ForumRewrite\Images\ListThumbnails::attach($this->routeServices->pdo(), $this->repositoryRoot, $imagesEnabled, $pinned, 'root_post_id', true);
        $items = \ForumRewrite\Images\ListThumbnails::attach($this->routeServices->pdo(), $this->repositoryRoot, $imagesEnabled, $items, 'root_post_id', true);
        if ($this->fetchThreadPosts !== null && $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::PLEDGES_ENABLED)) {
            // A campaign row shows the thread page's totals; only campaigns on this page are read.
            $isOperator = fn (string $identityId): bool => \ForumRewrite\Security\ApprovalPolicy::isActiveOperator($this->repositoryRoot, $identityId);
            $pinned = \ForumRewrite\View\PledgeCampaign::forRows($pinned, $this->fetchThreadPosts, $isOperator);
            $items = \ForumRewrite\View\PledgeCampaign::forRows($items, $this->fetchThreadPosts, $isOperator);
        }

        return $this->routeServices->renderPageTemplate(
            'board_list.php',
            [
                'listingQuery' => \ForumRewrite\SiteProfileRegistry::listingQuery() ? \ForumRewrite\Tools\BoardListingQuery::context($view, $sort, $tag) : null,
                'boardControls' => \ForumRewrite\SiteProfileRegistry::boardControls(),
                'composerPosition' => \ForumRewrite\SiteProfileRegistry::composerPosition(),
                'tag' => $tag,
                'tagOptions' => $tagOptions,
                'clearTagHref' => BoardViewOptions::threadsHref($view, $sort),
                'showAllHref' => BoardViewOptions::threadsHref('all', $sort, $tag),
                'view' => $view,
                'sort' => $sort,
                'viewOptions' => $viewOptions,
                'sortOptions' => $sortOptions,
                'sortLabel' => BoardViewOptions::activeLabel($sortOptions, $sort),
                'pinnedThreads' => $pinned,
                'threads' => $items,
                'pagination' => $pagination,
                'paginationError' => null,
                'showGettingStarted' => $showGettingStarted,
                'gettingStartedPage' => \ForumRewrite\SiteProfileRegistry::gettingStarted(),
                'zenStrip' => $this->zenStrip($zenHome && $number === 1),
            ],
            self::boardTitle(),
            'board',
            ['/assets/inline_reply_form.js', '/assets/lazy_compose_signing.js', '/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js', '/assets/outbox_sender.js'],
        );
    }

    /**
     * The Zen memes for the top of the home page: the site profile's strip threads,
     * top-scored first, with their first image and a link to the collection.
     * Null anywhere but the first page of `/` with no view or sort chosen (the
     * caller decides that), with the flag off, or when the site names no strip tags.
     *
     * @return array{threads:list<array<string,mixed>>, allHref:string}|null
     */
    private function zenStrip(bool $homeFirstPage): ?array
    {
        $tags = \ForumRewrite\SiteProfileRegistry::zenStripTags();
        if (!$homeFirstPage || $tags === [] || !$this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::ZEN_STRIP_ENABLED)) {
            return null;
        }
        $pdo = $this->routeServices->pdo();
        $threads = \ForumRewrite\ReadModel\ZenStrip::load($pdo, $tags);
        if ($threads === []) {
            return null;
        }
        $imagesEnabled = $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED);

        $threads = \ForumRewrite\Images\ListThumbnails::attach($pdo, $this->repositoryRoot, $imagesEnabled, $threads, 'root_post_id', true);
        // The featured meme's box shows a tiny blurred stand-in from the first paint, until the image arrives.
        if (isset($threads[0]['thumbnail']['reference'])) {
            try {
                $store = new \ForumRewrite\Images\ThumbnailStore(new \ForumRewrite\Images\ImageStore($this->repositoryRoot));
                $threads[0]['thumbnail']['placeholder'] = $store->inline($threads[0]['thumbnail']['reference']);
            } catch (\RuntimeException) {
                // No stand-in; the box keeps its plain background.
            }
        }

        $allHref = $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED)
            ? '/gallery/?view=zen'
            : '/tags/' . implode('+', $tags);
        return ['threads' => $threads, 'allHref' => $allHref];
    }

    /**
     * Where a board `with` link lands: the list page holding that thread, or
     * page 1 for a pinned thread. Null for QDB boards, card layouts and
     * threads outside this view.
     */
    public function listWithLocation(string $view, string $sort, mixed $with, string $tag = ''): ?string
    {
        $id = \ForumRewrite\Pagination\PageNavigation::withId($with);
        if ($id === null || PresentationSlotRegistry::resolve(\ForumRewrite\SiteProfileRegistry::active(), 'boardCard') !== 'list') return null;
        $sort = BoardViewOptions::normalizeSort($sort);
        $source = ThreadRepository::fetchThreads($this->routeServices->pdo());
        if ($view === '' && \ForumRewrite\SiteProfileRegistry::boardDefaultView() === 'all') {
            $view = 'all';
            $threads = $this->selectBoardThreads($source, $view, $sort, null);
        } elseif ($view === '') {
            $threads = $this->selectBoardThreads($source, 'liked', $sort, null);
            $view = $this->hasUnpinned($threads) ? 'liked' : 'all';
            if ($view === 'all') $threads = $this->selectBoardThreads($source, $view, $sort, null);
        } else {
            $view = BoardViewOptions::normalizeView($view);
            $threads = $this->selectBoardThreads($source, $view, $sort, null);
        }
        $threads = self::filterByTag($threads, $tag);
        $latest = array_values(array_filter($threads, fn (array $thread): bool => !$this->isPinned($thread)));
        $index = array_search($id, array_map(static fn (array $thread): string => (string) $thread['root_post_id'], $latest), true);
        if ($index === false) {
            $pinned = in_array($id, array_map(static fn (array $thread): string => (string) $thread['root_post_id'], $threads), true);
            if (!$pinned) return null;
            $index = 0;
        }
        return \ForumRewrite\Pagination\PageNavigation::withLocation('/threads/', self::listState($view, $sort, $tag), intdiv($index, self::LIST_PAGE_SIZE) + 1, $id);
    }

    /** @param array<int, array<string, mixed>> $threads */
    private function hasUnpinned(array $threads): bool
    {
        foreach ($threads as $thread) {
            if (!$this->isPinned($thread)) return true;
        }
        return false;
    }

    /** @return array<string,string> View and sort for links, leaving out the defaults (the site's default view, newest). */
    private static function listState(string $view, string $sort, string $tag): array
    {
        $state = [];
        if ($view !== \ForumRewrite\SiteProfileRegistry::boardDefaultView() || $tag !== '') $state['view'] = $view;
        if ($sort !== 'newest') $state['sort'] = $sort;
        if ($tag !== '') $state['tag'] = $tag;
        return $state;
    }

    /**
     * Board search (`/search?q=`) over top-level threads for non-QDB
     * profiles; QDB keeps its own classic search in QdbExperience.
     */
    public function search(mixed $term, mixed $page): string
    {
        $term = is_string($term) ? trim($term) : '';
        $number = \ForumRewrite\Pagination\PageNavigation::pageNumber($page);
        $page = \ForumRewrite\ReadModel\ThreadSearchPage::page($this->routeServices->pdo(), $term, $number);
        $pagination = \ForumRewrite\Pagination\PageNavigation::numbered('/search', $term === '' ? [] : ['q' => $term], $number,
            $page['has_next'], $page['items'] === []);
        return $this->routeServices->renderPageTemplate(
            'board_search.php',
            [
                'term' => $term,
                'threads' => $page['items'],
                'pagination' => $pagination,
                'paginationError' => null,
            ],
            $term === '' ? 'Search' : $term . ' - Search',
            'search',
        );
    }

    /** Where a search `with` link lands, or null to show the results normally. */
    public function searchWithLocation(mixed $term, mixed $with): ?string
    {
        $id = \ForumRewrite\Pagination\PageNavigation::withId($with);
        $term = is_string($term) ? trim($term) : '';
        if ($id === null || $term === '') return null;
        $page = \ForumRewrite\ReadModel\ThreadSearchPage::pageOf($this->routeServices->pdo(), $term, $id);
        return $page === null ? null : \ForumRewrite\Pagination\PageNavigation::withLocation('/search', ['q' => $term], $page, $id);
    }

    public function rss(?QdbBoardPolicy $qdbPolicy = null): string
    {
        $items = [];
        $threads = ThreadRepository::fetchThreads($this->routeServices->pdo());
        if ($qdbPolicy !== null) {
            $threads = $qdbPolicy->eligibleQuotes($threads);
        }
        foreach ($threads as $thread) {
            $title = $this->displayThreadTitle($thread);
            $items[] = RssFeed::item($title, '/threads/' . $thread['root_post_id'], $thread['body_preview'], (string) $thread['last_activity_at']);
        }

        return RssFeed::feed('Board', '/?format=rss', $items);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function selectBoardThreads(array $source, string $view, string $sort, ?QdbBoardPolicy $qdbPolicy): array
    {
        $threads = array_values(array_filter(
            $source,
            fn (array $thread): bool => $this->matchesView($thread, $view)
        ));
        if ($qdbPolicy !== null) {
            $threads = $qdbPolicy->eligibleQuotes($threads);
        }

        usort($threads, fn (array $left, array $right): int => $this->compareThreads($left, $right, $sort, $qdbPolicy));

        return $threads;
    }

    private static function filterByTag(array $threads, string $tag): array
    {
        return $tag === '' ? $threads : array_values(array_filter(
            $threads,
            static fn (array $thread): bool => in_array($tag, TagGrouping::threadTags($thread), true),
        ));
    }

    /**
     * @param array<string, mixed> $thread
     */
    private function matchesView(array $thread, string $view): bool
    {
        return match ($view) {
            'all' => true,
            'liked' => in_array('like', $thread['thread_labels'] ?? [], true)
                && ((int) ($thread['root_post_score_total'] ?? 0)) >= 0,
            default => true,
        };
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function compareThreads(array $left, array $right, string $sort, ?QdbBoardPolicy $qdbPolicy): int
    {
        $pinnedCompare = $this->comparePinnedStatus($left, $right);
        if ($pinnedCompare !== 0) {
            return $pinnedCompare;
        }

        if ($sort === 'leetness' && $qdbPolicy !== null) {
            return $qdbPolicy->compareLeetness($left, $right, $this->compareNewest($left, $right));
        }

        return match ($sort) {
            'oldest' => $this->compareOldest($left, $right),
            'top' => $this->compareTop($left, $right),
            default => $this->compareNewest($left, $right),
        };
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function comparePinnedStatus(array $left, array $right): int
    {
        return ((int) $this->isPinned($right)) <=> ((int) $this->isPinned($left));
    }

    /**
     * @param array<string, mixed> $thread
     */
    private function isPinned(array $thread): bool
    {
        return in_array('pinned', $thread['thread_labels'] ?? [], true);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function compareNewest(array $left, array $right): int
    {
        $createdCompare = strcmp((string) $right['root_post_created_at'], (string) $left['root_post_created_at']);
        if ($createdCompare !== 0) {
            return $createdCompare;
        }

        return strcmp((string) $right['root_post_id'], (string) $left['root_post_id']);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function compareOldest(array $left, array $right): int
    {
        $createdCompare = strcmp((string) $left['root_post_created_at'], (string) $right['root_post_created_at']);
        if ($createdCompare !== 0) {
            return $createdCompare;
        }

        return strcmp((string) $left['root_post_id'], (string) $right['root_post_id']);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private function compareTop(array $left, array $right): int
    {
        $scoreCompare = ((int) $right['score_total']) <=> ((int) $left['score_total']);
        if ($scoreCompare !== 0) {
            return $scoreCompare;
        }

        return $this->compareNewest($left, $right);
    }

    /**
     * The board's page title is the site's app name: iOS browsers that skip the
     * apple-mobile-web-app-title meta (Firefox) name a home-screen app from the title.
     */
    private static function boardTitle(): string
    {
        return \ForumRewrite\BrowserRuntimeProfile::fromProfile(\ForumRewrite\SiteProfileRegistry::active())['manifestName'];
    }

    /**
     * @param array<string, mixed> $thread
     */
    private function displayThreadTitle(array $thread): string
    {
        if (($thread['retracted_at'] ?? null) !== null) {
            return \ForumRewrite\Support\RetractedPostNotice::TITLE;
        }

        return ThreadTitle::displayTitle(
            (string) ($thread['subject'] ?? ''),
            \ForumRewrite\Support\PostText::plainPreview((string) ($thread['body_preview'] ?? $thread['body'] ?? ''), $thread['body_format'] ?? null),
            (string) ($thread['root_post_id'] ?? $thread['thread_id'] ?? $thread['post_id'] ?? ''),
            80,
            $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED)
        );
    }
}
