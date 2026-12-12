<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ReadModel\AuthoredContentRepository;
use ForumRewrite\ReadModel\ProfileRepository;

/**
 * Third Phase 2 slice of the Application.php decomposition (see
 * docs/plans/codebase_cleanup_audit_plan_v1.md and
 * docs/plans/codebase_cleanup_audit_findings_v1.md): the read-only side of
 * /profiles/{slug}, /user/{username}, /users/, and /users/pending/. Built on
 * ProfileRepository and AuthoredContentRepository, extracted first in this
 * same slice once /profiles and /users turned out to share those queries
 * with several still-un-extracted route groups (board, activity, lobby,
 * /forte/users).
 *
 * Application::renderProfilePage() deliberately stays where it is and is
 * passed in as a bound closure rather than moved here: it's also called
 * from the profile-approval POST handler (a write flow, out of scope for
 * this read-only slice), so moving it would mean either duplicating it or
 * making the write handler depend on this controller for an unrelated
 * reason.
 */
final class ProfilePageController
{
    /**
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfile
     * @param \Closure(array<string, mixed>, bool, ?string, ?string, bool, array): string $renderProfilePage
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly \Closure $resolveViewerProfile,
        private readonly \Closure $renderProfilePage,
    ) {
    }

    public function profile(string $slug, bool $self, array $query): ?string
    {
        $profile = ProfileRepository::bySlug($this->routeServices->pdo(), $slug);
        if ($profile === null) {
            return null;
        }

        return ($this->renderProfilePage)($profile, $self, $this->profileNoticeFromQuery($profile, $query), null, false, $query);
    }

    /** Where a profile `with` link lands, or null to render the profile normally. */
    public function withLocation(string $slug, array $query): ?string
    {
        if (!isset($query['with'])) return null;
        $profile = ProfileRepository::bySlug($this->routeServices->pdo(), $slug);
        return $profile === null ? null : ProfileHistoryView::withLocation($this->routeServices->pdo(), $profile, $query);
    }

    /**
     * The person page's feed: the posts the page lists (approved and retired keys), newest
     * first, at most AtomFeed::ENTRY_LIMIT. Null when the name has no such key.
     */
    public function usernameFeed(string $username): ?string
    {
        $usernameToken = strtolower($username);
        $pdo = $this->routeServices->pdo();
        $historicalProfiles = self::historicalProfiles(ProfileRepository::byUsernameToken($pdo, $usernameToken));
        if ($historicalProfiles === []) {
            return null;
        }
        $name = (string) ($historicalProfiles[0]['username'] ?? '') ?: $usernameToken;
        $locationShown = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::POST_LOCATION_ENABLED);
        $entries = [];
        $times = [];
        foreach (array_slice(AuthoredContentRepository::visiblePosts($pdo, self::identityIds($historicalProfiles)), 0, AtomFeed::ENTRY_LIMIT) as $post) {
            $postId = (string) $post['post_id'];
            $threadId = (string) $post['thread_id'];
            $isRoot = $postId === $threadId;
            $author = trim((string) ($post['author_label'] ?? '')) ?: $name;
            $entries[] = AtomFeed::entry(
                $isRoot ? \ForumRewrite\Support\ThreadTitle::displayTitle((string) ($post['subject'] ?? ''), (string) $post['body'], $postId) : $author . ': ' . AtomFeed::excerpt((string) $post['body']),
                '/threads/' . $threadId . ($isRoot ? '' : '#post-' . $postId),
                'post/' . $postId,
                AtomFeed::postText((string) $post['body'], $locationShown),
                (string) $post['created_at'],
                $author,
            );
            $times[] = (string) $post['created_at'];
        }
        $page = '/user/' . rawurlencode($usernameToken);

        return AtomFeed::feed($name, AtomFeed::address($page), $page, $entries, $times);
    }

    /** @param list<array<string, mixed>> $profiles The keys whose posts a person page lists: approved now, or retired. */
    private static function historicalProfiles(array $profiles): array
    {
        return array_values(array_filter($profiles, static fn (array $profile): bool => (int) $profile['is_approved'] === 1 || !empty($profile['retired_at'])));
    }

    /** @param list<array<string, mixed>> $profiles @return list<string> */
    private static function identityIds(array $profiles): array
    {
        return array_values(array_map(static fn (array $profile): string => (string) $profile['identity_id'], $profiles));
    }

    public function username(string $username, array $query = []): ?string
    {
        $usernameToken = strtolower($username);
        $pdo = $this->routeServices->pdo();
        $profiles = ProfileRepository::byUsernameToken($pdo, $usernameToken);
        if ($profiles === []) {
            return null;
        }

        $approvedProfiles = array_values(array_filter(
            $profiles,
            static fn (array $profile): bool => ((int) $profile['is_approved']) === 1
        ));
        $historicalProfiles = self::historicalProfiles($profiles);
        $approvedIdentityIds = self::identityIds($historicalProfiles);
        $ownIdentityIds = array_values(array_map(
            static fn (array $profile): string => (string) $profile['identity_id'],
            $profiles
        ));
        $viewerProfile = ($this->resolveViewerProfile)();
        $canPrivateMessage = $this->routeServices->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED)
            && $viewerProfile !== null
            && ((int) $viewerProfile['is_approved']) === 1
            && $approvedProfiles !== []
            && (string) ($viewerProfile['username_token'] ?? '') !== ''
            && (string) $viewerProfile['username_token'] !== $usernameToken;

        $approvedPosts = AuthoredContentRepository::visiblePosts($pdo, $approvedIdentityIds);
        $tab = (string) ($query['tab'] ?? '');

        return $this->routeServices->renderPageTemplate(
            'username.php',
            [
                'feedPath' => $historicalProfiles === [] ? null : AtomFeed::address('/user/' . rawurlencode($usernameToken)),
                'usernameToken' => $usernameToken,
                'historyOffset' => max(0, (int) ($query['key_offset'] ?? 0)),
                'approvedProfiles' => $approvedProfiles,
                'historicalProfiles' => $historicalProfiles,
                'approverUsernames' => self::aggregateApproverUsernames($approvedProfiles, $ownIdentityIds),
                'approvedThreadCount' => AuthoredContentRepository::countVisible($pdo, $approvedIdentityIds, true),
                'approvedPostCount' => AuthoredContentRepository::countVisible($pdo, $approvedIdentityIds, false),
                'approvedThreads' => AuthoredContentRepository::visibleThreads($pdo, $approvedIdentityIds),
                'approvedPosts' => $approvedPosts,
                'identityRows' => self::identitiesByLatestPost($historicalProfiles, $approvedPosts, ProfileRepository::bootstrapTimesByIdentity($pdo, $approvedIdentityIds)),
                'viewerProfile' => $viewerProfile,
                'canPrivateMessage' => $canPrivateMessage,
                // The person page: Threads, Replies or Identities, "Edit in Account" on your own page, "Manage access" for operators.
                'personTab' => in_array($tab, ['replies', 'identities'], true) ? $tab : 'threads',
                'isOwnPage' => $viewerProfile !== null && (string) ($viewerProfile['username_token'] ?? '') === $usernameToken,
                'viewerIsOperator' => $this->routeServices->securityReviewAllowed(),
            ],
            $usernameToken,
            'profiles',
        );
    }

    /**
     * Each key with its latest visible post (`latest_post`, or null) and its latest activity
     * (`active_at`: that post, or the key's account bootstrap when later or the only one),
     * most recently active first. Keys with no activity keep their existing order after the rest.
     *
     * @param array<int, array<string, mixed>> $profiles
     * @param array<int, array<string, mixed>> $posts Visible posts, newest first.
     * @param array<string, string> $bootstrapAt Account bootstrap time by identity_id.
     * @return array<int, array<string, mixed>>
     */
    private static function identitiesByLatestPost(array $profiles, array $posts, array $bootstrapAt = []): array
    {
        $latestBySlug = [];
        foreach ($posts as $post) {
            $slug = (string) ($post['author_profile_slug'] ?? '');
            if ($slug !== '' && !isset($latestBySlug[$slug])) {
                $latestBySlug[$slug] = $post;
            }
        }

        $rows = [];
        foreach ($profiles as $index => $profile) {
            $profile['latest_post'] = $latestBySlug[(string) $profile['profile_slug']] ?? null;
            $postAt = (string) ($profile['latest_post']['created_at'] ?? '');
            $anchorAt = $bootstrapAt[(string) $profile['identity_id']] ?? '';
            $profile['active_at'] = $postAt === '' || ($anchorAt !== '' && strtotime($anchorAt) > strtotime($postAt)) ? $anchorAt : $postAt;
            $rows[] = [$index, $profile];
        }
        usort($rows, static function (array $a, array $b): int {
            $aAt = (string) $a[1]['active_at'];
            $bAt = (string) $b[1]['active_at'];
            if ($aAt !== $bAt) {
                if ($aAt === '' || $bAt === '') {
                    return $aAt === '' ? 1 : -1;
                }
                return strtotime($bAt) <=> strtotime($aAt) ?: strcmp($bAt, $aAt);
            }
            return $a[0] <=> $b[0];
        });

        return array_map(static fn (array $row): array => $row[1], $rows);
    }

    /**
     * @param array<int, array<string, mixed>> $approvedProfiles
     * @param array<int, string> $ownIdentityIds
     * @return array<int, array{label: string, slug: ?string}>
     */
    private static function aggregateApproverUsernames(array $approvedProfiles, array $ownIdentityIds): array
    {
        $approvers = [];
        foreach ($approvedProfiles as $profile) {
            $approverIdentityId = $profile['approved_by_identity_id'] ?? null;
            $approverLabel = (string) ($profile['approved_by_label'] ?? '');
            if ($approverLabel === '') {
                continue;
            }
            if ($approverIdentityId !== null && in_array((string) $approverIdentityId, $ownIdentityIds, true)) {
                continue;
            }
            $approverSlug = (string) ($profile['approved_by_profile_slug'] ?? '');
            $approvers[$approverLabel] = [
                'label' => $approverLabel,
                'slug' => $approverSlug !== '' ? $approverSlug : null,
            ];
        }

        return array_values($approvers);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function directory(array $query = []): string
    {
        $pdo = $this->routeServices->pdo();
        $sort = self::normalizeDirectorySort((string) ($query['sort'] ?? ''));
        // One query lists and orders the members (the bootstrap anchor counts as activity, so a
        // newly approved member is near the top of Last active); View query shows the same SQL.
        $users = ProfileRepository::directoryUsers($pdo, $sort);
        $sortOptions = self::directorySortOptions($sort);
        // Every viewer gets the same page, so shared copies match live ones. The
        // Members / Waiting tabs are shown before paint only for a browser
        // remembered as approved; Waiting itself stays approved-only (see UserAccessController::waiting).
        // Only /users/ itself is served as a static page; ?sort= requests render live, like the board's.
        return $this->routeServices->renderPageTemplate('users.php', [
            'users' => $users,
            'directoryIdentities' => \ForumRewrite\View\LayerSetting::publicInformationEnabled($this->routeServices->featureFlags())
                ? ProfileRepository::approvedDirectoryIdentities($pdo) : [],
            'pendingCount' => ProfileRepository::pendingDirectoryCount($pdo),
            'sortOptions' => $sortOptions,
            'sortLabel' => BoardViewOptions::activeLabel($sortOptions, $sort),
            'listingQuery' => \ForumRewrite\View\LayerSetting::enabled($this->routeServices->featureFlags()) && \ForumRewrite\SiteProfileRegistry::listingQuery()
                ? \ForumRewrite\Tools\ListingQuery::context('members-' . $sort, 'Members / ' . $sort, ProfileRepository::directoryUsersSql($sort))
                : null,
        ], 'Users', 'profiles');
    }

    public static function normalizeDirectorySort(string $sort): string
    {
        return in_array($sort, ['activity', 'active', 'name'], true) ? $sort : 'active';
    }

    /**
     * The Members list's sort menu, in the board's sort control: Last active (the
     * default) puts the latest account activity first, Activity is most threads,
     * then most posts, Name is alphabetical.
     *
     * @return array<int, array{label:string,href:string,is_active:bool,key:string}>
     */
    public static function directorySortOptions(string $activeSort, string $basePath = '/users/'): array
    {
        return [
            // Every option carries its sort, as on the board; a bare /users/ href would also take the
            // Users destination icon in icon themes (theme-nav-icons.css), which a sort option should not.
            ['key' => 'active', 'label' => 'Last active', 'href' => $basePath . '?sort=active', 'is_active' => $activeSort === 'active'],
            ['key' => 'activity', 'label' => 'Activity', 'href' => $basePath . '?sort=activity', 'is_active' => $activeSort === 'activity'],
            ['key' => 'name', 'label' => 'Name', 'href' => $basePath . '?sort=name', 'is_active' => $activeSort === 'name'],
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $query
     */
    private function profileNoticeFromQuery(array $profile, array $query): ?string
    {
        if (($query['approval'] ?? null) !== 'success') {
            return null;
        }

        $postId = (string) ($query['post_id'] ?? '');
        $commitSha = (string) ($query['commit'] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $postId) || !preg_match('/^[a-f0-9]{40}$/', $commitSha)) {
            return null;
        }

        return 'Approved user ' . $this->escape((string) $profile['username']) . '. '
            . '<a href="/posts/' . $this->escape($postId) . '">Open approval post</a>.';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
