<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;
use ForumRewrite\View\ThemeRegistry;

final class SiteProfileRegistry
{
    /** Days a calendar week can start on: calendarWeekStart, a pack's Calendar-Week-Start, and the Preferences choice. */
    public const CALENDAR_WEEK_STARTS = ['sunday', 'monday'];

    private const DEFAULT_SITE_ID = 'plain';

    /** @var null|array<string, array<string, mixed>> */
    private static ?array $profilesForTesting = null;

    /** Why the configured site pack's profile was refused after the pack itself loaded. */
    private static ?string $packProfileError = null;

    /**
     * Every profile: the built-in ones plus the active site pack's (FORUM_SITE_PACK),
     * when one is configured and loads. A test's replacement profiles leave the pack out.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $profiles = self::builtIn();
        $pack = self::$profilesForTesting === null ? ActiveSitePack::pack() : null;
        if ($pack === null) {
            return $profiles;
        }
        $packProfile = $pack->profile();
        try {
            self::validate([self::DEFAULT_SITE_ID => $profiles[self::DEFAULT_SITE_ID], $packProfile['name'] => $packProfile]);
        } catch (\RuntimeException $error) {
            self::$packProfileError = 'Site pack ' . $pack->path() . ': ' . $error->getMessage();
            return $profiles;
        }
        self::$packProfileError = null;
        $profiles[$packProfile['name']] = $packProfile;

        return $profiles;
    }

    /**
     * Why FORUM_SITE_PACK is set but the site shows plain, or null when the pack is in
     * use or none is set. Kept for ./v3 status and Tools; never swallowed.
     */
    public static function packError(): ?string
    {
        if (self::$profilesForTesting !== null || ActiveSitePack::path() === null) {
            return null;
        }
        self::all();

        return ActiveSitePack::error() ?? self::$packProfileError;
    }

    /**
     * The profiles v3 ships (or a test's replacements), without a site pack's.
     *
     * @return array<string, array{name: string, displayName: string, defaultTheme: string, permittedThemes: list<string>, browserNamespace: string, editorialContentKey: string, enabledExperienceKeys: list<string>, composerPrompt: string, appName?: string, calendarTimeZone?: string, calendarWeekStart?: string}>
     */
    public static function builtIn(): array
    {
        $profiles = self::$profilesForTesting ?? [
            // The default: an unbranded v3 board, used when FORUM_SITE_ID names no profile.
            'plain' => [
                'name' => 'plain',
                'displayName' => 'plain',
                'defaultTheme' => 'auto',
                'permittedThemes' => ['auto', 'light', 'dark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'bubblegum', 'spearmint', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'zalgo', 'vaporgeist', 'gloss', 'glossdark', 'engagify', 'ochre'],
                'browserNamespace' => 'plain',
                'editorialContentKey' => 'plain',
                'enabledExperienceKeys' => ['forum'],
                'composerPrompt' => 'Start a thread...',
                'presentationSlots' => ['navigation' => 'app', 'boardCard' => 'list', 'compose' => 'thread', 'about' => 'short', 'editorial' => 'plain', 'brandedStylesheet' => 'site'],
            ],
            'zenmemes' => [
                'name' => 'zenmemes',
                'displayName' => 'zenmemes',
                // The installed app's name on a home screen (BrowserRuntimeProfile); defaults to displayName.
                'appName' => 'ZenMemes',
                'calendarTimeZone' => 'America/New_York',
                'calendarWeekStart' => 'monday',
                'defaultTheme' => 'auto',
                // What Auto/System shows for a light or dark device setting.
                'autoThemes' => ['light' => 'gloss', 'dark' => 'glossdark'],
                'permittedThemes' => ['auto', 'light', 'dark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'bubblegum', 'spearmint', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'zalgo', 'vaporgeist', 'gloss', 'glossdark', 'engagify', 'ochre', 'underground', 'undergrounddark'],
                'browserNamespace' => 'zenmemes',
                'editorialContentKey' => 'zenmemes',
                'enabledExperienceKeys' => ['forum'],
                'composerPrompt' => 'Start a thread...',
                // Page themes: a page path and the theme it shows by default.
                'pageThemes' => [
                    // "Our cookie notice (there isn't one)"
                    '/threads/thread-20261102152258-25e82c97' => 'engagify',
                ],
                // The thread whose top-level replies /guestbook/ shows as a book; null until it exists.
                'guestbookThread' => null,
                // The pledge campaign /support/ draws as a wall of squares; null until it exists.
                'supportThread' => null,
                // Agent trouble reports (ReportThread); an operator's #agent-reports tag overrides it.
                'reportThread' => 'thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e',
                // The thread whose replies carry backlog claims (`claim:` lines); null until it exists, and then the backlog shows no holders.
                'backlogClaimsThread' => null,
                // Threads an approved member tagged with every one of these open the board as Zen memes.
                'zenStripTags' => ['zen', 'meme'],
                // The home page (/) shows the newest discovery when the discoveries flag is on; the board stays at /threads/.
                'homePage' => 'discoveries',
                // Threads an approved member tagged with every one of these are discoveries.
                'discoveryTags' => ['discovery'],
                // The feature tour at /assets/tour/ (resources/tour.txt); off when absent.
                'tour' => true,
                'presentationSlots' => ['navigation' => 'app', 'boardCard' => 'list', 'compose' => 'thread', 'about' => 'default', 'editorial' => 'zenmemes', 'brandedStylesheet' => 'site', 'favicon' => 'zenmemes'],
            ],
            'chouse' => [
                'name' => 'chouse',
                'displayName' => 'chouse',
                'defaultTheme' => 'chouse',
                'permittedThemes' => ['auto', 'light', 'dark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'bubblegum', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'zalgo', 'vaporgeist', 'chouse'],
                'browserNamespace' => 'chouse',
                'editorialContentKey' => 'chouse',
                'enabledExperienceKeys' => ['forum'],
                'composerPrompt' => 'Start a thread...',
                'presentationSlots' => ['navigation' => 'forum', 'boardCard' => 'thread', 'compose' => 'thread', 'about' => 'chouse', 'editorial' => 'boston', 'brandedStylesheet' => 'chouse', 'favicon' => 'chouse'],
            ],
            'qdb' => [
                'name' => 'qdb',
                'displayName' => 'qdb',
                'appName' => 'QDB',
                'defaultTheme' => 'qdb',
                'permittedThemes' => ['auto', 'light', 'dark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'bubblegum', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'zalgo', 'vaporgeist', 'qdb'],
                'browserNamespace' => 'qdb',
                'editorialContentKey' => 'qdb',
                'enabledExperienceKeys' => ['qdb'],
                'composerPrompt' => 'Submit a quote...',
                'presentationSlots' => ['navigation' => 'qdb', 'boardCard' => 'quote', 'compose' => 'qdb', 'about' => 'default', 'editorial' => 'qdb', 'brandedStylesheet' => 'qdb', 'favicon' => 'qdb'],
            ],
            'mitrapclub' => [
                'name' => 'mitrapclub',
                'displayName' => 'MIT Rap Club',
                'defaultTheme' => 'underground',
                'permittedThemes' => ['auto', 'light', 'dark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'bubblegum', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'zalgo', 'vaporgeist', 'mitrapclub', 'underground', 'undergrounddark'],
                // The round theme button only switches Underground light and dark; the menu has the rest.
                'cycleThemes' => ['underground', 'undergrounddark'],
                'browserNamespace' => 'mitrapclub',
                'editorialContentKey' => 'mitrapclub',
                'enabledExperienceKeys' => ['forum'],
                'composerPrompt' => 'Drop a verse, a cypher clip, or an announcement...',
                // No /start/ page or Getting started links on this site.
                'gettingStarted' => false,
                // The home page (/) shows Gallery; the board stays at /threads/.
                'homePage' => 'gallery',
                // The header reads mitrapclub.com, and Underground stacks what RAP stands for in
                // the middle of it on the home page (SiteWordmark). About, invitations and the
                // calendar keep displayName.
                'wordmark' => ['mit', 'rap', 'club', '.com'],
                'wordmarkExpansions' => true,
                // The browser title of the home page and the board.
                'homeTitle' => 'mitrapclub.com',
                // A Music page (/tracks/) where people share tracks, tagged #music.
                'musicSection' => true,
                // The club meets in Cambridge: calendar days and the Music slides' "since" date are Eastern days.
                'calendarTimeZone' => 'America/New_York',
                'presentationSlots' => ['navigation' => 'forum', 'boardCard' => 'thread', 'compose' => 'thread', 'about' => 'short', 'editorial' => 'mitrapclub', 'brandedStylesheet' => 'underground', 'toolsNav' => 'hidden', 'favicon' => 'mitrapclub'],
            ],
            'jetlag' => [
                'name' => 'jetlag',
                'displayName' => 'JetLAG HQ',
                'appName' => 'JetLAG HQ',
                // Follows the device (JetLAG by day, JetLAG Night in dark mode); no theme picker.
                'defaultTheme' => 'auto',
                'permittedThemes' => ['auto', 'jetlag', 'jetlagnight'],
                'themeMenu' => false,
                // Recent and Agents leave the nav; About moves to a link at the bottom of every page.
                'navHidden' => ['recent', 'agent'],
                'navFooter' => ['about'],
                // Auto/System follows the device into the festival's day and night looks.
                'autoThemes' => ['light' => 'jetlag', 'dark' => 'jetlagnight'],
                'browserNamespace' => 'jetlag',
                'editorialContentKey' => 'jetlag',
                'enabledExperienceKeys' => ['forum'],
                'composerPrompt' => 'Start a thread...',
                // No /start/ page or Getting started links on this site.
                'gettingStarted' => false,
                // A small new site: the board opens on every thread, newest first, with no
                // view, sort or Tags links, no View query footer, and the composer after the list.
                'boardDefaultView' => 'all',
                'boardControls' => false,
                'listingQuery' => false,
                'composerPosition' => 'bottom',
                // Board cards show each thread's whole first post, not a one-line preview.
                'boardFullText' => true,
                // Invite links from Generate invite work for 25 people and last a year.
                'inviteMaxRedemptions' => 25,
                'inviteDays' => 360,
                // The festival is in Fort Ann, NY: calendar days are Eastern days.
                'calendarTimeZone' => 'America/New_York',
                'presentationSlots' => ['navigation' => 'forum', 'boardCard' => 'thread', 'compose' => 'thread', 'about' => 'short', 'editorial' => 'jetlag', 'brandedStylesheet' => 'jetlag', 'toolsNav' => 'hidden', 'favicon' => 'jetlag'],
            ],
        ];

        self::validate($profiles);

        return $profiles;
    }

    /**
     * @internal Test hook: replaces the loaded profiles; null restores the real ones.
     * @param null|array<string, array<string, mixed>> $profiles
     */
    public static function setProfilesForTesting(?array $profiles): void
    {
        if ($profiles !== null) {
            self::validate($profiles);
        }

        self::$profilesForTesting = $profiles;
    }

    /**
     * @return array{name: string, displayName: string, defaultTheme: string, permittedThemes: list<string>, browserNamespace: string, editorialContentKey: string, enabledExperienceKeys: list<string>, composerPrompt: string, appName?: string, calendarTimeZone?: string, calendarWeekStart?: string}
     */
    public static function active(): array
    {
        $profiles = self::all();
        // A configured site pack is the site; if it doesn't load, the site is plain and packError() says why.
        if (self::$profilesForTesting === null && ActiveSitePack::path() !== null) {
            $pack = ActiveSitePack::pack();
            $packId = $pack !== null ? (string) $pack->profile()['name'] : null;

            return $packId !== null && isset($profiles[$packId]) ? $profiles[$packId] : $profiles[self::DEFAULT_SITE_ID];
        }
        $siteId = \ForumRewrite\Support\DeploymentSettings::value('FORUM_SITE_ID');
        if ($siteId !== null && !isset($profiles[$siteId])
            && str_starts_with(\ForumRewrite\Support\DeploymentSettings::source('FORUM_SITE_ID'), 'private file')) {
            // A deliberate file setting must not silently become another site.
            throw new \RuntimeException('Unknown FORUM_SITE_ID "' . $siteId . '" in '
                . substr(\ForumRewrite\Support\DeploymentSettings::source('FORUM_SITE_ID'), strlen('private file ')) . '; known profiles: '
                . implode(', ', array_keys($profiles)) . '.');
        }

        if ($siteId === null || !isset($profiles[$siteId])) {
            $siteId = self::DEFAULT_SITE_ID;
        }

        return $profiles[$siteId];
    }

    /**
     * @param array<string, array<string, mixed>> $profiles
     */
    /**
     * The form of a request path that page themes are keyed by: no query and
     * no trailing slash, except for the root.
     */
    public static function pageThemePath(string $path): string
    {
        $path = (string) (parse_url($path, PHP_URL_PATH) ?: '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public static function calendarTimeZone(): ?\DateTimeZone
    {
        $zone = self::active()['calendarTimeZone'] ?? null;

        return $zone === null ? null : new \DateTimeZone($zone);
    }

    /** The day calendar weeks start on for the active site, 'sunday' (the default) or 'monday'. A viewer's own choice in Preferences wins in their browser. */
    public static function calendarWeekStart(): string
    {
        return self::active()['calendarWeekStart'] ?? 'sunday';
    }

    /** The active site's backlog claims thread ID, or null when the site has none. */
    public static function backlogClaimsThread(): ?string
    {
        $threadId = self::active()['backlogClaimsThread'] ?? null;

        return is_string($threadId) && $threadId !== '' ? $threadId : null;
    }

    /** Whether the active site offers the feature tour (/assets/tour/, Tools → Operations, ./v3 tour); default no. */
    public static function tour(): bool
    {
        return (self::active()['tour'] ?? false) === true;
    }

    /** Whether the active site offers the /start/ page and its Getting started links (default yes). */
    public static function gettingStarted(): bool
    {
        return (self::active()['gettingStarted'] ?? true) !== false;
    }

    /** The board view a URL without ?view= shows: 'liked' (default; All when nothing is liked yet) or 'all'. */
    public static function boardDefaultView(): string
    {
        return (self::active()['boardDefaultView'] ?? 'liked') === 'all' ? 'all' : 'liked';
    }

    /** Whether the board shows its view, sort and Tags links (default yes). The URLs work either way. */
    public static function boardControls(): bool
    {
        return (self::active()['boardControls'] ?? true) !== false;
    }

    /** Whether the board shows its View query footer (default yes). */
    public static function listingQuery(): bool
    {
        return (self::active()['listingQuery'] ?? true) !== false;
    }

    /** Where the board's Start a thread composer sits: 'top' (default, above the threads) or 'bottom' (after them). */
    public static function composerPosition(): string
    {
        return (self::active()['composerPosition'] ?? 'top') === 'bottom' ? 'bottom' : 'top';
    }

    /** How many people one link from Generate invite admits (default 1; the record format allows up to 1000). */
    public static function inviteMaxRedemptions(): int
    {
        return (int) (self::active()['inviteMaxRedemptions'] ?? 1);
    }

    /** How many days a link from Generate invite stays valid (default 30). */
    public static function inviteDays(): int
    {
        return (int) (self::active()['inviteDays'] ?? 30);
    }

    /** Whether board cards show each thread's whole first post instead of a one-line preview (default no). */
    public static function boardFullText(): bool
    {
        return (self::active()['boardFullText'] ?? false) === true;
    }

    /** Whether the header shows the theme picker: the site's own setting (default yes) and the flag. Preferences still lists the permitted themes. */
    public static function themeMenu(FeatureFlagEvaluator $featureFlags): bool
    {
        return (self::active()['themeMenu'] ?? true) !== false
            && $featureFlags->isEnabled(FeatureFlagRegistry::THEME_MENU_ENABLED);
    }

    /** @return list<string> Nav sections the active site leaves out of the nav (their pages still work). */
    public static function navHidden(): array
    {
        return array_values(array_merge(self::active()['navHidden'] ?? [], self::navFooter()));
    }

    /** @return list<string> Nav sections the active site shows as a link at the bottom of every page instead. */
    public static function navFooter(): array
    {
        return array_values(self::active()['navFooter'] ?? []);
    }

    /** The browser title for the active site's home page and board, or null to keep each page's own. */
    public static function homeTitle(): ?string
    {
        return self::active()['homeTitle'] ?? null;
    }

    /** Whether this site has the Music page (/tracks/): shared tracks tagged #music and a share box. */
    public static function musicSection(): bool
    {
        return (self::active()['musicSection'] ?? false) === true;
    }

    /** What the active site's home page (/) shows: 'board' (default), 'gallery' or 'discoveries'. */
    public static function homePage(): string
    {
        return (string) (self::active()['homePage'] ?? 'board');
    }

    /** The active site's guestbook thread ID, or null when the site has none. */
    public static function guestbookThread(): ?string
    {
        $threadId = self::active()['guestbookThread'] ?? null;

        return is_string($threadId) && $threadId !== '' ? $threadId : null;
    }

    /** The active site's support campaign thread ID, or null when the site has none. */
    public static function supportThread(): ?string
    {
        $threadId = self::active()['supportThread'] ?? null;

        return is_string($threadId) && $threadId !== '' ? $threadId : null;
    }

    /** The active site's agent trouble-report thread ID, or null when the site has none. */
    public static function reportThread(): ?string
    {
        $threadId = self::active()['reportThread'] ?? null;

        return is_string($threadId) && $threadId !== '' ? $threadId : null;
    }

    /**
     * The tags a thread needs, all of them, to open the board in the Zen strip; empty when the
     * active site has no strip.
     *
     * @return list<string>
     */
    public static function zenStripTags(): array
    {
        $tags = self::active()['zenStripTags'] ?? [];

        return is_array($tags) ? array_values($tags) : [];
    }

    /**
     * The tags a thread needs, all of them, to be a discovery; empty when the active site has none.
     *
     * @return list<string>
     */
    public static function discoveryTags(): array
    {
        $tags = self::active()['discoveryTags'] ?? [];

        return is_array($tags) ? array_values($tags) : [];
    }

    /** The page theme for a request path on the active site, or null. */
    public static function pageThemeFor(string $path): ?string
    {
        return self::active()['pageThemes'][self::pageThemePath($path)] ?? null;
    }

    /**
     * The explicit themes Auto/System resolves to for a light and a dark
     * device setting. Profiles without autoThemes use Light and Dark.
     *
     * @param array<string, mixed> $profile
     * @return array{light: string, dark: string}
     */
    public static function autoThemes(array $profile): array
    {
        return ($profile['autoThemes'] ?? []) + ['light' => 'light', 'dark' => 'dark'];
    }

    /**
     * Keeps the theme cycle button to the profile's cycleThemes by marking the
     * rest 'cycle' => false; they stay in the menu. Profiles without
     * cycleThemes cycle through every theme.
     *
     * @param array<string, mixed> $profile
     * @param list<array{name: string, label: string, mode: string, cycle?: bool}> $themes
     * @return list<array{name: string, label: string, mode: string, cycle?: bool}>
     */
    public static function limitThemeCycle(array $profile, array $themes): array
    {
        if (!isset($profile['cycleThemes'])) {
            return $themes;
        }

        return array_map(
            static fn (array $theme): array => in_array($theme['name'], $profile['cycleThemes'], true) ? $theme : ['cycle' => false] + $theme,
            $themes,
        );
    }

    public static function validate(array $profiles): void
    {
        if (!isset($profiles[self::DEFAULT_SITE_ID])) {
            throw new \RuntimeException('Site profiles must include the plain fallback.');
        }

        $browserNamespaces = [];
        foreach ($profiles as $siteId => $profile) {
            if (!self::isBrowserSafeIdentifier($siteId)) {
                throw new \RuntimeException("Site profile ID is not browser-safe: {$siteId}");
            }

            foreach (['name', 'displayName', 'defaultTheme', 'browserNamespace', 'editorialContentKey', 'composerPrompt'] as $field) {
                if (!isset($profile[$field]) || !is_string($profile[$field]) || $profile[$field] === '') {
                    throw new \RuntimeException("Site profile {$siteId} requires a non-empty {$field}.");
                }
            }

            if (array_key_exists('appName', $profile) && (!is_string($profile['appName']) || trim($profile['appName']) === '')) {
                throw new \RuntimeException("Site profile {$siteId} has an empty appName.");
            }

            if (array_key_exists('homeTitle', $profile) && (!is_string($profile['homeTitle']) || trim($profile['homeTitle']) === '')) {
                throw new \RuntimeException("Site profile {$siteId} has an empty homeTitle.");
            }
            if (array_key_exists('wordmark', $profile)
                && (!is_array($profile['wordmark']) || !array_is_list($profile['wordmark']) || count(array_filter($profile['wordmark'], static fn (mixed $part): bool => is_string($part) && $part !== '')) !== 4 || count($profile['wordmark']) !== 4)) {
                throw new \RuntimeException("Site profile {$siteId} wordmark must be four non-empty parts.");
            }

            if (array_key_exists('calendarWeekStart', $profile) && !in_array($profile['calendarWeekStart'], self::CALENDAR_WEEK_STARTS, true)) {
                throw new \RuntimeException("Site profile {$siteId} calendarWeekStart must be sunday or monday.");
            }

            foreach (['permittedThemes', 'enabledExperienceKeys'] as $field) {
                if (!isset($profile[$field]) || !is_array($profile[$field]) || $profile[$field] === []) {
                    throw new \RuntimeException("Site profile {$siteId} requires non-empty {$field}.");
                }
                foreach ($profile[$field] as $value) {
                    if (!is_string($value) || $value === '') {
                        throw new \RuntimeException("Site profile {$siteId} has an invalid {$field} value.");
                    }
                }
            }

            if (count($profile['permittedThemes']) !== count(array_unique($profile['permittedThemes']))) {
                throw new \RuntimeException("Site profile {$siteId} has duplicate permitted themes.");
            }
            foreach ($profile['permittedThemes'] as $theme) {
                if (!ThemeRegistry::isKnownName($theme)) {
                    throw new \RuntimeException("Site profile {$siteId} has an unknown permitted theme: {$theme}");
                }
            }

            if (!in_array($profile['defaultTheme'], $profile['permittedThemes'], true)) {
                throw new \RuntimeException("Site profile {$siteId} default theme must be permitted.");
            }

            if (isset($profile['autoThemes'])) {
                if (!is_array($profile['autoThemes']) || array_keys($profile['autoThemes']) !== ['light', 'dark']) {
                    throw new \RuntimeException("Site profile {$siteId} auto themes must name a light and a dark theme.");
                }
                foreach ($profile['autoThemes'] as $autoTheme) {
                    if (!is_string($autoTheme) || $autoTheme === 'auto' || !in_array($autoTheme, $profile['permittedThemes'], true)) {
                        throw new \RuntimeException("Site profile {$siteId} auto themes must be permitted explicit themes.");
                    }
                }
            }

            if (isset($profile['cycleThemes'])) {
                if (!is_array($profile['cycleThemes']) || count($profile['cycleThemes']) < 2) {
                    throw new \RuntimeException("Site profile {$siteId} cycle themes must name at least two themes.");
                }
                foreach ($profile['cycleThemes'] as $cycleTheme) {
                    if (!is_string($cycleTheme) || $cycleTheme === 'auto' || !in_array($cycleTheme, $profile['permittedThemes'], true)) {
                        throw new \RuntimeException("Site profile {$siteId} cycle themes must be permitted explicit themes.");
                    }
                }
            }

            foreach (($profile['pageThemes'] ?? []) as $pagePath => $pageTheme) {
                if (!is_string($pagePath) || !str_starts_with($pagePath, '/') || $pagePath !== self::pageThemePath($pagePath)) {
                    throw new \RuntimeException("Site profile {$siteId} has an invalid page theme path: {$pagePath}");
                }
                if (!is_string($pageTheme) || $pageTheme === 'auto' || !in_array($pageTheme, $profile['permittedThemes'], true)) {
                    throw new \RuntimeException("Site profile {$siteId} page theme must be a permitted explicit theme: {$pagePath}");
                }
            }

            if (array_key_exists('homePage', $profile) && !in_array($profile['homePage'], ['board', 'gallery', 'discoveries'], true)) {
                throw new \RuntimeException("Site profile {$siteId} homePage must be board, gallery or discoveries.");
            }
            if (($profile['homePage'] ?? null) === 'discoveries' && ($profile['discoveryTags'] ?? []) === []) {
                throw new \RuntimeException("Site profile {$siteId} has homePage discoveries but no discoveryTags.");
            }

            if (array_key_exists('musicSection', $profile) && !is_bool($profile['musicSection'])) {
                throw new \RuntimeException("Site profile {$siteId} musicSection must be true or false.");
            }
            if (array_key_exists('tour', $profile) && !is_bool($profile['tour'])) {
                throw new \RuntimeException("Site profile {$siteId} tour must be true or false.");
            }
            if (array_key_exists('gettingStarted', $profile) && !is_bool($profile['gettingStarted'])) {
                throw new \RuntimeException("Site profile {$siteId} gettingStarted must be true or false.");
            }
            if (array_key_exists('boardDefaultView', $profile) && !in_array($profile['boardDefaultView'], ['liked', 'all'], true)) {
                throw new \RuntimeException("Site profile {$siteId} boardDefaultView must be liked or all.");
            }
            if (array_key_exists('inviteMaxRedemptions', $profile) && (!is_int($profile['inviteMaxRedemptions']) || $profile['inviteMaxRedemptions'] < 1 || $profile['inviteMaxRedemptions'] > 1000)) {
                throw new \RuntimeException("Site profile {$siteId} inviteMaxRedemptions must be a whole number from 1 to 1000.");
            }
            if (array_key_exists('inviteDays', $profile) && (!is_int($profile['inviteDays']) || $profile['inviteDays'] < 1 || $profile['inviteDays'] > 3650)) {
                throw new \RuntimeException("Site profile {$siteId} inviteDays must be a whole number from 1 to 3650.");
            }
            foreach (['boardControls', 'listingQuery', 'boardFullText'] as $flag) {
                if (array_key_exists($flag, $profile) && !is_bool($profile[$flag])) {
                    throw new \RuntimeException("Site profile {$siteId} {$flag} must be true or false.");
                }
            }
            if (array_key_exists('themeMenu', $profile) && !is_bool($profile['themeMenu'])) {
                throw new \RuntimeException("Site profile {$siteId} themeMenu must be true or false.");
            }
            foreach (['navHidden', 'navFooter'] as $navField) {
                if (array_key_exists($navField, $profile) && (!is_array($profile[$navField]) || !array_is_list($profile[$navField])
                    || array_diff($profile[$navField], ['recent', 'agent', 'about', 'calendar', 'gallery', 'music', 'profiles', 'search']) !== [])) {
                    throw new \RuntimeException("Site profile {$siteId} {$navField} must list nav sections: recent, agent, about, calendar, gallery, music, profiles or search.");
                }
            }
            if (array_key_exists('composerPosition', $profile) && !in_array($profile['composerPosition'], ['top', 'bottom'], true)) {
                throw new \RuntimeException("Site profile {$siteId} composerPosition must be top or bottom.");
            }

            if (isset($profile['guestbookThread']) && (!is_string($profile['guestbookThread']) || preg_match('/^[A-Za-z0-9._-]+$/', $profile['guestbookThread']) !== 1)) {
                throw new \RuntimeException("Site profile {$siteId} has an invalid guestbook thread ID.");
            }
            if (isset($profile['backlogClaimsThread']) && (!is_string($profile['backlogClaimsThread']) || preg_match('/^[A-Za-z0-9._-]+$/', $profile['backlogClaimsThread']) !== 1)) {
                throw new \RuntimeException("Site profile {$siteId} has an invalid backlog claims thread ID.");
            }

            if (isset($profile['zenStripTags'])) {
                $stripTags = $profile['zenStripTags'];
                if (!is_array($stripTags) || $stripTags === [] || !array_is_list($stripTags) || count(array_unique($stripTags)) !== count($stripTags)) {
                    throw new \RuntimeException("Site profile {$siteId} Zen strip tags must be a list of different tags.");
                }
                foreach ($stripTags as $stripTag) {
                    if (!is_string($stripTag) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $stripTag) !== 1) {
                        throw new \RuntimeException("Site profile {$siteId} has an invalid Zen strip tag.");
                    }
                }
            }

            $browserNamespace = $profile['browserNamespace'];
            if (!self::isBrowserSafeIdentifier($browserNamespace) || isset($browserNamespaces[$browserNamespace])) {
                throw new \RuntimeException("Site profile browser namespace is invalid or duplicated: {$browserNamespace}");
            }
            $browserNamespaces[$browserNamespace] = true;

            if (!isset($profile['presentationSlots']) || !is_array($profile['presentationSlots'])) {
                throw new \RuntimeException("Site profile {$siteId} requires presentation slots.");
            }
            PresentationSlotRegistry::validate($profile['presentationSlots'], $siteId);
        }
    }

    private static function isBrowserSafeIdentifier(string $identifier): bool
    {
        return preg_match('/^[a-z][a-z0-9-]*$/', $identifier) === 1;
    }
}
