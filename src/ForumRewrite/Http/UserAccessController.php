<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ReadModel\ProfileRepository;
use ForumRewrite\Tools\ToolsPageSupport;

final class UserAccessController
{
    /**
     * @param \Closure(): (?array) $viewer
     * @param \Closure(array, array): string $renderProfile
     */
    public function __construct(
        private readonly RouteServices $services,
        private readonly \Closure $viewer,
        private readonly \Closure $renderProfile,
    ) {
    }

    /**
     * Users › Waiting: the approval queue, then replaced keys, keys waiting for private
     * access and recent access history. Approved viewers only.
     */
    /** Waiting keys per page of Users › Waiting. */
    public const WAITING_PAGE_SIZE = 100;

    public function waiting(string $method, array $query = []): void
    {
        if ($method !== 'GET') {
            $this->services->sendHtml($this->services->renderMessagePage('Method Not Allowed', 'Method Not Allowed', 'Only GET is supported.', 'profiles'), 405, $this->services->noStoreHeaders());
            return;
        }
        $viewer = ($this->viewer)();
        if ($viewer === null || (int) $viewer['is_approved'] !== 1) {
            $this->services->sendHtml($this->services->renderMessagePage('Forbidden', 'Forbidden', 'Only approved users can view the pending approval directory.', 'profiles'), 403, $this->services->noStoreHeaders());
            return;
        }
        $cards = $this->accessCards();
        $number = \ForumRewrite\Pagination\PageNavigation::pageNumber($query['page'] ?? null);
        $rows = $this->pendingProfiles(self::WAITING_PAGE_SIZE + 1, ($number - 1) * self::WAITING_PAGE_SIZE);
        $hasNext = count($rows) > self::WAITING_PAGE_SIZE;
        $profiles = array_slice($rows, 0, self::WAITING_PAGE_SIZE);
        $this->services->sendHtml($this->services->renderPageTemplate('users_pending.php', [
            'profiles' => $profiles,
            'pendingTotal' => ProfileRepository::pendingDirectoryCount($this->services->pdo()),
            'pagination' => \ForumRewrite\Pagination\PageNavigation::numbered('/users/pending', [], $number, $hasNext, $profiles === []),
        ] + $cards['data'], 'Users', 'profiles', array_values(array_unique(array_merge(['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/pending_approvals.js'], $cards['scripts']))), !$cards['data']['canResumeHistory']), 200, $this->services->noStoreHeaders());
    }

    /**
     * Data and scripts for the replaced-keys, private-access and access-history cards.
     *
     * @return array{data: array<string, mixed>, scripts: list<string>}
     */
    private function accessCards(): array
    {
        $allowed = $this->services->securityReviewAllowed();
        $viewer = ($this->viewer)();
        $canResume = !$allowed && $this->services->viewerSessions()->identityId() === ''
            && $this->services->profileIsActiveOperator($viewer);
        $history = $allowed ? $this->services->activityService()->fetchActivityRows('security', 'date', 'desc', limit: 5) : ['items' => [], 'has_more' => false];
        $items = [];
        foreach ($history['items'] as $row) {
            $item = $this->services->activityService()->fetchActivityDetail((int) $row['id']);
            if ($item !== null) {
                $item = $this->services->activityService()->securityReviewItem($item);
                $items[] = $item + ['link' => $this->services->activityService()->activityItemLink($item)];
            }
        }
        return [
            'data' => [
                'replacedKeys' => \ForumRewrite\ReadModel\ReplacedKeys::all($this->services->pdo()),
                'privateAccessWaiting' => $this->privateAccessWaiting(),
                'operatorFingerprints' => \ForumRewrite\Security\ApprovalPolicy::activeOperatorFingerprints($this->services->repositoryRoot()),
                'canSecurityReview' => $allowed,
                'canResumeHistory' => $canResume,
                'historyItems' => $items,
                'historyHasMore' => $history['has_more'],
            ],
            'scripts' => array_values(array_unique(array_merge($canResume ? [
                '/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/private_site_auth.js', '/assets/access_history_auth.js',
            ] : [], ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/private_access_confirm.js']))),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function pendingProfiles(int $limit, int $offset): array
    {
        return ProfileRepository::pendingDirectoryProfiles($this->services->pdo(), $this->services->featureFlags()->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::USERNAME_CHANGES_ENABLED), $limit, $offset);
    }

    /**
     * Approved keys without private access, for operators to confirm. Listed whether or not
     * FORUM_PRIVATE_KEY_ACCESS_ENFORCED is on, so they can be confirmed before enforcement.
     *
     * @return list<array<string, mixed>>
     */
    private function privateAccessWaiting(): array
    {
        try {
            $rows = (new \ForumRewrite\Security\PrivateKeyAccess($this->services->pdo(), $this->services->repositoryRoot()))->report();
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_filter($rows, static fn (array $row): bool => $row['reason'] === \ForumRewrite\Security\PrivateKeyAccess::PUBLIC_ONLY));
    }

    public function account(string $username, array $query): ?string
    {
        $username = strtolower($username);
        $profiles = ProfileRepository::byUsernameToken($this->services->pdo(), $username);
        if ($profiles === []) {
            return null;
        }
        return $this->render('user_access_account.php', [
            'usernameToken' => $username,
            'profiles' => $profiles,
            'replacedKeys' => array_column(\ForumRewrite\ReadModel\ReplacedKeys::all($this->services->pdo(), $username), null, 'identity_id'),
            'approvalHistory' => $this->services->approvalHistory()->forUsername($username, 50, max(0, (int) ($query['key_offset'] ?? 0))),
        ]);
    }

    public function profile(string $slug, array $query): ?string
    {
        $profile = ProfileRepository::bySlug($this->services->pdo(), $slug);
        if ($profile === null) {
            return null;
        }
        return ($this->renderProfile)($profile, $query);
    }

    private function render(string $template, array $data): string
    {
        return $this->services->renderPageTemplate($template, $data + [
            'toolNavOptions' => ToolsPageSupport::navOptions('user-access'),
        ], 'User Access', 'tools');
    }
}
