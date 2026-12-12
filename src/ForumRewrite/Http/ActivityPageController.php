<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Twenty-sixth Phase 2 slice (see docs/plans/codebase_cleanup_audit_plan_v1.md
 * and docs/plans/activity_subsystem_extraction_plan_v1.md): the classic
 * /activity page and its /activity.rss feed - the last remaining piece of
 * the activity subsystem. An earlier dependency-graph investigation (see
 * the sub-plan doc) predicted this would be the most entangled of the four
 * page-shell handlers, needing several closures unrelated to activity data
 * itself; re-reading the actual current code found that prediction stale -
 * renderActivity()/renderActivityRss() only ever touched
 * normalizeActivityView()/fetchActivity() (now on ActivityService) and
 * renderPageTemplate()/sendFeed() (already on RouteServices) plus AtomFeed,
 * an already-standalone static class in this same namespace. Needed zero
 * closures - the cheapest of the four activity page-shell slices, not the
 * most expensive.
 */
final class ActivityPageController
{
    public function __construct(
        private readonly RouteServices $routeServices,
    ) {
    }

    public function board(string $view, mixed $page = null): string
    {
        $activityService = $this->routeServices->activityService();
        $view = $activityService->normalizeActivityView($view);
        $number = \ForumRewrite\Pagination\PageNavigation::pageNumber($page);
        $page = $activityService->fetchActivityPage($view, $number);
        $pagination = \ForumRewrite\Pagination\PageNavigation::numbered('/activity/', $view === 'all' ? [] : ['view' => $view], $number,
            $page['has_next'], $page['items'] === []);

        return $this->routeServices->renderPageTemplate(
            'activity.php',
            [
                // Access history and commits have no feed (their RSS link is hidden too).
                'feedPath' => in_array($view, ['security', 'commits'], true) ? null : AtomFeed::address('/activity/?view=' . rawurlencode($view)),
                'view' => $view,
                'pagination' => $pagination,
                'paginationError' => null,
                'approvalPolicyEnabled' => $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL),
                'viewOptions' => [
                    [
                        'label' => 'All Activity',
                        'href' => '/activity/?view=all',
                        'is_active' => $view === 'all',
                    ],
                    [
                        'label' => 'Visible Content',
                        'href' => '/activity/?view=content',
                        'is_active' => $view === 'content',
                    ],
                    [
                        'label' => 'Identity',
                        'href' => '/activity/?view=identity',
                        'is_active' => $view === 'identity',
                    ],
                    [
                        'label' => 'Bootstraps',
                        'href' => '/activity/?view=bootstrap',
                        'is_active' => $view === 'bootstrap',
                    ],
                    [
                        'label' => 'Approvals',
                        'href' => '/activity/?view=approval',
                        'is_active' => $view === 'approval',
                    ],
                    [
                        'label' => 'RSS',
                        'href' => AtomFeed::address('/activity/?view=' . rawurlencode($view)),
                        'is_active' => false,
                    ],
                ],
                'items' => array_map(
                    static fn (array $item): array => $item + ['link' => $activityService->activityItemLink($item)],
                    $page['items'],
                ),
            ],
            $view === 'security' ? 'Access history' : 'Activity',
            'tools',
            ['/assets/openpgp_loader.js','/assets/browser_signing.js','/assets/private_site_auth.js'],
        );
    }

    public function rss(string $view): string
    {
        $activityService = $this->routeServices->activityService();
        $view = $activityService->normalizeActivityView($view);
        $entries = [];
        $times = [];
        foreach ($activityService->fetchActivity($view, 'date', 'desc')['items'] as $item) {
            $link = $activityService->activityItemLink($item)['href'];
            $key = (string) ($item['action_key'] ?? '') !== '' ? (string) $item['action_key'] : $item['kind'] . '/' . ($item['post_id'] ?? '') . '/' . $item['created_at'];
            $entries[] = AtomFeed::entry($item['label'], $link, 'activity/' . $key, $item['kind'], (string) $item['created_at']);
            $times[] = (string) $item['created_at'];
        }
        $page = '/activity/?view=' . rawurlencode($view);

        return AtomFeed::feed('Activity ' . $view, AtomFeed::address($page), $page, $entries, $times);
    }
}
