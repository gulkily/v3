<?php

declare(strict_types=1);

namespace ForumRewrite\View;

use ForumRewrite\BrowserRuntimeProfile;
use ForumRewrite\Host\AssetFingerprint;
use ForumRewrite\Host\BrowserRuntimeAssetRenderer;
use ForumRewrite\PresentationSlotRegistry;
use ForumRewrite\Qdb\QdbPresentation;
use ForumRewrite\SiteConfig;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\Support\RequestTiming;
use ForumRewrite\Support\RetractedPostNotice;
use ForumRewrite\Support\ThreadTitle;
use RuntimeException;

final class TemplateRenderer
{
    private const THREAD_DENSITY_TOGGLE_PAGE_TEMPLATES = ['board.php', 'tag.php'];
    // Loaded on every page, first among page scripts: their failure messages use it.
    private const FAILURE_DETAILS_SCRIPT_PATH = '/assets/failure_details.js';
    private const BACKGROUND_REQUEST_SCRIPT_PATH = '/assets/background_request.js';
    // Reading margins show on every page rendered with layout.php except these:
    // the gallery lays its rows out for the normal column width, and a redirect
    // page is gone before anyone reads it.
    private const READING_MARGINS_EXCLUDED_PAGE_TEMPLATES = ['redirect.php'];
    /** @var array<string, list<string>> */
    private const PAGE_STYLESHEET_PATHS = [
        'about.php' => ['/assets/about.css'],
        'backlog.php' => ['/assets/backlog.css'],
        'backlog_start.php' => ['/assets/agent.css', '/assets/backlog.css'],
        'backlog_item.php' => ['/assets/backlog.css'],
        'backlog_board.php' => ['/assets/backlog.css'],
        'backlog_plans.php' => ['/assets/backlog.css'],
        'getting_started.php' => ['/assets/getting-started.css'],
        'guestbook.php' => ['/assets/compose.css', '/assets/guestbook.css'],
        'support.php' => ['/assets/compose.css', '/assets/support.css'],
        'themes.php' => ['/assets/themes.css'],
        'agent.php' => ['/assets/agent.css'],
        'agent_start.php' => ['/assets/agent.css'],
        'three_taps.php' => ['/assets/three_taps.css'],
        'activity.php' => ['/assets/activity.css', '/assets/access-history.css'],
        'account_key.php' => ['/assets/identity.css', '/assets/account.css'],
        'bookmarklets.php' => ['/assets/tools.css'],
        'invites.php' => ['/assets/compose.css', '/assets/invitations.css', '/assets/identity.css'],
        'post.php' => ['/assets/identity.css', '/assets/content-interactions.css', '/assets/tool-details.css'],
        'profile.php' => ['/assets/identity.css'],
        'root_approval.php' => ['/assets/identity.css'],
        'username.php' => ['/assets/identity.css', '/assets/account.css', '/assets/thread-list.css'],
        'users.php' => ['/assets/account.css'],
        'preferences.php' => ['/assets/account.css', '/assets/preferences.css'],
        'private_message_list.php' => ['/assets/private_message_list.css', '/assets/private_access.css'],
        'private_access_confirm.php' => ['/assets/private_access.css'],
        'inbox.php' => ['/assets/private_access.css'],
        'private_message_access.php' => ['/assets/private_message_list.css'],
        'private_message_conversation.php' => ['/assets/private_message_conversation.css'],
        'board.php' => ['/assets/thread-list.css', '/assets/compose.css'],
        'board_list.php' => ['/assets/thread-list.css', '/assets/compose.css'],
        'music.php' => ['/assets/thread-list.css', '/assets/compose.css'],
        'music_slides.php' => ['/assets/music-slides.css'],
        'compose_reply.php' => ['/assets/compose.css'],
        'compose_thread.php' => ['/assets/compose.css'],
        'qdb_add.php' => ['/assets/compose.css'],
        'codebase_state.php' => ['/assets/tool-details.css'],
        'instance.php' => ['/assets/tool-details.css'],
        'feature_flags.php' => ['/assets/tool-details.css'],
        'operations.php' => ['/assets/tool-details.css'],
        'deploy.php' => ['/assets/tool-details.css'],
        'tools_import.php' => ['/assets/tool-details.css'],
        'local_development.php' => ['/assets/tool-details.css'],
        'feature_flag_change.php' => ['/assets/tool-details.css'],
        'llm_exchanges.php' => ['/assets/tool-details.css'],
        'offline_health.php' => ['/assets/tool-details.css'],
        'sign_in_readout.php' => ['/assets/tool-details.css'],
        'offline_reader.php' => ['/assets/sqlite.css', '/assets/thread-list.css', '/assets/tags.css', '/assets/content-interactions.css', '/assets/compose.css'],
        'platform_docs_document.php' => ['/assets/platform_docs.css'],
        'platform_docs_index.php' => ['/assets/platform_docs.css'],
        'tags.php' => ['/assets/tags.css'],
        'tag.php' => ['/assets/thread-list.css'],
        'calendar.php' => ['/assets/calendar.css'],
        'calendar_day.php' => ['/assets/compose.css', '/assets/calendar.css'],
        'thread.php' => ['/assets/identity.css', '/assets/content-interactions.css', '/assets/compose.css'],
        'tools.php' => ['/assets/tools.css'],
        'toy.php' => ['/assets/compose.css', '/assets/toy.css'],
        'toys.php' => ['/assets/tools.css', '/assets/toys.css'],
        'usage_log.php' => ['/assets/tools.css'],
        'history.php' => ['/assets/tools.css'],
        'usage_reports.php' => ['/assets/tools.css'],
        'tag_unlocks.php' => ['/assets/tools.css'],
        'fastmod.php' => ['/assets/tools.css'],
        'visitor_statistics.php' => ['/assets/visitor_statistics.css'],
        'sqlite_viewer.php' => ['/assets/sqlite.css'],
        'user_access_account.php' => ['/assets/tools.css', '/assets/identity.css'],
        'user_access_profile.php' => ['/assets/tools.css', '/assets/identity.css'],
        'users_pending.php' => ['/assets/pending-approvals.css', '/assets/access-history.css', '/assets/private_access.css'],
    ];
    private const CRITICAL_CSS_END_MARKER = '/* critical-css-end */';
    // Indentation is only for readable generated markup.  Splitting a large
    // fragment into one PHP array entry per line can consume more memory than
    // the response itself, so keep it out of the request's peak allocation.
    private const MAX_INDENTED_HTML_BYTES = 1048576;
    private const MAX_INDENTED_HTML_LINES = 10000;
    private ?string $criticalCss = null;

    public function __construct(
        private readonly string $templateRoot,
        private readonly string $appVersion = 'unknown',
        private readonly FeatureFlagEvaluator $featureFlags = new FeatureFlagEvaluator(),
        private readonly MediaEmbedRenderer $mediaEmbedRenderer = new MediaEmbedRenderer(),
        private readonly string $versionEndpoint = '/api/version',
        private readonly string $versionStorageKey = 'forum_pending_app_version',
        /** Returns the current request path, for page themes. */
        private readonly ?\Closure $requestPath = null,
        private readonly ?string $pageVersion = null,
        /** Returns the active operators' key fingerprints, for the header status. */
        private readonly ?\Closure $operatorFingerprints = null,
        /** Returns the support campaign's thread ID (an operator's #support-wall tag, else the profile). */
        private readonly ?\Closure $supportThreadId = null,
        /** Returns what posts say RAP stands for (RapExpansionPosts::load), for the home page's name. */
        private readonly ?\Closure $rapExpansions = null,
    ) {
        // Templates add layer classes only while the layered interface is on, so other sites' HTML is unchanged.
        LayerSetting::activate(LayerSetting::enabled($featureFlags));
        // Attached audio renders its player only while the site serves audio.
        MediaEmbedRenderer::$audioEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED);
        // A Post-Location line shows as a location only while its flag is on (post_location).
        MediaEmbedRenderer::$postLocationEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::POST_LOCATION_ENABLED);
    }

    /**
     * @param array<string, mixed> $pageData
     * @param string[] $scriptPaths
     */
    public function renderPageTemplate(
        string $pageTemplate,
        array $pageData,
        string $title,
        string $activeSection,
        array $scriptPaths = [],
        string $routeSource = 'php-fallback',
        bool $publicAuthenticationResume = false,
    ): string {
        $pageStarted = hrtime(true);
        // Page templates (not only the layout) need this flag: messaging pages mark their roots with it.
        $pageData['privateMessageCacheEnabled'] ??= $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGE_CACHE_ENABLED);
        // Message times: the conversation page draws its clock button, and Preferences its row, only when it is on.
        $pageData['privateMessageTimesEnabled'] ??= $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED) && $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGE_TIMES_ENABLED);
        // Layered interface: page templates add base-only helpers (such as Back to thread) only when it is on.
        $pageData['layeredInterfaceEnabled'] ??= LayerSetting::enabled($this->featureFlags);
        $pageData['layerPublicInformationEnabled'] ??= LayerSetting::publicInformationEnabled($this->featureFlags);
        // The "I already know this stuff" ✕ on beginner shortcuts: a plain link that also works without scripts.
        $pageData['layerBeginnerOffHref'] ??= $pageData['layeredInterfaceEnabled']
            ? LayerSetting::SWITCH_PATH . '?beginner=0&return=' . rawurlencode($this->layerReturnPath())
            : null;
        $content = $this->renderFile('pages/' . $pageTemplate, $pageData);
        $hasQueryDialog = $pageTemplate === 'codebase_state.php' || !empty($pageData['listingQuery']);
        if ($hasQueryDialog) {
            $content .= $this->renderFile('partials/sqlite_dialog.php', []);
            $scriptPaths = array_merge($scriptPaths, ['/assets/sql-wasm.js', '/assets/sqlite_viewer.js', '/assets/sqlite_dialog.js']);
        }
        $showThreadDensityToggle = in_array($pageTemplate, self::THREAD_DENSITY_TOGGLE_PAGE_TEMPLATES, true)
            && $this->featureFlags->isEnabled(FeatureFlagRegistry::THREAD_DENSITY_TOGGLE_ENABLED);
        $showReadingMargins = !in_array($pageTemplate, self::READING_MARGINS_EXCLUDED_PAGE_TEMPLATES, true)
            && $this->featureFlags->isEnabled(FeatureFlagRegistry::READING_MARGINS_ENABLED);
        $pageStylesheetPaths = [];
        foreach (self::PAGE_STYLESHEET_PATHS[$pageTemplate] ?? [] as $stylesheetPath) {
            $pageStylesheetPaths[] = $this->assetPath($stylesheetPath);
        }
        if ($showReadingMargins) {
            $pageStylesheetPaths[] = $this->assetPath('/assets/reading-margins.css');
        }

        if ($hasQueryDialog) {
            $pageStylesheetPaths[] = $this->assetPath('/assets/sqlite.css');
        }

        $viewerProfile = is_array($pageData['viewerProfile'] ?? null) ? $pageData['viewerProfile'] : null;

        RequestTiming::add('tpl_page', (hrtime(true) - $pageStarted) / 1e6);
        return RequestTiming::measure('tpl_layout', fn () => $this->renderLayout(
            $title,
            $content,
            $activeSection,
            $scriptPaths,
            $routeSource,
            $showThreadDensityToggle,
            $viewerProfile,
            $publicAuthenticationResume,
            $pageStylesheetPaths,
            is_string($pageData['threadTheme'] ?? null) ? $pageData['threadTheme'] : null,
            $showReadingMargins,
            !empty($pageData['tabBarHidden']),
            is_string($pageData['feedPath'] ?? null) ? $pageData['feedPath'] : null,
        ));
    }

    /**
     * @param string[] $scriptPaths
     */
    public function renderLayout(
        string $title,
        string $content,
        string $activeSection,
        array $scriptPaths = [],
        string $routeSource = 'php-fallback',
        bool $showThreadDensityToggle = false,
        ?array $viewerProfile = null,
        bool $publicAuthenticationResume = false,
        array $pageStylesheetPaths = [],
        ?string $threadTheme = null,
        bool $showReadingMargins = false,
        bool $tabBarHidden = false,
        ?string $feedPath = null,
    ): string {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED)) {
            $scriptPaths = array_merge($scriptPaths, [
                '/assets/openpgp_loader.js',
                '/assets/browser_signing.js',
            ]);
        }

        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY)
            && $viewerProfile !== null
            && ((int) ($viewerProfile['is_approved'] ?? 0)) === 1
            && (($viewerProfile['_members_only_access'] ?? true) === true)
        ) {
            $scriptPaths = array_merge($scriptPaths, [
                '/assets/openpgp_loader.js',
                '/assets/browser_signing.js',
                '/assets/private_site_auth.js',
                '/assets/auth_navigation.js',
            ]);
        }

        if ($publicAuthenticationResume) {
            $scriptPaths = array_merge($scriptPaths, [
                '/assets/openpgp_loader.js',
                '/assets/browser_signing.js',
                '/assets/private_site_auth.js',
            ]);
        }

        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED)) {
            $scriptPaths = array_merge($scriptPaths, [
                '/assets/media_embed_inline_player.js',
            ]);
        }

        $navItems = $this->navigationItems($viewerProfile);
        $messagingNavigation = array_filter($navItems, static fn (array $item): bool => $item['section'] === 'messages') !== [];
        // Other pages leave messaging to member_approval.js, which loads it only
        // for a browser remembered as approved, so their HTML is the same for everyone.
        if ($messagingNavigation && $activeSection === 'messages' && $this->isAuthenticatedApprovedViewer($viewerProfile)) {
            $scriptPaths = array_merge($scriptPaths, $this->messagingScriptPaths());
        }
        if (array_filter($scriptPaths, static fn (string $path): bool => str_starts_with($path, '/assets/private_message'))) {
            array_unshift($scriptPaths, '/assets/private_message_availability.js');
        }
        if (in_array('/assets/browser_signing.js', $scriptPaths, true)) {
            // Before browser_signing.js, which sets up the reply form as soon as it runs.
            array_splice($scriptPaths, (int) array_search('/assets/browser_signing.js', $scriptPaths, true), 0, ['/assets/reply_continuation.js']);
        }
        array_unshift($scriptPaths, self::FAILURE_DETAILS_SCRIPT_PATH, self::BACKGROUND_REQUEST_SCRIPT_PATH);
        $scriptPaths = array_values(array_unique($scriptPaths));
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED)) {
            array_unshift($scriptPaths, '/assets/audio_upload.js');
            $scriptPaths[] = '/assets/post_audio_player.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::POST_LOCATION_ENABLED) && array_intersect(['/assets/browser_signing.js', '/assets/lazy_compose_signing.js'], $scriptPaths) !== []) {
            // Post location: "Add location" in the composer's ··· menu (pages with a composer load browser_signing.js, now or on demand).
            $scriptPaths[] = '/assets/post_location_compose.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::COMPOSE_CHOOSE_NAME_ENABLED) && in_array('/assets/browser_signing.js', $scriptPaths, true)) {
            // "Choose a name" opens a Name field in the composer instead of going to Account.
            $scriptPaths[] = '/assets/compose_choose_name.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED)) {
            array_unshift($scriptPaths, '/assets/image_prepare.js', '/assets/image_upload.js');
            // Every page that can show an image retries a failed one once.
            $scriptPaths[] = '/assets/image_retry.js';
        }
        $assetScriptPaths = [];
        foreach ($scriptPaths as $scriptPath) {
            $assetScriptPaths[] = $this->assetPath($scriptPath);
        }

        $profile = SiteProfileRegistry::active();
        $browserRuntime = BrowserRuntimeProfile::fromProfile($profile);
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::ENGAGIFY_PASSWORD_NEWSLETTER)) {
            $browserRuntime['engagifyPasswordNewsletter'] = true;
        }
        $themes = SiteProfileRegistry::limitThemeCycle($profile, ThemeRegistry::permitted($profile['permittedThemes'], $this->featureFlags));
        $explicitThemeNames = $this->explicitThemeNames($themes);
        $permittedThemeNames = array_column($themes, 'name');
        $themeStylesheetPaths = [];
        foreach (ThemeRegistry::stylesheetPaths() as $name => $path) {
            if (in_array($name, $explicitThemeNames, true)) {
                $themeStylesheetPaths[$name] = $this->assetPath($path);
            }
        }
        // A site pack's fonts load only while Pack fonts is on; off, pages name no font file at all.
        $packFontStylesheetPath = null;
        $packFontPreloadPaths = [];
        $packFontStylesheet = \ForumRewrite\ActiveSitePack::fontStylesheet();
        if ($packFontStylesheet !== null && $this->featureFlags->isEnabled(FeatureFlagRegistry::PACK_FONTS_ENABLED)) {
            $packFontStylesheetPath = $this->assetPath($packFontStylesheet);
            $packFontPreloadPaths = array_map(fn (string $path): string => $this->assetPath($path), \ForumRewrite\ActiveSitePack::fontFiles());
        }
        $themeScriptPaths = [];
        // Bubblegum's script is its window controls; with their flag off it isn't loaded.
        $draggableWindowsEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::DRAGGABLE_WINDOWS_ENABLED);
        foreach (ThemeRegistry::scriptPaths() as $name => $path) {
            if ($name === 'bubblegum' && !$draggableWindowsEnabled) {
                continue;
            }
            if (in_array($name, $explicitThemeNames, true)) {
                $themeScriptPaths[$name] = $this->assetPath($path);
            }
        }
        $defaultTheme = $this->defaultThemeName($profile, $permittedThemeNames);
        $pagePath = $this->requestPath !== null ? SiteProfileRegistry::pageThemePath((string) ($this->requestPath)()) : null;
        // A thread's own theme (ThreadTheme) comes before the site profile's page theme list.
        $pageTheme = $threadTheme ?? ($pagePath !== null ? SiteProfileRegistry::pageThemeFor($pagePath) : null);
        if ($pageTheme !== null && !in_array($pageTheme, $explicitThemeNames, true)) {
            $pageTheme = null;
        }
        $themeHint = $this->themeHint($explicitThemeNames);
        $autoThemes = SiteProfileRegistry::autoThemes($profile);
        $initialTheme = $pageTheme ?? $themeHint
            ?? (ThemeRegistry::isExplicitName($defaultTheme) ? $defaultTheme : $autoThemes['light']);

        return $this->renderFile('layout.php', [
            'title' => $title,
            'content' => $content,
            'activeSection' => $activeSection,
            'scriptPaths' => $assetScriptPaths,
            'routeSource' => $routeSource,
            'showThreadDensityToggle' => $showThreadDensityToggle,
            'themeMenuEnabled' => SiteProfileRegistry::themeMenu($this->featureFlags),
            // Destinations a site shows at the bottom of every page instead of in the nav.
            'footerLinks' => array_values(array_filter(
                [['href' => '/about/', 'label' => 'About ' . ($profile['appName'] ?? $profile['displayName']), 'section' => 'about']],
                static fn (array $link): bool => in_array($link['section'], SiteProfileRegistry::navFooter(), true),
            )),
            'packFontStylesheetPath' => $packFontStylesheetPath,
            'packFontPreloadPaths' => $packFontPreloadPaths,
            'showReadingMargins' => $showReadingMargins,
            'draggableWindowsEnabled' => $draggableWindowsEnabled,
            'openBesideEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::OPEN_BESIDE_ENABLED),
            'privateMessageTimesEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED) && $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGE_TIMES_ENABLED),
            'besideStackEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::OPEN_BESIDE_ENABLED)
                && $this->featureFlags->isEnabled(FeatureFlagRegistry::BESIDE_STACK_ENABLED),
            'openBesideScriptPath' => $this->assetPath('/assets/open_beside.js'),
            'openBesideCssPath' => $this->assetPath('/assets/open-beside.css'),
            'siteName' => SiteConfig::displayName(),
            'siteNameHtml' => SiteWordmark::html($profile, $this->requestPath !== null && in_array(parse_url((string) ($this->requestPath)(), PHP_URL_PATH) ?: '/', ['', '/'], true), $this->rapExpansions),
            'appVersion' => $this->appVersion,
            'pageVersion' => $this->pageVersion ?? $this->appVersion,
            'versionEndpoint' => $this->versionEndpoint,
            'versionStorageKey' => $this->versionStorageKey,
            'appVersionNotificationEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::APP_VERSION_NOTIFICATION),
            'siteCssPath' => $this->assetPath('/assets/site.css'),
            'navIconsCssPath' => $this->assetPath('/assets/theme-nav-icons.css'),
            'faviconPath' => $this->versionEndpoint === '/api/docs-version'
                ? '/docs/_assets/' . basename(FaviconRegistry::resolve($profile)) : FaviconRegistry::resolve($profile),
            'touchIconPath' => $this->versionEndpoint === '/api/docs-version' ? null : FaviconRegistry::touchIcon($profile),
            'launchImages' => $this->versionEndpoint === '/api/docs-version' ? [] : FaviconRegistry::launchImages($profile),
            // Named in the page itself for browsers that skip the manifest when adding to the home screen.
            'appName' => BrowserRuntimeProfile::fromProfile($profile)['manifestName'],
            // The hash makes a browser that cached an older manifest fetch the current one.
            'manifestPath' => '/manifest.webmanifest?v=' . substr(hash('sha256', BrowserRuntimeAssetRenderer::manifest($profile)), 0, 12),
            'browserRuntimeAssetPaths' => [
                'openpgpV6' => $this->assetPath('/assets/openpgp.min.js'),
                'openpgpV5' => $this->assetPath('/assets/openpgp.v5.11.3.min.js'),
                'openpgpLoader' => $this->assetPath('/assets/openpgp_loader.js'),
                'browserSigning' => $this->assetPath('/assets/browser_signing.js'),
                'replyContinuation' => $this->assetPath('/assets/reply_continuation.js'),
                // The offline reply page reads the post being answered from the saved snapshot.
                'sqlRuntime' => $this->assetPath('/assets/sql-wasm.js'),
                'sqlRuntimeBinary' => $this->assetPath('/assets/sql-wasm.wasm'),
            ] + ($messagingNavigation ? ['privateMessaging' => array_map($this->assetPath(...), $this->messagingScriptPaths())] : []),
            'browserRuntime' => $browserRuntime,
            'pageStylesheetPaths' => $pageStylesheetPaths,
            'criticalCss' => $this->criticalCss(),
            'themeToggleScriptPath' => $this->assetPath('/assets/theme_toggle.js'),
            'layerSwitchScriptPath' => LayerSetting::enabled($this->featureFlags) ? $this->assetPath('/assets/layer_switch.js') : null,
            'dialogPiScriptPath' => $this->assetPath('/assets/dialog_pi.js'),
            'layerStorageKey' => $browserRuntime['layerStorageKey'],
            'memberApprovalScriptPath' => $this->assetPath('/assets/member_approval.js'),
            'pendingUserSummaryScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED)
                ? $this->assetPath('/assets/pending_user_summary.js') : null,
            'threadDensityToggleScriptPath' => $this->assetPath('/assets/thread_density_toggle.js'),
            'readingMarginsScriptPath' => $this->assetPath('/assets/reading_margins.js'),
            'composeDraftClearScriptPath' => $this->assetPath('/assets/compose_draft_clear.js'),
            'replyViewportScriptPath' => $this->assetPath('/assets/reply_viewport.js'),
            'composeDisclosureScriptPath' => $this->assetPath('/assets/compose_disclosure.js'),
            'markdownDetectScriptPath' => $this->assetPath('/assets/markdown_detect.js'),
            'hashtagTagsScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::HASHTAG_SELF_TAGS_ENABLED)
                ? $this->assetPath('/assets/hashtag_tags.js') : null,
            'tableZoomScriptPath' => $this->assetPath('/assets/table_zoom.js'),
            'inviteNavigationScriptPath' => $this->assetPath('/assets/invite_navigation.js'),
            'versionCheckScriptPath' => $this->assetPath('/assets/version_check.js'),
            'pwaRegistrationScriptPath' => $this->assetPath('/assets/pwa_registration.js'),
            'urlHintsScriptPath' => $this->assetPath('/assets/url_hints.js'),
            'themes' => $themes,
            'themePalettes' => array_intersect_key(ThemeRegistry::palettes(), array_flip($permittedThemeNames)),
            'explicitThemeNames' => $explicitThemeNames,
            'defaultTheme' => $defaultTheme,
            'autoThemes' => $autoThemes,
            'pageTheme' => $pageTheme,
            'pagePath' => $pagePath,
            'usageReportsEnabled' => $usageReportsEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED),
            'usagePageKind' => $usageReportsEnabled && $this->requestPath !== null ? \ForumRewrite\UsageReports\UsagePageKind::fromPath((string) ($this->requestPath)()) : null,
            'usagePageWords' => $usageReportsEnabled ? implode(' ', \ForumRewrite\UsageReports\UsagePageKind::WORDS) : '',
            'themeStylesheetPaths' => $themeStylesheetPaths,
            'themeScriptPaths' => $themeScriptPaths,
            'initialThemeStylesheetPath' => $themeStylesheetPaths[$initialTheme],
            'themeHintCookieName' => ThemeRegistry::THEME_HINT_COOKIE,
            // Layered interface: /layer.css carries the per-visitor hiding rules (see LayerSetting).
            'layerStylesheetPath' => LayerSetting::enabled($this->featureFlags) ? LayerSetting::STYLESHEET_PATH : null,
            'layerReloadHref' => $this->layerReturnPath(),
            // Set while the layered interface is on: gates the layer failure panel.
            'layerSwitchHref' => LayerSetting::enabled($this->featureFlags)
                ? LayerSetting::SWITCH_PATH . '?return=' . rawurlencode($this->layerReturnPath())
                : null,
            'themeLegacyAliases' => ThemeRegistry::LEGACY_ALIASES,
            'approvedMembersOnlyEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY),
            'automaticGuestKeypairEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED),
            'usernameChangesEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::USERNAME_CHANGES_ENABLED),
            'publicAuthenticationResume' => $publicAuthenticationResume,
            'navItems' => $navItems,
            'navigationSlot' => PresentationSlotRegistry::resolve($profile, 'navigation'),
            // A page can drop the phone tab bar (a single conversation, whose back arrow is the way out).
            'tabBarHidden' => $tabBarHidden,
            // A page with a feed names it for feed readers (autodiscovery); the same for every viewer.
            'feedPath' => $feedPath,
            'accountMenuScriptPath' => $this->assetPath('/assets/account_menu.js'),
            'eventWhenScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_WHEN_ENABLED) ? $this->assetPath('/assets/event_when.js') : null,
            'inboxUnreadScriptPath' => in_array('inbox', array_column($navItems, 'section'), true) ? $this->assetPath('/assets/inbox_unread.js') : null,
            'tabBarScrollScriptPath' => $this->assetPath('/assets/tab_bar_scroll.js'),
            'usageLogScriptPath' => $this->assetPath('/assets/usage_log.js'),
            // Visit history (visit_history.js): loaded before page scripts, so it sees their address changes.
            'visitHistoryScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::VISIT_HISTORY_ENABLED) ? $this->assetPath('/assets/visit_history.js') : null,
            // Next page ahead: only paginators that mark their Next link (data-prefetch-next) are fetched early.
            'nextPagePrefetchScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::NEXT_PAGE_PREFETCH_ENABLED) ? $this->assetPath('/assets/next_page_prefetch.js') : null,
            'pageTimingScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::PAGE_TIMING_ENABLED) ? $this->assetPath('/assets/page_timing.js') : null,
            'fastNavigationScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::FAST_NAVIGATION_ENABLED) ? $this->assetPath('/assets/fast_navigation.js') : null,
            'loadingIndicatorScriptPath' => $this->featureFlags->isEnabled(FeatureFlagRegistry::LOADING_INDICATOR_ENABLED) ? $this->assetPath('/assets/loading_indicator.js') : null,
            'owaResumeEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::OWA_RESUME_ENABLED),
            'navCachedCopyEnabled' => $navCachedCopy = $this->featureFlags->isEnabled(FeatureFlagRegistry::NAV_CACHED_COPY_ENABLED),
            // Installed app opens instantly (owa_instant_launch) reuses the navbar copy script.
            // Private sites too: sign-out deletes the kept copies (pwa_registration.js).
            'owaInstantLaunchEnabled' => $owaInstantLaunch = $this->featureFlags->isEnabled(FeatureFlagRegistry::OWA_INSTANT_LAUNCH_ENABLED),
            'navCachedCopyScriptPath' => ($navCachedCopy || $owaInstantLaunch) ? $this->assetPath('/assets/nav_cached_copy.js') : null,
            'deployPromptEnabled' => $deployPrompt = $this->featureFlags->isEnabled(FeatureFlagRegistry::DEPLOY_HEADER_PROMPT_ENABLED),
            'deployPromptScriptPath' => $deployPrompt ? $this->assetPath('/assets/deploy_prompt.js') : null,
            'deployCelebrateScriptPath' => $deployPrompt ? $this->assetPath('/assets/deploy_celebrate.js') : null,
            // Operator cockpit: the header status, refreshed from /tools/status.txt (operator_status.js).
            'operatorStatusEnabled' => $operatorStatus = $this->featureFlags->isEnabled(FeatureFlagRegistry::OPERATOR_COCKPIT_ENABLED),
            'operatorStatusScriptPath' => $operatorStatus ? $this->assetPath('/assets/operator_status.js') : null,
            // Shown only to a browser holding one of these keys (public, like User Access's list).
            'operatorStatusFingerprints' => $operatorStatus && $this->operatorFingerprints !== null ? ($this->operatorFingerprints)() : [],
            // Key bootstrap loads the signing scripts only on the rare page load that needs them.
            'keyBootstrapScriptPath' => ($keyBootstrap = $this->featureFlags->isEnabled(FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_ENABLED))
                ? $this->assetPath('/assets/key_bootstrap.js') : null,
            'keyBootstrapIdentityScriptPaths' => $keyBootstrap ? array_map(fn (string $path): string => $this->assetPath($path),
                ['/assets/openpgp_loader.js', '/assets/browser_signing.js', '/assets/private_site_auth.js']) : [],
        ]);
    }

    /**
     * @param list<array{name: string, label: string, mode: string}> $themes
     * @return list<string>
     */
    private function explicitThemeNames(array $themes): array
    {
        return array_values(array_filter(
            array_column($themes, 'name'),
            static fn (string $name): bool => ThemeRegistry::isExplicitName($name),
        ));
    }

    /**
     * @param array<string, mixed> $profile
     * @param list<string> $permittedThemeNames
     */
    private function defaultThemeName(array $profile, array $permittedThemeNames): string
    {
        $brandedStylesheet = PresentationSlotRegistry::resolve($profile, 'brandedStylesheet');
        // A branded site whose default is Auto follows the device into its own light and dark themes.
        $defaultTheme = $brandedStylesheet === 'site' || $profile['defaultTheme'] === 'auto' ? $profile['defaultTheme'] : $brandedStylesheet;

        return in_array($defaultTheme, $permittedThemeNames, true) ? $defaultTheme : $profile['defaultTheme'];
    }

    private function criticalCss(): string
    {
        if ($this->criticalCss !== null) {
            return $this->criticalCss;
        }

        $stylesheetPath = dirname($this->templateRoot) . '/public/assets/site.css';
        $stylesheet = file_get_contents($stylesheetPath);
        if ($stylesheet === false) {
            throw new RuntimeException('Unable to read critical stylesheet source.');
        }

        $endOffset = strpos($stylesheet, self::CRITICAL_CSS_END_MARKER);
        if ($endOffset === false) {
            throw new RuntimeException('Critical stylesheet marker is missing.');
        }

        $this->criticalCss = substr($stylesheet, 0, $endOffset);

        return $this->criticalCss;
    }

    /** @param list<string> $explicitThemeNames */
    private function themeHint(array $explicitThemeNames): ?string
    {
        $hint = (string) ($_COOKIE[ThemeRegistry::THEME_HINT_COOKIE] ?? '');
        $hint = ThemeRegistry::LEGACY_ALIASES[$hint] ?? $hint;

        return in_array($hint, $explicitThemeNames, true) ? $hint : null;
    }

    /** Canonical navigation and dependencies for the current authenticated viewer. */
    public function navigationState(?array $viewerProfile, string $activeSection): array
    {
        $items = $this->navigationItems($viewerProfile);
        $messages = array_values(array_filter($items, static fn (array $item): bool => $item['section'] === 'messages'));
        return [
            'html' => $this->renderFragment('partials/nav.php', ['navItems' => $items, 'activeSection' => $activeSection]),
            'tools_html' => $this->renderFragment('partials/tools_nav.php', ['toolNavOptions' => \ForumRewrite\Tools\ToolsPageSupport::navOptions('feature-flags')]),
            'messaging_enabled' => $messages !== [],
            'scripts' => $messages === [] || !$this->isAuthenticatedApprovedViewer($viewerProfile) ? [] : array_map($this->assetPath(...), $this->messagingScriptPaths()),
        ];
    }

    private function messagingScriptPaths(): array
    {
        return [
            '/assets/private_message_availability.js',
            '/assets/openpgp_loader.js', '/assets/browser_signing.js',
            '/assets/private_message_unread.js', '/assets/private_message_history_crypto.js',
            '/assets/private_message_history_sync.js',
        ];
    }

    /**
     * Navigation items for the viewer. With the `app` navigation slot each
     * item also carries its desktop placement, `main` (top bar) or `menu`
     * (account menu), and its phone placement, `bar` (tab bar) or `more` (the
     * More panel). Other slots return items without placements.
     *
     * @param array<string, mixed>|null $viewerProfile
     * @return list<array{href:string,label:string,section:string,invite_action?:bool,member_only?:bool,key_only?:bool,placement?:string,phone?:string}>
     */
    public function navigationItems(?array $viewerProfile): array
    {
        $items = $this->navItems($viewerProfile);
        if (PresentationSlotRegistry::resolve(SiteProfileRegistry::active(), 'navigation') !== 'app') {
            return $items;
        }

        // Order and place (bar or the You menu) come from resources/nav.txt.
        // Inbox sits just before Messages there; Messages stays on the bar: its
        // link is where the unread count and history sync start.
        $definition = NavDefinition::shipped();
        foreach ($items as $index => $item) {
            // Users is main; a personal profile link (members-only mode) belongs in the account menu.
            $isUsers = $item['section'] !== 'profiles' || $item['href'] === '/users/';
            $items[$index]['placement'] = $definition->place($item['section']) === 'bar' && $isUsers ? 'main' : 'menu';
            $items[$index]['_order'] = $definition->position($item['section']) ?? false;
        }
        usort($items, static fn (array $a, array $b): int => ($a['_order'] === false ? PHP_INT_MAX : $a['_order']) <=> ($b['_order'] === false ? PHP_INT_MAX : $b['_order']));
        // Phone tab bar: the first PHONE_TAB_COUNT bar destinations in nav.txt order
        // are fixed tabs (before New post and More); every other bar destination
        // sits in More, the same disclosure as the desktop account menu. Destinations
        // the browser shows or hides after paint (key- or member-only) never take a
        // tab, so the tab bar is final on first paint and the same for every viewer.
        $tabs = 0;
        foreach ($items as $index => $item) {
            unset($items[$index]['_order']);
            if ($item['placement'] !== 'main') {
                continue;
            }
            $fixed = $tabs < self::PHONE_TAB_COUNT && empty($item['member_only']) && empty($item['key_only']);
            $items[$index]['phone'] = $fixed ? 'tab' : 'more';
            $tabs += $fixed ? 1 : 0;
        }

        return $items;
    }

    /** Fixed phone tabs: the first bar destinations in resources/nav.txt order. */
    public const PHONE_TAB_COUNT = 3;

    /**
     * @param array<string, mixed>|null $viewerProfile
     * @return list<array{href:string,label:string,section:string,invite_action?:bool,member_only?:bool,key_only?:bool}>
     */
    private function navItems(?array $viewerProfile): array
    {
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY)
            && ($viewerProfile === null
                || ((int) ($viewerProfile['is_approved'] ?? 0)) !== 1
                || (($viewerProfile['_members_only_access'] ?? true) !== true))
        ) {
            $items = [
                ['href' => '/lobby/', 'label' => 'Lobby', 'section' => 'lobby'],
            ];
            $profileSlug = trim((string) ($viewerProfile['profile_slug'] ?? ''));
            if ($profileSlug !== '') {
                $items[] = [
                    'href' => '/profiles/' . rawurlencode($profileSlug),
                    'label' => 'Profile',
                    'section' => 'profiles',
                ];
            }
            $items[] = ['href' => '/account/key/', 'label' => 'Account', 'section' => 'account'];

            return $items;
        }

        $activeProfile = SiteProfileRegistry::active();
        $isQdbNavigation = PresentationSlotRegistry::resolve($activeProfile, 'navigation') === 'qdb';
        $hideToolsNav = PresentationSlotRegistry::resolve($activeProfile, 'toolsNav') === 'hidden';
        if (PresentationSlotRegistry::resolve($activeProfile, 'navigation') === 'app') {
            return $this->hiddenSectionsRemoved($this->appNavItems(), $hideToolsNav);
        }
        $items = $isQdbNavigation
            ? QdbPresentation::navigation()
            : [
                ['href' => '/threads/', 'label' => 'Board', 'section' => 'board'],
                ['href' => '/recent/', 'label' => 'Recent', 'section' => 'recent'],
                ['href' => '/about/', 'label' => 'About', 'section' => 'about'],
                ['href' => '/users/', 'label' => 'Users', 'section' => 'profiles'],
                ['href' => '/tools/', 'label' => 'Tools', 'section' => 'tools'],
                ['href' => '/account/key/', 'label' => 'Account', 'section' => 'account'],
            ];

        // Calendar follows Recent while event support is on.
        if (!$isQdbNavigation && $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED)) {
            $recentIndex = array_search('recent', array_column($items, 'section'), true);
            array_splice($items, $recentIndex === false ? 1 : $recentIndex + 1, 0, [['href' => '/calendar', 'label' => 'Calendar', 'section' => 'calendar']]);
        }

        // Gallery follows Recent (and Calendar) while the image gallery is on.
        if (!$isQdbNavigation && $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED)) {
            $sections = array_column($items, 'section');
            $after = array_search('calendar', $sections, true);
            $after = $after === false ? array_search('recent', $sections, true) : $after;
            array_splice($items, $after === false ? 1 : $after + 1, 0, [['href' => '/gallery/', 'label' => 'Gallery', 'section' => 'gallery']]);
        }

        // Music follows Gallery (or Calendar, or Recent) on sites with the Music page.
        if (!$isQdbNavigation && SiteProfileRegistry::musicSection()) {
            $sections = array_column($items, 'section');
            $after = false;
            foreach (['gallery', 'calendar', 'recent'] as $section) {
                $after = array_search($section, $sections, true);
                if ($after !== false) break;
            }
            array_splice($items, $after === false ? 1 : $after + 1, 0, [['href' => '/tracks/', 'label' => 'Music', 'section' => 'music']]);
        }

        // Agents (/agent/start/) follows the content destinations while the agent page is on.
        if (!$isQdbNavigation && $this->agentPageEnabled()) {
            $sections = array_column($items, 'section');
            $after = false;
            foreach (['music', 'gallery', 'calendar', 'recent'] as $section) {
                $after = array_search($section, $sections, true);
                if ($after !== false) break;
            }
            array_splice($items, $after === false ? 1 : $after + 1, 0, [['href' => '/agent/start/', 'label' => 'Agents', 'section' => 'agent']]);
        }

        if (!$isQdbNavigation) {
            $items = $this->hiddenSectionsRemoved($items, $hideToolsNav);
        }

        // Unread, Messages and Invite are rendered for every viewer, so shared pages stay
        // identical, and shown before paint: Unread for a browser with a saved key, the
        // others only for one remembered as approved (member_approval.js). The routes
        // still check sign-in and approval.
        if (!$isQdbNavigation && $this->featureFlags->isEnabled(FeatureFlagRegistry::INBOX_ENABLED)) {
            // Shown as Unread; the section key stays 'inbox' so pinned phone tabs keep working.
            $items[] = ['href' => '/unread', 'label' => 'Unread', 'section' => 'inbox', 'key_only' => true];
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED)) {
            $items[] = ['href' => '/messages', 'label' => 'Messages', 'section' => 'messages', 'member_only' => true];
        }

        // Account/Invite are deliberately left out of the qdb profile's nav
        // (operator's call) - both routes remain reachable by direct URL.
        if (!$isQdbNavigation) {
            $items[] = ['href' => '/invites/', 'label' => 'Invite', 'section' => 'invite', 'invite_action' => true, 'member_only' => true];
        }

        return $items;
    }

    /**
     * The app slot's destinations from resources/nav.txt, each kept while its
     * `Needs:` is on. Unread, Messages and Invite are rendered for every viewer,
     * so shared pages stay identical, and shown before paint: Unread for a browser
     * with a saved key, the others only for one remembered as approved
     * (member_approval.js). The routes still check sign-in and approval.
     *
     * @return list<array{href:string,label:string,section:string,invite_action?:bool,member_only?:bool,key_only?:bool}>
     */
    private function appNavItems(): array
    {
        $items = [];
        foreach (NavDefinition::shipped()->items() as $entry) {
            if (!$this->navNeedMet($entry['needs'])) {
                continue;
            }
            $item = ['href' => $entry['href'], 'label' => $entry['label'], 'section' => $entry['section']];
            if ($entry['section'] === 'inbox') {
                $item['key_only'] = true;
            } elseif ($entry['section'] === 'messages') {
                $item['member_only'] = true;
            } elseif ($entry['section'] === 'invite') {
                $item['invite_action'] = true;
                $item['member_only'] = true;
            }
            $items[] = $item;
        }

        return $items;
    }

    private function navNeedMet(?string $need): bool
    {
        return match ($need) {
            null => true,
            'members-only' => false, // only the members-only nav (navItems()) lists these
            'events' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED),
            'gallery' => $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED),
            'music' => SiteProfileRegistry::musicSection(),
            'agents' => $this->agentPageEnabled(),
            'inbox' => $this->featureFlags->isEnabled(FeatureFlagRegistry::INBOX_ENABLED),
            'messages' => $this->featureFlags->isEnabled(FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED),
            'toys' => $this->featureFlags->isEnabled(FeatureFlagRegistry::TOYS_ENABLED) && \ForumRewrite\ActiveToyPacks::packs() !== [],
            default => false,
        };
    }

    /**
     * Sections a site leaves out of the nav (or moves to the footer); their pages
     * still work. Tools stays reachable by direct URL when hidden from the nav.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function hiddenSectionsRemoved(array $items, bool $hideToolsNav): array
    {
        $hidden = SiteProfileRegistry::navHidden();
        if ($hideToolsNav) {
            $hidden[] = 'tools';
        }

        return array_values(array_filter(
            $items,
            static fn (array $item): bool => !in_array($item['section'], $hidden, true),
        ));
    }

    /** @param array<string, mixed>|null $viewerProfile */
    private function isAuthenticatedApprovedViewer(?array $viewerProfile): bool
    {
        return $viewerProfile !== null
            && ((int) ($viewerProfile['is_approved'] ?? 0)) === 1
            && (($viewerProfile['_authenticated_identity'] ?? true) === true);
    }

    /**
     * Renders a single partial with no page/layout wrapper at all - for
     * small HTML fragments returned to client-side JS (e.g. lazy-loaded
     * content), not full pages.
     *
     * @param array<string, mixed> $data
     */
    public function renderFragment(string $partialPath, array $data): string
    {
        return $this->renderFile($partialPath, $data);
    }

    /**
     * Renders a page with no shared site chrome (no nav bar, theme menu, or
     * global status bar) - for pages that intentionally present their own
     * complete, self-contained UI.
     *
     * @param array<string, mixed> $pageData
     * @param string[] $scriptPaths
     * @param string[] $additionalCssPaths
     */
    public function renderStandalonePage(
        string $pageTemplate,
        array $pageData,
        string $title,
        string $bodyClass = '',
        array $scriptPaths = [],
        array $additionalCssPaths = [],
    ): string {
        $content = $this->renderFile('pages/' . $pageTemplate, $pageData);
        array_unshift($scriptPaths, self::FAILURE_DETAILS_SCRIPT_PATH, self::BACKGROUND_REQUEST_SCRIPT_PATH);
        // Visit history first, so it sees the Forte readers' address changes.
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::VISIT_HISTORY_ENABLED)) {
            array_unshift($scriptPaths, '/assets/visit_history.js');
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED)) {
            $scriptPaths = array_merge($scriptPaths, [
                '/assets/media_embed_inline_player.js',
            ]);
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED)) {
            array_unshift($scriptPaths, '/assets/audio_upload.js');
            $scriptPaths[] = '/assets/post_audio_player.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::POST_LOCATION_ENABLED) && array_intersect(['/assets/browser_signing.js', '/assets/lazy_compose_signing.js'], $scriptPaths) !== []) {
            // Post location: "Add location" in the composer's ··· menu (pages with a composer load browser_signing.js, now or on demand).
            $scriptPaths[] = '/assets/post_location_compose.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::COMPOSE_CHOOSE_NAME_ENABLED) && in_array('/assets/browser_signing.js', $scriptPaths, true)) {
            // "Choose a name" opens a Name field in the composer instead of going to Account.
            $scriptPaths[] = '/assets/compose_choose_name.js';
        }
        if ($this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED)) {
            array_unshift($scriptPaths, '/assets/image_prepare.js', '/assets/image_upload.js');
            // Every page that can show an image retries a failed one once.
            $scriptPaths[] = '/assets/image_retry.js';
        }
        $assetScriptPaths = [];
        foreach (array_values(array_unique($scriptPaths)) as $scriptPath) {
            $assetScriptPaths[] = $this->assetPath($scriptPath);
        }
        $assetAdditionalCssPaths = [];
        foreach ($additionalCssPaths as $additionalCssPath) {
            $assetAdditionalCssPaths[] = $this->assetPath($additionalCssPath);
        }

        $profile = SiteProfileRegistry::active();
        $themes = ThemeRegistry::permitted($profile['permittedThemes'], $this->featureFlags);
        $explicitThemeNames = $this->explicitThemeNames($themes);
        $themeModes = [];
        foreach ($themes as $theme) {
            if (in_array($theme['name'], $explicitThemeNames, true)) {
                $themeModes[$theme['name']] = $theme['mode'];
            }
        }

        return $this->renderFile('standalone_layout.php', [
            'title' => $title,
            // Same feed announcement as the main layout (Forte Activity).
            'feedPath' => is_string($pageData['feedPath'] ?? null) ? $pageData['feedPath'] : null,
            'content' => $content,
            'bodyClass' => $bodyClass,
            'scriptPaths' => $assetScriptPaths,
            'siteCssPath' => $this->assetPath('/assets/site.css'),
            'faviconPath' => FaviconRegistry::resolve($profile),
            'touchIconPath' => FaviconRegistry::touchIcon($profile),
            'appName' => BrowserRuntimeProfile::fromProfile($profile)['manifestName'],
            'additionalCssPaths' => $assetAdditionalCssPaths,
            'themeStorageKey' => BrowserRuntimeProfile::fromProfile($profile)['themeStorageKey'],
            'defaultTheme' => $this->defaultThemeName($profile, array_column($themes, 'name')),
            'themeModes' => $themeModes,
            'browserRuntimeAssetPaths' => [
                'openpgpV6' => $this->assetPath('/assets/openpgp.min.js'),
                'openpgpV5' => $this->assetPath('/assets/openpgp.v5.11.3.min.js'),
                'openpgpLoader' => $this->assetPath('/assets/openpgp_loader.js'),
                'browserSigning' => $this->assetPath('/assets/browser_signing.js'),
                'replyContinuation' => $this->assetPath('/assets/reply_continuation.js'),
                // The offline reply page reads the post being answered from the saved snapshot.
                'sqlRuntime' => $this->assetPath('/assets/sql-wasm.js'),
                'sqlRuntimeBinary' => $this->assetPath('/assets/sql-wasm.wasm'),
            ],
        ]);
    }

    /**
     * /agent/ exists when the flag is on and the profile has prompts.
     */
    public function agentPageEnabled(): bool
    {
        return $this->featureFlags->isEnabled(FeatureFlagRegistry::AGENT_PROMPT_ENABLED)
            && \ForumRewrite\ProfilePresentationContent::agentPrompts(SiteProfileRegistry::active(), '') !== [];
    }

    /**
     * This request's origin for copy that names the site, such as the agent
     * prompt. Pages rendered without a request (caches, offline snapshots)
     * get a placeholder that the page's own script replaces before paint.
     */
    public static function requestOrigin(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/D', $host) !== 1) {
            return '{origin}';
        }
        return (\ForumRewrite\Session\ViewerSessionCookie::requestIsHttps($_SERVER) ? 'https://' : 'http://') . $host;
    }

    /**
     * This request's origin for documents with absolute links and no script to
     * fill the placeholder, such as the RSS and iCal feeds. Without a request
     * host (a CLI render) it is http://localhost.
     */
    public static function absoluteOrigin(): string
    {
        $origin = self::requestOrigin();

        return $origin === '{origin}' ? 'http://localhost' : $origin;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $relativePath, array $data): string
    {
        $path = $this->templateRoot . '/' . ltrim($relativePath, '/');
        if (!is_file($path)) {
            throw new RuntimeException('Missing template: ' . $relativePath);
        }
        $data = array_merge([
            'unicodeAuthoredTextEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT),
            'emojiAuthoredTextEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT),
            'pollyannaMessagesEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::POLLYANNA_MESSAGES_ENABLED),
            'imageBackupEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_BACKUP_ENABLED),
            'textBackupEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::TEXT_BACKUP_ENABLED),
            'imageContentEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED),
            'audioContentEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::AUDIO_CONTENT_ENABLED),
            'postLocationEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::POST_LOCATION_ENABLED),
            'eventSupportEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED),
            'eventWhenEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::EVENT_WHEN_ENABLED),
            'calendarFeedEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::CALENDAR_FEED_ENABLED),
            'hashtagSelfTagsEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::HASHTAG_SELF_TAGS_ENABLED),
            // The guest line's "Choose a name" link under every composer, and its body state for stale static pages.
            'composeChooseNameEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::COMPOSE_CHOOSE_NAME_ENABLED),
            'usernameChangesEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::USERNAME_CHANGES_ENABLED),
            'composerPrompt' => SiteProfileRegistry::active()['composerPrompt'],
            'siteDescription' => \ForumRewrite\ProfilePresentationContent::siteDescription(SiteProfileRegistry::active()),
            'agentPageEnabled' => $this->agentPageEnabled(),
            'threeTapsEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::THREE_TAPS_ENABLED),
            // The guestbook thread while /guestbook/ is on; the thread and About pages link to the book.
            // The support campaign while pledges are on; its thread page links to /support/.
            'siteSupportThreadId' => $this->featureFlags->isEnabled(FeatureFlagRegistry::PLEDGES_ENABLED) ? ($this->supportThreadId !== null ? ($this->supportThreadId)() : SiteProfileRegistry::supportThread()) : null,
            'siteGuestbookThreadId' => $this->featureFlags->isEnabled(FeatureFlagRegistry::GUESTBOOK_ENABLED) ? SiteProfileRegistry::guestbookThread() : null,
            'agentPromptOrigin' => self::requestOrigin(),
            'tagLinksEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::TAG_LINKS_ENABLED),
            'tagUnlocksEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::TAG_UNLOCKS_ENABLED),
            'mediaEmbedsEnabled' => $this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED),
            'mediaEmbedFirstLineTitles' => $this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED),
            // The composer's theme choice lists only themes this site offers now.
            'themeFlags' => $this->featureFlags,
        ], $data);
        // Drop tools whose pages are off: Agent Prompts opens /agent/, the
        // usage tools exist only while the "Usage reports" flag is on,
        // Import only while the "Import page" flag is on, History only
        // while the "Visit history" flag is on, and Local development only
        // on the loopback dev server (`./v3 start`).
        $hiddenTools = [];
        if (!$data['agentPageEnabled']) {
            $hiddenTools[] = 'agent-prompts';
        }
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::USAGE_REPORTS_ENABLED)) {
            array_push($hiddenTools, 'usage-log', 'usage-reports');
        }
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED)) {
            $hiddenTools[] = 'import';
        }
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::BACKLOG_ENABLED)) {
            $hiddenTools[] = 'backlog';
        }
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::VISIT_HISTORY_ENABLED)) {
            $hiddenTools[] = 'history';
        }
        if (!\ForumRewrite\Support\LocalDevelopmentImport::enabled($_SERVER)) {
            $hiddenTools[] = 'local';
        }
        if ($hiddenTools !== []) {
            foreach (['toolPages', 'toolNavOptions'] as $toolListKey) {
                if (isset($data[$toolListKey]) && is_array($data[$toolListKey])) {
                    $data[$toolListKey] = array_values(array_filter(
                        $data[$toolListKey],
                        static fn (array $tool): bool => !in_array($tool['key'] ?? '', $hiddenTools, true),
                    ));
                }
            }
        }

        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mediaEmbedsEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED);
        $mediaEmbedsInlinePlayerEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED);
        $tagLinksEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::TAG_LINKS_ENABLED);
        $renderLabels = static fn (array $labels): string => PostHashtags::renderLabels($labels);
        $br = fn (mixed $value): string => $this->mediaEmbedRenderer->render((string) $value, $mediaEmbedsEnabled, $mediaEmbedsInlinePlayerEnabled, $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED), tagLinks: $tagLinksEnabled);
        $hasMediaEmbed = fn (mixed $value): bool => $mediaEmbedsEnabled && $this->mediaEmbedRenderer->hasEmbeds((string) $value);
        $postMarkdownEnabled = $this->featureFlags->isEnabled(FeatureFlagRegistry::POST_MARKDOWN_ENABLED);
        // A post renders as Markdown only when its record says so and the site has not switched it off.
        $isMarkdownPost = static fn (array $record, string $formatKey = 'body_format'): bool => $postMarkdownEnabled
            && ($record[$formatKey] ?? null) === 'markdown';
        // Previews, quotes and titles never render markup; Markdown posts lose it, plain posts pass through.
        $plainText = static fn (array $record, string $text, string $formatKey = 'body_format'): string => \ForumRewrite\Support\PostText::plainPreview($text, isset($record[$formatKey]) ? (string) $record[$formatKey] : null);
        $renderPostBody = fn (array $record, ?string $body = null, string $formatKey = 'body_format'): string => $this->mediaEmbedRenderer->render(
            $body ?? (string) ($record['body'] ?? ''),
            $mediaEmbedsEnabled,
            $mediaEmbedsInlinePlayerEnabled,
            $this->featureFlags->isEnabled(FeatureFlagRegistry::IMAGE_CONTENT_ENABLED),
            $isMarkdownPost($record, $formatKey),
            $tagLinksEnabled,
        );
        $friendlyTimestamp = fn (?string $timestamp): string => $this->formatFriendlyTimestamp($timestamp);
        $timestamp = fn (?string $timestamp): string => $this->renderTimestampHtml($timestamp, $e);
        $relativeTimestamp = fn (?string $timestamp): string => $this->renderRelativeTimestampHtml($timestamp, $e);
        $shortDate = fn (?string $timestamp): string => $this->renderShortDateHtml($timestamp, $e);
        $shortenProfileSlug = static fn (string $slug): string => strlen($slug) > 17 ? substr($slug, 0, 17) . '...' : $slug;
        $author = fn (array $record): string => $this->renderAuthorHtml($record, $e);
        $forteAuthor = fn (array $record): string => $this->renderAuthorHtml($record, $e, true);
        $authorWithoutChip = fn (array $record): string => $this->renderAuthorHtml($record, $e, false, false);
        $contentMeta = fn (array $record, string $timeField = 'created_at', string $timeLabel = 'Posted'): string => $this->renderContentMeta($record, $timeField, $timeLabel, $e);
        $rowMeta = fn (array $record, string $timeField = 'created_at', bool $withAuthor = true): string => $this->renderRowMeta($record, $timeField, $e, $withAuthor);
        $forteContentMeta = fn (array $record, string $timeField = 'created_at', string $timeLabel = 'Posted'): string => $this->renderContentMeta($record, $timeField, $timeLabel, $e, true);
        $timeMeta = fn (string $label, ?string $timestamp): string => $this->renderTimeMeta($label, $timestamp, $e);
        $heat = fn (?string $timestamp, int $replyCount = 0): int => $this->heatLevel($timestamp, $replyCount);
        $threadTitle = static fn (array $thread): string => ($thread['retracted_at'] ?? null) !== null
            ? RetractedPostNotice::TITLE
            : ThreadTitle::displayTitle(
            (string) ($thread['subject'] ?? ''),
            \ForumRewrite\Support\PostText::plainPreview((string) ($thread['body_preview'] ?? $thread['body'] ?? ''), $thread['body_format'] ?? null),
            (string) ($thread['root_post_id'] ?? $thread['thread_id'] ?? $thread['post_id'] ?? ''),
            80,
            $mediaEmbedsEnabled
        );
        $partial = fn (string $partialPath, array $partialData = []): string => $this->renderFile(
            $partialPath,
            array_merge($data, $partialData)
        );
        $indent = static function (string $html, int $levels = 1, string $unit = '  '): string {
            if (strlen($html) > self::MAX_INDENTED_HTML_BYTES
                || substr_count($html, "\n") > self::MAX_INDENTED_HTML_LINES
            ) {
                return $html;
            }

            $prefix = str_repeat($unit, max(0, $levels));
            $lines = explode("\n", $html);
            $protectedTags = ['pre', 'textarea', 'script', 'style'];
            $protectedDepth = 0;

            foreach ($lines as $index => $line) {
                if ($line !== '' && $protectedDepth === 0) {
                    $lines[$index] = $prefix . $line;
                }

                $trimmed = ltrim($line);
                if ($trimmed !== '') {
                    foreach ($protectedTags as $tag) {
                        if (preg_match('/^<\s*' . $tag . '\b/i', $trimmed) === 1) {
                            $protectedDepth++;
                            break;
                        }
                    }
                }

                if ($trimmed !== '') {
                    foreach ($protectedTags as $tag) {
                        if (preg_match('/<\/\s*' . $tag . '\s*>\s*$/i', $trimmed) === 1) {
                            $protectedDepth = max(0, $protectedDepth - 1);
                            break;
                        }
                    }
                }

                if ($line === '') {
                    continue;
                }
            }

            return implode("\n", $lines);
        };

        extract($data, EXTR_SKIP);

        ob_start();
        require $path;

        return (string) ob_get_clean();
    }

    /**
     * @param callable(mixed): string $escape
     */
    private function renderAuthorHtml(array $record, callable $escape, bool $forteTarget = false, bool $withPendingChip = true): string
    {
        $authorLabel = trim((string) ($record['author_label'] ?? ''));
        if ($authorLabel === '') {
            $authorLabel = 'guest';
        }

        // A ported post's label is "name on Site" (set by the read model); the site links to the original.
        $portedFrom = (string) ($record['ported_from'] ?? '');
        $site = $portedFrom !== '' ? \ForumRewrite\Canonical\PortedSource::siteLabel($portedFrom) : null;
        if ($site !== null && str_ends_with($authorLabel, ' on ' . $site)) {
            $name = substr($authorLabel, 0, -strlen(' on ' . $site));
            return '<span class="ported-author">' . $escape($name) . ' on <a href="' . $escape($portedFrom) . '" rel="nofollow noopener">' . $escape($site) . '</a></span>';
        }

        if (((int) ($record['attribution_counted'] ?? 1)) === 0) {
            return $escape($authorLabel) . ' <span class="meta">(unsigned)</span>';
        }

        $authorProfileSlug = trim((string) ($record['author_profile_slug'] ?? ''));
        $authorUsernameToken = trim((string) ($record['author_username_token'] ?? ''));
        $authorIsApproved = ((int) ($record['author_is_approved'] ?? 0)) === 1;

        if ($authorProfileSlug === '') {
            return $escape($authorLabel);
        }

        $profilesBase = $forteTarget ? '/forte/profiles/' : '/profiles/';
        $userBase = $forteTarget ? '/forte/user/' : '/user/';
        $summaryAttrs = $forteTarget ? ' data-forte-author-link data-profile-slug="' . $escape($authorProfileSlug) . '"' : '';

        if ($authorIsApproved && $authorUsernameToken !== '') {
            return '<a href="' . $userBase . $escape($authorUsernameToken) . '"' . $summaryAttrs . '>' . $escape($authorLabel) . '</a>';
        }

        $link = '<a href="' . $profilesBase . $escape($authorProfileSlug) . '"' . $summaryAttrs . '>' . $escape($authorLabel) . '</a>';

        return $withPendingChip ? $link . ' ' . $this->renderPendingChipHtml($record, $escape) : $link;
    }

    /** Whether a record's author is a signed key that is not yet approved (shows the Pending chip). */
    private function authorIsPending(array $record): bool
    {
        return ((int) ($record['attribution_counted'] ?? 1)) !== 0
            && (string) ($record['ported_from'] ?? '') === ''
            && trim((string) ($record['author_profile_slug'] ?? '')) !== ''
            && !(((int) ($record['author_is_approved'] ?? 0)) === 1 && trim((string) ($record['author_username_token'] ?? '')) !== '');
    }

    /**
     * The "Pending" chip for an unapproved author. With PENDING_CHIP_APPROVAL_ENABLED it
     * opens an in-page summary with Approve (pending_user_summary.js); without script it
     * is a plain link to the profile, which has Approve too.
     *
     * @param callable(mixed): string $escape
     */
    private function renderPendingChipHtml(array $record, callable $escape): string
    {
        $chip = '<span class="chip chip--pending">Pending</span>';
        if (!$this->featureFlags->isEnabled(FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED)) {
            return $chip;
        }

        $profileSlug = trim((string) ($record['author_profile_slug'] ?? ''));
        $authorLabel = trim((string) ($record['author_label'] ?? ''));

        return '<a class="pending-chip" href="/profiles/' . $escape($profileSlug) . '" data-pending-profile="' . $escape($profileSlug) . '" data-pending-username="' . $escape($authorLabel) . '">' . $chip . '</a>';
    }

    /** A ported post's byline shows when it was written on its source site, not when it was ported. */
    private function portedTime(array $record): ?string
    {
        $at = (string) ($record['ported_created_at'] ?? '');
        return $at !== '' && (string) ($record['ported_from'] ?? '') !== '' ? $at : null;
    }

    /**
     * @param callable(mixed): string $escape
     */
    private function renderContentMeta(array $record, string $timeField, string $timeLabel, callable $escape, bool $forteTarget = false): string
    {
        $authorHtml = $this->renderAuthorHtml($record, $escape, $forteTarget);
        $timestampHtml = $this->renderTimestampHtml((string) ($this->portedTime($record) ?? $record[$timeField] ?? ''), $escape);
        $prefix = trim($timeLabel);

        if ($timestampHtml !== '') {
            return ($prefix !== '' ? $prefix . ' ' : '') . 'by ' . $authorHtml . ' on ' . $timestampHtml;
        }

        return ($prefix !== '' ? $prefix . ' ' : '') . 'by ' . $authorHtml;
    }

    /**
     * Compact list metadata: "author · Oct 6", with a "Pending" chip for an
     * unapproved author and the full UTC timestamp as the date's tooltip.
     *
     * @param callable(mixed): string $escape
     */
    /** Without the author, for a byline whose row already names them (a pledge row). */
    private function renderRowMeta(array $record, string $timeField, callable $escape, bool $withAuthor = true): string
    {
        $authorHtml = $this->renderAuthorHtml($record, $escape, false, false);
        $parts = $withAuthor ? [$authorHtml] : [];
        $dateHtml = $this->renderShortDateHtml((string) ($this->portedTime($record) ?? $record[$timeField] ?? ''), $escape);
        if ($dateHtml !== '') {
            $parts[] = $dateHtml;
        }

        if (!$this->authorIsPending($record)) {
            return implode(' · ', $parts);
        }

        return implode(' · ', $parts) . ' ' . $this->renderPendingChipHtml($record, $escape);
    }

    /**
     * The list rows' date: "Mar 3" this year, "Mar 3, 2024" otherwise, with the
     * precise time in the title. Fixed text, so static pages do not go stale the
     * way a relative "3 days ago" would.
     *
     * @param callable(mixed): string $escape
     */
    private function renderShortDateHtml(?string $timestamp, callable $escape): string
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return '';
        }
        try {
            $date = (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return $escape($value);
        }
        $short = $date->format($date->format('Y') === gmdate('Y') ? 'M j' : 'M j, Y');

        return '<time datetime="' . $escape($value) . '" title="' . $escape($this->formatFriendlyTimestamp($value)) . '">' . $escape($short) . '</time>';
    }

    /**
     * @param callable(mixed): string $escape
     */
    private function renderTimeMeta(string $label, ?string $timestamp, callable $escape): string
    {
        $timestampHtml = $this->renderTimestampHtml($timestamp, $escape);

        return $timestampHtml !== '' ? $label . ' ' . $timestampHtml : $label;
    }

    /**
     * Buckets a timestamp's age into a 1 (coldest) to 8 (hottest) heat level,
     * then lets reply volume push the level up to two bands hotter (capped).
     * Rendered as data-heat on content cards so themes can color by activity.
     */
    private function heatLevel(?string $timestamp, int $replyCount = 0): int
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return 1;
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return 1;
        }

        $ageSeconds = max(0, time() - $date->getTimestamp());
        $buckets = [
            [8, 3600],           // within the hour
            [7, 6 * 3600],       // within 6 hours
            [6, 24 * 3600],      // within a day
            [5, 3 * 86400],      // within 3 days
            [4, 7 * 86400],      // within a week
            [3, 30 * 86400],     // within a month
            [2, 90 * 86400],     // within a quarter
        ];
        $level = 1;
        foreach ($buckets as [$bucketLevel, $maxAgeSeconds]) {
            if ($ageSeconds <= $maxAgeSeconds) {
                $level = $bucketLevel;
                break;
            }
        }

        if ($replyCount >= 10) {
            $level += 2;
        } elseif ($replyCount >= 3) {
            $level += 1;
        }

        return min(8, $level);
    }

    private function formatFriendlyTimestamp(?string $timestamp): string
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return '';
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return $value;
        }

        $utc = new \DateTimeZone('UTC');
        $date = $date->setTimezone($utc);

        return $date->format('M j, Y \a\t H:i \U\T\C');
    }

    /**
     * @param callable(mixed): string $escape
     */
    private function renderTimestampHtml(?string $timestamp, callable $escape): string
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return '';
        }

        return '<time datetime="' . $escape($value) . '">' . $escape($this->formatFriendlyTimestamp($value)) . '</time>';
    }

    /**
     * A short, human-scale rendering of a timestamp ("3 hours ago", "5 days
     * ago"), falling back to a bare date ("Sep 20, 2026") past a week old
     * since "19 days ago" reads worse than the date itself. Distinct from
     * `formatFriendlyTimestamp()` above (misleadingly named - it's actually
     * the full "M j, Y at H:i UTC" form `renderTimestampHtml()`/`$timestamp`
     * already use everywhere) so this stays additive and opt-in rather than
     * changing what every existing `$timestamp` call site renders.
     */
    private function formatRelativeTimestamp(?string $timestamp): string
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return '';
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return $value;
        }

        $ageSeconds = max(0, time() - $date->getTimestamp());

        if ($ageSeconds < 60) {
            return 'just now';
        }
        if ($ageSeconds < 3600) {
            $minutes = intdiv($ageSeconds, 60);
            return $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' ago';
        }
        if ($ageSeconds < 86400) {
            $hours = intdiv($ageSeconds, 3600);
            return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
        }
        if ($ageSeconds < 7 * 86400) {
            $days = intdiv($ageSeconds, 86400);
            return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('M j, Y');
    }

    /**
     * Reusable "friendly date" rendering: the short relative text is what's
     * visible, the precise `formatFriendlyTimestamp()` form lives in the
     * native `title` attribute as a hover tooltip - no JS needed for that
     * part, browsers do it for free on any element with `title`.
     *
     * @param callable(mixed): string $escape
     */
    private function renderRelativeTimestampHtml(?string $timestamp, callable $escape): string
    {
        $value = trim((string) $timestamp);
        if ($value === '') {
            return '';
        }

        return '<time datetime="' . $escape($value) . '" title="' . $escape($this->formatFriendlyTimestamp($value)) . '">'
            . $escape($this->formatRelativeTimestamp($value)) . '</time>';
    }

    public function assetPath(string $path): string
    {
        return AssetFingerprint::fingerprintedPath(dirname($this->templateRoot) . '/public', $path);
    }

    /** Where the layer switch links send the visitor back to: this page's path (no query, so pages stay cacheable). */
    private function layerReturnPath(): string
    {
        return LayerSetting::safeReturnPath(
            $this->requestPath !== null ? (string) (parse_url((string) ($this->requestPath)(), PHP_URL_PATH) ?: '/') : '/',
        );
    }
}
