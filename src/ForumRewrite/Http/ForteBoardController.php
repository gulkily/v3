<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ReadModel\TagGrouping;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\ReadModel\ViewerTagLookup;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * Tenth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md and
 * docs/plans/codebase_cleanup_audit_findings_v1.md): the /forte board view
 * itself - the most complex slice so far, but every dependency turned out
 * pure/single-caller once traced (the same lesson as the board slice:
 * "meaningfully more complex" doesn't mean "not extractable", just "needs a
 * closer look before assuming it isn't").
 *
 * viewerCanInspect-style viewer-identity resolution stays on Application
 * (session-bound) and is passed in as a bound closure; everything else -
 * selection/sort resolution, reply-tree building, tag grouping - was
 * confirmed single-caller (only reachable through this controller) or
 * already-shared-and-extracted (ThreadRepository, TagGrouping,
 * ViewerTagLookup) before moving.
 *
 * /forte/activity/, /forte/users/, and the /api/forte_*, /api/get_forte_*
 * AJAX endpoints are separate, still-un-extracted pieces of the /forte
 * route group - left for future slices.
 */
final class ForteBoardController
{
    /** Rows the page itself carries; the rest come from the list endpoint. */
    public const WINDOW_ROWS = 100;

    /**
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfile
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly string $repositoryRoot,
        private readonly \Closure $resolveViewerProfile,
    ) {
    }

    public function board(
        string $requestedTag = '',
        string $requestedSortColumn = '',
        string $requestedSortDir = '',
        string $requestedSelected = '',
        string $requestedCreatedPostId = '',
    ): string {
        $pdo = $this->routeServices->pdo();
        // List rows carry no root post body; the selected thread's full row
        // comes from byId() below. On qdb.us's 15,000 threads the bodies
        // were most of the board query's memory and time.
        $threads = ThreadRepository::fetchListThreads($pdo);
        $tagGroups = TagGrouping::byTag($threads);
        $selection = $this->resolveSelection($threads, $tagGroups, $requestedTag, $requestedSelected);
        $selectedTag = $selection['tag'];
        $selectedThreadId = $selection['selectedThreadId'];
        $sort = ForteThreadList::resolveSort($requestedSortColumn, $requestedSortDir);
        $threads = $this->applySort($threads, $sort['column'], $sort['dir']);

        // A thread excluded from the board's own listing (identity/
        // bootstrap/approval-only) still resolves when linked to directly -
        // fetched on its own here, kept out of $threads/$tagGroups/counts
        // entirely, and folded only into $contentThreads below so just the
        // content pane (never the row list or folder tree) can render it.
        $extraThread = null;
        if ($selectedThreadId === '' && $requestedSelected !== '') {
            $extraThread = ThreadRepository::byId($pdo, $requestedSelected);
            if ($extraThread !== null) {
                $selectedThreadId = $requestedSelected;
            }
        }
        // The page carries a window of the current folder's rows; the browser
        // loads the whole list from /api/forte_thread_list.
        $folderThreads = $selectedTag === '' ? $threads : array_values(array_filter(
            $threads,
            static fn (array $thread): bool => in_array($selectedTag, ForteThreadList::tags($thread), true),
        ));
        $windowStart = $this->windowStart($folderThreads, $selectedThreadId);
        $windowThreads = array_slice($folderThreads, $windowStart, self::WINDOW_ROWS);

        $viewerProfile = ($this->resolveViewerProfile)();
        $selectedThread = $extraThread;
        if ($selectedThread === null && $selectedThreadId !== '') {
            $selectedThread = ThreadRepository::byId($pdo, $selectedThreadId);
        }
        $selectedThreadData = $selectedThread !== null
            ? $this->threadArticleData($selectedThread, $requestedCreatedPostId, $viewerProfile)
            : null;

        return $this->routeServices->renderStandalonePage(
            'forte_board.php',
            [
                'threads' => $windowThreads,
                'listRows' => ForteThreadList::rows($windowThreads, $this->mediaEmbedsEnabled()),
                'totalThreadCount' => count($threads),
                'folderThreadCount' => count($folderThreads),
                'windowStart' => $windowStart,
                'contentThreads' => $selectedThread !== null ? [$selectedThread] : [],
                'tagGroups' => $tagGroups,
                'selectedTag' => $selectedTag,
                'selectedThreadId' => $selectedThreadId,
                'sortColumn' => $sort['column'],
                'sortDir' => $sort['dir'],
                'replyTreesByThreadId' => $selectedThread !== null ? [
                    (string) $selectedThread['root_post_id'] => $selectedThreadData['replyTree'],
                ] : [],
                'viewerLikedThreadIds' => $selectedThreadData['viewerLikedThreadIds'] ?? [],
                'viewerLikedPostIds' => $selectedThreadData['viewerLikedPostIds'] ?? [],
                'signalActors' => $selectedThreadData['signalActors'] ?? null,
                'viewerFlaggedPostIds' => $selectedThreadData['viewerFlaggedPostIds'] ?? [],
                'highlightedPostId' => $selectedThreadData['highlightedPostId'] ?? '',
                'viewerProfile' => $viewerProfile,
            ],
            'Forte',
            'paned-reader-body',
            ['/assets/toolbar_identity_status.js', '/assets/render/helpers.js', '/assets/render/definitions.js', '/assets/paned_board_reader.js', '/assets/lazy_compose_signing.js', '/assets/outbox_store.js', '/assets/outbox_storage.js', '/assets/outbox_compose.js', '/assets/outbox_sender.js', '/assets/thread_reactions.js', '/assets/source_viewer.js'],
            ['/assets/compose.css', '/assets/forte.css'],
        );
    }

    public function threadDetail(string $requestedThreadId, string $requestedCreatedPostId = ''): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]+$/', $requestedThreadId) !== 1) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'invalid thread id'], 400);
            return;
        }

        $thread = ThreadRepository::byId($this->routeServices->pdo(), $requestedThreadId);
        if ($thread === null) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'thread not found'], 404);
            return;
        }

        $highlightedPostId = preg_match('/^[A-Za-z0-9._:-]+$/', $requestedCreatedPostId) === 1
            ? $requestedCreatedPostId
            : '';

        $viewerProfile = ($this->resolveViewerProfile)();
        $this->routeServices->sendJson([
            'status' => 'ok',
            'html' => $this->renderThreadArticle($thread, $highlightedPostId, $viewerProfile),
        ], 200);
    }

    /**
     * @param array<string, mixed> $thread
     * @param array<string, mixed>|null $viewerProfile
     */
    private function renderThreadArticle(array $thread, string $requestedCreatedPostId, ?array $viewerProfile): string
    {
        return $this->routeServices->renderFragment('partials/paned_board_content_article.php', [
            'thread' => $thread,
            'isSelectedThread' => true,
        ] + $this->threadArticleData($thread, $requestedCreatedPostId, $viewerProfile));
    }

    /**
     * @param array<string, mixed> $thread
     * @param array<string, mixed>|null $viewerProfile
     * @return array{replyTree: array<int, array{post: array<string, mixed>, children: array}>, viewerLikedThreadIds: array<string, true>, viewerLikedPostIds: array<string, true>, viewerFlaggedPostIds: array<string, true>, highlightedPostId: string}
     */
    private function threadArticleData(array $thread, string $requestedCreatedPostId, ?array $viewerProfile): array
    {
        $threadId = (string) $thread['root_post_id'];
        $replyPosts = ThreadRepository::replyPostsByThreadId($this->routeServices->pdo(), $threadId);
        $allPostIds = [$threadId];
        $highlightedPostId = '';
        foreach ($replyPosts as $replyPost) {
            $postId = (string) $replyPost['post_id'];
            $allPostIds[] = $postId;
            if ($postId === $requestedCreatedPostId) {
                $highlightedPostId = $postId;
            }
        }

        $viewerIdentityId = $viewerProfile !== null ? (string) $viewerProfile['identity_id'] : '';
        $pdo = $this->routeServices->pdo();
        $viewerLikedThreadIds = $viewerProfile !== null
            ? ViewerTagLookup::threadTags($pdo, [$threadId], 'like', $viewerIdentityId)
            : [];
        $viewerLikedPostIds = $viewerProfile !== null
            ? ViewerTagLookup::postTags($pdo, $allPostIds, 'like', $viewerIdentityId)
            : [];
        $viewerFlaggedPostIds = $viewerProfile !== null
            ? ViewerTagLookup::postTags($pdo, $allPostIds, 'flag', $viewerIdentityId)
            : [];

        return [
            'replyTree' => \ForumRewrite\View\ReplyTree::build(\ForumRewrite\ReadModel\RetractedLeafFilter::apply($replyPosts)),
            'signalActors' => \ForumRewrite\ReadModel\SignalActors::load($pdo, $threadId, $allPostIds),
            'viewerLikedThreadIds' => $viewerLikedThreadIds,
            'viewerLikedPostIds' => $viewerLikedPostIds,
            'viewerFlaggedPostIds' => $viewerFlaggedPostIds,
            'highlightedPostId' => $highlightedPostId,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $threads
     * @param array<int, array{tag: string, count: int, threads: array}> $tagGroups
     * @return array{tag: string, selectedThreadId: string}
     */
    private function resolveSelection(array $threads, array $tagGroups, string $requestedTag, string $requestedSelected): array
    {
        $resolvedTag = $this->resolveTag($requestedTag, $tagGroups);

        $selectedThreadId = '';
        foreach ($threads as $thread) {
            if ((string) $thread['root_post_id'] === $requestedSelected) {
                $selectedThreadId = $requestedSelected;
                break;
            }
        }

        if ($selectedThreadId === '') {
            return ['tag' => $resolvedTag, 'selectedThreadId' => ''];
        }

        if ($resolvedTag !== '') {
            $group = TagGrouping::find($tagGroups, $resolvedTag);
            $threadIdsInGroup = $group !== null ? array_column($group['threads'], 'root_post_id') : [];
            if (!in_array($selectedThreadId, $threadIdsInGroup, true)) {
                $resolvedTag = '';
            }
        }

        return ['tag' => $resolvedTag, 'selectedThreadId' => $selectedThreadId];
    }

    /**
     * The first row of the page's window: the top of the folder, or the
     * selected thread near the middle so a deep link shows it.
     *
     * @param array<int, array<string, mixed>> $folderThreads
     */
    private function windowStart(array $folderThreads, string $selectedThreadId): int
    {
        if ($selectedThreadId === '') {
            return 0;
        }

        foreach ($folderThreads as $position => $thread) {
            if ((string) $thread['root_post_id'] === $selectedThreadId) {
                return max(0, min($position - intdiv(self::WINDOW_ROWS, 2), count($folderThreads) - self::WINDOW_ROWS));
            }
        }

        return 0;
    }

    private function resolveTag(string $requestedTag, array $tagGroups): string
    {
        return TagGrouping::find($tagGroups, $requestedTag)['tag'] ?? '';
    }

    /**
     * Sorts full board rows with Forte's one list sort (ForteThreadList), so
     * the page and the list endpoint order threads alike.
     *
     * @param array<int, array<string, mixed>> $threads
     * @return array<int, array<string, mixed>>
     */
    private function applySort(array $threads, string $column, string $dir): array
    {
        if ($column === '') {
            return $threads;
        }

        $rows = ForteThreadList::rows($threads, $this->mediaEmbedsEnabled());
        foreach ($rows as $index => $row) {
            $rows[$index]['thread'] = $threads[$index];
        }

        return array_map(static fn (array $row): array => $row['thread'], ForteThreadList::sort($rows, $column, $dir));
    }

    private function mediaEmbedsEnabled(): bool
    {
        return $this->routeServices->featureFlags()->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED);
    }

    /**
     * Every listed thread as compact column data for Forte's device-side list.
     * The browser keeps it in HTTP cache and revalidates on each visit; an
     * unchanged list answers 304.
     */
    public function threadList(): void
    {
        $threads = ThreadRepository::fetchListThreads($this->routeServices->pdo());
        $payload = ForteThreadList::payload(ForteThreadList::rows($threads, $this->mediaEmbedsEnabled()));
        $this->routeServices->sendRevalidatedJson(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
}
