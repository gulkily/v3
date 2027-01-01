<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Application;
use ForumRewrite\Host\FrontController;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

final class ToysPageTest
{
    private const PACK = __DIR__ . '/fixtures/toy_pack';

    public function testTheToysPageListsEveryToyAndTheNavLinksToIt(): void
    {
        $this->withSite(true, self::PACK, function (callable $get): void {
            $page = $get('/toys/');
            assertStringContains('<title>Toys</title>', $page);
            assertStringContains('class="nav-link is-active" href="/toys/"', $page);
            assertSame(1, preg_match('#<li class="tool-launcher-item" data-toy="probe" data-toy-document="(/assets/toys/probe-[0-9a-f]{12}/toy\.txt)" data-toy-icon="(/assets/toys/probe-[0-9a-f]{12}/icon\.png)" data-toy-thread="">\s*<div class="toy-head">\s*<img src="\2" alt="" width="56" height="56">\s*<h2><a href="/toys/probe/" target="_top" tabindex="-1">Probe</a></h2>#', $page));
            assertStringContains('<a class="tool-launcher-button" href="/toys/probe/" target="_top" aria-label="Open Probe">Open</a>', $page);
            assertStringContains('<p>Says what a toy can reach.</p>', $page);
            assertSame(1, preg_match('#data-toy-keep="probe" checked> Keep offline \([0-9.]+ KiB\)</label>#', $page));
            assertStringNotContains('CC0', $page); // licences are in the pack and in `./v3 toys check`, not on the page
            assertOrdered($page, 'class="toy-offline"', 'class="toy-links"');
            assertStringContains('<noscript><p>Needs JavaScript.</p></noscript>', $page);
            assertStringContains('href="/toys/">Toys</a>', $get('/recent/'));
            assertStringNotContains(self::PACK, $page);
        });
    }

    public function testOnlyAnInstalledPackHasAnUpdateButton(): void
    {
        $this->withSite(true, '', static function (callable $get, string $root): void {
            exec('cp -r ' . escapeshellarg(self::PACK) . ' ' . escapeshellarg($root . '/pack') . ' && cd ' . escapeshellarg($root . '/pack')
                . ' && git init -q && git add . && git -c user.name=T -c user.email=t@example.invalid commit -qm one');
            (new \ForumRewrite\ToyInstaller($root . '/installed'))->add($root . '/pack');
            assertSame(2, substr_count($get('/toys/'), 'class="toy-update" data-toy-newest>'), 'the newest version is installed');
            assertSame(1, preg_match('/ data-toys-checked="\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ"/', $get('/toys/')), 'the page says when that was looked at');
            assertSame($get('/toys/'), $get('/toys/'), 'two copies of an unchanged page are the same');
            unlink($root . '/installed.versions.txt');
            ActiveToyPacks::reset();
            $page = $get('/toys/');
            assertStringContains(' data-toys-checked=""', $page);
            assertSame(2, substr_count($page, 'class="toy-update">'), 'nobody knows, so Update shows');
            foreach (['probe', 'spinner'] as $slug) assertStringContains('<button type="button" data-toy-update="' . $slug . '"', $page);
        });
        // A folder listed in FORUM_TOY_PACKS is read in place, so there is nothing to fetch.
        $this->withSite(true, self::PACK, static fn (callable $get) => assertStringNotContains('data-toy-update=', $get('/toys/')));
    }

    public function testTheWorkerReadsThePagesItKeeps(): void
    {
        $this->withSite(true, self::PACK, static function (callable $get, string $root): void {
            file_put_contents($root . '/list.html', $get('/toys/'));
            file_put_contents($root . '/toy.html', $get('/toys/spinner/'));
            $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
global.self = { location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' }, addEventListener() {} };
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const address = (path) => toyAddress(new URL(path, 'https://forum.test'));
const toys = listedToys(fs.readFileSync(process.argv[2], 'utf8'));
toyStates = async () => ({ probe: 'saved', spinner: 'off' });
withToyStates(new Response(fs.readFileSync(process.argv[2], 'utf8'), { headers: { 'Content-Type': 'text/html' } })).then(async (page) => {
  const html = await page.text();
  process.stdout.write(JSON.stringify({
    toys, document: toyDocument(fs.readFileSync(process.argv[3], 'utf8')),
    files: toys.every((toy) => TOY_FILE.test(toy.document) && TOY_FILE.test(toy.icon)),
    addresses: ['/toys', '/toys/', '/toys/spinner', '/toys/spinner/', '/toys/a/b', '/toysy/', '/'].map(address),
    states: [...html.matchAll(/ data-toy-state="([a-z]+)"/g)].map((match) => match[1]),
    checked: [...html.matchAll(/ data-toy-keep="([a-z]+)" checked/g)].map((match) => match[1]),
  }));
});
NODE;
            $command = 'node -e ' . implode(' ', array_map('escapeshellarg', [$script, dirname(__DIR__) . '/public/service_worker.js', $root . '/list.html', $root . '/toy.html']));
            exec($command . ' 2>&1', $output, $code);
            assertSame(0, $code, implode("\n", $output));
            $read = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
            assertSame(['probe', 'spinner'], array_column($read['toys'], 'slug'));
            assertSame($read['toys'][1]['document'], $read['document']);
            assertSame(true, $read['files']);
            assertSame(['', '', 'spinner', 'spinner', null, null, null], $read['addresses']);
            assertSame(['saved', 'off'], $read['states']);
            assertSame(['probe'], $read['checked']);
        });
    }

    public function testAToyRunsOnlyInTheSandboxedFrame(): void
    {
        $this->withSite(true, self::PACK, static function (callable $get): void {
            $page = $get('/toys/probe/');
            assertStringContains('<title>Probe</title>', $page);
            assertSame(1, preg_match('#data-toy-document="/assets/toys/probe-[0-9a-f]{12}/toy\.txt"#', $page));
            // The whole tag: anything added here, above all allow-same-origin, could hand a toy the reader's keys.
            assertStringContains('<iframe class="toy-frame" title="Probe" sandbox="allow-scripts" referrerpolicy="no-referrer" data-toy-frame></iframe>', $page);
            assertSame(1, preg_match('#<a class="toy-back" href="/toys/" aria-label="Back"><span aria-hidden="true">&\#8249;</span><img src="data:image/x-icon;base64,([A-Za-z0-9+/=]{100,})" alt=""#', $page));
            assertStringNotContains('data:text/javascript', $page, 'the page never carries the toy itself');
            assertSame($get('/toys/probe'), $page);
            foreach (['/toys/nope/', '/toys/probe/more', '/toys/Probe/'] as $path) assertStringContains('<title>Not Found</title>', $get($path));
            assertStringContains('<a href="/toys/">Play with a toy</a>', $get('/no-such-page/'));
        });
    }

    public function testWithTheFlagOffOrNoPackNothingChanges(): void
    {
        foreach ([[false, self::PACK], [true, ''], [true, __DIR__ . '/fixtures/toy_pack_broken']] as [$flag, $packs]) {
            $this->withSite($flag, $packs, static function (callable $get): void {
                foreach (['/toys', '/toys/', '/toys/probe/'] as $path) assertStringContains('<title>Not Found</title>', $get($path));
                assertStringNotContains('/toys/', $get('/recent/'));
                assertStringNotContains('/toys/', $get('/no-such-page/'));
            });
        }
    }

    public function testToyFilesAreServedAsTextAndOnlyWhileTheFlagIsOn(): void
    {
        $this->withSite(true, self::PACK, function (callable $get, string $root): void {
            $document = ActiveToyPacks::publish('probe', dirname(__DIR__) . '/public')['document'];
            $front = static function (string $path) use ($root): string {
                ob_start();
                (new FrontController(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3', $root . '/static'))->handle('GET', $path);
                return (string) ob_get_clean();
            };
            assertStringContains('<h1>Probe</h1>', $front($document));
            assertStringContains('PNG', $front(dirname($document) . '/icon.png'));
            foreach (['/../toy.txt', '/toy.html', '/pack.txt'] as $other) {
                assertStringContains('Not Found', $front(dirname($document) . $other));
            }
            putenv(FeatureFlagRegistry::TOYS_ENABLED . '=false');
            assertStringNotContains('<h1>Probe</h1>', $front($document));
        });
    }

    /** @param callable(callable(string): string, string): void $test */
    private function withSite(bool $flag, string $packs, callable $test): void
    {
        $root = sys_get_temp_dir() . '/toys-page-' . bin2hex(random_bytes(6));
        mkdir($root . '/static', 0700, true);
        exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
        (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
        $settings = ['FORUM_TOY_PACKS' => $packs, 'FORUM_TOY_INSTALL_ROOT' => $root . '/installed', FeatureFlagRegistry::TOYS_ENABLED => $flag ? 'true' : 'false', 'FORUM_SITE_ID' => 'plain'];
        $previous = [];
        foreach ($settings as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        ActiveToyPacks::reset();
        try {
            $test(static function (string $path) use ($root): string {
                ob_start();
                (new Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', $path);
                return (string) ob_get_clean();
            }, $root);
        } finally {
            foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            ActiveToyPacks::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
