<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ActiveToyPacks;
use ForumRewrite\ToyInstaller;

final class ToyInstallerTest
{
    public function testAddingAPackPutsItInUseAndAddingAgainUpdatesIt(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $this->pack($root . '/marbles', 'marble');
            $added = $installer->add($root . '/marbles/');
            assertSame('added', $added['result']);
            assertSame($root . '/installed/marbles', $added['pack']->path());
            assertSame(['marble'], array_keys(ActiveToyPacks::toys()));
            assertSame('unchanged', $installer->add($root . '/marbles')['result']);

            $this->commit($root . '/marbles', 'index.html', '<h1>two</h1>');
            assertSame('updated', $installer->add($root . '/marbles')['result']);
            assertStringContains('two', ActiveToyPacks::toys()['marble']['pack']->document('marble'));
            assertSame(['.', '..', 'marbles'], scandir($root . '/installed'), 'no unfinished copies are left');
        });
    }

    public function testUpdatingUsesTheAddressThePackCameFrom(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $this->pack($root . '/marbles', 'marble');
            $installer->add($root . '/marbles');
            assertSame('unchanged', $installer->update('marbles')['result']);
            $this->commit($root . '/marbles', 'index.html', '<h1>two</h1>');
            assertSame('updated', $installer->update('marbles')['result']);
            assertStringContains('two', ActiveToyPacks::toys()['marble']['pack']->document('marble'));
            foreach (['../marbles', '.', 'nope'] as $name) assertStringContains('Installed: marbles', $this->refusal(static fn () => $installer->update($name)));
            exec('git -C ' . escapeshellarg($root . '/installed/marbles') . ' remote remove origin');
            assertStringContains('marbles has no Git address to update from.', $this->refusal(static fn () => $installer->update('marbles')));
        });
    }

    public function testUpdateWaitsOnlyForAVersionThatIsNotInstalledOrNotKnown(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $waiting = static fn (): bool => ToyInstaller::updateWaiting(\ForumRewrite\ToyPack::fromFolder($root . '/installed/marbles'));
            $file = $root . '/installed.versions.txt';
            $this->pack($root . '/marbles', 'marble');
            $installer->add($root . '/marbles');
            assertSame(false, $waiting(), 'just installed');
            assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', ToyInstaller::checkedAt($root . '/installed')), 'an install is remembered with its time');
            unlink($file);
            assertSame(true, $waiting(), 'never checked');
            assertSame('', ToyInstaller::checkedAt($root . '/installed'));
            $installer->check(60);
            assertSame(false, $waiting());

            $this->commit($root . '/marbles', 'index.html', '<h1>two</h1>');
            $installer->check(60);
            assertSame(false, $waiting(), 'a recent answer is used again');
            $installer->check(0);
            assertSame(true, $waiting());
            assertStringContains('<h1>marble</h1>', ActiveToyPacks::toys()['marble']['pack']->document('marble'), 'a check installs nothing');
            $installer->update('marbles');
            assertSame(false, $waiting());

            rename($root . '/marbles', $root . '/gone');
            $installer->check(0);
            assertSame(true, $waiting(), 'no answer');
            assertSame(1, preg_match('/^Pack: marbles\nError: .+\nChecked-At: \S+Z\n/', (string) file_get_contents($file)));

            $this->pack($root . '/other', 'glass');
            $installer->remove('marbles');
            $installer->add($root . '/other');
            assertStringNotContains('marbles', (string) file_get_contents($file));
        });
    }

    public function testABrokenUpdateLeavesTheWorkingToy(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $this->pack($root . '/marbles', 'marble');
            $installer->add($root . '/marbles');
            $this->commit($root . '/marbles', 'index.html', '<script src="gone.js"></script>');
            $error = $this->refusal(static fn () => $installer->add($root . '/marbles'));
            assertStringContains("marbles has mistakes, so nothing was changed:\nindex.html line 1: 'gone.js' is not in the pack.", $error);
            assertStringContains('<h1>marble</h1>', ActiveToyPacks::toys()['marble']['pack']->document('marble'));
            assertSame(['.', '..', 'marbles'], scandir($root . '/installed'));
        });
    }

    public function testClashesAndBadAddressesAreRefusedBeforeAnythingChanges(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $this->pack($root . '/marbles', 'marble');
            $this->pack($root . '/other/marbles', 'glass');
            $this->pack($root . '/again', 'marble');
            $installer->add($root . '/marbles');
            assertStringContains('Remove it first: ./v3 toys remove marbles', $this->refusal(static fn () => $installer->add($root . '/other/marbles')));
            assertStringContains("toy 'marble' is already in {$root}/installed/marbles.", $this->refusal(static fn () => $installer->add($root . '/again')));
            assertStringContains('Could not fetch file://' . $root . '/none', $this->refusal(static fn () => $installer->add('file://' . $root . '/none')));
            foreach (['ext::sh -c id', 'http://example.com/a', 'marbles', '--upload-pack=id', 'https://example.com/..'] as $address) {
                assertSame(1, preg_match('/^(Not a Git address|No pack name)/', $this->refusal(static fn () => $installer->add($address))), $address);
            }
            assertSame(['.', '..', 'marbles'], scandir($root . '/installed'));
        });
    }

    public function testRemovingAPackTakesItOutOfUse(): void
    {
        $this->withFolder(function (string $root, ToyInstaller $installer): void {
            $this->pack($root . '/marbles', 'marble');
            $installer->add($root . '/marbles');
            foreach (['../marbles', '.', 'nope'] as $name) assertStringContains('Installed: marbles', $this->refusal(static fn () => $installer->remove($name)));
            $installer->remove('marbles');
            assertSame([], ActiveToyPacks::toys());
            assertSame(['.', '..'], scandir($root . '/installed'));
            assertTrue(is_file($root . '/marbles/pack.txt'));
        });
    }

    public function testTheCommandAddsAPackAndRefreshesSavedPages(): void
    {
        $this->withFolder(function (string $root): void {
            $run = static function (string $arguments) use ($root): array {
                exec('FORUM_SITE_ID=plain FORUM_STATIC_HTML_ROOT=' . escapeshellarg($root . '/static') . ' FORUM_REPOSITORY_ROOT=' . escapeshellarg($root . '/repo')
                    . ' ' . escapeshellarg(dirname(__DIR__) . '/v3') . ' toys ' . $arguments . ' 2>&1', $output, $status);
                return [$status, implode("\n", $output)];
            };
            assertSame([0, 'No toy packs. Add one: ./v3 toys add <Git address>'], $run('check'));
            $slug = 'marble-' . bin2hex(random_bytes(4));
            $this->pack($root . '/marbles', $slug);
            mkdir($root . '/static');
            file_put_contents($root . '/static/index.html', 'saved before the pack');
            try {
                assertSame([0, 'Added ' . ucfirst($slug) . "\nPlay: /toys/"], $run('add ' . escapeshellarg($root . '/marbles')));
                assertSame(false, is_file($root . '/static/index.html'));
                assertStringContains('Status: ok', $run('check')[1]);

                mkdir($root . '/repo/records/instance', 0700, true);
                file_put_contents($root . '/repo/' . \ForumRewrite\Canonical\CanonicalPathResolver::featureFlags(), "Schema: site-feature-flags-v1\n\nFORUM_TOYS_ENABLED: false\n");
                assertStringContains('Toys is turned off on this site.', $run('add ' . escapeshellarg($root . '/marbles'))[1]);
                assertSame([0, 'Removed marbles.'], $run('remove marbles'));
            } finally {
                exec('rm -rf ' . escapeshellarg(dirname(__DIR__) . '/public/assets/toys') . '/' . $slug . '-*');
            }
            assertSame(2, $run('add')[0]);
            assertSame(1, $run('add not-an-address')[0]);
        });
    }

    private function refusal(callable $action): string
    {
        try {
            $action();
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
        return 'nothing was refused';
    }

    private function pack(string $folder, string $slug): void
    {
        mkdir($folder, 0700, true);
        exec('git init -q ' . escapeshellarg($folder));
        copy(__DIR__ . '/fixtures/toy_pack/icon.png', $folder . '/icon.png');
        file_put_contents($folder . '/pack.txt', "Schema: toy-pack-v1\nToy: {$slug} | " . ucfirst($slug) . " | index.html | icon.png | A test toy.\n");
        $this->commit($folder, 'index.html', "<h1>{$slug}</h1>");
    }

    private function commit(string $folder, string $file, string $contents): void
    {
        file_put_contents($folder . '/' . $file, $contents);
        $git = 'git -C ' . escapeshellarg($folder) . ' -c user.name=Test -c user.email=test@example.com -c commit.gpgsign=false ';
        exec($git . 'add . && ' . $git . 'commit -qm Change 2>&1', $output, $status);
        assertSame(0, $status, implode("\n", $output));
    }

    /** @param callable(string, ToyInstaller): void $test */
    private function withFolder(callable $test): void
    {
        $root = sys_get_temp_dir() . '/toy-installer-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        $root = (string) realpath($root);
        $previous = getenv('FORUM_TOY_PACKS');
        putenv('FORUM_TOY_PACKS= ');
        putenv('FORUM_TOY_INSTALL_ROOT=' . $root . '/installed');
        ActiveToyPacks::reset();
        try {
            $test($root, new ToyInstaller($root . '/installed'));
        } finally {
            putenv($previous === false ? 'FORUM_TOY_PACKS' : 'FORUM_TOY_PACKS=' . $previous);
            putenv('FORUM_TOY_INSTALL_ROOT');
            ActiveToyPacks::reset();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
