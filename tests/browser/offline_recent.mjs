// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/offline_recent.mjs
// Recent opens offline from the saved archive (docs/plans/offline_public_navigation,
// FORUM_OFFLINE_RECENT_ENABLED): with no earlier visit and no kept copy, the reader draws Recent
// with the server's row definition; a row opens the saved thread at that post; online it is the
// live page again; an archive without the list, or the flag off, gives the not-on-device page.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);

async function freePort() {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise((done) => socket.close(done));
  return port;
}

async function site({ recent, copies }) {
  const root = mkdtempSync(join(tmpdir(), 'offline-recent-'));
  const repository = join(root, 'repository');
  mkdirSync(join(root, 'static'));
  cpSync(join(project, 'public/assets'), join(root, 'artifacts/assets'), { recursive: true });
  cpSync(join(project, 'tests/fixtures/parity_minimal_v1'), repository, { recursive: true });
  for (const args of [['init'], ['add', '.'], ['commit', '-m', 'Initialize']]) {
    const result = spawnSync('git', ['-C', repository, '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', ...args], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
  }
  const port = await freePort();
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(project, 'public'), join(project, 'public/router.php')], {
    cwd: project,
    env: { ...process.env, FORUM_SITE_ID: 'zenmemes', FORUM_REPOSITORY_ROOT: repository, FORUM_DATABASE_PATH: join(root, 'read.sqlite3'),
      FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'),
      FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_FAST_NAVIGATION_ENABLED: 'false', FORUM_NAV_CACHED_COPY_ENABLED: copies ? 'true' : 'false', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'false',
      FORUM_OFFLINE_RECENT_ENABLED: recent ? 'true' : 'false', FORUM_APP_VERSION_NOTIFICATION: 'false',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  return { base: `http://127.0.0.1:${port}`, server };
}

const until = async (check, label, ms = 30000) => {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
};

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const failures = [];
async function check(name, run) {
  try { await run(); console.log(`  ok   ${name}`); }
  catch (error) { failures.push(name); console.log(`  FAIL ${name}: ${String(error.message).split('\n')[0]}`); }
}
const isReader = (page) => page.locator('[data-offline-reader]').count().then((n) => n > 0);
const rowIds = (page) => page.locator('.thread-rows > article.recent-entry').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-post-id')));
// Thumbnails are not in the archive, so a thumbnail's link and its class are left out of the comparison.
const rowHtml = (page) => page.locator('.thread-rows > article.recent-entry').evaluateAll((rows) => rows.map((row) => {
  const copy = row.cloneNode(true);
  copy.querySelectorAll('.thread-row__thumb').forEach((thumb) => thumb.remove());
  copy.classList.remove('thread-row--thumb');
  copy.removeAttribute('data-heat');
  copy.querySelectorAll('time').forEach((time) => { time.removeAttribute('title'); });
  return copy.outerHTML.replace(/>\s+</g, '><').trim();
}));

// Opens the site once online, as a first visit does, and waits for the reader and the archive.
async function firstVisit(options) {
  const started = await site(options);
  const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
  const page = await context.newPage();
  await page.goto(started.base + '/');
  await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/reader/'))), 'reader shell cached', 45000);
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/snapshot.sqlite3'))), 'archive saved', 45000);
  return { ...started, context, page };
}

const servers = [];
try {
  // 1. Flag on, no kept copies: the archive answers.
  const on = await firstVisit({ recent: true, copies: false }); servers.push(on.server);
  const { page, context } = on;
  // The live list, read without opening the page (no visit).
  const live = await page.evaluate(async () => {
    const html = await (await fetch('/recent/')).text();
    const body = new DOMParser().parseFromString(html, 'text/html');
    return [...body.querySelectorAll('.thread-rows > article.recent-entry')].map((row) => {
      const copy = row.cloneNode(true);
      copy.querySelectorAll('.thread-row__thumb').forEach((thumb) => thumb.remove());
      copy.classList.remove('thread-row--thumb');
      copy.removeAttribute('data-heat');
      copy.querySelectorAll('time').forEach((time) => { time.removeAttribute('title'); });
      return { id: row.getAttribute('data-post-id'), unavailable: !copy.querySelector('a[href^="/threads/"]'), html: copy.outerHTML.replace(/>\s+</g, '><').trim() };
    });
  });
  assert.ok(live.length > 1, 'the fixture has Recent rows');
  await context.setOffline(true);

  await check('offline with no earlier visit, Recent shows the live list from the archive', async () => {
    await page.goto(on.base + '/recent/'); await page.waitForLoadState('load');
    await until(() => page.locator('.thread-rows > article.recent-entry').count().then((n) => n > 0), 'rows drawn', 15000);
    assert.equal(await isReader(page), true, 'the reader answered');
    assert.equal(new URL(page.url()).pathname, '/recent/', 'the address is Recent');
    const expected = live.filter((row) => !row.unavailable);
    assert.deepEqual(await rowIds(page), expected.map((row) => row.id));
    const drawn = await rowHtml(page);
    // "continues" depends on the neighbours, which differ only where an unavailable-thread row was left out.
    if (expected.length === live.length) assert.deepEqual(drawn, expected.map((row) => row.html));
    assert.equal(await page.title(), 'Recent (offline)');
  });

  await check('offline, a page past the end says so and links back', async () => {
    await page.goto(on.base + '/recent/?page=2'); await page.waitForLoadState('load');
    await until(() => page.locator('.board-empty h2').count().then((n) => n > 0), 'empty page drawn', 15000);
    assert.equal(await page.locator('.board-empty h2').innerText(), 'No posts on this page');
    assert.equal(await page.locator('.pagination-nav a[rel="prev"]').getAttribute('href'), '/recent/');
  });

  await check('offline, a reply row opens the saved thread at that post', async () => {
    await page.goto(on.base + '/recent/'); await page.waitForLoadState('load');
    await until(() => page.locator('.thread-rows > article.recent-entry').count().then((n) => n > 0), 'rows drawn', 15000);
    const reply = page.locator('article.recent-entry[data-kind="reply"] .recent-entry__text a').first();
    const kind = (await reply.count()) ? 'reply' : 'thread';
    const link = kind === 'reply' ? reply : page.locator('article.recent-entry .thread-row__title a').first();
    const href = await link.getAttribute('href');
    await link.click();
    await until(() => page.evaluate(() => location.pathname.startsWith('/threads/')), 'thread address', 10000);
    await until(() => page.locator('[data-offline-reader] .post-card').count().then((n) => n > 0), 'saved thread drawn', 15000);
    assert.equal(new URL(page.url()).pathname + new URL(page.url()).hash, href);
    if (kind === 'reply') {
      const id = href.split('#')[1];
      assert.equal(await page.locator('[id="' + id + '"]').count(), 1, 'the post is on the page');
      const top = await page.locator('[id="' + id + '"]').evaluate((post) => post.getBoundingClientRect().top);
      assert.ok(top >= -2 && top < 667, `the post is in view (top ${top})`);
    }
    console.log(`       opened a ${kind} row`);
  });

  await check('an archive without the list gives the not-on-device page, and no list is guessed', async () => {
    await context.setOffline(false);
    await page.goto(on.base + '/offline/reader/'); await page.waitForLoadState('load');
    await until(() => page.evaluate(() => typeof window.initSqlJs === 'function'), 'sql runtime', 15000);
    await page.evaluate(async () => {
      const runtime = document.querySelector('[data-offline-reader]').getAttribute('data-runtime-url');
      const SQL = await window.initSqlJs({ locateFile: () => runtime });
      const address = location.origin + '/offline/snapshot.sqlite3';
      for (const name of await caches.keys()) {
        const cache = await caches.open(name);
        const kept = await cache.match(address);
        if (!kept) continue;
        const database = new SQL.Database(new Uint8Array(await kept.arrayBuffer()));
        database.run('DROP TABLE recent_rows');
        database.run("UPDATE metadata SET value = '5' WHERE key = 'snapshot_version'");
        await cache.put(address, new Response(database.export(), { headers: kept.headers }));
      }
    });
    await context.setOffline(true);
    await page.goto(on.base + '/recent/'); await page.waitForLoadState('load');
    await until(() => page.locator('[data-offline-missing]').count().then((n) => n > 0), 'not-on-device page', 15000);
    assert.equal(await page.locator('[data-offline-missing-state="offline"] h1').innerText(), 'Not on this device');
    assert.equal(await page.locator('article.recent-entry').count(), 0);
    assert.equal(new URL(page.url()).pathname, '/recent/');
  });

  await check('online again, Recent is the live page', async () => {
    await context.setOffline(false);
    await page.goto(on.base + '/recent/'); await page.waitForLoadState('load');
    assert.equal(await isReader(page), false);
    assert.deepEqual(await rowIds(page), live.map((row) => row.id));
  });
  await context.close();

  // 2. Flag off: today's behaviour.
  const off = await firstVisit({ recent: false, copies: false }); servers.push(off.server);
  await check('flag off: offline Recent is the not-on-device page, and the archive holds no list', async () => {
    const tables = await off.page.evaluate(async () => {
      const kept = await caches.match(location.origin + '/offline/snapshot.sqlite3');
      return new TextDecoder('latin1').decode(new Uint8Array(await kept.arrayBuffer())).includes('CREATE TABLE recent_rows');
    });
    assert.equal(tables, false, 'no recent_rows table in the archive');
    await off.context.setOffline(true);
    await off.page.goto(off.base + '/recent/'); await off.page.waitForLoadState('load');
    await until(() => off.page.locator('[data-offline-missing]').count().then((n) => n > 0), 'not-on-device page', 15000);
    assert.equal(await isReader(off.page), false);
  });
  await off.context.close();

  // 3. A kept copy wins over the archive.
  const kept = await firstVisit({ recent: true, copies: true }); servers.push(kept.server);
  await check('a kept copy of Recent answers before the archive', async () => {
    await kept.page.reload(); await kept.page.waitForLoadState('load');
    await kept.page.goto(kept.base + '/recent/'); await kept.page.waitForLoadState('load');
    await until(() => kept.page.evaluate(async () => {
      const name = window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy';
      return (await caches.has(name)) && !!(await (await caches.open(name)).match(location.origin + '/recent/'));
    }), 'Recent kept', 15000);
    await kept.context.setOffline(true);
    await kept.page.goto(kept.base + '/threads/'); await kept.page.waitForLoadState('load');
    await kept.page.goto(kept.base + '/recent/'); await kept.page.waitForLoadState('load');
    assert.equal(await isReader(kept.page), false, 'the kept server page answered');
    assert.ok((await kept.page.locator('article.recent-entry').count()) > 0);
  });
  await kept.context.close();

  if (failures.length) {
    console.log(`offline_recent: ${failures.length} failing`);
    process.exitCode = 1;
  } else {
    console.log('offline_recent: ok');
  }
} finally {
  for (const server of servers) server.kill('SIGKILL');
  await Promise.race([browser.close(), new Promise((done) => setTimeout(done, 5000))]);
  process.exit(process.exitCode || 0);
}
