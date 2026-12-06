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

        // Both on: no layer group is hidden (other view rules can hide redundant controls).
        foreach (['beginner', 'advanced', 'advanced-beginner'] as $group) {
            assertStringNotContains('.layer-' . $group . ' { display: none', $css(true, true));
        }

        // "I already know this stuff" with advanced on: only the tips go.
        assertStringContains('.layer-beginner, .layer-advanced-beginner { display: none !important; }', $css(false, true));

        // Both off: everything but base.
        assertStringContains('.layer-beginner, .layer-advanced, .layer-advanced-beginner { display: none !important; }', $css(false, false));
    }

    public function testSwitchFlipsAdvancedKeepsBeginnerAndStampsTheTime(): void
    {
        $start = ['beginner' => true, 'advanced' => false, 'at' => 5];
        assertSame(['beginner' => true, 'advanced' => true, 'at' => 9], LayerSetting::applySwitch($start, 'advanced', null, 9));
        assertSame(['beginner' => true, 'advanced' => false, 'at' => 10], LayerSetting::applySwitch(
            LayerSetting::applySwitch($start, 'advanced', null, 9), 'advanced', null, 10,
        ));
        // "I already know this stuff" turns beginner off and leaves advanced alone.
        assertSame(['beginner' => false, 'advanced' => false, 'at' => 11], LayerSetting::applySwitch($start, '', '0', 11));
        assertSame(['beginner' => true, 'advanced' => false, 'at' => 12], LayerSetting::applySwitch($start, 'nonsense', 'x', 12));

        assertSame('Set-Cookie: layer-hint=1.1.9; Path=/; Max-Age=63072000; SameSite=Lax; Secure',
            LayerSetting::setCookieHeader(['beginner' => true, 'advanced' => true, 'at' => 9], true));
        assertStringNotContains('Secure', LayerSetting::setCookieHeader(['beginner' => true, 'advanced' => true, 'at' => 9], false));
    }

    public function testReturnPathStaysOnThisSite(): void
    {
        assertSame('/threads/abc', LayerSetting::safeReturnPath('/threads/abc'));
        assertSame('/tracks/?x=1', LayerSetting::safeReturnPath('/tracks/?x=1'));
        foreach ([null, '', 'https://evil.example/', '//evil.example/', '/\\evil.example', "/a\nb", 'threads'] as $bad) {
            assertSame('/', LayerSetting::safeReturnPath($bad), var_export($bad, true));
        }
    }

    public function testPiIsLitOnlyWhileAdvancedIsOn(): void
    {
        $off = LayerSetting::stylesheet(['beginner' => true, 'advanced' => false, 'at' => 1]);
        $on = LayerSetting::stylesheet(['beginner' => true, 'advanced' => true, 'at' => 1]);
        assertStringContains('.layer-pi { position: fixed; right: calc(env(safe-area-inset-right, 0px) + 6px); bottom: calc(env(safe-area-inset-bottom, 0px) + 6px);', $off);
        assertStringContains('width: 44px; height: 44px; border: 2px solid var(--link, currentColor); border-radius: 50%;', $off);
        assertStringContains('opacity: 0.85; font-size: 1.5rem;', $off);
        assertStringNotContains('--active-bg', $off);
        assertStringContains('background: var(--active-bg, var(--link, currentColor)); color: var(--active-ink, Canvas)', $on);
        assertStringContains(':root a.layer-pi[data-layer-switch], :root a.layer-pi[data-layer-switch]:hover, :root a.layer-pi[data-layer-switch]:focus-visible { opacity: 1;', $on);
    }

    public function testStorageKeyIsPerSite(): void
    {
        $profile = SiteProfileRegistry::all()['mitrapclub'];
        assertSame('forum-mitrapclub-layer', BrowserRuntimeProfile::fromProfile($profile)['layerStorageKey']);
    }

    public function testLayerStylesheetRouteAndPageLinkFollowTheFlagOnAnySite(): void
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

            $flags = static function (?bool $on) use ($repositoryRoot): void {
                @mkdir($repositoryRoot . '/records/instance', 0700, true);
                $file = $repositoryRoot . '/records/instance/feature-flags.txt';
                if ($on === null) {
                    @unlink($file);
                    return;
                }
                file_put_contents($file, "Schema: site-feature-flags-v1\n\nFORUM_LAYERED_INTERFACE_ENABLED: " . ($on ? 'true' : 'false') . "\n");
            };

            foreach (['mitrapclub', 'zenmemes'] as $siteId) {
                putenv('FORUM_SITE_ID=' . $siteId);

                // Off by default on every site: no link, no stylesheet.
                $flags(null);
                $_COOKIE = [];
                assertStringNotContains('layer-stylesheet', $get('/about/'), $siteId);
                assertStringNotContains('Layered interface:', $get('/layer.css'), $siteId);

                // Turned on: the stylesheet follows the cookie.
                $flags(true);
                assertStringContains('beginner on, advanced off', $get('/layer.css'), $siteId);
                $_COOKIE = [LayerSetting::COOKIE => '1.1.1764860000000'];
                assertStringContains('beginner on, advanced on', $get('/layer.css'), $siteId);
                $_COOKIE = [LayerSetting::COOKIE => 'nonsense'];
                assertStringContains('beginner on, advanced off', $get('/layer.css'), $siteId);

                // The page links the stylesheet but does not change with the cookie: caches stay shared.
                $_COOKIE = [];
                $plain = $get('/about/');
                assertStringContains('<link id="layer-stylesheet" rel="stylesheet" href="/layer.css"', $plain, $siteId);
                $_COOKIE = [LayerSetting::COOKIE => '0.1.1764860000000'];
                assertSame($plain, $get('/about/'), $siteId . ': page HTML must not vary by the layer cookie');
                $_COOKIE = [];
                $artifacts = $root . '/static-' . $siteId;
                $builder = new \ForumRewrite\Host\StaticArtifactBuilder(dirname(__DIR__), $repositoryRoot, $databasePath, $artifacts);
                assertTrue($builder->buildSingleRoute('/about/'));
                $generated = (string) file_get_contents($artifacts . '/about/index.html');
                $withoutSource = static fn (string $html): string => (string) preg_replace('/<!-- route-source: .*? -->/', '', $html);
                assertSame($withoutSource($plain), $withoutSource($generated), $siteId . ': generated About must retain the same layer contract');

                // Stage 2: default layers from the inventory.
                $board = $get('/threads/');
                assertTrue(str_contains($board, 'class="nav board-controls-nav layer-advanced"') || str_contains($board, 'class="board-toolbar layer-advanced"'), $siteId . ': board controls are advanced');
                assertTrue(preg_match('#class="nav-link( is-active)?" href="/threads/"#', $board) === 1, $siteId . ': Board nav item is base, so the composer is reachable without the π');
                assertTrue(preg_match('#class="nav-link( is-active)? layer-beginner" href="/about/"#', $board) === 1, $siteId . ': About nav item is beginner');
                assertStringContains('class="theme-menu layer-advanced"', $board, $siteId);
                $item = $get('/posts/reply-001');
                assertStringContains('<p class="post-back-link"><a href="/threads/root-001#post-reply-001">Back to thread</a></p>', $item, $siteId);
                assertStringContains('<article class="card layer-advanced">', $item, $siteId);
                // Stage 3: the π, a plain link that works without scripts.
                assertStringContains('<a class="layer-pi" href="/layer?toggle=advanced&amp;return=%2Fposts%2Freply-001" aria-label="Switch advanced view" data-layer-switch data-layer-storage-key="forum-' . $siteId . '-layer">π</a>', $item, $siteId);
                $_SERVER['REQUEST_URI'] = '/layer?toggle=advanced&return=%2Fposts%2Freply-001';
                assertStringContains('Advanced view on.', $get('/layer?toggle=advanced&return=%2Fposts%2Freply-001'), $siteId);
                $_COOKIE = [LayerSetting::COOKIE => '1.1.1764860000000'];
                assertStringContains('Advanced view off.', $get('/layer?toggle=advanced&return=%2F'), $siteId);
                $_COOKIE = [];
                // Stage 5: beginner shortcuts on the board, with a ✕ that turns beginner off only.
                $board = $get('/threads/');
                assertStringContains('<nav class="layer-shortcuts layer-beginner" aria-label="Shortcuts">', $board, $siteId);
                assertStringContains("href=\"/threads/?view=all&amp;sort=newest\">What's new</a>", $board, $siteId);
                assertStringContains('href="/threads/?view=all&amp;sort=top">Most liked</a>', $board, $siteId);
                assertStringContains('href="/layer?beginner=0&amp;return=%2Fthreads%2F" data-layer-beginner="0" aria-label="I already know this stuff"', $board, $siteId);
                // The shortcut for the page being shown is marked like a board sort option.
                foreach (['newest' => ["What's new", 'Most liked'], 'top' => ['Most liked', "What's new"]] as $sort => [$on, $off]) {
                    $_GET = ['view' => 'all', 'sort' => $sort];
                    $shown = $get('/threads/?view=all&sort=' . $sort);
                    assertStringContains('<a class="nav-link is-active" aria-current="true" href="/threads/?view=all&amp;sort=' . $sort . '">' . $on . '</a>', $shown, $siteId);
                    assertTrue(preg_match('#<a class="nav-link" href="[^"]*">' . preg_quote($off, '#') . '</a>#', $shown) === 1, $siteId . ': ' . $off . ' is not marked');
                }
                $_GET = ['view' => 'all', 'sort' => 'newest', 'tag' => 'meta'];
                $tagged = $get('/threads/?view=all&sort=newest&tag=meta');
                if (str_contains($tagged, 'class="stack board-list"')) {
                    // Only the list board filters by tag; the card board ignores ?tag and shows What's new.
                    assertStringNotContains('aria-current="true" href="/threads/?view=all&amp;sort=newest">', $tagged, $siteId . ': a tag filter is not What\'s new');
                }
                $_GET = [];
                $_COOKIE = [LayerSetting::COOKIE => '1.1.1764860000000'];
                assertStringContains('Beginner shortcuts off.', $get('/layer?beginner=0&return=%2Fthreads%2F'), $siteId);
                $_COOKIE = [];
                // The About π line is mitrapclub's own copy.
                $about = $get('/about/');
                if ($siteId === 'mitrapclub') {
                    assertStringContains('<p data-layer-help><strong>Where is everything?</strong> Did you click the π?</p>', $about, $siteId);
                    assertStringContains('data-about-section="advanced"', $about);
                    assertStringContains('href="/api/">Public records and API', $about);
                    $availability = [];
                    foreach (['FORUM_TEXT_BACKUP_ENABLED', 'FORUM_IMAGE_BACKUP_ENABLED', 'FORUM_AGENT_PROMPT_ENABLED'] as $flag) {
                        $availability[$flag] = getenv($flag);
                        putenv($flag . '=false');
                    }
                    try {
                        $limited = $get('/about/');
                        assertStringNotContains('>Download a backup</a>', $limited);
                        assertStringNotContains('>Connect an agent</a>', $limited);
                        assertStringContains('>Contribute</a>', $limited);
                    } finally {
                        foreach ($availability as $flag => $old) {
                            putenv($old === false ? $flag : $flag . '=' . $old);
                        }
                    }
                } else {
                    assertStringNotContains('data-layer-help', $about, $siteId);
                }
                unset($_SERVER['REQUEST_URI']);
                $flags(null);
                assertStringNotContains('layer-shortcuts', $get('/threads/'), $siteId . ': no shortcuts with the flag off');
                assertStringNotContains('Did you click the π?', $get('/about/'), $siteId . ': no π line with the flag off');
                assertStringNotContains('Back to thread', $get('/posts/reply-001'), $siteId . ': no back link with the flag off');
                assertStringNotContains('layer-pi', $get('/posts/reply-001'), $siteId . ': no π with the flag off');
                assertStringNotContains('Advanced view', $get('/layer?toggle=advanced'), $siteId . ': no switch with the flag off');
            }
        } finally {
            $_COOKIE = $savedCookies;
            putenv('FORUM_SITE_ID');
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
