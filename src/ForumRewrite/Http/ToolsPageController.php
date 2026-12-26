<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Tools\ToolsPageSupport;
use RuntimeException;

/**
 * Sixth Phase 2 slice of the Application.php decomposition (see
 * docs/plans/codebase_cleanup_audit_plan_v1.md and
 * docs/plans/codebase_cleanup_audit_findings_v1.md): the simple, static
 * /tools/* pages - the index, bookmarklets, the SQLite viewer shell, and
 * the feature-flags listing. /tools/codebase (collectCodebaseState(), a
 * half-dozen collaborators including ExecutionLock and
 * ReadModelStaleMarker) and /tools/llm-exchanges/* (needs the LLM exchange
 * store plus session-bound viewer approval checks) are meaningfully more
 * complex and deliberately left on Application for a future slice.
 *
 * submitFeatureFlagApi()/submitFeatureFlagSubmit() (added later, alongside
 * the /api/apply_thread_tag slice - see
 * docs/plans/codebase_cleanup_audit_plan_v1.md) are the POST twins of
 * featureFlags(): /api/set_feature_flag and the /tools/feature-flags/ form
 * submit, which both landed here rather than a separate controller since
 * they're the same page's write side. viewerCanManageFeatureFlags() had
 * exactly these two callers and moved here wholesale.
 * resolveViewerProfileFromIdentityHint() and invalidateFeatureFlagsCache()
 * (Application's own memoized-cache reset - preserved exactly as-is, not a
 * behavior change) stay on Application and are passed in as bound closures.
 */
final class ToolsPageController
{
    /**
     * @param \Closure(): (array<string, mixed>|null) $resolveViewerProfileFromIdentityHint
     * @param \Closure(): void $invalidateFeatureFlagsCache
     * @param (\Closure(): ?list<\ForumRewrite\Cockpit\StatusResult>)|null $statusResults the annunciator, or null while the cockpit flag is off
     */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly FeatureFlagEvaluator $featureFlags,
        private readonly \Closure $resolveViewerProfileFromIdentityHint,
        private readonly \Closure $invalidateFeatureFlagsCache,
        private readonly ?\Closure $statusResults = null,
    ) {
    }

    public function fastmod(?string $notice = null): string
    {
        $viewer = ($this->resolveViewerProfileFromIdentityHint)();
        $data = ['rubrics' => [], 'enabledRubrics' => [], 'rubricSources' => [], 'settingsError' => null];
        try {
            $data = $this->routeServices->fastmodSettingsView() + ['settingsError' => null];
        } catch (\Throwable $error) {
            $data['settingsError'] = $error->getMessage();
        }
        return $this->routeServices->renderPageTemplate('fastmod.php', $data + $this->routeServices->localMetaView() + [
            'localNotice' => $notice,
            'toolNavOptions' => ToolsPageSupport::navOptions('fastmod'),
            'canManageFastmod' => $this->viewerCanManageFeatureFlags($viewer),
        ], 'Fastmod', 'tools', ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/fastmod.js']);
    }

    /** POST /tools/fastmod/ with `action=retrain` queues local meta training, like Deploy's queue button. */
    public function fastmodSubmit(array $query): void
    {
        $headers = $this->routeServices->noStoreHeaders();
        if (!SameOriginRequest::check()) {
            $this->routeServices->sendHtml($this->fastmod('Same-origin request required.'), 403, $headers);
            return;
        }
        if (!$this->routeServices->securityReviewAllowed()) {
            $this->routeServices->sendHtml($this->fastmod('Retraining requires a signed-in root-approved operator.'), 403, $headers);
            return;
        }
        if ((string) ($this->routeServices->requestData($query)['action'] ?? '') !== 'retrain') {
            $this->routeServices->sendHtml($this->fastmod('Unknown action.'), 400, $headers);
            return;
        }
        try {
            $task = $this->routeServices->queueLocalMetaTrain();
            $notice = ($task['enqueued'] ?? true) ? 'Retraining queued for the task worker.' : 'Retraining is already queued.';
            $this->routeServices->sendHtml($this->fastmod($notice), 200, $headers);
        } catch (\Throwable $error) {
            $this->routeServices->sendHtml($this->fastmod('Could not queue retraining: ' . $error->getMessage()), 500, $headers);
        }
    }

    public function fastmodChangeApi(string $method, array $query, bool $finalize): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $viewer = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewer)) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'Fastmod settings require a root-approved identity.'], 403, $this->routeServices->noStoreHeaders());
            return;
        }
        try {
            $result = $this->routeServices->changeFastmodRubrics($this->routeServices->requestData($query),
                (string) ($viewer['identity_id'] ?? ''), $finalize);
            $this->routeServices->sendJson($result, 200, $this->routeServices->noStoreHeaders());
        } catch (\RuntimeException | \InvalidArgumentException $error) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $error->getMessage()], 400, $this->routeServices->noStoreHeaders());
        }
    }

    /**
     * POST text: the rules it gives, its errors by line, and the threads whose marks would
     * lose their buttons. Saves nothing. Operators only.
     */
    public function previewTagsetsApi(string $method, array $query): void
    {
        if (!$this->tagsetsRequestAllowed($method)) {
            return;
        }
        $text = \ForumRewrite\Write\LocalWriteService::normalizeTagsetsText((string) ($this->routeServices->requestData($query)['text'] ?? ''));
        $errors = \ForumRewrite\Support\Tagsets::check($text);
        $warnings = \ForumRewrite\Support\Tagsets::warnings($text);
        $next = \ForumRewrite\Support\Tagsets::parse($text);
        $affected = $errors === []
            ? \ForumRewrite\Tools\MarkedPostsQuery::losingButtons($this->routeServices->pdo(), \ForumRewrite\Support\Tagsets::forApplication(), $next)
            : [];
        $this->routeServices->sendJson([
            'status' => 'ok', 'errors' => $errors, 'warnings' => $warnings, 'rules' => $errors === [] ? $next->all() : [], 'affected_threads' => $affected,
        ], 200, $this->routeServices->noStoreHeaders());
    }

    /** POST prepare or finalize a signed tagsets change (operation set with text, or reset). Operators only. */
    public function tagsetsChangeApi(string $method, array $query, bool $finalize): void
    {
        if (!$this->tagsetsRequestAllowed($method)) {
            return;
        }
        $viewer = ($this->resolveViewerProfileFromIdentityHint)();
        try {
            $input = $this->routeServices->requestData($query);
            $writer = $this->routeServices->writer();
            $result = $finalize
                ? $writer->finalizePreparedTagsetsChange($input, (string) ($viewer['identity_id'] ?? ''))
                : $writer->prepareTagsetsChange($input, (string) ($viewer['identity_id'] ?? ''));
            $this->routeServices->sendJson($result, 200, $this->routeServices->noStoreHeaders());
        } catch (\RuntimeException | \InvalidArgumentException $error) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => $error->getMessage()], 400, $this->routeServices->noStoreHeaders());
        }
    }

    private function tagsetsRequestAllowed(string $method): bool
    {
        if ($method !== 'POST') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return false;
        }
        if (!$this->viewerCanManageFeatureFlags(($this->resolveViewerProfileFromIdentityHint)())) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'Editing tagsets requires an approved operator identity.'], 403, $this->routeServices->noStoreHeaders());
            return false;
        }

        return true;
    }

    public function highTrafficApi(string $method, array $query, bool $finalize): void
    {
        if ($method!=='POST') { $this->routeServices->sendJson(['status'=>'error','error'=>'method not allowed'],405,$this->routeServices->noStoreHeaders());return; }
        $viewer=($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewer)) { $this->routeServices->sendJson(['status'=>'error','error'=>'An approved operator identity is required.'],403,$this->routeServices->noStoreHeaders());return; }
        try {
            $result=$this->routeServices->changeHighTraffic($this->routeServices->requestData($query),(string)$viewer['identity_id'],$finalize);
            $this->routeServices->sendJson($result,200,$this->routeServices->noStoreHeaders());
        } catch (\Throwable $error) { $this->routeServices->sendJson(['status'=>'error','error'=>$error->getMessage()],400,$this->routeServices->noStoreHeaders()); }
    }

    public function index(): string
    {
        return $this->routeServices->renderPageTemplate(
            'tools.php',
            [
                'toolPages' => ToolsPageSupport::registry(),
                'toolGroups' => ToolsPageSupport::groups(),
                'statusResults' => $this->statusResults === null ? null : ($this->statusResults)(),
            ],
            'Tools',
            'tools',
        );
    }

    /**
     * /tools/preferences/: the settings this browser keeps, in one place. The
     * page is the same for everyone; preferences.php reads storage before
     * paint and preferences.js saves changes.
     */
    public function preferences(): string
    {
        return $this->routeServices->renderPageTemplate(
            'preferences.php',
            [
                'preferenceThemes' => \ForumRewrite\View\ThemeRegistry::permitted(\ForumRewrite\SiteProfileRegistry::active()['permittedThemes'], $this->featureFlags),
                'threadDensityEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::THREAD_DENSITY_TOGGLE_ENABLED),
                'readingMarginsEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::READING_MARGINS_ENABLED),
                'draggableWindowsEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::DRAGGABLE_WINDOWS_ENABLED),
                'openBesideEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::OPEN_BESIDE_ENABLED),
                'calendarEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED),
                'calendarWeekStart' => \ForumRewrite\SiteProfileRegistry::calendarWeekStart(),
                'usageLogEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED),
                'pushEnabled' => $pushEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::PUSH_ENABLED),
                'toolNavOptions' => ToolsPageSupport::navOptions('preferences'),
            ],
            'Preferences',
            'tools',
            $pushEnabled ? ['/assets/preferences.js', '/assets/push_preferences.js'] : ['/assets/preferences.js'],
        );
    }

    /**
     * The bookmarklets this site lists (docs/concepts/bookmarklets.md), each with its one-line script for the
     * default origin; the page swaps in its own origin.
     */
    public function bookmarklets(): string
    {
        return $this->routeServices->renderPageTemplate(
            'bookmarklets.php',
            [
                'bookmarklets' => array_map(
                    static fn (array $b): array => $b + ['script' => \ForumRewrite\Tools\Bookmarklets::script($b['bookmarklet_kind'], $b['mode'])],
                    $this->bookmarkletList(),
                ),
                'portsWaitingLink' => $this->featureFlags->isEnabled(FeatureFlagRegistry::THREAD_PORT_ENABLED)
                    && $this->featureFlags->isEnabled(FeatureFlagRegistry::THREAD_PORT_GUESTS_ENABLED),
                'toolNavOptions' => ToolsPageSupport::navOptions('bookmarklets'),
            ],
            'Bookmarklets',
            'tools',
            ['/assets/tools_bookmarklets.js'],
        );
    }

    /**
     * GET /tools/bookmarklets/<kind>.txt (and <kind>-new-window.txt): one listed bookmarklet as a single line to
     * paste into a bookmark, for this site's origin. Null when this site doesn't list it.
     */
    public function bookmarkletText(string $name, string $origin): ?string
    {
        $mode = str_ends_with($name, '-new-window') ? 'new-window' : 'same-window';
        $kind = $mode === 'new-window' ? substr($name, 0, -strlen('-new-window')) : $name;
        foreach ($this->bookmarkletList() as $bookmarklet) {
            if ($bookmarklet['bookmarklet_kind'] === $kind && $bookmarklet['mode'] === $mode) {
                return \ForumRewrite\Tools\Bookmarklets::line($kind, $mode, $origin) . "\n";
            }
        }
        return null;
    }

    /** @return list<array{label:string, mode:string, description:string, bookmarklet_kind:string}> */
    private function bookmarkletList(): array
    {
        return [
            [
                'label' => '+URL',
                'mode' => 'same-window',
                'description' => 'Current page URL.',
                'bookmarklet_kind' => 'url',
            ],
            [
                'label' => 'Clip',
                'mode' => 'same-window',
                'description' => 'Selected text plus source title and URL.',
                'bookmarklet_kind' => 'clip',
            ],
            [
                'label' => 'Rip',
                'mode' => 'same-window',
                'description' => 'Selected text only.',
                'bookmarklet_kind' => 'selection',
            ],
            [
                'label' => 'Clip',
                'mode' => 'new-window',
                'description' => 'Selected text plus source title and URL.',
                'bookmarklet_kind' => 'clip',
            ],
            [
                'label' => 'Rip',
                'mode' => 'new-window',
                'description' => 'Selected text only.',
                'bookmarklet_kind' => 'selection',
            ],
            [
                'label' => 'Tweet',
                'mode' => 'same-window',
                'description' => 'Tweet text, author, and link from x.com.',
                'bookmarklet_kind' => 'tweet',
            ],
            [
                'label' => 'Tweet',
                'mode' => 'new-window',
                'description' => 'Tweet text, author, and link from x.com.',
                'bookmarklet_kind' => 'tweet',
            ],
            ...($this->featureFlags->isEnabled(FeatureFlagRegistry::INSTAGRAM_CLIP_ENABLED) ? [
                [
                    'label' => 'Instagram',
                    'mode' => 'same-window',
                    'description' => 'The image of the Instagram post on screen, in a new post.',
                    'bookmarklet_kind' => 'instagram',
                ],
                [
                    'label' => 'Instagram',
                    'mode' => 'new-window',
                    'description' => 'The image of the Instagram post on screen, in a new post. Uses this window where a new one is blocked.',
                    'bookmarklet_kind' => 'instagram',
                ],
            ] : []),
            ...($this->featureFlags->isEnabled(FeatureFlagRegistry::THREAD_PORT_ENABLED) ? [
                [
                    'label' => 'Port HN',
                    'mode' => 'same-window',
                    'description' => 'The Hacker News thread, nested, or the comment holding your selection and its replies.',
                    'bookmarklet_kind' => 'hn-port',
                ],
                [
                    'label' => 'Port HN top',
                    'mode' => 'same-window',
                    'description' => 'Only the top-level comments and up to two replies to each.',
                    'bookmarklet_kind' => 'hn-port-top',
                ],
                [
                    'label' => 'Port HN',
                    'mode' => 'new-window',
                    'description' => 'The Hacker News thread, nested, or the comment holding your selection and its replies.',
                    'bookmarklet_kind' => 'hn-port',
                ],
                [
                    'label' => 'Port HN top',
                    'mode' => 'new-window',
                    'description' => 'Only the top-level comments and up to two replies to each.',
                    'bookmarklet_kind' => 'hn-port-top',
                ],
                [
                    'label' => 'Port Lobsters',
                    'mode' => 'same-window',
                    'description' => 'The Lobsters thread, nested, or the comment holding your selection and its replies.',
                    'bookmarklet_kind' => 'lobsters-port',
                ],
                [
                    'label' => 'Port Lobsters',
                    'mode' => 'new-window',
                    'description' => 'The Lobsters thread, nested, or the comment holding your selection and its replies.',
                    'bookmarklet_kind' => 'lobsters-port',
                ],
            ] : []),
        ];
    }

    /** Which thread tags unlock which post tags, every post marked claimed, resolved or closed, and the operators' editor. */
    public function tagUnlocks(): string
    {
        $enabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::TAG_UNLOCKS_ENABLED);
        $active = \ForumRewrite\Support\Tagsets::active();
        $shipped = (string) @file_get_contents(\ForumRewrite\Support\Tagsets::shippedPath());

        return $this->routeServices->renderPageTemplate(
            'tag_unlocks.php',
            [
                'tagsets' => $active['tagsets']->all(),
                'tagsetsSource' => $active['source'],
                'tagsetsError' => $active['error'],
                'tagsetsText' => $active['source'] === \ForumRewrite\Support\Tagsets::SOURCE_SITE ? $active['text'] : $shipped,
                'shippedTagsetsText' => $shipped,
                'tagsetEditors' => \ForumRewrite\Security\ApprovalPolicy::activeOperatorFingerprints($this->routeServices->repositoryRoot()),
                'markedPosts' => $enabled ? \ForumRewrite\Tools\MarkedPostsQuery::byState($this->routeServices->pdo()) : [],
                'tagUnlocksOn' => $enabled,
                'toolNavOptions' => ToolsPageSupport::navOptions('tag-unlocks'),
            ],
            'Tag Unlocks',
            'tools',
            ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/tag_unlocks_edit.js'],
        );
    }

    /** Tools → History: the tree of pages this browser opened (visit_history.js); drawn in the page from browser storage. */
    public function history(): string
    {
        return $this->routeServices->renderPageTemplate(
            'history.php',
            ['toolNavOptions' => ToolsPageSupport::navOptions('history')],
            'History',
            'tools',
        );
    }

    public function outbox(): string
    {
        return $this->routeServices->renderPageTemplate(
            'outbox.php',
            ['toolNavOptions' => ToolsPageSupport::navOptions('outbox')],
            'Outbox',
            'tools',
            [
                '/assets/openpgp_loader.js',
                '/assets/browser_signing.js',
                '/assets/outbox_store.js',
                '/assets/outbox_storage.js',
                '/assets/outbox_sender.js',
                '/assets/failure_details.js',
                '/assets/outbox.js',
            ],
        );
    }

    public function sqliteViewer(): string
    {
        return $this->routeServices->renderPageTemplate(
            'sqlite_viewer.php',
            [
                'toolNavOptions' => ToolsPageSupport::navOptions('sqlite'),
                'runtimeUrl' => $this->routeServices->assetPath('/assets/sql-wasm.wasm'),
            ],
            'SQLite Viewer',
            'tools',
            ['/assets/sql-wasm.js', '/assets/sqlite_viewer.js'],
        );
    }

    public function featureFlagNavigation(string $method): void
    {
        if ($method !== 'GET') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $this->routeServices->sendJson(
            ['status' => 'ok'] + $this->routeServices->navigationState('tools'),
            200,
            $this->routeServices->noStoreHeaders(),
        );
    }

    public function featureFlags(): string
    {
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();

        return $this->routeServices->renderPageTemplate(
            'feature_flags.php',
            [
                'flags' => $this->featureFlags->all(),
                'registry' => new FeatureFlagRegistry(),
                'toolNavOptions' => ToolsPageSupport::navOptions('feature-flags'),
                'canManageFeatureFlags' => $this->viewerCanManageFeatureFlags($viewerProfile),
                'attributionCutoff' => $this->routeServices->attributionCutoff(),
            ],
            'Feature Flags',
            'tools',
            ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/feature_flags.js'],
        );
    }

    public function operations(?string $tourNotice = null): string
    {
        $canManage = $this->viewerCanManageFeatureFlags(($this->resolveViewerProfileFromIdentityHint)());
        $status = $this->routeServices->highTrafficStatus();
        try {
            $tour = \ForumRewrite\SiteProfileRegistry::tour() ? \ForumRewrite\Tour\TourSnapshots::forProject($this->routeServices->projectRoot())->status() : null;
        } catch (\Throwable) {
            $tour = [];
        }

        return $this->routeServices->renderPageTemplate(
            'operations.php',
            [
                'toolNavOptions' => ToolsPageSupport::navOptions('operations'),
                'canManageOperations' => $canManage,
                'highTrafficEnabled' => ($status['effective_mode'] ?? '') === 'high-traffic',
                'highTrafficReason' => \ForumRewrite\Host\HighTrafficAutomation::statusReason($status),
                'highTrafficTurnOn' => ($status['turn_on_automatically'] ?? false) === true,
                'highTrafficTurnOff' => ($status['turn_off_automatically'] ?? false) === true,
                'highTrafficTurnOffUnavailable' => $status['turn_off_unavailable'] ?? null,
                'highTrafficError' => $canManage ? ($status['error'] ?? null) : null,
                'tourStatus' => $tour,
                'tourNotice' => $tourNotice,
            ],
            'Operations',
            'tools',
            $canManage ? ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/high_traffic_control.js'] : [],
        );
    }

    /**
     * POST /tools/operations/ with `action` = refresh-tour: start a tour refresh in the
     * background and show the page again. Same checks as Deploy now.
     *
     * @param array<string, mixed> $query
     */
    public function operationsSubmit(array $query): void
    {
        $headers = ['Cache-Control: no-store'];
        if (!\ForumRewrite\Http\SameOriginRequest::check()) {
            $this->routeServices->sendHtml($this->operations('Same-origin request required.'), 403, $headers);
            return;
        }
        if (!$this->routeServices->securityReviewAllowed()) {
            $this->routeServices->sendHtml($this->operations('Refreshing requires a signed-in root-approved operator.'), 403, $headers);
            return;
        }
        if ((string) ($this->routeServices->requestData($query)['action'] ?? '') !== 'refresh-tour' || !\ForumRewrite\SiteProfileRegistry::tour()) {
            $this->routeServices->sendHtml($this->operations('Unknown action.'), 400, $headers);
            return;
        }
        $snapshots = \ForumRewrite\Tour\TourSnapshots::forProject($this->routeServices->projectRoot());
        $notice = ($snapshots->status()['State'] ?? '') === 'running'
            ? 'A refresh is already running.'
            : ((new \ForumRewrite\Tour\TourRefreshLauncher($this->routeServices->projectRoot()))->start() ? 'Refresh started.' : 'Could not start a refresh. Run ./v3 tour refresh.');
        $this->routeServices->sendHtml($this->operations($notice), 200, $headers);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function prepareFeatureFlagChangeApi(string $method, array $query): void
    {
        $this->handlePreparedFeatureFlagChange($method, $query, false);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function finalizeFeatureFlagChangeApi(string $method, array $query): void
    {
        $this->handlePreparedFeatureFlagChange($method, $query, true);
    }

    /**
     * Make an approved key an operator. Prepare and finalize both re-check
     * authority in the writer; finalize also verifies the operator's signature.
     *
     * @param array<string, mixed> $query
     */
    public function operatorGrantApi(string $method, array $query, bool $finalize): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->routeServices->profileIsActiveOperator($viewerProfile)) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'Making a key an operator requires a root-approved identity.'], 403, $this->routeServices->noStoreHeaders());
            return;
        }
        try {
            $operatorIdentityId = (string) ($viewerProfile['identity_id'] ?? '');
            $input = $this->routeServices->requestData($query);
            $result = $finalize
                ? $this->routeServices->writer()->finalizePreparedOperatorGrant($input, $operatorIdentityId)
                : $this->routeServices->writer()->prepareOperatorGrant($input, $operatorIdentityId);
            $this->routeServices->sendJson($result, 200, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function attributionCutoffApi(string $method, array $query, bool $finalize): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewerProfile)) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'Moving the attribution cutoff requires a root-approved identity.'], 403, $this->routeServices->noStoreHeaders());
            return;
        }
        try {
            $operatorIdentityId = (string) ($viewerProfile['identity_id'] ?? '');
            $input = $this->routeServices->requestData($query);
            $result = $finalize
                ? $this->routeServices->writer()->finalizePreparedAttributionCutoff($input, $operatorIdentityId)
                : $this->routeServices->writer()->prepareAttributionCutoff($input, $operatorIdentityId);
            if ($finalize) {
                ($this->invalidateFeatureFlagsCache)();
            }
            $this->routeServices->sendJson($result, 200, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitFeatureFlagApi(string $method, array $query): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendText("method not allowed\n", 405);
            return;
        }

        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewerProfile)) {
            $this->routeServices->sendText("error=Feature flag changes require a root-approved identity.\n", 403);
            return;
        }

        $this->routeServices->sendText("error=Feature flag changes require a browser signature.\n", 400);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function submitFeatureFlagSubmit(array $query): void
    {
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewerProfile)) {
            $this->routeServices->sendHtml(
                $this->routeServices->renderMessagePage(
                    'Forbidden',
                    'Forbidden',
                    'Feature flag changes require a root-approved identity.',
                    'tools'
                ),
                403
            );
            return;
        }

        $this->routeServices->sendHtml(
            $this->routeServices->renderMessagePage(
                'Feature Flag Signature Required',
                'Feature Flag Signature Required',
                'Feature flag changes require a browser signature. Enable JavaScript and use a root-approved browser identity.',
                'tools'
            ),
            400
        );
    }

    /**
     * @param array<string, mixed> $query
     */
    private function handlePreparedFeatureFlagChange(string $method, array $query, bool $finalize): void
    {
        if ($method !== 'POST') {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'method not allowed'], 405, $this->routeServices->noStoreHeaders());
            return;
        }
        $viewerProfile = ($this->resolveViewerProfileFromIdentityHint)();
        if (!$this->viewerCanManageFeatureFlags($viewerProfile)) {
            $this->routeServices->sendJson(['status' => 'error', 'error' => 'Feature flag changes require a root-approved identity.'], 403, $this->routeServices->noStoreHeaders());
            return;
        }
        try {
            $operatorIdentityId = (string) ($viewerProfile['identity_id'] ?? '');
            $input = $this->routeServices->requestData($query);
            $result = $finalize
                ? $this->routeServices->writer()->finalizePreparedFeatureFlagChange($input, $operatorIdentityId)
                : $this->routeServices->writer()->prepareFeatureFlagChange($input, $operatorIdentityId);
            if ($finalize && ($result['wrote_record'] ?? '') === 'yes') {
                ($this->invalidateFeatureFlagsCache)();
            }
            $this->routeServices->sendJson($result, 200, $this->routeServices->noStoreHeaders());
        } catch (RuntimeException $exception) {
            $this->routeServices->sendJson($this->routeServices->errorPayload($exception), 400, $this->routeServices->noStoreHeaders());
        }
    }

    /**
     * @param array<string, mixed>|null $viewerProfile
     */
    private function viewerCanManageFeatureFlags(?array $viewerProfile): bool
    {
        return $this->routeServices->profileIsActiveOperator($viewerProfile);
    }
}
