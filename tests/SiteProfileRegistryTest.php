<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ProfileRegressionContract.php';

use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\BrowserRuntimeProfile;

final class SiteProfileRegistryTest
{
    public function testActiveDefaultsToPlainWhenUnset(): void
    {
        putenv('FORUM_SITE_ID');

        $profile = SiteProfileRegistry::active();

        assertSame('plain', $profile['name']);
        assertSame('plain', array_key_first(SiteProfileRegistry::all()));
    }

    public function testASitePackIsTheSiteAndFallsBackToPlainWithItsError(): void
    {
        $old = ['FORUM_SITE_PACK' => getenv('FORUM_SITE_PACK'), 'FORUM_SITE_ID' => getenv('FORUM_SITE_ID')];
        $use = static function (?string $pack, ?string $siteId = null): void {
            putenv($pack === null ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $pack);
            putenv($siteId === null ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $siteId);
            \ForumRewrite\ActiveSitePack::reset();
        };
        try {
            // A pack that loads is the site, and wins over FORUM_SITE_ID.
            $use(__DIR__ . '/fixtures/site_pack', 'zenmemes');
            $active = SiteProfileRegistry::active();
            assertSame('testgarden', $active['name']);
            assertSame('Test Garden', $active['displayName']);
            assertSame(['auto', 'garden', 'gardennight', 'light', 'dark'], $active['permittedThemes']);
            assertSame(true, isset(SiteProfileRegistry::all()['zenmemes']), 'built-in profiles stay listed');
            assertSame(null, SiteProfileRegistry::packError());
            assertSame(true, \ForumRewrite\View\ThemeRegistry::isKnownName('gardennight'));
            assertSame(false, \ForumRewrite\View\ThemeRegistry::isBuiltInName('gardennight'));

            // A broken pack: the site is plain, and the reason is kept.
            $use(__DIR__ . '/fixtures/site_pack_broken', 'zenmemes');
            assertSame('plain', SiteProfileRegistry::active()['name']);
            assertStringContains('pack.txt line 3:', (string) SiteProfileRegistry::packError());
            assertStringContains('./v3 pack check', (string) SiteProfileRegistry::packError());

            // A path that isn't there: plain, with the reason.
            $use('/nonexistent/site-pack');
            assertSame('plain', SiteProfileRegistry::active()['name']);
            assertStringContains('not a folder', (string) SiteProfileRegistry::packError());

            // Unset: exactly as before.
            $use(null, 'zenmemes');
            assertSame('zenmemes', SiteProfileRegistry::active()['name']);
            assertSame(null, SiteProfileRegistry::packError());
            assertSame(false, \ForumRewrite\View\ThemeRegistry::isKnownName('gardennight'));
        } finally {
            foreach ($old as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            \ForumRewrite\ActiveSitePack::reset();
        }
    }

    public function testPlainIsUnbranded(): void
    {
        $plain = SiteProfileRegistry::all()['plain'];

        assertSame(['light' => 'light', 'dark' => 'dark'], SiteProfileRegistry::autoThemes($plain));
        assertSame([], $plain['pageThemes'] ?? []);
        assertSame([], $plain['zenStripTags'] ?? []);
        assertSame(null, $plain['calendarTimeZone'] ?? null);
        assertSame('plain', \ForumRewrite\PresentationSlotRegistry::resolve($plain, 'editorial'));
    }

    public function testValidationRequiresThePlainFallback(): void
    {
        $profiles = SiteProfileRegistry::all();
        unset($profiles['plain']);

        assertThrowsRuntime(
            static fn (): mixed => SiteProfileRegistry::validate($profiles),
            'Site profiles must include the plain fallback.',
        );
    }

    public function testOnlyZenmemesChoosesTheDiscoveriesHomePage(): void
    {
        $homePages = [];
        foreach (SiteProfileRegistry::all() as $siteId => $profile) {
            $homePages[$siteId] = $profile['homePage'] ?? 'board';
        }

        assertSame('discoveries', $homePages['zenmemes']);
        assertSame(['discovery'], SiteProfileRegistry::all()['zenmemes']['discoveryTags']);
        assertSame('gallery', $homePages['mitrapclub']);
        foreach (['plain', 'chouse', 'qdb', 'jetlag'] as $siteId) {
            assertSame('board', $homePages[$siteId], $siteId);
        }
    }

    public function testValidationNamesTheHomePageChoices(): void
    {
        $profiles = SiteProfileRegistry::all();
        $profiles['plain']['homePage'] = 'landing';
        assertThrowsRuntime(
            static fn (): mixed => SiteProfileRegistry::validate($profiles),
            'Site profile plain homePage must be board, gallery or discoveries.',
        );

        $profiles = SiteProfileRegistry::all();
        $profiles['plain']['homePage'] = 'discoveries';
        assertThrowsRuntime(
            static fn (): mixed => SiteProfileRegistry::validate($profiles),
            'Site profile plain has homePage discoveries but no discoveryTags.',
        );
    }

    public function testActiveHonorsRegisteredOverrides(): void
    {
        foreach (SiteProfileRegistry::all() as $profileId => $expected) {
            putenv('FORUM_SITE_ID=' . $profileId);
            try {
                assertSame($expected['name'], SiteProfileRegistry::active()['name']);
            } finally {
                putenv('FORUM_SITE_ID');
            }
        }
    }

    public function testActiveFallsBackToPlainForUnknownValue(): void
    {
        putenv('FORUM_SITE_ID=not-a-real-site');

        try {
            $profile = SiteProfileRegistry::active();
            assertSame(array_key_first(SiteProfileRegistry::all()), $profile['name']);
        } finally {
            putenv('FORUM_SITE_ID');
        }
    }

    public function testAllProfilesHaveRequiredFields(): void
    {
        $browserNamespaces = [];
        foreach (SiteProfileRegistry::all() as $siteId => $profile) {
            assertSame(true, preg_match('/^[a-z][a-z0-9-]*$/', $siteId) === 1);
            assertSame(true, $profile['name'] !== '');
            assertSame(true, $profile['displayName'] !== '');
            assertSame(true, $profile['defaultTheme'] !== '');
            assertSame(true, $profile['permittedThemes'] !== []);
            assertSame(true, in_array($profile['defaultTheme'], $profile['permittedThemes'], true));
            assertSame(true, preg_match('/^[a-z][a-z0-9-]*$/', $profile['browserNamespace']) === 1);
            assertSame(false, isset($browserNamespaces[$profile['browserNamespace']]));
            $browserNamespaces[$profile['browserNamespace']] = true;
            assertSame(true, $profile['editorialContentKey'] !== '');
            assertSame(true, $profile['enabledExperienceKeys'] !== []);
            assertSame(true, $profile['composerPrompt'] !== '');
        }
    }

    public function testValidationRejectsDuplicateOrUnsafeBrowserIdentifiers(): void
    {
        $duplicateNamespaceProfiles = SiteProfileRegistry::all();
        $duplicateNamespaceProfiles['chouse']['browserNamespace'] = 'zenmemes';

        assertThrowsRuntime(
            static function () use ($duplicateNamespaceProfiles): void {
                SiteProfileRegistry::validate($duplicateNamespaceProfiles);
            },
            'Site profile browser namespace is invalid or duplicated: zenmemes',
        );

        $unsafeSiteIdProfiles = SiteProfileRegistry::all();
        $unsafeProfile = $unsafeSiteIdProfiles['chouse'];
        unset($unsafeSiteIdProfiles['chouse']);
        $unsafeSiteIdProfiles['Chouse!'] = $unsafeProfile;

        assertThrowsRuntime(
            static function () use ($unsafeSiteIdProfiles): void {
                SiteProfileRegistry::validate($unsafeSiteIdProfiles);
            },
            'Site profile ID is not browser-safe: Chouse!',
        );

        $unknownThemeProfiles = SiteProfileRegistry::all();
        $unknownThemeProfiles['chouse']['permittedThemes'][] = 'untrusted-theme';

        assertThrowsRuntime(
            static function () use ($unknownThemeProfiles): void {
                SiteProfileRegistry::validate($unknownThemeProfiles);
            },
            'Site profile chouse has an unknown permitted theme: untrusted-theme',
        );
    }

    public function testPageThemesUseNormalizedPathsAndPermittedThemes(): void
    {
        assertSame('/threads/abc', SiteProfileRegistry::pageThemePath('/threads/abc/?x=1'));
        assertSame('/', SiteProfileRegistry::pageThemePath('/'));
        assertSame('engagify', SiteProfileRegistry::all()['zenmemes']['pageThemes']['/threads/thread-20261102152258-25e82c97']);

        $cases = [
            'trailing slash' => [['/threads/abc/' => 'light'], 'Site profile chouse has an invalid page theme path: /threads/abc/'],
            'relative path' => [['threads/abc' => 'light'], 'Site profile chouse has an invalid page theme path: threads/abc'],
            'unpermitted theme' => [['/threads/abc' => 'engagify'], 'Site profile chouse page theme must be a permitted explicit theme: /threads/abc'],
            'auto' => [['/threads/abc' => 'auto'], 'Site profile chouse page theme must be a permitted explicit theme: /threads/abc'],
        ];
        foreach ($cases as [$pageThemes, $message]) {
            $profiles = SiteProfileRegistry::all();
            $profiles['chouse']['pageThemes'] = $pageThemes;
            assertThrowsRuntime(
                static function () use ($profiles): void {
                    SiteProfileRegistry::validate($profiles);
                },
                $message,
            );
        }
    }

    public function testAutoThemesDefaultToLightAndDarkAndMustBePermitted(): void
    {
        $profiles = SiteProfileRegistry::all();
        assertSame(['light' => 'gloss', 'dark' => 'glossdark'], SiteProfileRegistry::autoThemes($profiles['zenmemes']));
        assertSame(['light' => 'light', 'dark' => 'dark'], SiteProfileRegistry::autoThemes($profiles['chouse']));

        $message = 'Site profile chouse auto themes must be permitted explicit themes.';
        $cases = [
            'unpermitted theme' => [['light' => 'gloss', 'dark' => 'dark'], $message],
            'auto' => [['light' => 'auto', 'dark' => 'dark'], $message],
            'missing dark' => [['light' => 'light'], 'Site profile chouse auto themes must name a light and a dark theme.'],
        ];
        foreach ($cases as [$autoThemes, $expected]) {
            $profiles = SiteProfileRegistry::all();
            $profiles['chouse']['autoThemes'] = $autoThemes;
            assertThrowsRuntime(
                static function () use ($profiles): void {
                    SiteProfileRegistry::validate($profiles);
                },
                $expected,
            );
        }
    }

    public function testCycleThemesLimitTheThemeButtonAndMustBePermitted(): void
    {
        $profiles = SiteProfileRegistry::all();
        $themes = [['name' => 'light'], ['name' => 'underground'], ['name' => 'undergrounddark'], ['name' => 'ochre']];
        $marked = SiteProfileRegistry::limitThemeCycle($profiles['mitrapclub'], $themes);
        assertSame(['light', 'underground', 'undergrounddark', 'ochre'], array_column($marked, 'name'));
        assertSame([false, true, true, false], array_map(static fn (array $theme): bool => $theme['cycle'] ?? true, $marked));
        assertSame($themes, SiteProfileRegistry::limitThemeCycle($profiles['zenmemes'], $themes));

        $message = 'Site profile chouse cycle themes must be permitted explicit themes.';
        $cases = [
            [['light', 'undergrounddark'], $message],
            [['auto', 'light'], $message],
            [['light'], 'Site profile chouse cycle themes must name at least two themes.'],
        ];
        foreach ($cases as [$cycleThemes, $expected]) {
            $profiles = SiteProfileRegistry::all();
            $profiles['chouse']['cycleThemes'] = $cycleThemes;
            assertThrowsRuntime(
                static function () use ($profiles): void {
                    SiteProfileRegistry::validate($profiles);
                },
                $expected,
            );
        }
    }

    public function testBrowserRuntimeProfilesAreDerivedOnlyFromValidatedNamespaces(): void
    {
        foreach (ProfileRegressionContract::all() as $contract) {
            $profile = $contract['profile'];
            $runtime = $contract['runtime'];

            assertSame($profile['browserNamespace'], $runtime['namespace']);
            assertSame('forum-' . $profile['browserNamespace'] . '-theme', $runtime['themeStorageKey']);
            assertSame('forum-' . $profile['browserNamespace'] . '-thread-density', $runtime['threadDensityStorageKey']);
            assertSame('forum-' . $profile['browserNamespace'] . '-reading-margins', $runtime['readingMarginsStorageKey']);
            assertSame($profile['browserNamespace'] . '-offline-reader-', $runtime['offlineCachePrefix']);
            assertSame($runtime['offlineCachePrefix'] . 'v16', $runtime['offlineCacheName']);
        }
    }

    public function testBrowserRuntimeProfileRejectsInvalidIdentity(): void
    {
        assertThrowsInvalidArgument(
            static fn (): array => BrowserRuntimeProfile::fromProfile(['browserNamespace' => 'unsafe!', 'displayName' => 'Unsafe']),
            'Profile requires a valid browser runtime identity.',
        );
    }

    public function testFourthProfileFixturePassesValidationAndRejectsInvalidIdentity(): void
    {
        $profiles = SiteProfileRegistry::all();
        $fixture = current($profiles);
        assertSame(true, is_array($fixture));
        $fixture['name'] = 'future-site';
        $fixture['displayName'] = 'Future Site';
        $fixture['browserNamespace'] = 'future-site';
        $profiles['future-site'] = $fixture;

        SiteProfileRegistry::validate($profiles);
        $profiles['future-site']['browserNamespace'] = 'invalid!';

        assertThrowsRuntime(
            static fn (): mixed => SiteProfileRegistry::validate($profiles),
            'Site profile browser namespace is invalid or duplicated: invalid!',
        );
    }

    public function testInstalledAppOpensTheHomePageUnderTheSiteName(): void
    {
        $expectedNames = ['plain' => 'Plain', 'zenmemes' => 'ZenMemes', 'chouse' => 'Chouse', 'qdb' => 'QDB', 'mitrapclub' => 'MIT Rap Club', 'jetlag' => 'JetLAG HQ'];
        foreach (SiteProfileRegistry::all() as $profileId => $profile) {
            $manifest = json_decode(\ForumRewrite\Host\BrowserRuntimeAssetRenderer::manifest($profile), true, 512, JSON_THROW_ON_ERROR);

            assertSame('/', $manifest['start_url']);
            assertSame('/', $manifest['scope']);
            // Unchanged since the first installs, so they update instead of duplicating.
            assertSame('/offline/?site=' . $profile['browserNamespace'], $manifest['id']);
            assertSame($expectedNames[$profileId], $manifest['name']);
            assertSame($expectedNames[$profileId], $manifest['short_name']);
        }
    }

    public function testBoardSettingsDefaultToTheFullBoardAndAreValidated(): void
    {
        putenv('FORUM_SITE_ID=chouse');
        try {
            assertSame(['liked', true, true, 'top'], [SiteProfileRegistry::boardDefaultView(), SiteProfileRegistry::boardControls(), SiteProfileRegistry::listingQuery(), SiteProfileRegistry::composerPosition()]);
            putenv('FORUM_SITE_ID=jetlag');
            assertSame(['all', false, false, 'bottom'], [SiteProfileRegistry::boardDefaultView(), SiteProfileRegistry::boardControls(), SiteProfileRegistry::listingQuery(), SiteProfileRegistry::composerPosition()]);
            assertSame(true, SiteProfileRegistry::boardFullText());
            assertSame([25, 360], [SiteProfileRegistry::inviteMaxRedemptions(), SiteProfileRegistry::inviteDays()]);
            putenv('FORUM_SITE_ID=chouse');
            assertSame(false, SiteProfileRegistry::boardFullText());
            assertSame([1, 30], [SiteProfileRegistry::inviteMaxRedemptions(), SiteProfileRegistry::inviteDays()]);
        } finally {
            putenv('FORUM_SITE_ID');
        }

        $cases = [
            ['boardDefaultView', 'top', 'Site profile chouse boardDefaultView must be liked or all.'],
            ['boardControls', 'no', 'Site profile chouse boardControls must be true or false.'],
            ['listingQuery', 0, 'Site profile chouse listingQuery must be true or false.'],
            ['boardFullText', 'yes', 'Site profile chouse boardFullText must be true or false.'],
            ['inviteMaxRedemptions', 1001, 'Site profile chouse inviteMaxRedemptions must be a whole number from 1 to 1000.'],
            ['inviteMaxRedemptions', '25', 'Site profile chouse inviteMaxRedemptions must be a whole number from 1 to 1000.'],
            ['inviteDays', 0, 'Site profile chouse inviteDays must be a whole number from 1 to 3650.'],
            ['composerPosition', 'end', 'Site profile chouse composerPosition must be top or bottom.'],
        ];
        foreach ($cases as [$key, $value, $message]) {
            $profiles = SiteProfileRegistry::all();
            $profiles['chouse'][$key] = $value;
            assertThrowsRuntime(static fn (): mixed => SiteProfileRegistry::validate($profiles), $message);
        }
    }

    public function testNavAndThemeMenuSettingsDefaultToFullAndAreValidated(): void
    {
        putenv('FORUM_SITE_ID=chouse');
        try {
            assertSame([true, [], []], [SiteProfileRegistry::themeMenu(new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator()), SiteProfileRegistry::navHidden(), SiteProfileRegistry::navFooter()]);
            putenv('FORUM_SITE_ID=jetlag');
            assertSame([false, ['recent', 'agent', 'about'], ['about']], [SiteProfileRegistry::themeMenu(new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator()), SiteProfileRegistry::navHidden(), SiteProfileRegistry::navFooter()]);
        } finally {
            putenv('FORUM_SITE_ID');
        }

        $cases = [
            ['themeMenu', 'no', 'Site profile chouse themeMenu must be true or false.'],
            ['navHidden', ['board'], 'Site profile chouse navHidden must list nav sections: recent, agent, about, calendar, gallery, music, profiles or search.'],
            ['navFooter', 'about', 'Site profile chouse navFooter must list nav sections: recent, agent, about, calendar, gallery, music, profiles or search.'],
        ];
        foreach ($cases as [$key, $value, $message]) {
            $profiles = SiteProfileRegistry::all();
            $profiles['chouse'][$key] = $value;
            assertThrowsRuntime(static fn (): mixed => SiteProfileRegistry::validate($profiles), $message);
        }
    }

    public function testEmptyAppNameIsRejected(): void
    {
        $profiles = SiteProfileRegistry::all();
        $profiles['zenmemes']['appName'] = ' ';

        assertThrowsRuntime(
            static fn (): mixed => SiteProfileRegistry::validate($profiles),
            'Site profile zenmemes has an empty appName.',
        );
    }
}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Failed asserting that values are identical. Expected '
                . var_export($expected, true)
                . ' but got '
                . var_export($actual, true)
                . '.'
            );
        }
    }
}

if (!function_exists('assertThrowsRuntime')) {
    function assertThrowsRuntime(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
        } catch (RuntimeException $exception) {
            assertSame($expectedMessage, $exception->getMessage());
            return;
        }

        throw new RuntimeException('Expected RuntimeException was not thrown.');
    }
}

if (!function_exists('assertThrowsInvalidArgument')) {
    function assertThrowsInvalidArgument(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
        } catch (InvalidArgumentException $exception) {
            assertSame($expectedMessage, $exception->getMessage());
            return;
        }

        throw new RuntimeException('Expected InvalidArgumentException was not thrown.');
    }
}
