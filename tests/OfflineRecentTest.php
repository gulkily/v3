<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/OfflineRecentFixture.php';
require_once __DIR__ . '/Support/RenderDefinitionFixtures.php';

use ForumRewrite\Offline\PublicOfflineSnapshotBuilder;

/**
 * Recent opens offline from the saved archive (offline_public_navigation, FORUM_OFFLINE_RECENT_ENABLED):
 * the worker's route, the reader's pages, the rows' markup and the update merge.
 */
final class OfflineRecentTest
{
    public function testOfflineRecentGoesToTheReaderOnlyWhenTheKeptShellSaysSo(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
global.self = { location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' }, addEventListener() {} };
let shell = null;
global.caches = { open: async () => ({ match: async (key) => {
  const url = String(key.url || key);
  if (url.includes('/offline/missing/')) return new Response('Not on this device');
  if (url.includes('/offline/reader')) return shell === null ? undefined : new Response(shell);
  return undefined;
} }) };
global.fetch = async () => { throw new Error('offline'); };
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  const answer = async (path) => (await (await networkFirstNavigation({ request: new Request('https://forum.test' + path), waitUntil() {} })).text());
  const on = '<section data-offline-reader data-offline-recent="1">reader</section>';
  const off = '<section data-offline-reader data-offline-recent="0">reader</section>';
  for (const path of ['/recent', '/recent/', '/recent/?page=3']) {
    shell = on; if ((await answer(path)) !== on) throw new Error('flag on: ' + path + ' did not get the reader');
    shell = off; if ((await answer(path)) !== 'Not on this device') throw new Error('flag off: ' + path + ' got the reader');
    shell = null; if ((await answer(path)) !== 'Not on this device') throw new Error('no shell: ' + path);
  }
  // Recent online is never the reader's: it is not a reader route for instant launch.
  if (supportsOfflineNavigation(new URL('https://forum.test/recent/'))) throw new Error('Recent became a reader route');
  shell = on;
  for (const path of ['/recent/extra', '/gallery/', '/activity/']) {
    if ((await answer(path)) !== 'Not on this device') throw new Error(path + ' got the reader');
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
NODE;
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/service_worker.js') . ' 2>&1', $output, $code);
        if ($code !== 0) throw new RuntimeException(implode("\n", $output));
    }

    public function testTheReaderPagesThroughTheArchiveAndDrawsTheServersRows(): void
    {
        [$sourcePath, $targetPath, $source] = OfflineRecentFixture::source();
        $work = $targetPath . '.work';
        mkdir($work);
        try {
            // Replies whose thread is unavailable are left out of the archive (PublicOfflineSnapshotBuilderTest); without them the lists are equal.
            $source->exec("DELETE FROM posts WHERE post_id IN ('missing-context', 'hidden-context')");
            // 130 more replies, so the list runs to three pages.
            $post = $source->prepare("INSERT INTO posts (post_id,thread_id,parent_id,created_at,subject,body,board_tags_json,sequence_number,author_label,is_hidden,attribution_counted) VALUES (?,'new-thread','new-thread',?,NULL,?,'[]',?,'guest',0,1)");
            for ($i = 1; $i <= 130; $i++) {
                $post->execute([sprintf('more-%03d', $i), sprintf('2026-11-%02dT%02d:00:00Z', 1 + intdiv($i, 24), $i % 24), 'More <text> & ' . $i, 100 + $i]);
            }
            (new PublicOfflineSnapshotBuilder())->build($sourcePath, $targetPath);
            $legacy = $work . '/legacy.sqlite3';
            copy($targetPath, $legacy);
            (new PDO('sqlite:' . $legacy))->exec('DROP TABLE recent_rows');

            $live = [];
            $number = 1;
            do {
                $page = \ForumRewrite\ReadModel\RecentPostRepository::page($source, $number, 50);
                $items = \ForumRewrite\Http\RecentPageController::present($page['items']);
                $live[] = ['ids' => array_column($items, 'post_id'), 'html' => implode('', array_map(
                    static fn (array $item): string => RenderDefinitionFixtures::render(dirname(__DIR__) . '/templates', ['partial' => 'partials/recent_entry.php', 'data' => ['item' => $item], 'layer' => false]),
                    $items,
                ))];
                $number++;
            } while ($page['has_next']);
            file_put_contents($work . '/live.json', json_encode($live, JSON_THROW_ON_ERROR));
            $pendingChip = (new \ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator())->isEnabled(\ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED);

            $script = <<<'JS'
const fs = require('fs'), vm = require('vm'), assert = require('assert/strict');
const [project, archive, legacy, liveFile, pendingChip] = process.argv.slice(2);
global.window = {}; global.document = {addEventListener(){}};
for (const file of ['render/helpers.js', 'render/definitions.js', 'offline_reader.js']) {
  vm.runInThisContext(fs.readFileSync(project + '/public/assets/' + file, 'utf8'));
}
const forumRender = window.forumRender || globalThis.forumRender;
const api = window.forumOfflineSnapshot;
const live = JSON.parse(fs.readFileSync(liveFile, 'utf8'));
require(project + '/public/assets/sql-wasm.js')({locateFile: f => project + '/public/assets/' + f}).then(SQL => {
  const database = new SQL.Database(fs.readFileSync(archive));
  assert.equal(live.length, 3);
  const helpers = forumRender.helpers({ pendingChipApproval: pendingChip === '1' });
  live.forEach((expected, index) => {
    const page = api.savedRecentPage(database, index === 0 ? null : String(index + 1));
    assert.deepEqual(page.items.map(item => item.post_id), expected.ids, 'page ' + (index + 1) + ' lists the live posts in order');
    assert.equal(page.items.map(item => forumRender.definitions.recent_entry({ item }, helpers)).join(''), expected.html, 'page ' + (index + 1) + ' rows match the server');
    assert.equal(page.previous, index === 0 ? null : index);
    assert.equal(page.next, index === live.length - 1 ? null : index + 2);
  });
  for (const value of ['', 'bad', '0', '01', '2x', [], null]) assert.equal(api.savedRecentPage(database, value).number, 1);
  const past = api.savedRecentPage(database, '9');
  assert.deepEqual([past.items.length, past.previous, past.next], [0, 8, null]);
  assert.equal(api.savedRecentPage(new SQL.Database(fs.readFileSync(legacy)), null), null, 'an archive without the list draws nothing');
  console.log('ok');
}).catch(error => { console.error(error); process.exit(1); });
JS;
            file_put_contents($work . '/pages.cjs', $script);
            exec('node ' . escapeshellarg($work . '/pages.cjs') . ' ' . implode(' ', array_map('escapeshellarg', [dirname(__DIR__), $targetPath, $legacy, $work . '/live.json', $pendingChip ? '1' : '0'])) . ' 2>&1', $output, $code);
            if ($code !== 0) throw new RuntimeException(implode("\n", $output));
        } finally {
            $source = null;
            array_map('unlink', glob($work . '/*') ?: []);
            @rmdir($work);
            @unlink($sourcePath);
            @unlink($targetPath);
        }
    }

    public function testAnUpdateReplacesItsThreadsRowsAndNeverStartsOrKeepsAPartialList(): void
    {
        [$sourcePath, $targetPath, $source] = OfflineRecentFixture::source();
        $work = $targetPath . '.work';
        mkdir($work);
        try {
            $builder = new PublicOfflineSnapshotBuilder();
            $builder->build($sourcePath, $work . '/base.sqlite3');
            $source->exec("UPDATE posts SET is_hidden = 1 WHERE post_id = 'reply-3'");
            $source->exec("INSERT INTO posts (post_id,thread_id,parent_id,created_at,subject,body,board_tags_json,sequence_number,author_label,is_hidden,attribution_counted) VALUES ('reply-new','old-thread','old-thread','2026-12-01T00:00:00Z',NULL,'New reply','[]',999,'guest',0,1)");
            $builder->buildUpdate($sourcePath, $work . '/update.sqlite3');
            copy($work . '/base.sqlite3', $work . '/legacy.sqlite3');
            (new PDO('sqlite:' . $work . '/legacy.sqlite3'))->exec('DROP TABLE recent_rows');
            copy($work . '/update.sqlite3', $work . '/update-off.sqlite3');
            (new PDO('sqlite:' . $work . '/update-off.sqlite3'))->exec('DROP TABLE recent_rows');

            $script = <<<'JS'
const fs = require('fs'), vm = require('vm'), assert = require('assert/strict');
const [project, work] = process.argv.slice(2);
global.window = {}; global.document = {addEventListener(){}};
vm.runInThisContext(fs.readFileSync(project + '/public/assets/offline_reader.js', 'utf8'));
const api = window.forumOfflineSnapshot;
require(project + '/public/assets/sql-wasm.js')({locateFile: f => project + '/public/assets/' + f}).then(SQL => {
  const open = name => new SQL.Database(fs.readFileSync(work + '/' + name + '.sqlite3'));
  const ids = database => (database.exec('SELECT post_id FROM recent_rows ORDER BY created_at DESC, post_id DESC')[0] || {values: []}).values.map(row => row[0]);
  const hasList = database => Boolean(database.exec("SELECT name FROM sqlite_master WHERE name = 'recent_rows'")[0]);

  const base = open('base');
  const before = ids(base);
  assert.ok(before.includes('reply-3') && !before.includes('reply-new'));
  api.applyUpdate(base, open('update'));
  api.applyUpdate(base, open('update'));
  const after = ids(base);
  assert.equal(after[0], 'reply-new', 'the new reply is first');
  assert.ok(!after.includes('reply-3'), 'the hidden reply is gone');
  assert.deepEqual(after.filter(id => id !== 'reply-new').sort(), before.filter(id => id !== 'reply-3').sort(), 'other rows stay');
  assert.equal(api.savedRecentPage(base, null).items[0].post_id, 'reply-new');

  const legacy = open('legacy');
  api.applyUpdate(legacy, open('update'));
  assert.equal(hasList(legacy), false, 'a base without the list never gets a partial one');
  assert.equal(api.savedRecentPage(legacy, null), null);

  const retired = open('base');
  api.applyUpdate(retired, open('update-off'));
  assert.equal(hasList(retired), false, 'an update without the list retires the base list');
  console.log('ok');
}).catch(error => { console.error(error); process.exit(1); });
JS;
            file_put_contents($work . '/merge.cjs', $script);
            exec('node ' . escapeshellarg($work . '/merge.cjs') . ' ' . escapeshellarg(dirname(__DIR__)) . ' ' . escapeshellarg($work) . ' 2>&1', $output, $code);
            if ($code !== 0) throw new RuntimeException(implode("\n", $output));
        } finally {
            $source = null;
            array_map('unlink', glob($work . '/*') ?: []);
            @rmdir($work);
            @unlink($sourcePath);
            @unlink($targetPath);
        }
    }

    /** One Recent row definition: the reader calls the compiled definition and holds no row markup. */
    public function testTheReaderHoldsNoRecentRowMarkup(): void
    {
        $reader = (string) file_get_contents(__DIR__ . '/../public/assets/offline_reader.js');
        assertStringContains('definitions.recent_entry(', $reader);
        foreach (['recent-entry', 'thread-row__', 'started a thread', ' replied'] as $markup) {
            assertSame(false, str_contains($reader, $markup), $markup);
        }
    }

    public function testTheReaderShellCarriesTheFlagAndTheRenderScripts(): void
    {
        $template = (string) file_get_contents(__DIR__ . '/../templates/pages/offline_reader.php');
        assertStringContains('data-offline-recent="<?= ($offlineRecent ?? false) ? \'1\' : \'0\' ?>"', $template);
        $controller = (string) file_get_contents(__DIR__ . '/../src/ForumRewrite/Http/OfflineReaderController.php');
        assertStringContains("'/assets/render/definitions.js',\n                '/assets/offline_reader.js'", $controller);
    }
}
