// The Port Lobsters bookmarklet on a saved Lobsters story page: the whole
// thread, a selection, and a page that isn't a Lobsters story. Each port file
// it sends must parse with PortFile and put every comment under its parent.
// Run: node tests/browser/thread_port_lobsters_bookmarklet.mjs  (CHROMIUM_PATH overrides Chrome's path)
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright-core';

const project = new URL('../..', import.meta.url).pathname;
const fixture = name => fs.readFileSync(project + 'tests/fixtures/lobsters/' + name, 'utf8');

// The one-line script packed from public/bookmarklets/lobsters-port.js, as the Bookmarklets page gets it.
const packed = mode => execFileSync('php', ['-r', `require '${project}autoload.php'; echo ForumRewrite\\Tools\\Bookmarklets::script('lobsters-port', $argv[1]);`, mode]).toString();

// Build the bookmarklet the way the Bookmarklets page does, and the copied form
// (whitespace and line breaks collapsed) too, since that is what people paste.
function bookmarklet(mode, copied = false) {
  const copyButton = { addEventListener(_, cb) { copyButton.click = cb; }, focus() {} };
  const link = { getAttribute: n => ({ 'data-bookmarklet-kind': 'lobsters-port', 'data-bookmarklet-mode': mode, 'data-bookmarklet-script': packed(mode) })[n], setAttribute: (n, v) => { link.href = v; },
    closest: () => ({ querySelector: () => copyButton }) };
  let clipboard = '';
  vm.runInNewContext(fs.readFileSync(project + 'public/assets/tools_bookmarklets.js', 'utf8'), {
    window: { location: { origin: 'https://forum.test' } },
    document: { addEventListener(_, cb) { cb(); }, querySelectorAll: () => [link] },
    navigator: { clipboard: { writeText: t => { clipboard = t; return Promise.resolve(); } } }, setTimeout() {}, clearTimeout() {},
  });
  assert.ok(link.href.startsWith('javascript:/*forum.test*/'));
  if (!copied) return decodeURIComponent(link.href.slice('javascript:/*forum.test*/'.length));
  copyButton.click({ preventDefault() {} });
  assert.ok(clipboard.startsWith('javascript:/*forum.test*/'), 'copy button wrote the bookmarklet');
  return clipboard.slice('javascript:/*forum.test*/'.length);
}

function parse(portText) {
  const php = `require '${project}autoload.php'; $p = ForumRewrite\\Port\\PortFile::parse(stream_get_contents(STDIN));
    echo json_encode(['format' => $p->format, 'site' => $p->siteName(), 'title' => $p->threadTitle, 'link' => $p->threadLink, 'points' => $p->points, 'commentCount' => $p->sourceCommentCount,
      'rootIsComment' => $p->rootIsComment(), 'addresses' => array_map(fn ($i) => $p->itemAddress($i->id), $p->items), 'items' => array_map(fn ($i) => (array) $i, $p->items)]);`;
  return JSON.parse(execFileSync('php', ['-r', php], { input: portText }).toString());
}

const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
try {
  const context = await browser.newContext();
  const sent = [];
  await context.route('https://lobste.rs/**', route => route.fulfill({ status: 200, contentType: 'text/html', body: fixture('story.html') }));
  await context.route('https://forum.test/**', route => {
    sent.push({ url: route.request().url(), method: route.request().method(), body: route.request().postData() || '' });
    route.fulfill({ status: 200, contentType: 'text/html', body: '<p>ok</p>' });
  });
  const page = await context.newPage();
  const alerts = [];
  page.on('dialog', d => { alerts.push(d.message()); d.dismiss(); });
  const run = async (mode = 'same-window', copied = false) => {
    const before = sent.length;
    await page.evaluate(bookmarklet(mode, copied));
    if (alerts.length) return null;
    await page.waitForFunction(() => location.host === 'forum.test').catch(() => {});
    assert.equal(sent.length, before + 1, 'one form sent');
    const last = sent.at(-1);
    assert.equal(last.method, 'POST');
    assert.equal(last.url, 'https://forum.test/port');
    return parse(new URLSearchParams(last.body).get('port'));
  };

  // Story page: everything, nested.
  await page.goto('https://lobste.rs/s/abc123/a_test_story');
  let port = await run();
  assert.equal(port.format, 'lobsters-v1');
  assert.equal(port.site, 'Lobsters');
  assert.equal(port.title, 'A test story');
  assert.equal(port.link, 'https://lobste.rs/s/abc123');
  assert.equal(port.points, 42);
  assert.equal(port.commentCount, 7);
  assert.equal(port.rootIsComment, false);
  assert.deepEqual(Object.fromEntries(port.items.map(i => [i.id, i.parent])),
    { abc123: null, c0001: 'abc123', c0002: 'c0001', c0003: 'c0002', c0004: 'c0001', c0005: 'c0004', c0006: 'abc123', c0007: 'c0006' });
  assert.deepEqual(port.addresses.slice(0, 2), ['https://lobste.rs/s/abc123', 'https://lobste.rs/c/c0001']);
  const byId = Object.fromEntries(port.items.map(i => [i.id, i]));
  assert.equal(byId.abc123.author, 'storyteller');
  assert.equal(byId.abc123.createdAt, '2026-01-01T00:00:00Z', 'times come from data-at-unix, not the Central-time text');
  assert.equal(byId.abc123.title, 'A test story');
  assert.equal(byId.abc123.link, 'https://example.com/story');
  assert.equal(byId.abc123.text, "The story's own text.");
  assert.equal(byId.c0001.author, 'alice');
  assert.equal(byId.c0001.createdAt, '2026-01-01T14:00:00Z');
  assert.equal(byId.c0001.text, 'First top-level comment.\n\nWith a https://example.com/a/very/long/path link and the docs (https://example.com/docs).');
  assert.equal(byId.c0002.text, '> First top-level comment.\n\nA reply to alice.', 'quotes keep a > prefix; reply links are left out');
  assert.equal(byId.c0003.text, 'Nested deeper, with code:\n\necho hi\n\n- one\n- two');
  assert.equal(byId.c0004.author, 'dave');
  assert.equal(byId.c0004.text, '[Comment removed by its author]');
  assert.equal(byId.c0006.text, 'Second top-level comment.\n\n%% looks like a separator');
  assert.equal(byId.c0007.createdAt, '2026-01-01T00:00:00Z', 'a comment with no readable time takes the root time');

  // The copied bookmarklet (line breaks collapsed) sends the same file, in a new window.
  await page.goto('https://lobste.rs/s/abc123/a_test_story');
  const copied = await run('new-window', true);
  assert.deepEqual(copied.items, port.items);

  // A selection inside comment c0002 ports it and its replies only.
  await page.goto('https://lobste.rs/s/abc123/a_test_story');
  await page.evaluate(() => {
    const text = document.querySelector('#c_c0002 .comment_text p:last-child').firstChild;
    const range = document.createRange();
    range.setStart(text, 2); range.setEnd(text, 7);
    getSelection().removeAllRanges(); getSelection().addRange(range);
  });
  port = await run();
  assert.deepEqual(port.items.map(i => [i.id, i.parent]), [['c0002', null], ['c0003', 'c0002']]);
  assert.equal(port.title, 'A test story');
  assert.equal(port.link, 'https://lobste.rs/s/abc123');
  assert.equal(port.rootIsComment, true);
  assert.deepEqual(port.addresses, ['https://lobste.rs/c/c0002', 'https://lobste.rs/c/c0003']);
  assert.equal(port.items[0].title, '');
  assert.equal(port.commentCount, 7, 'the discussion count is distinct from the selected replies');

  // Not a Lobsters story page: an alert, nothing sent.
  await page.goto('https://lobste.rs/t/privacy');
  const count = sent.length;
  assert.equal(await run(), null);
  assert.match(alerts[0], /Open a Lobsters thread first/);
  assert.equal(sent.length, count);
  console.log('thread_port_lobsters_bookmarklet: ok');
} finally {
  await browser.close();
}
