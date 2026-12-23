<?php

declare(strict_types=1);

use ForumRewrite\SitePack;

require __DIR__ . '/../autoload.php';

final class SitePackTest
{
    private const GOOD = __DIR__ . '/fixtures/site_pack';
    private const BROKEN = __DIR__ . '/fixtures/site_pack_broken';

    public function testGoodPackReadsAsASiteProfile(): void
    {
        $pack = SitePack::fromDirectory(self::GOOD);
        assertSame([], $pack->problems());
        assertSame([], $pack->warnings());
        $profile = $pack->profile();
        assertSame('testgarden', $profile['name']);
        assertSame('Test Garden', $profile['displayName']);
        assertSame('Test Garden', $profile['appName']);
        assertSame('auto', $profile['defaultTheme']);
        assertSame(['auto', 'garden', 'gardennight', 'light', 'dark'], $profile['permittedThemes']);
        assertSame(['light' => 'garden', 'dark' => 'gardennight'], $profile['autoThemes']);
        assertSame('America/New_York', $profile['calendarTimeZone']);
        assertSame('monday', $profile['calendarWeekStart']);
        assertSame('testgarden', $profile['browserNamespace']);
        // The profile passes the same checks as a built-in one, once its themes are known (Stage 3).
        assertSame(['name', 'label', 'mode', 'counterpart', 'stylesheet'], array_keys($pack->themes()[0]));
        assertSame('garden', $pack->themes()[1]['stylesheet'], 'Garden Night shares its counterpart\'s file');
        assertSame(['themes/garden.css', 'favicon.png', 'fonts/testsans.woff2'], $pack->assets(), 'font files are served; licences are not');
        assertSame([['family' => 'Test Sans', 'file' => 'testsans.woff2', 'weight' => '100 900', 'style' => 'normal', 'licence' => 'fonts/OFL.txt']], $pack->fonts());
        assertSame(2, count($pack->about()['paragraphs'] ?? []));
        assertSame('Come back in a minute.', $pack->value('Busy-Text'));
        assertSame(null, $pack->value('Nope'));
        assertSame(true, $pack->searchIndexing(), 'indexed unless the pack says otherwise');
    }

    public function testEveryMistakeNamesItsFileAndLine(): void
    {
        $pack = SitePack::fromDirectory(self::BROKEN);
        assertSame(false, $pack->isUsable());
        $problems = implode("\n", $pack->problems());
        foreach ([
            "pack.txt line 12: expected 'Key: value'",
            'pack.txt: missing Display-Name.',
            "pack.txt line 3: Site-ID 'plain' is a built-in v3 site",
            "pack.txt line 4: 'light' is a built-in theme",
            "pack.txt line 5: theme 'moss' mode must be light or dark",
            "pack.txt line 6: theme 'fern' names counterpart 'bracken'",
            "pack.txt line 7: Permitted-Theme 'notatheme' is not a built-in theme",
            "pack.txt line 9: Favicon file 'missing.ico' is not in the pack",
            "pack.txt line 10: Calendar-Time-Zone 'Mars/Olympus'",
            "pack.txt line 13: Calendar-Week-Start 'tuesday' must be 'sunday' or 'monday'.",
        ] as $expected) {
            assertStringContains($expected, $problems);
        }
        assertSame(["pack.txt line 11: unknown key 'Colour' ignored."], $pack->warnings());
        try {
            $pack->profile();
            throw new RuntimeException('A broken pack must not give a profile.');
        } catch (RuntimeException $error) {
            assertStringContains('has problems', $error->getMessage());
        }
    }

    public function testMissingFolderOrFilesAreProblemsNotCrashes(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-' . bin2hex(random_bytes(6));
        try {
            assertStringContains('not a folder', SitePack::fromDirectory($root)->problems()[0]);
            mkdir($root . '/themes', 0700, true);
            assertStringContains('pack.txt: missing or unreadable', SitePack::fromDirectory($root)->problems()[0]);
            file_put_contents($root . '/pack.txt', "Schema: site-pack-v2\nSite-ID: x\nDisplay-Name: X\nTheme: bark | Bark | dark\nAuto-Light: bark\n");
            $problems = implode("\n", SitePack::fromDirectory($root)->problems());
            assertStringContains('Schema must be site-pack-v1', $problems);
            assertStringContains("theme 'bark' has no stylesheet; add themes/bark.css", $problems);
            assertStringContains('Auto-Light and Auto-Dark go together', $problems);
            file_put_contents($root . '/about.txt', "Hello\n");
            assertStringContains("about.txt line 1: expected 'Schema: about-v1'", implode("\n", SitePack::fromDirectory($root)->problems()));
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testFontLinesAreCheckedWithTheirLine(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-fonts-' . bin2hex(random_bytes(6));
        try {
            exec('cp -r ' . escapeshellarg(self::GOOD) . ' ' . escapeshellarg($root));
            file_put_contents($root . '/fonts/notwoff.woff2', 'OTTO' . str_repeat("\0", 60));
            file_put_contents($root . '/fonts/huge.woff2', 'wOF2' . str_repeat("\0", SitePack::FONT_MAX_BYTES));
            file_put_contents($root . '/pack.txt', implode("\n", [
                'Font: Missing | gone.woff2 | 400 | normal | fonts/OFL.txt',
                'Font: Fake | notwoff.woff2 | 400 | normal | fonts/OFL.txt',
                'Font: Huge | huge.woff2 | 400 | normal | fonts/OFL.txt',
                'Font: Unlicensed | testsans.woff2 | 400 | normal | LICENCE.txt',
                'Font: Bad"Name | testsans.woff2 | 400 | normal | fonts/OFL.txt',
                'Font: Heavy | testsans.woff2 | 900 100 | normal | fonts/OFL.txt',
                'Font: Slanted | testsans.woff2 | 400 | oblique | fonts/OFL.txt',
                'Font: Short | testsans.woff2 | 400',
                'Font: Otf | test.otf | 400 | normal | fonts/OFL.txt',
                'Font: Again | testsans.woff2 | 400 | normal | fonts/OFL.txt',
                '',
            ]) . file_get_contents(self::GOOD . '/pack.txt'));
            $pack = SitePack::fromDirectory($root);
            $problems = implode("\n", $pack->problems());
            foreach ([
                "pack.txt line 1: font file 'fonts/gone.woff2' is not in the pack.",
                "pack.txt line 2: 'fonts/notwoff.woff2' is not a WOFF2 font",
                "pack.txt line 3: 'fonts/huge.woff2' is 513 KB; a pack font may be at most 512 KB.",
                "pack.txt line 4: licence file 'LICENCE.txt' is not in the pack",
                "pack.txt line 5: font family 'Bad\"Name' must be letters, digits, spaces and hyphens.",
                "pack.txt line 6: font weight '900 100' must be one number",
                "pack.txt line 7: font style must be normal or italic, not 'oblique'.",
                "pack.txt line 8: a Font line is",
                "pack.txt line 9: font file 'test.otf' must be a .woff2 file name",
                // Line 10 is good; the fixture's own Font line for the same file comes later.
                "font file 'testsans.woff2' is listed twice; keep one Font line for it.",
            ] as $expected) {
                assertStringContains($expected, $problems);
            }
            assertSame(false, $pack->isUsable(), 'a bad Font line stops the pack, so the site shows plain with the problem in Tools');
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testPackCheckCommandReportsAndSetsItsExitStatus(): void
    {
        $run = static function (string $arguments): array {
            exec(escapeshellarg(dirname(__DIR__) . '/v3') . ' pack ' . $arguments . ' 2>&1', $output, $status);
            return [$status, implode("\n", $output)];
        };
        [$status, $output] = $run('check ' . escapeshellarg(self::GOOD));
        assertSame(0, $status);
        assertStringContains('Status: ok', $output);
        assertStringContains('Site-ID: testgarden', $output);
        assertStringContains('Theme: gardennight | Garden Night | dark | garden (themes/garden.css)', $output);
        assertStringContains('Font: Test Sans | fonts/testsans.woff2 | 100 900 | normal (licence fonts/OFL.txt)', $output);
        assertStringContains('Search indexing: on', $output);
        [$status, $output] = $run('check ' . escapeshellarg(self::BROKEN));
        assertSame(1, $status);
        assertStringContains('Problem: pack.txt line 3:', $output);
        assertStringContains('Warning: pack.txt line 11:', $output);
        [$status] = $run('');
        assertSame(2, $status);
    }

    public function testSearchIndexingOffHidesTheSiteEvenWhileThePackIsBroken(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-indexing-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(self::GOOD) . ' ' . escapeshellarg($root . '/pack'));
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $packText = (string) file_get_contents($root . '/pack/pack.txt');
        $old = getenv('FORUM_SITE_PACK');
        $robots = static function () use ($root): string {
            \ForumRewrite\ActiveSitePack::reset();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/robots.txt');
            return (string) ob_get_clean();
        };
        try {
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            putenv('FORUM_SITE_PACK=' . $root . '/pack');
            assertSame("User-agent: *\nAllow: /\n\n# Agents start at /llms.txt\n", $robots(), 'a pack without the key is indexed');
            assertSame(true, \ForumRewrite\ActiveSitePack::searchIndexingAllowed());

            file_put_contents($root . '/pack/pack.txt', $packText . "Search-Indexing: off\n");
            $pack = SitePack::fromDirectory($root . '/pack');
            assertSame([], $pack->problems());
            assertSame(false, $pack->searchIndexing());
            assertSame("User-agent: *\nDisallow: /\n", $robots());
            assertSame(false, \ForumRewrite\ActiveSitePack::searchIndexingAllowed());

            // A pack with problems isn't used (the site shows plain), but it still keeps crawlers out.
            file_put_contents($root . '/pack/pack.txt', $packText . "Search-Indexing: off\nDisplay-Name: Twice\n");
            assertSame("User-agent: *\nDisallow: /\n", $robots());
            assertSame(null, \ForumRewrite\ActiveSitePack::pack());

            // Anything but on or off is a problem naming its line, and counts as off.
            $lines = substr_count($packText, "\n") + 1;
            file_put_contents($root . '/pack/pack.txt', $packText . "Search-Indexing: Off\n");
            $pack = SitePack::fromDirectory($root . '/pack');
            assertSame(["pack.txt line {$lines}: Search-Indexing 'Off' must be 'on' or 'off'."], $pack->problems());
            assertSame(false, $pack->searchIndexing());

            file_put_contents($root . '/pack/pack.txt', $packText . "Search-Indexing: on\n");
            assertSame("User-agent: *\nAllow: /\n\n# Agents start at /llms.txt\n", $robots());
        } finally {
            putenv($old === false ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $old);
            \ForumRewrite\ActiveSitePack::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testPackThemesAreServedPairedAndOnBakedPages(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-site-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $old = getenv('FORUM_SITE_PACK');
        putenv('FORUM_SITE_PACK=' . self::GOOD);
        \ForumRewrite\ActiveSitePack::reset();
        try {
            assertSame(null, \ForumRewrite\ActiveSitePack::assetError());
            $public = dirname(__DIR__) . '/public/assets/';
            assertSame(hash_file('sha256', self::GOOD . '/themes/garden.css'), hash_file('sha256', $public . 'pack-garden.css'));
            assertSame(hash_file('sha256', self::GOOD . '/favicon.png'), hash_file('sha256', $public . 'pack-favicon.png'));
            $paths = \ForumRewrite\View\ThemeRegistry::stylesheetPaths();
            assertSame('/assets/pack-garden.css', $paths['garden']);
            assertSame('/assets/pack-garden.css', $paths['gardennight'], 'Garden Night shares Garden\'s file');
            assertSame('gardennight', \ForumRewrite\View\ThemeRegistry::counterpart('garden'));
            assertSame('gloss', \ForumRewrite\View\ThemeRegistry::counterpart('glossdark'), 'built-in pairs unchanged');

            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/threads/root-001');
            $html = (string) ob_get_clean();
            // The page (and so its baked copy) carries the pack's themes in its theme map, fingerprinted.
            assertSame(1, preg_match('#/assets/pack-garden\.[0-9a-f]{12}\.css#', $html));
            assertStringContains('gardennight', $html);
            assertStringContains('Garden Night', $html);
        } finally {
            putenv($old === false ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $old);
            \ForumRewrite\ActiveSitePack::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testPackFontsAreServedWithTheirFontFaceStylesheet(): void
    {
        $old = getenv('FORUM_SITE_PACK');
        putenv('FORUM_SITE_PACK=' . self::GOOD);
        \ForumRewrite\ActiveSitePack::reset();
        try {
            assertSame(null, \ForumRewrite\ActiveSitePack::assetError());
            $public = dirname(__DIR__) . '/public/assets/';
            assertSame(hash_file('sha256', self::GOOD . '/fonts/testsans.woff2'), hash_file('sha256', $public . 'pack-testsans.woff2'));
            assertSame(false, is_file($public . 'pack-OFL.txt'), 'licences stay in the pack');
            assertSame('/assets/pack-fonts.css', \ForumRewrite\ActiveSitePack::fontStylesheet());
            assertSame(['/assets/pack-testsans.woff2'], \ForumRewrite\ActiveSitePack::fontFiles());
            $css = (string) file_get_contents($public . 'pack-fonts.css');
            assertStringContains('font-family: "Test Sans";', $css);
            assertStringContains('font-weight: 100 900;', $css);
            assertStringContains('font-display: optional;', $css);
            // The font's URL carries its content hash, so a changed font is never served from an old cache entry.
            assertSame(1, preg_match('#url\("/assets/pack-testsans\.[0-9a-f]{12}\.woff2"\) format\("woff2"\)#', $css));
            $written = filemtime($public . 'pack-fonts.css');
            touch($public . 'pack-fonts.css', $written - 60);
            \ForumRewrite\ActiveSitePack::reset();
            \ForumRewrite\ActiveSitePack::pack();
            clearstatcache();
            assertSame($written - 60, filemtime($public . 'pack-fonts.css'), 'an unchanged stylesheet is not rewritten');

            // The fingerprinted font is served as a font.
            $root = sys_get_temp_dir() . '/site-pack-font-serve-' . bin2hex(random_bytes(6));
            mkdir($root, 0700);
            exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
            try {
                preg_match('#/assets/pack-testsans\.[0-9a-f]{12}\.woff2#', $css, $match);
                $front = new \ForumRewrite\Host\FrontController(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3', $root . '/static', dirname(__DIR__) . '/public');
                ob_start();
                $front->handle('GET', $match[0]);
                $body = (string) ob_get_clean();
                assertSame('wOF2', substr($body, 0, 4));
            } finally {
                exec('rm -rf ' . escapeshellarg($root));
            }
        } finally {
            putenv($old === false ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $old);
            \ForumRewrite\ActiveSitePack::reset();
        }
    }

    public function testPackFontsLoadOnlyWhileTheFlagIsOn(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-font-flag-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $oldPack = getenv('FORUM_SITE_PACK');
        $oldFlag = getenv('FORUM_PACK_FONTS_ENABLED');
        $render = static function (string $path) use ($root): string {
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', $path);
            return (string) ob_get_clean();
        };
        try {
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();

            putenv('FORUM_SITE_PACK=' . self::GOOD);
            putenv('FORUM_PACK_FONTS_ENABLED=1');
            \ForumRewrite\ActiveSitePack::reset();
            // The thread page is the source of its baked copy, so baked pages carry the same links.
            foreach (['/', '/threads/root-001', '/about/'] as $path) {
                $html = $render($path);
                assertSame(1, preg_match_all('#<link id="pack-fonts" rel="stylesheet" href="/assets/pack-fonts\.[0-9a-f]{12}\.css">#', $html), $path . ': one font stylesheet');
                assertSame(1, preg_match_all('#<link rel="preload" href="/assets/pack-testsans\.[0-9a-f]{12}\.woff2" as="font" type="font/woff2" crossorigin>#', $html), $path . ': one font preload');
            }
            // The preload names the same hashed file as the stylesheet, so a build that ships the page ships the font.
            preg_match('#/assets/pack-testsans\.[0-9a-f]{12}\.woff2#', $render('/threads/root-001'), $preloaded);
            assertStringContains($preloaded[0], (string) file_get_contents(dirname(__DIR__) . '/public/assets/pack-fonts.css'));

            putenv('FORUM_PACK_FONTS_ENABLED=0');
            foreach (['/', '/threads/root-001', '/about/'] as $path) {
                $html = $render($path);
                assertSame(false, str_contains($html, 'pack-fonts'), $path . ': flag off, no font stylesheet');
                assertSame(false, str_contains($html, '.woff2'), $path . ': flag off, no font file named');
            }

            putenv('FORUM_SITE_PACK');
            putenv('FORUM_PACK_FONTS_ENABLED=1');
            \ForumRewrite\ActiveSitePack::reset();
            $html = $render('/threads/root-001');
            assertSame(false, str_contains($html, 'pack-fonts') || str_contains($html, '.woff2'), 'no pack: the flag does nothing');
        } finally {
            putenv($oldPack === false ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $oldPack);
            putenv($oldFlag === false ? 'FORUM_PACK_FONTS_ENABLED' : 'FORUM_PACK_FONTS_ENABLED=' . $oldFlag);
            \ForumRewrite\ActiveSitePack::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testPackAboutIconAndCopyShowOnTheSite(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-about-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        $old = getenv('FORUM_SITE_PACK');
        putenv('FORUM_SITE_PACK=' . self::GOOD);
        \ForumRewrite\ActiveSitePack::reset();
        try {
            $profile = \ForumRewrite\SiteProfileRegistry::active();
            assertSame('pack', \ForumRewrite\PresentationSlotRegistry::resolve($profile, 'editorial'));
            assertSame('/assets/pack-favicon.png', \ForumRewrite\View\FaviconRegistry::resolve($profile));
            assertSame('image/png', \ForumRewrite\View\FaviconRegistry::manifestIcons($profile)[0]['type']);
            assertSame('A small test site loaded from a site pack.', \ForumRewrite\ProfilePresentationContent::siteDescription($profile));
            assertSame(['title' => 'Test Garden is resting', 'heading' => 'Test Garden is resting', 'message' => 'Come back in a minute.'], \ForumRewrite\ProfilePresentationContent::busy($profile));
            $about = \ForumRewrite\ProfilePresentationContent::about($profile);
            assertSame('short', $about['variant']);
            assertSame('Test Garden is a test site loaded from a site pack.', $about['shortParagraphs'][0]);
            assertSame([['label' => 'Example', 'url' => 'https://example.org/']], $about['socialLinks']);

            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/about/');
            $html = (string) ob_get_clean();
            assertStringContains('About Test Garden', $html);
            assertStringContains('It exists so v3', $html);
            assertStringContains('href="https://example.org/"', $html);
            // Icons aren't fingerprinted (as with the built-in favicons).
            assertStringContains('<link rel="icon" href="/assets/pack-favicon.png"', $html);
        } finally {
            putenv($old === false ? 'FORUM_SITE_PACK' : 'FORUM_SITE_PACK=' . $old);
            \ForumRewrite\ActiveSitePack::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testToolsSaysWhichPackIsLiveOrWhyItIsNot(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-tools-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
        $old = ['FORUM_SITE_PACK' => getenv('FORUM_SITE_PACK'), 'FORUM_SITE_ID' => getenv('FORUM_SITE_ID')];
        $page = static function (string $pack, ?string $siteId = null) use ($root): string {
            putenv('FORUM_SITE_PACK=' . $pack);
            putenv($siteId === null ? 'FORUM_SITE_ID' : 'FORUM_SITE_ID=' . $siteId);
            \ForumRewrite\ActiveSitePack::reset();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/tools/codebase/');
            return (string) ob_get_clean();
        };
        try {
            $html = $page(self::GOOD, 'zenmemes');
            assertStringContains('<strong>Site pack:</strong> Test Garden (<code>testgarden</code>); <code>FORUM_SITE_ID</code> is ignored while it is set', $html);
            assertStringNotContains('site-pack-details', $html);

            $html = $page(self::BROKEN);
            assertStringContains("didn't load, so the site shows plain. Run <code>./v3 pack check</code>", $html);
            assertStringContains('<details class="site-pack-details"><summary>Details</summary><pre>step: site pack load&#10;problem: pack.txt line 12:', $html);
            assertStringContains('pack.txt line 3: Site-ID &#039;plain&#039; is a built-in v3 site', $html);
            assertStringNotContains(self::BROKEN, $html, 'the pack folder path stays off the web page');
        } finally {
            foreach ($old as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            \ForumRewrite\ActiveSitePack::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function testCommitIsReadFromAPackThatIsItsOwnRepository(): void
    {
        $root = sys_get_temp_dir() . '/site-pack-git-' . bin2hex(random_bytes(6));
        try {
            exec('cp -r ' . escapeshellarg(self::GOOD) . ' ' . escapeshellarg($root));
            assertSame(null, SitePack::fromDirectory($root)->commit());
            exec('cd ' . escapeshellarg($root) . ' && git init -q && git -c user.name=t -c user.email=t@example.org add -A && git -c user.name=t -c user.email=t@example.org commit -qm pack 2>&1');
            assertSame(1, preg_match('/^[0-9a-f]{40}$/', (string) SitePack::fromDirectory($root)->commit()));
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
