<?php

declare(strict_types=1);

final class OfflineSnapshotPresentationTest
{
    /** @return array<int, array<string, mixed>> */
    private function tagGroups(): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.window = {};
global.document = { addEventListener() {} };
vm.runInThisContext(source);
const rows = [
  ['t1', 'One', '', 0, '2026-01-01T00:00:00Z', 'A', '2026-01-01T00:00:00Z', '["TOPIC","topic","Topic"]', '["GENERAL","topic"]', 0],
  ['t2', 'Two', '', 0, '2026-01-02T00:00:00Z', 'B', '2026-01-02T00:00:00Z', '["topic"]', '["General"]', 0],
  ['t3', 'Three', '', 0, '2026-01-03T00:00:00Z', 'C', '2026-01-03T00:00:00Z', '["bug"]', 'not json', 0],
  ['t4', 'Four', '', 0, '2026-01-04T00:00:00Z', 'D', '2026-01-04T00:00:00Z', '[]', '["general"]', 0],
  ['t5', 'Five', '', 0, '2026-01-05T00:00:00Z', 'E', '2026-01-05T00:00:00Z', '[]', '["general"]', 0],
  ['t6', 'Six', '', 0, '2026-01-06T00:00:00Z', 'F', '2026-01-06T00:00:00Z', '[]', '["general"]', 0],
  ['t7', 'Seven', '', 0, '2026-01-07T00:00:00Z', 'G', '2026-01-07T00:00:00Z', '[]', '["general"]', 0],
  ['t8', 'Eight', '', 0, '2026-01-08T00:00:00Z', 'H', '2026-01-08T00:00:00Z', '["CONSTRUCTOR"]', '["constructor"]', 0]
];
const database = { exec() { return [{ values: rows }]; } };
const groups = window.forumOfflineSnapshot.tagGroups(database).map((group) => ({
  tag: group.tag, count: group.count, ids: group.threads.map((thread) => thread.id),
  previewIds: group.previewThreads.map((thread) => thread.id), hasMore: group.hasMore, href: group.href
}));
process.stdout.write(JSON.stringify(groups));
NODE;

        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Snapshot presentation helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTagGroupsMatchSavedBoardTagAndLabelSemantics(): void
    {
        $groups = $this->tagGroups();

        assertSame('general', $groups[0]['tag']);
        assertSame(6, $groups[0]['count']);
        assertSame(['t7', 't6', 't5', 't4', 't2', 't1'], $groups[0]['ids']);
        assertSame(['t7', 't6', 't5', 't4', 't2'], $groups[0]['previewIds']);
        assertSame(true, $groups[0]['hasMore']);
        assertSame('/tags/general', $groups[0]['href']);
        assertSame('topic', $groups[1]['tag']);
        assertSame(2, $groups[1]['count']);
        assertSame(['t2', 't1'], $groups[1]['ids']);
        assertSame('bug', $groups[2]['tag']);
        assertSame(1, $groups[2]['count']);
        assertSame('constructor', $groups[3]['tag']);
        assertSame(1, $groups[3]['count']);
        assertSame(['t8'], $groups[3]['ids']);
    }

    public function testBoardUrlsPreserveNormalRouteAndSelectedState(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.window = {};
global.document = { addEventListener() {} };
vm.runInThisContext(source);
const api = window.forumOfflineSnapshot;
process.stdout.write(JSON.stringify({
  root: api.normalBoardUrl(api.boardPathFromPathname('/'), { view: 'liked', sort: 'top' }),
  threads: api.normalBoardUrl(api.boardPathFromPathname('/threads/'), { view: 'all', sort: 'oldest' }),
  noSlash: api.normalBoardUrl(api.boardPathFromPathname('/threads'), { view: 'liked', sort: 'newest' }),
  unsupported: api.boardPathFromPathname('/tags/'),
  thread: api.normalThreadUrl('thread id')
}));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Board URL helper failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('/?view=liked&sort=top', $result['root']);
        assertSame('/threads/?view=all&sort=oldest', $result['threads']);
        assertSame('/threads?view=liked&sort=newest', $result['noSlash']);
        assertSame('', $result['unsupported']);
        assertSame('/threads/thread%20id', $result['thread']);
    }

    public function testReaderRevisionUsesCachedShellFingerprintWithSafeFallback(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.window = {};
global.document = { addEventListener() {} };
vm.runInThisContext(source);
const api = window.forumOfflineSnapshot;
const shell = {
  querySelector(selector) {
    return selector === '[data-offline-reader]' ? {
      getAttribute(name) { return name === 'data-reader-revision' ? '/assets/offline_reader.123456789abc.js' : ''; }
    } : null;
  }
};
process.stdout.write(JSON.stringify({
  revision: api.readerRevisionFromShell(shell),
  absent: api.readerRevisionFromShell({ querySelector() { return null; } }),
  invalid: api.readerRevisionFromShell(null)
}));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Reader revision helper failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('/assets/offline_reader.123456789abc.js', $result['revision']);
        assertSame('unknown', $result['absent']);
        assertSame('unknown', $result['invalid']);
    }

    public function testCompactOfflineIndicatorsUseStableLabelsAndFallbacks(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.window = {};
global.document = { addEventListener() {} };
vm.runInThisContext(source);
const api = window.forumOfflineSnapshot;
process.stdout.write(JSON.stringify({
  archive: api.compactArchiveIndicator('2026-09-30T05:33:24Z'),
  archiveFallback: api.compactArchiveIndicator(''),
  reader: api.compactReaderIndicator('/assets/offline_reader.7d25a6f66fa7.js'),
  readerFallback: api.compactReaderIndicator('unknown')
}));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Compact offline indicator helper failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('archive 2026-09-30 05:33 UTC', $result['archive']);
        assertSame('archive unknown', $result['archiveFallback']);
        assertSame('reader 7d25a6f66fa7', $result['reader']);
        assertSame('reader unknown', $result['readerFallback']);
    }

    public function testTagsIndexRendersSavedGroupsAndEmptyState(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
function element(type) {
  return {
    type, children: [], className: '', dataset: {}, textContent: '', href: '', hidden: false,
    appendChild(child) { this.children.push(child); return child; },
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); },
    get firstChild() { return this.children[0] || null; }, setAttribute(name, value) { this[name] = value; }, addEventListener() {}
  };
}
global.window = {};
global.document = { addEventListener() {}, createElement: element, createTextNode(text) { return element('#text'); } };
vm.runInThisContext(source);
const rows = [
  ['t1', 'One', '', 0, '2026-01-01T00:00:00Z', 'A', '', '[]', '["general"]', 0],
  ['t2', 'Two', '', 0, '2026-01-02T00:00:00Z', 'B', '', '[]', '["general"]', 0],
  ['t3', 'Three', '', 0, '2026-01-03T00:00:00Z', 'C', '', '[]', '["general"]', 0],
  ['t4', 'Four', '', 0, '2026-01-04T00:00:00Z', 'D', '', '[]', '["general"]', 0],
  ['t5', 'Five', '', 0, '2026-01-05T00:00:00Z', 'E', '', '[]', '["general"]', 0],
  ['t6', 'Six', '', 0, '2026-01-06T00:00:00Z', 'F', '', '[]', '["general"]', 0]
];
const content = element('div');
window.forumOfflineSnapshot.renderTagsIndex({ content, database: { exec() { return [{ values: rows }]; } } });
const empty = element('div');
window.forumOfflineSnapshot.renderTagsIndex({ empty, content: empty, database: { exec() { return [{ values: [] }]; } } });
function collect(node, result) {
  if (node.type === 'a') result.links.push({ href: node.href, text: node.textContent });
  if (node.type === 'button') result.buttons.push({ disabled: node.disabled, text: node.textContent });
  if (node['aria-current']) result.current.push(node.textContent);
  if (node.textContent) result.text.push(node.textContent);
  node.children.forEach((child) => collect(child, result));
}
const rendered = { links: [], buttons: [], text: [], current: [] };
const emptyRendered = { links: [], buttons: [], text: [], current: [] };
collect(content, rendered);
collect(empty, emptyRendered);
process.stdout.write(JSON.stringify({ rendered, emptyRendered, hidden: content.hidden }));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Tags index renderer failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame(false, $result['hidden']);
        assertSame([
            ['href' => '/threads/?view=all&sort=newest', 'text' => 'All'],
            ['href' => '/threads/?view=liked&sort=newest', 'text' => 'Liked'],
            ['href' => '/threads/?view=all&sort=newest', 'text' => 'Newest'],
            ['href' => '/threads/?view=all&sort=oldest', 'text' => 'Oldest'],
            ['href' => '/threads/?view=all&sort=top', 'text' => 'Top'],
            ['href' => '/tags/', 'text' => 'Tags'],
            ['href' => '/tags/general', 'text' => '#general'],
            ['href' => '/threads/t6', 'text' => 'Six'],
            ['href' => '/threads/t5', 'text' => 'Five'],
            ['href' => '/threads/t4', 'text' => 'Four'],
            ['href' => '/threads/t3', 'text' => 'Three'],
            ['href' => '/threads/t2', 'text' => 'Two'],
        ], $result['rendered']['links']);
        assertSame([], $result['rendered']['buttons']);
        assertSame(['Tags'], $result['rendered']['current']);
        assertSame(true, in_array('showing 5 newest of 6', $result['rendered']['text'], true));
        assertSame(true, in_array('No tags were included in this saved snapshot. Reconnect to browse live tags.', $result['emptyRendered']['text'], true));
    }

    public function testTagResultRendersAllSavedThreadsAndMissingState(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
function element(type, text) {
  return {
    type, children: [], className: '', dataset: {}, textContent: text || '', href: '', hidden: false,
    appendChild(child) { this.children.push(child); return child; },
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); },
    get firstChild() { return this.children[0] || null; }, setAttribute(name, value) { this[name] = value; }, addEventListener() {}
  };
}
global.window = {};
global.document = { addEventListener() {}, createElement: element, createTextNode(text) { return element('#text', text); } };
vm.runInThisContext(source);
const rows = [
  ['t1', 'One', '', 0, '2026-01-01T00:00:00Z', 'A', '', '[]', '["general"]', 0],
  ['t2', 'Two', '', 0, '2026-01-02T00:00:00Z', 'B', '', '["topic"]', '[]', 0],
  ['t3', 'Three', '', 0, '2026-01-03T00:00:00Z', 'C', '', '["topic"]', '[]', 0]
];
const database = { exec() { return [{ values: rows }]; } };
const content = element('div');
const found = window.forumOfflineSnapshot.renderTagResult({ content, database, tag: 'ToPiC' });
const missing = element('div');
const missingFound = window.forumOfflineSnapshot.renderTagResult({ content: missing, database, tag: 'absent' });
function collect(node, result) {
  if (node.type === 'a') result.links.push({ href: node.href, text: node.textContent });
  if (node.textContent) result.text.push(node.textContent);
  node.children.forEach((child) => collect(child, result));
}
const rendered = { links: [], text: [] };
const missingRendered = { links: [], text: [] };
collect(content, rendered);
collect(missing, missingRendered);
process.stdout.write(JSON.stringify({
  found, missingFound, rendered, missingRendered,
  tag: window.forumOfflineSnapshot.tagFromPathname('/tags/TOPIC/'), mixed: window.forumOfflineSnapshot.tagFromPathname('/tags/Topic'), invalid: window.forumOfflineSnapshot.tagFromPathname('/tags/topic/extra')
}));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Tag-result renderer failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame(true, $result['found']);
        assertSame(false, $result['missingFound']);
        assertSame('topic', $result['tag']);
        assertSame('topic', $result['mixed']);
        assertSame(true, in_array('#topic', $result['rendered']['text'], true));
        assertSame('', $result['invalid']);
        assertSame([
            ['href' => '/tags/', 'text' => 'Back to Tags'],
            ['href' => '/threads/', 'text' => 'Back to Board'],
            ['href' => '/threads/t3', 'text' => 'Three'],
            ['href' => '/threads/t2', 'text' => 'Two'],
        ], $result['rendered']['links']);
        assertSame(true, in_array('This tag is not included in the saved snapshot. Reconnect to browse live results.', $result['missingRendered']['text'], true));
    }

    public function testThreadDetailRendersPostBodyLineBreaksLikeOnlineView(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
function element(type) {
  return {
    type, children: [], className: '', dataset: {}, textContent: '', innerHTML: '', href: '', hidden: false,
    appendChild(child) { this.children.push(child); return child; },
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); },
    get firstChild() { return this.children[0] || null; }, setAttribute(name, value) { this[name] = value; }, addEventListener() {}
  };
}
global.window = {};
global.document = { addEventListener() {}, createElement: element };
vm.runInThisContext(source);
const rows = [
  ['p1', null, 'My Title', 'My Title\n\nFirst paragraph line.\nSecond line of paragraph.', 'A', '2026-01-01T00:00:00Z'],
  ['p2', 'p1', '', 'A reply with a <script> tag & an "quote".', 'B', '2026-01-02T00:00:00Z'],
  ['p3', 'p1', '', 'Image-v1: ' + 'a'.repeat(64) + ' png 68 1 1 %3Cpixel%3E', 'B', '2026-01-02T00:00:00Z'],
  ['p4', 'p1', '', 'Image-v1: ' + 'b'.repeat(64) + ' jpg 68 1 1\nPhoto-Camera: Cam <1>\nPhoto-Taken: 2026-11-14T16:12:08-05:00\nPhoto-Location: 42.353600 -71.116700\nAfter', 'B', '2026-01-02T00:00:00Z'],
  ['p5', 'p1', '', 'Image-v1: ' + 'c'.repeat(64) + ' jpg 68 1 1\nPhoto-Camera: Solo', 'B', '2026-01-02T00:00:00Z']
];
const database = {
  exec(sql) {
    if (sql.indexOf('FROM threads') !== -1) return [{ values: [['2026-01-02T00:00:00Z', 1]] }];
    return [{ values: rows }];
  }
};
const content = element('div');
window.forumOfflineSnapshot.renderThreadDetail({
  content, database, threadId: 'p1', setStatus() {}
});
// offline_images: the same thread when the device holds a copy of the first and third images.
window.forumOfflineSnapshot.setSavedImages(['a'.repeat(64), 'c'.repeat(64)]);
const saved = element('div');
window.forumOfflineSnapshot.renderThreadDetail({
  content: saved, database, threadId: 'p1', setStatus() {}
});
process.stdout.write(JSON.stringify({
  rootBody: content.children[0].children[1].innerHTML,
  replyBody: content.children[1].children[1].innerHTML,
  imageBody: content.children[2].children[1].innerHTML,
  photoBody: content.children[3].children[1].innerHTML,
  singleBody: content.children[4].children[1].innerHTML,
  savedImageBody: saved.children[2].children[1].innerHTML,
  savedPhotoBody: saved.children[3].children[1].innerHTML,
  savedSingleBody: saved.children[4].children[1].innerHTML
}));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Thread detail renderer failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame("First paragraph line.<br>\nSecond line of paragraph.", $result['rootBody']);
        assertSame('A reply with a &lt;script&gt; tag &amp; an &quot;quote&quot;.', $result['replyBody']);
        assertSame('Image unavailable offline — &lt;pixel&gt;', $result['imageBody']);
        assertSame('Image unavailable offline<details class="post-photo-details-disclosure"><summary class="meta">Photo details</summary>Camera: Cam &lt;1&gt;<br>Taken: Nov 14, 2026, 4:12 PM<br>Location: 42.3536° N, 71.1167° W</details><br>' . "\nAfter", $result['photoBody']);
        assertSame("Image unavailable offline<br>\nCamera: Solo", $result['singleBody']);
        // A saved copy is shown in place of the text line; an image with no copy keeps the line.
        $a = str_repeat('a', 64);
        assertSame('<span class="post-image" data-image-reference="' . $a . '"><img src="/offline/image/' . $a . '" alt="&lt;pixel&gt;" width="1" height="1" style="max-width:100%;height:auto"><span class="meta">&lt;pixel&gt;</span></span>', $result['savedImageBody']);
        assertSame($result['photoBody'], $result['savedPhotoBody']);
        assertStringContains('<img src="/offline/image/' . str_repeat('c', 64) . '"', $result['savedSingleBody']);
        assertStringContains("</span><br>\nCamera: Solo", $result['savedSingleBody']);
    }
    public function testSavedTagPagesAreNumberedAndBounded(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm'), assert = require('assert/strict');
global.window = {}; global.document = {addEventListener(){}};
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const api = window.forumOfflineSnapshot;
const group = {tag:'news', threads:Array.from({length:65},(_,i)=>({id:'id-'+i,lastActivityAt:'2026-10-30'}))};
const a = api.savedTagPage(group, null);
const b = api.savedTagPage(group, String(a.next));
const c = api.savedTagPage(group, String(b.next));
assert.deepEqual([a.items.length,b.items.length,c.items.length],[25,25,15]);
assert.deepEqual([a.previous,a.next,b.next,c.next],[null,2,3,null]);
assert.equal(new Set([...a.items,...b.items,...c.items].map(t=>t.id)).size,65);
assert.deepEqual(api.savedTagPage(group,String(c.previous)).items,b.items);
for (const value of ['', 'bad', '0', '01', '2x', [], null]) assert.deepEqual(api.savedTagPage(group,value).items,a.items);
const past=api.savedTagPage(group,'9');assert.equal(past.past,true);assert.equal(past.items.length,0);
console.log('saved tag pagination ok');
NODE;
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js') . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
    }

}
