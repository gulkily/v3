<?php

declare(strict_types=1);

use ForumRewrite\Application;
use ForumRewrite\BrowserRuntimeProfile;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\View\LayerSetting;

require __DIR__ . '/../autoload.php';

final class LayerSettingTest
{
    public function testCookieRoundTripsAndBadValuesReadAsDefaults(): void
    {
        $setting = ['beginner' => false, 'advanced' => true, 'at' => 1764860000000];
        assertSame('0.1.1764860000000', LayerSetting::toCookie($setting));
        assertSame($setting, LayerSetting::fromCookie('0.1.1764860000000'));

        foreach ([null, '', '1.1', '2.0.5', '1.0.-5', '1.0.abc', '1.0.5;x', '1.0.1234567890123456'] as $bad) {
            assertSame(LayerSetting::defaults(), LayerSetting::fromCookie($bad), 'cookie ' . var_export($bad, true));
        }
        assertSame(['beginner' => true, 'advanced' => false, 'at' => 0], LayerSetting::defaults());
    }

    public function testStylesheetHidesEachGroupByTheTwoSwitches(): void
    {
        $css = static fn (bool $beginner, bool $advanced): string
            => LayerSetting::stylesheet(['beginner' => $beginner, 'advanced' => $advanced, 'at' => 1]);

        // Default: beginner tips show; advanced parts and their tips are hidden.
        $default = $css(true, false);
        assertStringContains('.layer-advanced, .layer-advanced-beginner { display: none !important; }', $default);
        assertStringNotContains('.layer-beginner,', $default);

        // Both on: nothing hidden.
        assertStringNotContains('display: none', $css(true, true));

        // "I already know this stuff" with advanced on: only the tips go.
        assertStringContains('.layer-beginner, .layer-advanced-beginner { display: none !important; }', $css(false, true));

        // Both off: everything but base.
        assertStringContains('.layer-beginner, .layer-advanced, .layer-advanced-beginner { display: none !important; }', $css(false, false));
    }

    public function testOnlyTheRapClubProfileOffersIt(): void
    {
        try {
            foreach (array_keys(SiteProfileRegistry::all()) as $profileId) {
                putenv('FORUM_SITE_ID=' . $profileId);
                assertSame($profileId === 'mitrapclub', SiteProfileRegistry::layeredInterface(), $profileId);
            }
        } finally {
            putenv('FORUM_SITE_ID');
        }
    }

    public function testStorageKeyIsPerSite(): void
    {
        $profile = SiteProfileRegistry::all()['mitrapclub'];
        assertSame('forum-mitrapclub-layer', BrowserRuntimeProfile::fromProfile($profile)['layerStorageKey']);
    }

    public function testLayerStylesheetRouteAndPageLinkFollowTheProfileAndFlag(): void
    {
        $root = sys_get_temp_dir() . '/layer-setting-' . bin2hex(random_bytes(6));
        $repositoryRoot = $root . '/repo';
        $databasePath = $root . '/read.sqlite3';
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($repositoryRoot));
        $savedCookies = $_COOKIE;
        try {
            (new ReadModelBuilder($repositoryRoot, $databasePath, new CanonicalRecordRepository($repositoryRoot)))->rebuild();
            $get = static function (string $path) use ($repositoryRoot, $databasePath): string {
                ob_start();
                (new Application(dirname(__DIR__), $repositoryRoot, $databasePath))->handle('GET', $path);
                return (string) ob_get_clean();
            };

            putenv('FORUM_SITE_ID=mitrapclub');
            $_COOKIE = [];
            assertStringContains('beginner on, advanced off', $get('/layer.css'));
            $_COOKIE = [LayerSetting::COOKIE => '1.1.1764860000000'];
            assertStringContains('beginner on, advanced on', $get('/layer.css'));
            $_COOKIE = [LayerSetting::COOKIE => 'nonsense'];
            assertStringContains('beginner on, advanced off', $get('/layer.css'));

            // The page links the stylesheet but does not change with the cookie: caches stay shared.
            $_COOKIE = [];
            $plain = $get('/about/');
            assertStringContains('<link id="layer-stylesheet" rel="stylesheet" href="/layer.css"', $plain);
            $_COOKIE = [LayerSetting::COOKIE => '0.1.1764860000000'];
            assertStringNotContains('advanced on', $get('/about/'));

            // Turning the flag off removes both.
            @mkdir($repositoryRoot . '/records/instance', 0700, true);
            file_put_contents($repositoryRoot . '/records/instance/feature-flags.txt', "Schema: site-feature-flags-v1\n\nFORUM_LAYERED_INTERFACE_ENABLED: false\n");
            assertStringNotContains('layer-stylesheet', $get('/about/'));
            assertStringNotContains('Layered interface:', $get('/layer.css'));
            unlink($repositoryRoot . '/records/instance/feature-flags.txt');

            // Other sites: no link, no stylesheet.
            putenv('FORUM_SITE_ID=zenmemes');
            $_COOKIE = [];
            assertStringNotContains('layer-stylesheet', $get('/about/'));
            assertStringNotContains('Layered interface:', $get('/layer.css'));
        } finally {
            $_COOKIE = $savedCookies;
            putenv('FORUM_SITE_ID');
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
