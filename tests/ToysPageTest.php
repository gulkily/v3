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
            assertSame(1, preg_match('#<li class="tool-launcher-item" data-toy="probe" data-toy-document="(/assets/toys/probe-[0-9a-f]{12}/toy\.txt)" data-toy-icon="(/assets/toys/probe-[0-9a-f]{12}/icon\.png)">\s*<a class="tool-launcher-button" href="/toys/probe/"><img src="\2" alt="" width="24" height="24">Probe</a>#', $page));
            assertSame(1, preg_match('#Says what a toy can reach\. <span class="meta">[0-9.]+ KiB · Everything here: CC0</span>#', $page));
            assertStringContains('<noscript><p>Needs JavaScript.</p></noscript>', $page);
            assertStringContains('href="/toys/">Toys</a>', $get('/recent/'));
            assertStringNotContains(self::PACK, $page);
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
        $settings = ['FORUM_TOY_PACKS' => $packs, FeatureFlagRegistry::TOYS_ENABLED => $flag ? 'true' : 'false', 'FORUM_SITE_ID' => 'plain'];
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
