// Run with: node tests/browser/toys.mjs   (CHROMIUM_PATH sets another Chromium)
//   PLAYWRIGHT=/path/to/node_modules/playwright ENGINE=webkit node tests/browser/toys.mjs   runs it in WebKit or Firefox.
// Toys (docs/concepts/toy_pack.md): a toy runs in its sandboxed frame and reaches nothing of the
// site's, failures say what to do, and toys kept on the device play with the server gone.
// TOY_PACKS adds packs, for example TOY_PACKS=../v3-toy-trains; every listed toy must then play too.
// ONLY=<words> runs only the checks whose name has those words.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { once } from 'node:events';

const project = resolve(new URL('../..', import.meta.url).pathname);
const engine = process.env.ENGINE || 'chromium';
const playwright = createRequire(import.meta.url)(process.env.PLAYWRIGHT || 'playwright-core');
// Firefox drops an offline navigation whose preload fails, on any page, before the worker can answer it.
const fastNavigation = engine === 'firefox' ? 'false' : 'true';
const packs = ['tests/fixtures/toy_pack', ...(process.env.TOY_PACKS || '').split(',').filter(Boolean).map((path) => resolve(path))].join(',');
const root = mkdtempSync(join(tmpdir(), 'toys-'));
const probe = createServer().listen(0, '127.0.0.1'); await once(probe, 'listening');
const port = probe.address().port; await new Promise((done) => probe.close(done));
const base = `http://127.0.0.1:${port}`;
mkdirSync(join(root, 'static'));
cpSync(join(project, 'tests/fixtures/parity_minimal_v1'), join(root, 'repository'), { recursive: true });
for (const args of [['init'], ['add', '.'], ['commit', '-m', 'Initialize']]) {
  assert.equal(spawnSync('git', ['-C', join(root, 'repository'), '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', ...args]).status, 0);
}

let server = null;
async function start(flags = {}) {
  await stop();
  server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(project, 'public'), join(project, 'public/router.php')], {
    cwd: project, stdio: 'ignore',
    env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', FORUM_SITE_ID: 'zenmemes', FORUM_REPOSITORY_ROOT: join(root, 'repository'), FORUM_DATABASE_PATH: join(root, 'read.sqlite3'),
      FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3'),
      FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_FAST_NAVIGATION_ENABLED: fastNavigation, FORUM_NAV_CACHED_COPY_ENABLED: 'true', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'true',
      FORUM_TOYS_ENABLED: 'true', FORUM_TOY_PACKS: packs, ...flags },
    detached: true,
  });
  await until(() => new Promise((done) => { const s = createConnection(port, '127.0.0.1'); s.once('connect', () => { s.destroy(); done(true); }); s.once('error', () => done(false)); }), 'server start');
}
// The server gone, not offline emulation: what a worker or a frame still fetches then fails for real.
async function stop() {
  if (!server) return;
  const gone = once(server, 'exit');
  process.kill(-server.pid); server = null; await gone;
  // Its workers can answer a moment longer than it does.
  await until(() => new Promise((done) => { const s = createConnection(port, '127.0.0.1'); s.once('connect', () => { s.destroy(); done(false); }); s.once('error', () => done(true)); }), 'server stop');
}
async function until(check, label, ms = 30000) {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
}

const git = (...args) => spawnSync('git', ['-C', join(root, 'repository'), '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', ...args], { encoding: 'utf8' }).stdout.trim();
// How many posts hold a text.
const copies = (text) => git('grep', '-l', text, 'HEAD', '--', 'records/posts').split('\n').filter(Boolean).length;
// The fixture's operator tags a thread as a toy's.
let labels = 0;
function chooseThread(slug, thread = 'root-001') {
  const id = `thread-label-2026120100000${labels}-0000000${labels++}`;
  writeFileSync(join(root, 'repository/records/thread-labels', `${id}.txt`), `Record-ID: ${id}\nCreated-At: 2026-12-01T00:00:0${labels}Z\nThread-ID: ${thread}\nOperation: add\nLabels: toy-${slug}\nAuthor-Identity-ID: openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n\n`);
  git('add', '.'); git('commit', '-qm', id);
}

const failures = [];
async function check(name, run) {
  if (process.env.ONLY && !name.includes(process.env.ONLY)) return; // ONLY="screenshot" runs the checks named so
  // A check that failed with the server stopped must not fail the next one.
  if (!server) await start();
  try { await run(); console.log(`  ok   ${name}`); }
  catch (error) { failures.push(name); console.log(`  FAIL ${name}: ${String(error.message).split('\n').slice(0, 6).join(' ')}`); }
}
const toyFrame = async (page) => {
  await page.locator('[data-toy-playing]').waitFor({ timeout: 20000 });
  await until(() => page.frames().length > 1, 'toy frame');
  return page.frames().find((frame) => frame !== page.mainFrame());
};
const probed = async (page) => {
  const frame = await toyFrame(page);
  await until(() => frame.evaluate(() => window.probe && Object.keys(window.probe).length === 8).catch(() => false), 'probe results');
  return frame.evaluate(() => window.probe);
};

const browser = await playwright[engine].launch(engine === 'chromium'
  ? { executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] } : {});
console.log(`${engine} ${browser.version()}`);
try {
  await start();

  await check('a toy cannot reach storage, cookies, the page, the worker, or open or move windows', async () => {
    const context = await browser.newContext();
    await context.addCookies([{ name: 'readable_session', value: 'secret', url: base }]);
    const page = await context.newPage();
    await page.goto(`${base}/recent/`);
    await page.evaluate(() => localStorage.setItem('member-key', 'secret'));
    // A page that loads while the first worker takes over can lose files in WebKit; wait for it.
    await until(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller)), 'worker');
    await page.goto(`${base}/toys/probe/`);
    const reached = Object.entries(await probed(page)).filter(([, result]) => result !== 'blocked');
    assert.deepEqual(reached, []);
    assert.equal(page.url(), `${base}/toys/probe/`);
    assert.equal(context.pages().length, 1);
    await context.close();
  });

  await check('a toy document opened at its own address is text, not a page', async () => {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(`${base}/toys/`);
    const address = await page.locator('[data-toy="probe"]').getAttribute('data-toy-document');
    await page.goto(base + address);
    await page.waitForTimeout(500);
    assert.equal(await page.evaluate(() => typeof window.probe), 'undefined');
    await context.close();
  });

  await check('every toy listed plays at desktop and phone width', async () => {
    for (const width of [1280, 375]) {
      const context = await browser.newContext({ viewport: { width, height: 700 } });
      const page = await context.newPage();
      const errors = [];
      // Not the toys' faults: the probe's own refusals, headless Firefox having no WebGL, and WebKit
      // reporting the worker's update check when this test leaves the page before it ends.
      const ignored = { firefox: /WebGL/, webkit: /service_worker\.js due to access control/ }[engine];
      page.on('pageerror', (error) => { if (!page.url().includes('/probe/') && !ignored?.test(error.message)) errors.push(error.message); });
      await page.goto(`${base}/toys/`);
      for (const href of await page.locator('.toys-page a.tool-launcher-button').evaluateAll((links) => links.map((link) => link.getAttribute('href')))) {
        await page.goto(base + href);
        const frame = await toyFrame(page);
        await until(() => frame.evaluate(() => document.readyState === 'complete' && document.body.children.length > 0).catch(() => false), href);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${href} at ${width}: sideways overflow`);
      }
      assert.deepEqual(errors, []);
      await context.close();
    }
  });

  await check('in every theme a toy fills the window, with its back button on top', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 700 } });
    const page = await context.newPage();
    await page.goto(`${base}/toys/spinner/`);
    const { themes, key } = await page.evaluate(() => ({ themes: Object.keys(window.forumThemeStylesheetPaths), key: window.forumBrowserRuntime.themeStorageKey }));
    assert.ok(themes.length > 10);
    const wrong = [];
    for (const theme of themes) {
      await page.evaluate(([name, value]) => localStorage.setItem(name, value), [key, theme]);
      await page.goto(`${base}/toys/spinner/`, { waitUntil: 'load' });
      await toyFrame(page);
      for (const [width, height] of [[1280, 700], [375, 550]]) {
        await page.setViewportSize({ width, height });
        const seen = await page.evaluate(() => {
          const frame = document.querySelector('[data-toy-frame]');
          const close = document.querySelector('.toy-back');
          const box = frame.getBoundingClientRect();
          const at = close.getBoundingClientRect();
          const drawn = ['body', '.shell'].flatMap((selector) => ['::before', '::after'].map((part) => getComputedStyle(document.querySelector(selector), part)))
            .filter((style) => style.content !== 'none' && style.display !== 'none').length;
          return {
            fills: [box.left, box.top, box.right, box.bottom].join() === [0, 0, innerWidth, innerHeight].join(),
            corners: [[90, 112], [innerWidth - 2, 2], [2, innerHeight - 2], [innerWidth - 2, innerHeight - 2]].every(([x, y]) => document.elementFromPoint(x, y) === frame),
            close: close.contains(document.elementFromPoint(at.left + at.width / 2, at.top + at.height / 2)) && at.width >= 44 && at.height >= 44 && at.right <= 80 && at.bottom <= 60,
            clean: drawn === 0,
          };
        });
        if (!Object.values(seen).every(Boolean)) wrong.push(`${theme} ${width}: ${JSON.stringify(seen)}`);
      }
    }
    assert.deepEqual(wrong, []);
    await page.locator('.toy-back').click();
    await page.waitForURL(`${base}/toys/`);
    await context.close();
  });

  await check('a toy goes on from where it was left, and reaches only its own state', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    const open = async (slug) => {
      await page.goto(`${base}/toys/${slug}/`);
      const frame = await toyFrame(page);
      await until(() => frame.evaluate(() => window.toyState !== undefined).catch(() => false), 'toy document');
      return frame;
    };
    const state = (frame) => frame.evaluate(() => window.toyState);
    const send = (frame, message) => frame.evaluate((value) => parent.postMessage(value, '*'), message);
    const text = 'place 7 </script><script>window.broken = 1</script> \u2028 "\\ é';
    let frame = await open('spinner');
    assert.equal(await state(frame), null);
    await send(frame, { type: 'toy-state', state: 'first' });
    await send(frame, { type: 'toy-state', state: text });
    // Leaving at once: the page writes as it goes.
    await page.locator('.toy-back').click();
    await page.waitForURL(`${base}/toys/`);
    frame = await open('spinner');
    assert.equal(await state(frame), text);
    assert.equal(await frame.evaluate(() => window.broken), undefined);
    assert.equal(await frame.evaluate(() => document.compatMode), 'CSS1Compat');
    assert.equal(await state(await open('probe')), null, "another toy's state");

    frame = await open('spinner');
    for (const wrong of [{ type: 'toy-state', state: 'x'.repeat(256 * 1024 + 1) }, { type: 'toy-state', state: 5 }, { type: 'other', state: 'x' }, 'x', null]) await send(frame, wrong);
    await page.evaluate(() => window.postMessage({ type: 'toy-state', state: 'from the page itself' }, '*'));
    await page.waitForTimeout(1500);
    assert.equal(await state(await open('spinner')), text, 'wrong messages are ignored');

    await send(page.frames()[1], { type: 'toy-state', state: '' });
    await page.waitForTimeout(1500);
    assert.equal(await state(await open('spinner')), null, 'cleared');
    await context.close();
  });

  await check('with Beside on, a toy opens in the whole window', async () => {
    await start({ FORUM_OPEN_BESIDE_ENABLED: 'true' });
    try {
      const context = await browser.newContext({ viewport: { width: 1600, height: 800 } });
      const page = await context.newPage();
      await page.goto(`${base}/toys/`);
      await page.evaluate(() => localStorage.setItem(window.forumBrowserRuntime.openBesideStorageKey, 'on'));
      await page.reload();
      await page.locator('[data-toy="spinner"] .tool-launcher-button').click();
      await page.waitForURL(`${base}/toys/spinner/`);
      await toyFrame(page);
      await context.close();
    } finally {
      await start();
    }
  });

  await check('a toy that fails to load says so, with details, and Try again plays it', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.route('**/toy.txt', (route) => route.fulfill({ status: 503, body: 'busy' }));
    await page.goto(`${base}/toys/spinner/`);
    await page.getByText("This toy didn't load.").waitFor();
    await page.getByText('Details').click();
    const details = await page.locator('[data-failure-details] pre').textContent();
    assert.match(details, /step: toy document/);
    assert.match(details, /error: Error: HTTP 503/);
    await page.unroute('**/toy.txt');
    await page.getByRole('button', { name: 'Try again' }).click();
    await toyFrame(page);
    assert.equal(await page.locator('[data-failure-details]').isVisible(), false);
    await context.close();
  });

  await check('without JavaScript the list shows, and says toys need it', async () => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    for (const path of ['/toys/', '/toys/spinner/']) {
      await page.goto(base + path);
      // getByText skips noscript.
      assert.ok(await page.locator('.main noscript p, main noscript p').first().isVisible(), path);
    }
    await context.close();
  });

  await check('a toy with no thread has no button for writing', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.goto(`${base}/toys/spinner/`);
    await toyFrame(page);
    assert.equal(await page.locator('[data-toy-write], [data-toy-panel]').count(), 0);
    await context.close();
  });

  await check('a toy that reads a thread is given its replies as text, and plays without them', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    const open = async (slug) => {
      await page.goto(`${base}/toys/${slug}/`);
      const frame = await toyFrame(page);
      await until(() => frame.evaluate(() => window.toyState !== undefined && document.readyState === 'complete').catch(() => false), 'toy document');
      return frame;
    };
    const given = (frame) => frame.evaluate(() => window.toyData);
    // Off: nothing is named on the page and nothing is given.
    assert.equal(await page.goto(`${base}/toys/spinner/data.txt`).then((response) => response.status()), 404);
    assert.equal(await given(await open('spinner')), undefined);

    await start({ FORUM_TOY_DATA_ENABLED: 'true' });
    assert.deepEqual(await given(await open('spinner')), [], 'no thread chosen yet');
    assert.equal(await given(await open('probe')), undefined, 'a toy whose pack does not ask');

    const hostile = 'line </script><script>window.broken = 1</script> \u2028 "\\ \\n é';
    const reply = (id, minute, body) => writeFileSync(join(root, 'repository/records/posts', `${id}.txt`), `Post-ID: ${id}\nCreated-At: 2026-04-10T12:${minute}:00Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\n\n${body}\n`);
    reply('reply-data-1', 10, hostile); reply('reply-data-2', 11, '#thanks #toy-spinner');
    chooseThread('data-spinner');
    let frame = await open('spinner');
    assert.deepEqual(await given(frame), ['Reply body.\nSecond line for context.', hostile]);
    assert.equal(await frame.evaluate(() => window.broken), undefined);
    assert.equal(await frame.evaluate(() => document.compatMode), 'CSS1Compat');
    assert.deepEqual(await frame.locator('#lines li').allTextContents(), ['Reply body.\nSecond line for context.', hostile]);
    assert.equal(await frame.evaluate(() => fetch('/toys/spinner/data.txt').then(() => 'reached', () => 'blocked')), 'blocked', 'the toy itself fetches nothing');

    // A list that is late, missing or not a list: the toy plays, and is told there is none.
    await page.route('**/toys/spinner/data.txt', (route) => setTimeout(() => route.continue().catch(() => {}), 8000));
    const started = Date.now();
    assert.equal(await given(await open('spinner')), null, 'a late list');
    assert.ok(Date.now() - started < 7000, `waited ${Date.now() - started} ms`);
    await page.unroute('**/toys/spinner/data.txt');
    for (const answer of [{ status: 503, body: 'Toy-Data: 1\nno\n' }, { status: 200, contentType: 'text/html', body: '<!doctype html><title>Sign in</title>' }, { status: 200, body: '' }]) {
      await page.route('**/toys/spinner/data.txt', (route) => route.fulfill(answer));
      assert.equal(await given(await open('spinner')), null, JSON.stringify(answer));
      await page.unroute('**/toys/spinner/data.txt');
    }
    assert.equal((await given(await open('spinner'))).length, 2);
    await context.close();
    await start();
  });

  chooseThread('spinner'); chooseThread('probe');
  for (const guestKeys of ['true', 'false']) {
    await check(`write about a toy without leaving it (automatic guest keys ${guestKeys})`, async () => {
      await start({ FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: guestKeys });
      const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 550 } });
      const page = await context.newPage();
      const wish = (name) => `wish-${name}-${guestKeys}`;
      await page.goto(`${base}/toys/spinner/`);
      const frame = await toyFrame(page);
      await until(() => frame.evaluate(() => document.readyState === 'complete' && location.href === 'about:srcdoc' && document.body.children.length > 0).catch(() => false), 'toy loaded');
      await frame.evaluate(() => { window.running = true; });
      const running = async () => assert.equal(await frame.evaluate(() => window.running).catch(() => 'gone'), true, 'the toy kept running');
      const panel = page.locator('[data-toy-panel]'), body = panel.locator('textarea'), post = panel.locator('button[type=submit]'), open = page.locator('[data-toy-write]');
      assert.equal(await panel.isVisible(), false);
      await open.click();
      assert.equal(await body.evaluate((field) => field === document.activeElement), true, 'ready to write');
      const seen = await panel.evaluate((node) => ({ inside: node.getBoundingClientRect().bottom <= innerHeight, size: parseFloat(getComputedStyle(node.querySelector('textarea')).fontSize), post: node.querySelector('button[type=submit]').getBoundingClientRect().bottom }));
      assert.ok(seen.inside && seen.size >= 16 && seen.post < 290, `box and Post above a phone's keyboard: ${JSON.stringify(seen)}`);

      assert.equal((await panel.innerText()).replace(/\s+/g, ' ').trim(), '× Post', 'only the text box, Post and ×');

      const note = page.locator('[data-toy-sent]');
      // Post: the panel is gone at once, the note says it is on its way, and the text arrives once.
      // Pressed before signing has loaded, too.
      await body.fill(wish('one')); await post.click();
      assert.equal(await panel.isVisible(), false, 'the panel closes with Post');
      assert.equal((await note.innerText()).trim(), 'On its way');
      await until(() => copies(wish('one')) === 1, 'first post'); await running();
      await until(async () => !(await note.isVisible()), 'the note goes');
      await open.click();
      assert.equal(await body.inputValue(), '', 'the box is empty');
      assert.equal((await panel.innerText()).replace(/\s+/g, ' ').trim(), '× Post', 'nothing about the last post');
      await body.fill(wish('two')); await post.click();
      await until(() => copies(wish('two')) === 1, 'second post'); await running();

      // Closed and opened, the draft is there.
      await open.click();
      await body.fill(wish('draft'));
      await panel.getByRole('button', { name: 'Close' }).click();
      assert.equal(await panel.isVisible(), false);
      await open.click();
      assert.equal(await body.inputValue(), wish('draft'));

      // The server doesn't answer: the text waits in the Outbox, and goes when it does.
      await page.route('**/api/**', (route) => route.abort());
      await post.click();
      assert.equal(await panel.isVisible(), false);
      await note.getByText('Saved. Not sent yet.').waitFor();
      assert.equal(copies(wish('draft')), 0);
      await page.unroute('**/api/**');
      await page.evaluate(() => window.forumOutboxCompose.sendWaitingPosts());
      await until(() => copies(wish('draft')) === 1, 'sent after a failure'); await running();

      // A post the server refuses: the note leads to the Outbox, and opening the panel clears it.
      await page.route('**/api/prepare_reply', (route) => route.fulfill({ status: 400, contentType: 'text/plain', body: 'Refused for the test.' }));
      await open.click(); await body.fill(wish('refused')); await post.click();
      await note.getByText('Not sent.').waitFor();
      assert.equal(await note.getByRole('link', { name: 'Outbox' }).getAttribute('href'), '/tools/outbox/');
      await page.waitForTimeout(4500); assert.equal(await note.isVisible(), true, 'a problem stays');
      await page.unroute('**/api/prepare_reply');
      await open.click(); assert.equal(await note.isVisible(), false);
      assert.equal(copies(wish('refused')), 0);

      // Offline: kept in the Outbox, and sent once from here.
      await body.fill(wish('offline'));
      await context.setOffline(true); await post.click();
      assert.equal(await panel.isVisible(), false);
      assert.equal((await note.innerText()).trim(), 'Saved. Not sent yet.');
      assert.equal(copies(wish('offline')), 0);
      await context.setOffline(false);
      await until(() => copies(wish('offline')) > 0, 'sent from the Outbox'); await page.waitForTimeout(1500);
      assert.equal(copies(wish('offline')), 1); await running();

      await open.click();
      await body.fill(wish('kept')); await page.waitForTimeout(600);
      await page.reload(); await toyFrame(page); await open.click();
      await until(async () => (await body.inputValue()) === wish('kept'), 'draft after a reload');
      await body.focus(); await page.keyboard.press('Escape');
      assert.equal(await panel.isVisible(), false, 'Escape closes it');
      await context.close();
    });
  }

  await check('signing that fails to load keeps the text in the Outbox, and it goes once signing loads', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.route('**/browser_signing*.js', (route) => route.abort());
    await start();
    await page.goto(`${base}/toys/spinner/`); await toyFrame(page);
    const panel = page.locator('[data-toy-panel]');
    await page.locator('[data-toy-write]').click();
    await panel.locator('textarea').fill('wish-late'); await panel.locator('button[type=submit]').click();
    await page.locator('[data-toy-sent]').getByText('Saved. Not sent yet.').waitFor({ timeout: 20000 });
    assert.equal(await panel.isVisible(), false);
    assert.equal(copies('wish-late'), 0);
    await page.unroute('**/browser_signing*.js');
    await page.evaluate(() => window.forumOutboxCompose.sendWaitingPosts());
    await until(() => copies('wish-late') === 1, 'sent once signing loads'); await page.waitForTimeout(1000);
    assert.equal(copies('wish-late'), 1);
    await context.close();
  });

  await check('a toy cannot open the panel, read it, or post', async () => {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.goto(`${base}/toys/probe/`);
    await probed(page);
    const before = Number(git('rev-list', '--count', 'HEAD'));
    await page.locator('[data-toy-write]').click();
    await page.locator('[data-toy-panel] textarea').fill('private words');
    const reached = await page.frames()[1].evaluate(async () => {
      const tries = {
        read: () => parent.document.querySelector('[data-toy-panel] textarea').value,
        press: () => parent.document.querySelector('[data-toy-panel] button[type=submit]').click(),
        form: () => { const form = document.createElement('form'); form.method = 'post'; form.action = '/compose/reply'; form.target = '_top'; document.body.append(form); form.submit(); return 'tried'; },
      };
      const got = {};
      for (const [name, run] of Object.entries(tries)) { try { got[name] = String(run()); } catch (error) { got[name] = 'blocked'; } }
      for (const type of ['forum-reply-posted', 'submit', 'toy-write', 'open']) parent.postMessage({ type, postId: 'x', threadId: 'y' }, '*');
      return got;
    });
    await page.waitForTimeout(1000);
    assert.deepEqual([reached.read, reached.press], ['blocked', 'blocked']);
    assert.equal(page.url(), `${base}/toys/probe/`);
    assert.equal(await page.locator('[data-toy-sent]').isVisible(), false);
    assert.equal(Number(git('rev-list', '--count', 'HEAD')), before, 'nothing was posted');
    await context.close();
  });

  // A toy that gives pictures (docs/concepts/toy_pack.md, Pictures), played by the fixture's spinner.
  const camera = (frame) => frame.evaluate(() => {
    window.asks = 0; window.mode = 'ok';
    addEventListener('message', async (event) => {
      if (event.source !== parent || !event.data || event.data.type !== 'toy-picture') return;
      window.asks++;
      if (window.mode === 'silent') return;
      const canvas = Object.assign(document.createElement('canvas'), { width: 320, height: 200 });
      const pen = canvas.getContext('2d'); pen.fillStyle = 'teal'; pen.fillRect(0, 0, 320, 200);
      let bytes = await (await new Promise((done) => canvas.toBlob(done, 'image/png'))).arrayBuffer();
      if (window.mode === 'huge') { const big = new Uint8Array(4 * 1024 * 1024 + 1); big.set(new Uint8Array(bytes)); bytes = big.buffer; }
      if (window.mode === 'text') bytes = new TextEncoder().encode('<svg onload=alert(1)>').buffer;
      parent.postMessage({ type: 'toy-picture', id: window.mode === 'other' ? 'not-asked' : event.data.id, bytes }, '*', [bytes]);
    });
    parent.postMessage({ type: 'toy-can', picture: true }, '*');
  });

  await check('a screenshot of the toy goes with the reply when its box is ticked', async () => {
    await start({ FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'true', FORUM_IMAGE_CONTENT_ENABLED: 'true' });
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 640 } });
    const page = await context.newPage();
    const errors = []; page.on('pageerror', (error) => { if (!/sandboxed/.test(error.message)) errors.push(error.message); }); // the probe's own tries throw
    const panel = page.locator('[data-toy-panel]'), body = panel.locator('textarea'), post = panel.locator('button[type=submit]'), open = page.locator('[data-toy-write]');
    const box = panel.getByLabel('Attach screenshot'), label = panel.locator('[data-role="compose-picture"]'), thumbnail = panel.locator('.image-upload-preview img');
    const withImage = (text) => git('grep', '-l', text, 'HEAD', '--', 'records/posts').split('\n').filter(Boolean).filter((path) => /^Image-v1: /m.test(git('show', path))).length;
    const play = async (slug = 'spinner', gives = true) => {
      await page.goto(`${base}/toys/${slug}/`);
      const frame = await toyFrame(page);
      await until(() => frame.evaluate(() => document.readyState === 'complete' && location.href === 'about:srcdoc').catch(() => false), 'toy loaded');
      if (gives) await camera(frame);
      return frame;
    };

    // A guest: the toy gives pictures, and the panel is as it was.
    let frame = await play();
    await open.click();
    assert.equal(await label.isVisible(), false, 'no box for a guest');
    assert.equal((await panel.innerText()).replace(/\s+/g, ' ').trim(), '× Post');
    await body.fill('wish-guest'); await post.click();
    await until(() => copies('wish-guest') === 1, 'guest post');

    // The browser's note says this name may attach images, and the server is not asked again
    // (image_upload.js). Here the note is wrong: the server refuses the upload, the text and the
    // picture stay, and the note ends, so the next look asks the server.
    const fingerprint = (await page.evaluate(() => localStorage.getItem('forum_pki_fingerprint'))).toLowerCase();
    await page.evaluate((identity) => localStorage.setItem('forum_image_eligible_identity', identity), `openpgp:${fingerprint}`);
    // Signing asks for the profile too, for its own lines; only the image check's requests count here.
    await page.addInitScript(() => { const send = window.fetch; window.imageAsks = 0; window.fetch = function (address) { if (String(address).includes('/api/get_profile') && /image_upload/.test(new Error().stack)) window.imageAsks++; return send.apply(this, arguments); }; });
    const imageAsks = () => page.evaluate(() => window.imageAsks);
    frame = await play();
    await open.click();
    assert.equal(await label.isVisible(), true, 'the note shows the box');
    await box.check(); await until(() => thumbnail.isVisible(), 'thumbnail from the note');
    assert.equal(await imageAsks(), 0, 'no profile request while the note stands');
    await body.fill('wish-refused'); await post.click();
    await panel.getByText('Image attachments require').waitFor({ timeout: 30000 });
    await until(() => page.evaluate(() => localStorage.getItem('forum_image_eligible_identity') === null), 'the refusal ends the note');
    await until(async () => (await imageAsks()) === 1, 'then the server is asked');
    assert.equal(copies('wish-refused'), 0); assert.equal(await body.inputValue(), 'wish-refused');
    await page.evaluate(() => { const form = document.querySelector('[data-toy-panel] form'); window.ForumImageUpload.clear(form); form.querySelector('textarea').value = ''; form.querySelector('textarea').dispatchEvent(new Event('input', { bubbles: true })); });

    // The same person, approved: the box, and nothing under it until it is ticked.
    writeFileSync(join(root, 'repository/records/approval-seeds', `openpgp-${fingerprint}.txt`), `Approved-Identity-ID: openpgp:${fingerprint}\nSeed-Reason: toy picture check\n\nTest.\n`);
    git('add', '.'); git('commit', '-qm', 'approve');
    frame = await play();
    await open.click();
    await label.waitFor();
    assert.equal(await box.isChecked(), false);
    assert.equal(await thumbnail.isVisible(), false);
    assert.equal(await frame.evaluate(() => window.asks), 1, 'asked when the panel opened');
    await box.check();
    await until(() => thumbnail.evaluate((image) => !image.hidden && image.complete && image.naturalWidth === 320).catch(() => false), 'thumbnail');
    const place = await panel.evaluate((node) => ({ box: node.querySelector('[data-role="compose-picture"]').getBoundingClientRect().bottom, image: node.querySelector('.image-upload-preview img').getBoundingClientRect().top, inside: node.getBoundingClientRect().bottom <= innerHeight, wide: node.scrollWidth <= node.clientWidth }));
    assert.ok(place.image >= place.box && place.inside && place.wide, `thumbnail under the box, inside the panel: ${JSON.stringify(place)}`);
    assert.equal(await panel.locator('.image-size-choices, .image-photo-details').evaluateAll((nodes) => nodes.some((node) => node.getClientRects().length > 0)), false, 'no size or details rows');

    // Unticked, it is gone; ticked again, it is the same picture: the toy isn't asked twice.
    await box.uncheck();
    await until(async () => !(await thumbnail.isVisible()), 'thumbnail gone');
    await box.check();
    await until(() => thumbnail.isVisible(), 'thumbnail back');
    assert.equal(await frame.evaluate(() => window.asks), 1);

    // Closed and opened while ticked: the picture seen is kept. Unticked: a new one.
    await panel.getByRole('button', { name: 'Close' }).click(); await open.click();
    assert.equal(await box.isChecked(), true); assert.equal(await frame.evaluate(() => window.asks), 1);
    await box.uncheck();
    await panel.getByRole('button', { name: 'Close' }).click(); await open.click();
    await until(() => frame.evaluate(() => window.asks === 2), 'asked again');

    // Posted with the picture; the box clears; the next reply is text only.
    await box.check(); await until(() => thumbnail.isVisible(), 'thumbnail');
    await body.fill('wish-pictured'); await post.click();
    assert.equal(await panel.isVisible(), false, 'the panel closes with Post');
    assert.equal((await page.locator('[data-toy-sent]').innerText()).trim(), 'On its way');
    await until(() => copies('wish-pictured') === 1, 'posted with the picture', 30000);
    assert.equal(withImage('wish-pictured'), 1, 'the reply carries the picture');
    await open.click();
    await until(async () => !(await box.isChecked()), 'box cleared'); assert.equal(await thumbnail.isVisible(), false); assert.equal(await body.inputValue(), '');
    await body.fill('wish-plain'); await post.click();
    await until(() => copies('wish-plain') === 1, 'text only');
    assert.equal(withImage('wish-plain'), 0);

    // Opened after a post: asked then, for a new picture.
    const asks = await frame.evaluate(() => window.asks);
    await open.click(); await box.check();
    await until(() => thumbnail.isVisible(), 'a new picture after a post');
    assert.equal(await frame.evaluate(() => window.asks), asks + 1);
    await box.uncheck();

    // Unticking is the one way to remove it.
    await box.check(); await until(() => thumbnail.isVisible(), 'thumbnail');
    assert.equal(await panel.getByRole('button', { name: 'Remove image' }).isVisible(), false);
    await box.uncheck();

    // What the page didn't ask for, in the form it asked, is never attached.
    for (const mode of ['silent', 'other', 'huge', 'text']) {
      await panel.getByRole('button', { name: 'Close' }).click(); await open.click();
      await frame.evaluate((value) => { window.mode = value; }, mode);
      await panel.getByRole('button', { name: 'Close' }).click(); await open.click();
      await box.click(); // a quick wrong answer unticks it at once
      await panel.getByText('The toy did not give a screenshot.').waitFor({ timeout: 9000 });
      assert.equal(await box.isChecked(), false, mode); assert.equal(await thumbnail.isVisible(), false, mode);
      assert.equal(await page.evaluate(() => window.ForumImageUpload.has(document.querySelector('[data-toy-panel] form'))), false, mode);
    }
    await frame.evaluate(() => { window.mode = 'ok'; });
    await panel.getByRole('button', { name: 'Close' }).click(); await open.click();
    await box.check(); await until(() => thumbnail.isVisible(), 'works again');
    await box.uncheck();

    // A toy can't tick the box or send a picture nobody asked for.
    await frame.evaluate(async () => {
      const bytes = new Uint8Array([0x89, 0x50, 0x4e, 0x47, 1, 2, 3, 4]).buffer;
      for (const id of ['', 'x', undefined]) parent.postMessage({ type: 'toy-picture', id, bytes: bytes.slice(0) }, '*');
      for (const type of ['change', 'toy-tick', 'compose-picture']) parent.postMessage({ type, checked: true }, '*');
    });
    await page.waitForTimeout(500);
    assert.equal(await box.isChecked(), false); assert.equal(await thumbnail.isVisible(), false);

    // A toy that gives none: no box, for the same person.
    await play('probe', false);
    await open.click(); await page.waitForTimeout(1500);
    assert.equal(await label.isVisible(), false, 'no box without a picture-giving toy');

    // On the next visit the box is there when the panel opens, before the check answers.
    await page.route('**/api/get_profile**', (route) => new Promise((done) => setTimeout(() => done(route.continue().catch(() => {})), 3000)));
    frame = await play();
    await open.click();
    assert.equal(await label.isVisible(), true, 'final when the panel opens');
    await page.unroute('**/api/get_profile**');

    // In every theme, on a phone and a computer: the box, the thumbnail under it, Post, all in the panel.
    const { themes, key } = await page.evaluate(() => ({ themes: Object.keys(window.forumThemeStylesheetPaths), key: window.forumBrowserRuntime.themeStorageKey }));
    const wrong = [];
    for (const theme of themes) {
      await page.evaluate(([name, value]) => localStorage.setItem(name, value), [key, theme]);
      frame = await play();
      await open.click(); await box.check().catch((error) => { throw new Error(`${theme}: ${error.message}`); });
      await until(() => thumbnail.evaluate((image) => !image.hidden && image.naturalWidth > 0).catch(() => false), `thumbnail in ${theme}`);
      for (const [width, height] of [[375, 640], [1280, 700]]) {
        await page.setViewportSize({ width, height });
        const seen = await panel.evaluate((node) => {
          const at = (selector) => node.querySelector(selector).getBoundingClientRect();
          const whole = node.getBoundingClientRect(), tick = at('[data-role="compose-picture-box"]'), words = at('[data-role="compose-picture"]'), image = at('.image-upload-preview img'), send = at('button[type=submit]');
          return { inside: whole.top >= 0 && whole.bottom <= innerHeight && whole.right <= innerWidth, fits: node.scrollWidth <= node.clientWidth && node.scrollHeight <= node.clientHeight,
            order: at('textarea').bottom <= words.top && words.bottom <= image.top + 1 && image.bottom <= send.top + 1, tick: tick.width >= 16 && words.height >= 44, image: image.width > 40 && image.height > 20 };
        });
        if (Object.values(seen).includes(false)) wrong.push(`${theme} ${width}: ${JSON.stringify(seen)}`);
        if (process.env.SHOTS) await page.screenshot({ path: join(process.env.SHOTS, `toy-picture-${theme}-${width}.png`) });
      }
      await page.setViewportSize({ width: 375, height: 640 });
    }
    assert.deepEqual(wrong, []);

    // Each added pack's toy that says it gives pictures gives a real one (TOY_PACKS=../v3-toy-trains).
    await page.goto(`${base}/toys/`);
    for (const slug of (await page.locator('[data-toy]').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-toy')))).filter((name) => !['probe', 'spinner'].includes(name))) {
      chooseThread(slug);
      await page.goto(`${base}/toys/${slug}/`);
      await toyFrame(page);
      await page.waitForTimeout(3000);
      await open.click();
      if (!(await label.isVisible())) { console.log(`       ${slug}: gives no pictures`); continue; }
      await box.check();
      await until(() => thumbnail.evaluate((image) => !image.hidden && image.naturalWidth > 100).catch(() => false), `${slug} picture`, 15000);
      const seen = await thumbnail.evaluate((image) => {
        const canvas = Object.assign(document.createElement('canvas'), { width: 64, height: 64 }), pen = canvas.getContext('2d');
        pen.drawImage(image, 0, 0, 64, 64);
        const colours = new Set(); const data = pen.getImageData(0, 0, 64, 64).data;
        for (let at = 0; at < data.length; at += 4) colours.add((data[at] >> 4) + ',' + (data[at + 1] >> 4) + ',' + (data[at + 2] >> 4));
        return { width: image.naturalWidth, height: image.naturalHeight, colours: colours.size };
      });
      assert.ok(seen.colours > 8, `${slug}: the picture shows the toy, not one flat colour: ${JSON.stringify(seen)}`);
      console.log(`       ${slug}: ${JSON.stringify(seen)}`);
      if (process.env.SHOTS) await page.screenshot({ path: join(process.env.SHOTS, `toy-picture-${slug}.png`) });
      await box.uncheck();
    }

    // A post with a picture that fails: the panel comes back with the text, the picture and the reason.
    frame = await play(); await open.click(); await label.waitFor();
    await box.check(); await until(() => thumbnail.isVisible(), 'thumbnail');
    await body.fill('wish-broken');
    await page.route('**/api/**', (route) => route.abort());
    await post.click();
    assert.equal(await panel.isVisible(), false);
    await panel.getByText("Couldn't reach the server.").waitFor({ timeout: 30000 }); // the browser's note answers the permission check, so the first request to fail is the post itself
    assert.equal(await body.inputValue(), 'wish-broken'); assert.equal(await box.isChecked(), true);
    assert.equal(await page.locator('[data-toy-sent]').isVisible(), false);
    await page.unroute('**/api/**');
    assert.deepEqual(errors, []);
    await context.close();
  });

  // Kept for offline. WebKit and Firefox have no installed-app mode here, so `standalone` is set by hand.
  const listedSlugs = async (page) => page.locator('[data-toy]').evaluateAll((items) => items.map((item) => item.dataset.toy));
  const states = async (page) => page.locator('[data-toy]').evaluateAll((items) => Object.fromEntries(items.map((item) => [item.dataset.toy, item.dataset.toyState])));
  // The installed app may show Still loading first, and reload into the page when it lands.
  const openList = async (page) => { await page.goto(`${base}/toys/`); await page.locator('.toys-page [data-toy-state]').first().waitFor(); };
  const allSaved = (page) => until(async () => { const now = Object.values(await states(page)); return now.length > 0 && now.every((state) => state === 'saved'); }, 'every toy saved');
  for (const installed of [false, true]) {
    const where = installed ? 'installed app' : 'browser tab';
    const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
    if (installed) await context.addInitScript(() => Object.defineProperty(window.navigator, 'standalone', { value: true, configurable: true }));
    const page = await context.newPage();

    await check(`${where}: one visit to the Board saves every toy`, async () => {
      await page.goto(`${base}/threads/`);
      await until(() => page.evaluate(async () => {
        const name = window.forumBrowserRuntime.offlineCachePrefix + 'toys';
        return (await caches.has(name)) && Boolean(await (await caches.open(name)).match(new URL('/__toys_checked__', location.origin).href));
      }), 'toys saved');
      await openList(page);
      await allSaved(page);
      // The rest needs the not-on-device page, which the reader's own saving brings.
      await until(() => page.evaluate(async () => Boolean(await caches.match(new URL('/offline/missing/', location.origin).href, { ignoreVary: true }))), 'reader saved');
    });

    await check(`${where}: with the server gone, the marks hold and every toy plays`, async () => {
      await stop();
      await openList(page);
      const slugs = await listedSlugs(page);
      assert.ok(slugs.includes('probe') && slugs.includes('spinner'));
      assert.ok(Object.values(await states(page)).every((state) => state === 'saved'));
      assert.ok(await page.locator('[data-toy="spinner"] img').evaluate((image) => image.complete && image.naturalWidth > 0), 'icon');
      for (const slug of slugs) {
        await page.goto(`${base}/toys/${slug}/`);
        const frame = await toyFrame(page);
        await until(() => frame.evaluate(() => document.readyState === 'complete' && document.body.children.length > 0).catch(() => false), slug);
        if (slug === 'trains') assert.equal(await frame.evaluate(() => typeof THREE), 'object');
        if (slug === 'trains') await until(() => page.evaluate(() => Object.keys(localStorage).some((key) => /-toy-trains$/.test(key))), 'train set kept offline');
      }
      await page.goto(`${base}/toys/probe/`);
      assert.ok(Object.values(await probed(page)).every((result) => result === 'blocked'), 'isolated offline too');
      await start();
    });

    await check(`${where}: a thread chosen later reaches the saved toy, and a post written with the server gone arrives once`, async () => {
      const wish = `wish-saved-${installed}`;
      // The thread changes; the toy's own document must not be fetched again.
      const thread = installed ? 'root-001' : 'thread-zenmemes-rules';
      chooseThread('spinner', thread);
      const fetched = [];
      context.on('request', (request) => { if (/\/spinner-[0-9a-f]+\/toy\.txt$/.test(request.url()) && request.serviceWorker?.()) fetched.push(request.url()); });
      await until(async () => {
        await page.evaluate(() => navigator.serviceWorker.controller.postMessage({ type: 'keep-toys', force: true }));
        await page.waitForTimeout(1000);
        return page.evaluate(async (id) => {
          const cache = await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'toys');
          for (const request of await cache.keys()) if (new URL(request.url).pathname === '/toys/spinner/') return (await (await cache.match(request)).text()).includes(`value="${id}"`);
          return false;
        }, thread);
      }, 'saved toy renewed');
      assert.deepEqual(fetched, []);
      await stop();
      await page.goto(`${base}/toys/spinner/`);
      await toyFrame(page);
      await page.locator('[data-toy-write]').click();
      const panel = page.locator('[data-toy-panel]');
      await panel.locator('textarea').fill(wish);
      // As a device with no connection says it; the server is gone as well.
      await context.setOffline(true);
      await panel.locator('button[type=submit]').click();
      await page.locator('[data-toy-sent]').getByText('Saved. Not sent yet.').waitFor();
      await start(); await context.setOffline(false);
      await until(() => copies(wish) > 0, 'post sent'); await page.waitForTimeout(1500);
      assert.equal(copies(wish), 1);
    });

    await check(`${where}: a toy turned off is dropped, stays off, and comes back`, async () => {
      await openList(page);
      await page.locator('[data-toy-keep="spinner"]').uncheck();
      await until(async () => (await states(page)).spinner === 'off' && await page.locator('[data-toy-keep="spinner"]').isEnabled(), 'off');
      await page.goto(`${base}/recent/`);
      await openList(page);
      assert.equal((await states(page)).spinner, 'off');
      assert.equal(await page.locator('[data-toy-keep="spinner"]').isChecked(), false);
      await page.goto(`${base}/offline/`);
      const row = page.locator('tr', { hasText: 'caches.open(' }).filter({ hasText: 'toys' });
      await until(async () => /Saved: .*Probe.* \(.*iB\); Turned off: Spinner/.test(await row.first().textContent().catch(() => '')), 'Offline Reading row');

      await stop();
      await page.goto(`${base}/toys/spinner/`);
      await page.getByRole('heading', { name: 'Not saved on this device' }).waitFor();
      await start();
      await page.getByRole('button', { name: 'Try again' }).first().click();
      await toyFrame(page);
      await openList(page);
      await page.locator('[data-toy-keep="spinner"]').check();
      await allSaved(page);
    });

    await check(`${where}: a switch that can't save says so, with details`, async () => {
      await page.locator('[data-toy-keep="spinner"]').uncheck();
      await until(async () => page.locator('[data-toy-keep="spinner"]').isEnabled(), 'off');
      await stop();
      await page.locator('[data-toy-keep="spinner"]').check();
      await page.locator('[data-toy="spinner"]').getByText("Couldn't save it.").waitFor();
      assert.match(await page.locator('[data-failure-details] pre').textContent(), /step: toy offline/);
      await start();
      await openList(page);
      await allSaved(page);
    });

    await check(`${where}: toys go from the device when the site has none`, async () => {
      await start({ FORUM_TOYS_ENABLED: 'false' });
      try {
        await until(async () => {
          await page.goto(`${base}/users/?again=${Math.random()}`);
          // The worker looks again after five minutes; let that time pass.
          await page.evaluate(async () => {
            const name = window.forumBrowserRuntime.offlineCachePrefix + 'toys';
            if (await caches.has(name)) await (await caches.open(name)).delete(new URL('/__toys_checked__', location.origin).href);
          }).catch(() => {});
          await page.waitForTimeout(1500);
          // The installed app may reload into a newer copy while this reads; then look again.
          return page.evaluate(async () => !(await caches.has(window.forumBrowserRuntime.offlineCachePrefix + 'toys'))).catch(() => false);
        }, 'toys dropped');
      } finally {
        await start();
      }
    });
    await context.close();
  }

  await check('a kept toy keeps the last list it was given, and loses it when turned off', async () => {
    await start({ FORUM_TOY_DATA_ENABLED: 'true' });
    chooseThread('data-spinner');
    const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    const first = 'Reply body.\nSecond line for context.';
    const given = async () => {
      await page.goto(`${base}/toys/spinner/`);
      const frame = await toyFrame(page);
      await until(() => frame.evaluate(() => window.toyState !== undefined).catch(() => false), 'toy document');
      return frame.evaluate(() => window.toyData);
    };
    const keptList = () => page.evaluate(async () => {
      const kept = await (await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'toys')).match(new URL('/toys/spinner/data.txt', location.origin).href);
      return kept ? kept.text() : null;
    });
    await page.goto(`${base}/threads/`);
    // Saved with the toy, before the toy is ever opened.
    await until(async () => (await keptList().catch(() => null))?.startsWith('Toy-Data: 1\n'), 'list kept with the toy');
    await until(() => page.evaluate(async () => Boolean(await caches.match(new URL('/offline/missing/', location.origin).href, { ignoreVary: true }))), 'reader saved');
    assert.ok((await given()).includes(first)); // other checks write in this thread too

    // A reply written since: shown on the next visit, and that is the list kept.
    writeFileSync(join(root, 'repository/records/posts/reply-data-late.txt'), 'Post-ID: reply-data-late\nCreated-At: 2026-04-10T12:30:00Z\nBoard-Tags: general\nThread-ID: root-001\nParent-ID: root-001\n\nWritten later.\n');
    git('add', '.'); git('commit', '-qm', 'late');
    await until(async () => (await given()).includes('Written later.'), 'the new reply');
    await until(async () => (await keptList()).includes('\nWritten later.\n'), 'the new list kept');

    await stop();
    const offline = await given();
    assert.ok(offline.includes(first), 'the kept list, with the server gone');
    assert.ok(offline.includes('Written later.'));

    await start({ FORUM_TOY_DATA_ENABLED: 'true' });
    await page.goto(`${base}/toys/`); await page.locator('.toys-page [data-toy-state]').first().waitFor();
    await page.locator('[data-toy-keep="spinner"]').uncheck();
    await until(async () => (await page.locator('[data-toy="spinner"]').getAttribute('data-toy-state')) === 'off', 'off');
    assert.equal(await keptList(), null, 'nothing of a toy turned off stays');
    // Opened online while off: it plays with the list, and still nothing is kept.
    assert.ok((await given()).includes(first)); // other checks write in this thread too
    await page.waitForTimeout(500);
    assert.equal(await keptList(), null);
    await context.close();
    await start();
  });
} finally {
  await browser.close();
  await stop();
  rmSync(root, { recursive: true, force: true });
}
if (failures.length) { console.log(`\n${failures.length} failed`); process.exit(1); }
console.log('\nall passed');
