<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\Http\CodebaseStateController;

final class ActiveToyPacksTest
{
    private const GOOD = __DIR__ . '/fixtures/toy_pack';
    private const BROKEN = __DIR__ . '/fixtures/toy_pack_broken';

    public function testTwoPacksLoadAndABrokenOneIsLeftOutWithItsReason(): void
    {
        $this->withPacks(function (string $root): string {
            $this->smallPack($root . '/second', 'marble');
            return self::GOOD . '/, tests/fixtures/toy_pack_broken,' . $root . '/second';
        }, static function (string $root): void {
            assertSame([self::GOOD, $root . '/second'], array_map(static fn ($pack): string => $pack->path(), ActiveToyPacks::packs()));
            assertSame(['probe', 'spinner', 'marble'], array_keys(ActiveToyPacks::toys()));
            $problems = implode("\n", ActiveToyPacks::problems());
            assertStringContains('tests/fixtures/toy_pack_broken: pack.txt line 5: unknown key', $problems);
            assertStringNotContains($root, $problems);
        });
    }

    public function testNothingListedMeansNoToysAndNoProblems(): void
    {
        $this->withPacks(static fn (): string => ' ', static function (): void {
            assertSame([], ActiveToyPacks::packs());
            assertSame([], ActiveToyPacks::problems());
            assertSame(null, CodebaseStateController::toyPackState(sys_get_temp_dir()));
        });
    }

    public function testAToyNameTakenByAnEarlierPackLeavesTheLaterPackOut(): void
    {
        $this->withPacks(function (string $root): string {
            $this->smallPack($root . '/again', 'spinner');
            return self::GOOD . ',' . $root . '/again';
        }, static function (string $root): void {
            assertSame(1, count(ActiveToyPacks::packs()));
            assertSame([$root . "/again: pack.txt: toy 'spinner' is already in " . self::GOOD . '; give one of them another slug.'], ActiveToyPacks::problems());
        });
    }

    public function testToysArePublishedByContentAndRewrittenOnlyWhenTheyChange(): void
    {
        $this->withPacks(function (string $root): string {
            $this->smallPack($root . '/pack', 'marble');
            return $root . '/pack';
        }, static function (string $root): void {
            $first = ActiveToyPacks::publish('marble', $root . '/public');
            assertSame(null, $first['error']);
            assertSame(1, preg_match('#^/assets/toys/marble-[0-9a-f]{12}/toy\.txt$#', $first['document']));
            assertSame(dirname($first['document']) . '/icon.png', $first['icon']);
            $file = $root . '/public' . $first['document'];
            assertStringContains('<h1>marble</h1>', (string) file_get_contents($file));
            assertSame(filesize($file) + filesize($root . '/public' . $first['icon']), $first['bytes']);
            // Nothing the web server could run as a page, and nothing else from the pack.
            assertSame(['.', '..', 'icon.png', 'toy.txt'], scandir(dirname($file)));

            touch($file, 1000000000);
            assertSame($first, ActiveToyPacks::publish('marble', $root . '/public'));
            clearstatcache();
            assertSame(1000000000, filemtime($file), 'an unchanged toy is not written again');

            file_put_contents($file, 'cut short');
            ActiveToyPacks::publish('marble', $root . '/public');
            assertStringContains('<h1>marble</h1>', (string) file_get_contents($file), 'a damaged copy is repaired');

            // A changed toy gets a new address. The old one stays for devices still saving it, then goes.
            file_put_contents($root . '/pack/index.html', '<h1>marble two</h1>');
            $second = ActiveToyPacks::publish('marble', $root . '/public');
            assertTrue($second['document'] !== $first['document']);
            assertTrue(is_file($file));
            mkdir($root . '/public/assets/toys/marble-run-0123456789ab');
            touch($root . '/public/assets/toys/marble-run-0123456789ab', time() - 90 * 86400);
            touch(dirname($file), time() - 31 * 86400);
            file_put_contents($root . '/pack/index.html', '<h1>marble three</h1>');
            ActiveToyPacks::publish('marble', $root . '/public');
            clearstatcache();
            assertSame(false, is_dir(dirname($file)));
            assertTrue(is_file($root . '/public' . $second['document']));
            assertTrue(is_dir($root . '/public/assets/toys/marble-run-0123456789ab'), "another toy's folder is left alone");
        });
    }

    public function testAnUnwritableWebRootIsAPlainErrorNotACrash(): void
    {
        $this->withPacks(static fn (): string => self::GOOD, static function (string $root): void {
            file_put_contents($root . '/public/assets/toys', 'a file where the folder should be');
            $error = ActiveToyPacks::publish('spinner', $root . '/public')['error'];
            assertStringContains('Could not write ' . $root . '/public/assets/toys/spinner-', (string) $error);
            assertStringContains('check that public/assets is writable.', (string) $error);
            assertStringContains('Could not write', (string) CodebaseStateController::toyPackState($root . '/public')['assetError']);
        });
    }

    public function testToolsNamesPacksAndProblemsWithoutTheirFolders(): void
    {
        $this->withPacks(static fn (): string => self::GOOD . ',' . self::BROKEN, static function (string $root): void {
            exec('cp -r ' . escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1') . ' ' . escapeshellarg($root . '/repo'));
            (new \ForumRewrite\ReadModel\ReadModelBuilder($root . '/repo', $root . '/read.sqlite3', new \ForumRewrite\Canonical\CanonicalRecordRepository($root . '/repo')))->rebuild();
            ob_start();
            (new \ForumRewrite\Application(dirname(__DIR__), $root . '/repo', $root . '/read.sqlite3'))->handle('GET', '/tools/codebase/');
            $html = (string) ob_get_clean();
            assertStringContains('<strong>Toy pack:</strong> Probe, Spinner</p>', $html);
            assertStringContains('left out because of a mistake in it. Run <code>./v3 toys check</code>', $html);
            assertStringContains('step: toy pack load&#10;problem: &lt;toy pack 2&gt;: pack.txt line 2:', $html);
            assertStringNotContains(self::GOOD, $html, 'pack folder paths stay off the web page');
        });
    }

    private function smallPack(string $folder, string $slug): void
    {
        mkdir($folder, 0700, true);
        copy(self::GOOD . '/icon.png', $folder . '/icon.png');
        file_put_contents($folder . '/index.html', "<h1>{$slug}</h1>");
        file_put_contents($folder . '/pack.txt', "Schema: toy-pack-v1\nToy: {$slug} | " . ucfirst($slug) . " | index.html | icon.png | A test toy.\n");
    }

    /**
     * @param callable(string): string $packs builds packs in the temporary folder and returns FORUM_TOY_PACKS
     * @param callable(string): void $test
     */
    private function withPacks(callable $packs, callable $test): void
    {
        $root = sys_get_temp_dir() . '/toy-packs-' . bin2hex(random_bytes(6));
        mkdir($root . '/public/assets', 0700, true);
        $previous = getenv('FORUM_TOY_PACKS');
        putenv('FORUM_TOY_INSTALL_ROOT=' . $root . '/installed');
        try {
            putenv('FORUM_TOY_PACKS=' . $packs($root));
            ActiveToyPacks::reset();
            $test($root);
        } finally {
            putenv('FORUM_TOY_INSTALL_ROOT');
            putenv($previous === false ? 'FORUM_TOY_PACKS' : 'FORUM_TOY_PACKS=' . $previous);
            ActiveToyPacks::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
