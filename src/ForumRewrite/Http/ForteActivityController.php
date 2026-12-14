<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Twenty-fourth/twenty-fifth Phase 2 slices (see
 * docs/plans/codebase_cleanup_audit_plan_v1.md and
 * docs/plans/activity_subsystem_extraction_plan_v1.md, "step 2"): the
 * page-shell route handlers for the Forte activity views, now that
 * ActivityService (the data layer) exists. Started with
 * /api/forte_commit_detail - the smallest of the four - per the sub-plan's
 * recommended order, then /forte/activity/ and /api/forte_activity_page
 * together (they share this same closure list) - needed zero new closures
 * beyond the three already here. Classic /activity is last (it alone
 * needs several more, unrelated to activity data itself).
 */
final class ForteActivityController
{
    private const INITIAL_ACTIVITY_ITEM_LIMIT = 20;
    /**
     * @param \Closure(): bool $commitsCapabilityAvailable
     * @param \Closure(): void $enqueueReadModelRecovery
     * @param \Closure(): void $sendReadModelCapabilityUnavailable
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $commitsCapabilityAvailable,
        private readonly \Closure $enqueueReadModelRecovery,
        private readonly \Closure $sendReadModelCapabilityUnavailable,
    ) {
    }

    /**
     * A commit's full file manifest is fetched on demand, not pre-rendered
     * for every loaded row the way activity items' detail articles are -
     * some commits touch thousands of files, and only one is ever viewed at
     * a time, so eagerly rendering all of them (as Stage 3's row list does)
     * would recreate the exact page-bloat problem the shared-manifest-block
     * mechanism was built to work around.
     *
     * @param array<string, mixed> $query
     */
    public function commitDetail(array $query): void
    {
        if (!($this->commitsCapabilityAvailable)()) {
            ($this->enqueueReadModelRecovery)();
            ($this->sendReadModelCapabilityUnavailable)();
            return;
        }

        $sha = (string) ($query['sha'] ?? '');
        if (preg_match('/^[0-9a-f]{40}$/', $sha) !== 1) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'invalid sha'], 400);
            return;
        }

        $activityService = $this->routeServices->activityService();
        $files = $activityService->activityCommitManifest($sha);
        if ($files === null) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'commit not found'], 404);
            return;
        }

        $html = $this->routeServices->renderFragment('partials/activity_commit_manifest.php', [
            'files' => $files,
            'commit_sha' => $sha,
            'commit_href' => $activityService->sourceCommitHref($sha) ?? '',
        ]);

        $this->routeServices->sendJson(['status' => 'ok', 'html' => $html], 200);
    }

    /** @param array<string, mixed> $query */
    public function activityDetail(array $query): void
    {
        $id = filter_var($query['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'invalid id'], 400);
            return;
        }

        $item = $this->routeServices->activityService()->fetchActivityDetail($id);
        if ($item === null) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'activity not found'], 404);
            return;
        }
        if (($query['view'] ?? '') === 'security') $item = $this->routeServices->activityService()->securityReviewItem($item);
        $item['forte_link'] = $this->activityItemBoardLink($item);

        $this->routeServices->sendJson([
            'status' => 'ok',
            'html' => $this->routeServices->renderFragment('partials/paned_activity_detail_article.php', [
                'item' => $item,
                'isSelected' => true,
            ]),
        ], 200);
    }

    /**
     * Renders the Forte Activity three-pane view: a left pane of the broad
     * categories classic's `/activity/` offers plus one entry per activity
     * kind (ActivityService::KIND_VIEWS), a list pane of items
     * for the selected filter, and a detail pane with the selected item's
     * full technical metadata.
     *
     * Reads one bounded list, the selected row's indexed evidence and maintained
     * category totals. No source/commit reconstruction occurs while browsing.
     */
    public function board(
        string $requestedView = '',
        string $requestedSelected = '',
        string $requestedSort = '',
        string $requestedDirection = '',
    ): string {
        $activityService = $this->routeServices->activityService();
        $showProfileNames = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::USERNAME_CHANGES_ENABLED);
        $viewLabels = [
            'all' => 'All Activity',
            'content' => 'Visible Content',
            'thread' => 'Threads',
            'reply' => 'Replies',
            'reaction' => 'Reactions',
            'label' => 'Label Changes',
            ...($showProfileNames ? ['profile_name' => 'Profile Changes'] : []),
            'identity' => 'Identity',
            'bootstrap' => 'Bootstraps',
            'approval' => 'Approvals',
            'invitation' => 'Invitations',
            'feature_flag' => 'Feature Flag Changes',
        ];

        if ($this->routeServices->securityReviewAllowed()) $viewLabels['security'] = 'Operator security review';

        ['column' => $sortColumn, 'direction' => $sortDirection] = $activityService->resolveActivitySort($requestedSort, $requestedDirection);

        $commitsAvailable = ($this->commitsCapabilityAvailable)();
        if (!$commitsAvailable) {
            ($this->enqueueReadModelRecovery)();
        }

        $selectedView = $activityService->normalizeActivityView($requestedView);
        if ((!$commitsAvailable && $selectedView === 'commits') || ($selectedView === 'profile_name' && !$showProfileNames)) {
            $selectedView = 'all';
        }

        $items = [];
        $viewPagination = [];
        if ($selectedView !== 'commits') {
            $viewResult = $activityService->fetchActivityRows(
                $selectedView,
                $sortColumn,
                $sortDirection,
                null,
                self::INITIAL_ACTIVITY_ITEM_LIMIT,
            );
            $selectedItemId = (string) ($viewResult['items'][0]['id'] ?? '');
            foreach ($viewResult['items'] as $item) {
                if ($selectedView === 'security') $item = $activityService->securityReviewItem($item);
                foreach (array_keys($viewLabels) as $viewKey) {
                    $item['view_' . $viewKey] = $viewKey === $selectedView;
                }
                $item['forte_link'] = $this->activityItemBoardLink($item);
                $items[] = $item;
            }
            $lastItem = $viewResult['items'][count($viewResult['items']) - 1] ?? null;
            $viewPagination[$selectedView] = [
                'has_more' => $viewResult['has_more'] && $lastItem !== null,
                'next_cursor' => $lastItem !== null ? [
                    'sort_value' => $activityService->activitySortValueFromItem($lastItem, $sortColumn),
                    'action_key' => (string) $lastItem['action_key'],
                    'id' => (int) $lastItem['id'],
                ] : null,
            ];
            if ($requestedSelected !== '') {
                foreach ($items as $item) {
                    if ((string) $item['id'] === $requestedSelected) {
                        $selectedItemId = $requestedSelected;
                        break;
                    }
                }
            }
            if ($selectedItemId !== '') {
                $detail = $activityService->fetchActivityDetail((int) $selectedItemId);
                if ($detail !== null) {
                    foreach (array_keys($viewLabels) as $viewKey) {
                        $detail['view_' . $viewKey] = $viewKey === $selectedView;
                    }
                    if ($selectedView === 'security') $detail = $activityService->securityReviewItem($detail);
                    $detail['forte_link'] = $this->activityItemBoardLink($detail);
                    $items = array_map(
                        static fn (array $item): array => (string) $item['id'] === $selectedItemId ? $detail : $item,
                        $items,
                    );
                }
            }
        } else {
            $selectedItemId = '';
        }

        $viewCounts = [];
        foreach ($viewLabels as $viewKey => $viewLabel) {
            $viewCounts[] = [
                'key' => $viewKey,
                'label' => $viewLabel,
                // Full total for the view (independent of pagination) - the
                // left-pane folder count. Separate from how many of those
                // are actually loaded/visible right now (below), which is
                // what the status bar tracks.
                'count' => $activityService->countActivityViewTotal($viewKey),
                'loadedCount' => $viewKey === $selectedView ? count($items) : 0,
            ];
        }

        // Commits are a parallel, structurally different row set - not
        // activity actions, so they're kept out of $itemsById/$items
        // rather than forced into that shape. Only `date` is sortable for
        // commits (resolveCommitSort() falls back to it for any other
        // requested column), so a Kind/Label header click while browsing
        // Commits has no effect on commit order - a deliberate Step 3 scope
        // decision, not a bug.
        $commitItems = [];
        if ($commitsAvailable && $selectedView === 'commits') {
            ['column' => $commitSortColumn, 'direction' => $commitSortDirection] = $activityService->resolveCommitSort($requestedSort, $requestedDirection);
            $commitResult = $activityService->fetchCommits($commitSortColumn, $commitSortDirection);
            $commitItems = $commitResult['items'];
            $lastCommit = $commitItems[count($commitItems) - 1] ?? null;
            $viewPagination['commits'] = [
                'has_more' => $commitResult['has_more'] && $lastCommit !== null,
                'next_cursor' => $lastCommit !== null ? [
                    'sort_value' => $activityService->commitSortValueFromItem($lastCommit, $commitSortColumn),
                    'id' => (int) $lastCommit['id'],
                ] : null,
            ];
            $viewCounts[] = [
                'key' => 'commits',
                'label' => 'Commits',
                'count' => $activityService->countCommitsTotal(),
                'loadedCount' => $selectedView === 'commits' ? count($commitItems) : 0,
            ];
        } elseif ($commitsAvailable) {
            $viewCounts[] = [
                'key' => 'commits',
                'label' => 'Commits',
                'count' => $activityService->countCommitsTotal(),
                'loadedCount' => 0,
            ];
        }

        // Commit selection is handled entirely client-side (Stage 4: fetched
        // on demand when a commit row is clicked, not pre-selected here) -
        // $viewItemIds has no 'commits' entry to look up against.
        $sortHeaderLinks = $this->activitySortHeaderLinks($selectedView, $sortColumn, $sortDirection);

        return $this->routeServices->renderStandalonePage(
            'forte_activity.php',
            [
                'items' => $items,
                'commitItems' => $commitItems,
                'viewCounts' => $viewCounts,
                'selectedView' => $selectedView,
                'approvalPolicyEnabled' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL),
                'selectedItemId' => $selectedItemId,
                'viewPagination' => $viewPagination,
                'sortHeaderLinks' => $sortHeaderLinks,
                'recoveryNotice' => $commitsAvailable ? '' : 'Commit history is temporarily unavailable while site data updates.',
                'feedPath' => in_array($selectedView, ['security', 'commits'], true) ? null : AtomFeed::address('/activity/?view=' . rawurlencode($selectedView)),
            ],
            'Activity - Forte',
            'paned-reader-body',
            ['/assets/toolbar_identity_status.js', '/assets/paned_activity_reader.js', '/assets/source_viewer.js'],
            ['/assets/forte.css', '/assets/activity.css', '/assets/access-history.css'],
        );
    }

    /**
     * Serves one additional page of activity rows for a single view, reusing
     * the canonical row partial (`paned_activity_item_row.php`) so appended
     * rows are byte-identical to the ones the initial page render produces.
     * Unlike `board()`, this only checks membership in the requested view -
     * an item's other `view_*` flags are left false, since paging one view
     * is not supposed to fetch the other 4 views' data too.
     *
     * Registered below `handle()`'s blanket non-GET rejection, so (like its
     * `/api/get_thread`, `/api/get_post`, and `/api/get_profile` siblings)
     * it never runs for a non-GET request and needs no method check here.
     *
     * @param array<string, mixed> $query
     */
    public function paginationPage(array $query): void
    {
        $activityService = $this->routeServices->activityService();
        $view = $activityService->normalizeActivityView((string) ($query['view'] ?? ''));

        $rawCursor = trim((string) ($query['cursor'] ?? ''));
        $cursor = null;
        if ($rawCursor !== '') {
            try {
                $decodedCursor = json_decode($rawCursor, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $decodedCursor = null;
            }

            if (
                !is_array($decodedCursor)
                || !isset($decodedCursor['sort_value'], $decodedCursor['id'])
                || !is_string($decodedCursor['sort_value'])
                || !is_int($decodedCursor['id'])
                || ($view !== 'commits' && (!isset($decodedCursor['action_key']) || !is_string($decodedCursor['action_key'])))
            ) {
                $this->routeServices->sendJson(['status' => 'error', 'error' => 'invalid cursor'], 400);
                return;
            }

            $cursor = [
                'sort_value' => $decodedCursor['sort_value'],
                'id' => $decodedCursor['id'],
            ];
            if (isset($decodedCursor['action_key']) && is_string($decodedCursor['action_key'])) {
                $cursor['action_key'] = $decodedCursor['action_key'];
            }
        }

        if ($view === 'commits') {
            if (!($this->commitsCapabilityAvailable)()) {
                ($this->enqueueReadModelRecovery)();
                ($this->sendReadModelCapabilityUnavailable)();
                return;
            }

            // Commits are a parallel row set with their own fetch/sort
            // (Stage 2) and their own row partial (Stage 3) - and, unlike
            // activity items, no eagerly-rendered detail article: Stage 4
            // fetches a commit's full manifest on demand when it's
            // selected, not for every loaded row up front.
            ['column' => $commitSortColumn, 'direction' => $commitSortDirection] = $activityService->resolveCommitSort(
                (string) ($query['sort'] ?? ''),
                (string) ($query['dir'] ?? ''),
            );
            $commitResult = $activityService->fetchCommits($commitSortColumn, $commitSortDirection, $cursor);

            $html = '';
            foreach ($commitResult['items'] as $item) {
                $html .= $this->routeServices->renderFragment('partials/paned_activity_commit_row.php', [
                    'item' => $item,
                    'isSelected' => false,
                    'isTabStop' => false,
                    'visible' => true,
                ]);
            }

            $lastCommit = $commitResult['items'][count($commitResult['items']) - 1] ?? null;
            $hasMore = $commitResult['has_more'] && $lastCommit !== null;
            $nextCursor = $lastCommit !== null ? [
                'sort_value' => $activityService->commitSortValueFromItem($lastCommit, $commitSortColumn),
                'id' => (int) $lastCommit['id'],
            ] : null;

            $this->routeServices->sendJson([
                'status' => 'ok',
                'html' => $html,
                'detail_html' => '',
                'has_more' => $hasMore,
                'next_cursor' => $nextCursor,
            ], 200);
            return;
        }

        ['column' => $sortColumn, 'direction' => $sortDirection] = $activityService->resolveActivitySort(
            (string) ($query['sort'] ?? ''),
            (string) ($query['dir'] ?? ''),
        );

        $rowsOnly = ($query['rows_only'] ?? '') === '1';
        $result = $rowsOnly
            ? $activityService->fetchActivityRows($view, $sortColumn, $sortDirection, $cursor)
            : $activityService->fetchIndexedActivity($view, $sortColumn, $sortDirection, $cursor);

        $html = '';
        $detailHtml = '';
        foreach ($result['items'] as $item) {
            if ($rowsOnly && $view === 'security') $item = $activityService->securityReviewItem($item);
            $item['forte_link'] = $this->activityItemBoardLink($item);
            foreach (\ForumRewrite\Activity\ActivityService::activityViews() as $flagView) {
                $item['view_' . $flagView] = ($flagView === $view);
            }

            $html .= $this->routeServices->renderFragment('partials/paned_activity_item_row.php', [
                'item' => $item,
                'isSelected' => false,
                'isTabStop' => false,
                'visible' => true,
            ]);

            // Every appended row needs a matching detail-pane article, or
            // selecting it leaves the detail pane blank (no article matches
            // its id, so every existing article - and the placeholder - end
            // up hidden). Reuses the same partial the initial page render
            // uses, so this is never selected by default.
            if (!$rowsOnly) {
                $detailHtml .= $this->routeServices->renderFragment('partials/paned_activity_detail_article.php', [
                    'item' => $item,
                    'isSelected' => false,
                ]);
            }
        }

        $lastItem = $result['items'][count($result['items']) - 1] ?? null;
        $hasMore = $result['has_more'] && $lastItem !== null;
        $nextCursor = $lastItem !== null ? [
            'sort_value' => $activityService->activitySortValueFromItem($lastItem, $sortColumn),
            'action_key' => (string) $lastItem['action_key'],
            'id' => (int) $lastItem['id'],
        ] : null;

        $this->routeServices->sendJson([
            'status' => 'ok',
            'html' => $html,
            'detail_html' => $detailHtml,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
        ], 200);
    }

    /**
     * Maps one activity item to its Forte-native destination link, mirroring
     * `activity.php`'s classic kind-based destinations but pointing
     * post/thread kinds at the existing `forte_post_permalink` URL shape
     * instead of classic's own `/threads/`/`/posts/` pages, so clicking
     * through from the Activity view lands in the Forte board itself.
     *
     * @param array<string, mixed> $item
     * @return array{href: string, label: string}
     */
    private function activityItemBoardLink(array $item): array
    {
        if ($item['kind'] === 'site_feature_flag') {
            return $this->routeServices->activityService()->activityItemLink($item);
        }

        if ($item['kind'] === 'profile_name_change') {
            $profileSlug = (string) ($item['author_profile_slug'] ?? '');

            return $profileSlug === ''
                ? ['href' => '', 'label' => '']
                : ['href' => '/profiles/' . rawurlencode($profileSlug), 'label' => (string) $item['author_label']];
        }

        $threadId = (string) ($item['thread_id'] ?? '');
        $postId = $item['kind'] === 'thread_label_add' ? $threadId : (string) ($item['post_id'] ?? '');
        if ($threadId === '' || $postId === '') {
            return ['href' => '', 'label' => ''];
        }

        // Every resolvable item links into Forte itself, regardless of
        // board visibility - identity/bootstrap/approval-only threads are
        // excluded from the board's own listing but still resolve when
        // linked directly (ThreadRepository::byId(), kept out of the
        // list/tag groups/counts), so there's no more need for classic's
        // own /posts//threads/ destination as a fallback here.
        return [
            'href' => '/forte?selected=' . $threadId . '&created_post_id=' . $postId . '#post-' . $postId,
            'label' => $postId,
        ];
    }

    /**
     * Computes each sortable column header's `aria-sort` state and its
     * click target URL: the active column points at the *toggled*
     * direction, every other column points at its own default direction
     * (from `resolveActivitySort()`, so this never drifts out of sync with
     * the backend's own validation) - mirroring Board's `resolveForteBoardSort`
     * default-direction table, but resolved into links since Activity's
     * click behavior is a real navigation, not a client-side re-sort.
     *
     * @return array<string, array{ariaSort: string, href: string}>
     */
    private function activitySortHeaderLinks(string $view, string $activeColumn, string $activeDirection): array
    {
        $links = [];
        foreach (['kind', 'label', 'date'] as $column) {
            if ($column === $activeColumn) {
                $ariaSort = $activeDirection === 'desc' ? 'descending' : 'ascending';
                $targetDirection = $activeDirection === 'desc' ? 'asc' : 'desc';
            } else {
                $ariaSort = 'none';
                $targetDirection = $this->routeServices->activityService()->resolveActivitySort($column, '')['direction'];
            }

            $params = [];
            if ($view !== 'all') {
                $params['view'] = $view;
            }
            $params['sort'] = $column;
            $params['dir'] = $targetDirection;

            $links[$column] = [
                'ariaSort' => $ariaSort,
                'href' => '/forte/activity/?' . http_build_query($params),
            ];
        }

        return $links;
    }
}
