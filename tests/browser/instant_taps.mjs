// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/instant_taps.mjs
// Taps answered from the device (docs/plans/instant_taps): in the installed app, a page the
// device holds answers even with a stalled server or no connection, query strings included;
// offline, an address with no copy gets the in-app not-on-device page, never a browser error.
// Each case is named so a failing run lists the reported bugs it still reproduces.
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

async function site() {
  const root = mkdtempSync(join(tmpdir(), 'instant-taps-'));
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
      FORUM_FAST_NAVIGATION_ENABLED: 'true', FORUM_NAV_CACHED_COPY_ENABLED: 'true', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'true',
      FORUM_APP_VERSION_NOTIFICATION: 'true',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  return { base: `http://127.0.0.1:${port}`, port, server };
}

const until = async (check, label, ms = 30000) => {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
};

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const standalone = () => Object.defineProperty(window.navigator, 'standalone', { value: true, configurable: true });
const keys = (page) => page.evaluate(async () => {
  const name = window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy';
  if (!(await caches.has(name))) return [];
  return (await (await caches.open(name)).keys()).map((request) => { const url = new URL(request.url); return url.pathname + url.search; });
});
const activeNav = (page, href) => page.locator(`.site-header .nav-link.is-active[href="${href}"]`).count().then((n) => n > 0);
const isReader = (page) => page.locator('[data-offline-reader]').count().then((n) => n > 0);

const failures = [];
async function check(name, run) {
  try { await run(); console.log(`  ok   ${name}`); }
  catch (error) { failures.push(name); console.log(`  FAIL ${name}: ${String(error.message).split('\n')[0]}`); }
}

const VIEW_ALL = '/threads/?view=all&sort=newest';
const VIEW_LIKED = '/threads/?view=liked&sort=newest';
const servers = [];
try {
  const on = await site(); servers.push(on.server);
  const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
  await context.addInitScript(standalone);
  const page = await context.newPage();
  await page.goto(on.base + '/');
  await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/reader/'))), 'reader shell cached', 45000);
  await page.reload(); await page.waitForLoadState('load');
  await until(async () => (await keys(page)).includes('/__nav_copy_paths__'), 'navbar paths listed');

  // Visit while the server answers, so the device has had every chance to keep these pages.
  for (const href of ['/users/', VIEW_ALL, VIEW_LIKED, '/threads/']) {
    await page.goto(on.base + href); await page.waitForLoadState('load');
  }
  await page.waitForTimeout(1500);

  const keptDate = (address) => page.evaluate(async (key) => {
    const cache = await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy');
    const kept = await cache.match(location.origin + key);
    return kept ? kept.headers.get('Date') : null;
  }, address);
  await check('after launch, listed pages never visited get copies while idle', async () => {
    await until(async () => { const list = await keys(page); return list.includes('/tools/') && list.includes('/recent/'); },
      `kept: ${(await keys(page)).join(', ')}`, 15000);
  });
  await check('a second launch within 5 minutes fetches no fresh copies', async () => {
    const before = await keptDate('/tools/');
    await new Promise((done) => setTimeout(done, 1500)); // a later Date if it were fetched again
    await page.reload(); await page.waitForLoadState('load');
    await page.waitForTimeout(4000);
    assert.equal(await keptDate('/tools/'), before);
  });

  await check('a query-string address is kept under its full address', async () => {
    await until(async () => (await keys(page)).includes(VIEW_ALL), `kept: ${(await keys(page)).join(', ')}`, 8000);
  });

  await check('All/Liked switches in the page with no network request, and Back works', async () => {
    await page.goto(on.base + VIEW_ALL); await page.waitForLoadState('load');
    await until(async () => (await keys(page)).includes(VIEW_LIKED), 'Liked kept', 15000);
    await page.evaluate(() => { window.__samePage = true; document.querySelector('section.board-list, section.thread-list').setAttribute('data-old-list', '1'); });
    const requests = [];
    const listen = (request) => { if (request.isNavigationRequest() || request.resourceType() === 'document') requests.push(request.url()); };
    page.on('request', listen);
    const started = Date.now();
    await page.locator('[data-nav-key="liked"]').filter({ visible: true }).first().click();
    await until(() => page.evaluate(() => location.search.includes('view=liked')), 'address updated', 3000);
    const took = Date.now() - started;
    assert.equal(await page.evaluate(() => window.__samePage), true, 'no page load');
    assert.equal(await page.locator('[data-old-list]').count(), 0, 'list swapped');
    assert.deepEqual(requests, [], 'no network request');
    console.log(`       switch took ${took} ms`);
    await page.goBack();
    await until(() => page.evaluate(() => location.search.includes('view=all')), 'Back restores All', 3000);
    assert.equal(await page.evaluate(() => window.__samePage), true, 'Back without a page load');
    page.off('request', listen);
  });

  await check('the Offline Reading page lists recent tap times', async () => {
    await page.goto(on.base + '/offline/'); await page.waitForLoadState('load');
    await until(() => page.locator('[data-role="offline-tap-times"] tr').count().then((n) => n > 0), 'tap rows', 15000);
    const rows = await page.locator('[data-role="offline-tap-times"] tr').allInnerTexts();
    assert.ok(rows.some((row) => /\d+ ms to (first paint|page ready), from (device|network)/.test(row)), rows.join(' | '));
  });
  // The server stalls: the port accepts and never answers.
  on.server.kill('SIGKILL'); await once(on.server, 'exit');
  const stalled = [];
  const stall = createServer((socket) => stalled.push(socket)).listen(on.port, '127.0.0.1'); await once(stall, 'listening');
  try {
    await check('All/Liked answers from the device with a stalled server', async () => {
      await page.goto(on.base + VIEW_ALL, { timeout: 2000 });
      assert.equal(await isReader(page), false, 'the kept page, not the reader');
    });
  } finally {
    // A stalled navigation can leave the tab stuck; start the offline cases from a fresh tab.
    stall.close();
    for (const socket of stalled) socket.destroy();
  }
  await page.close().catch(() => {});
  let offlinePage = await context.newPage();

  // Airplane mode: the browser reports no connection, as a phone does.
  await context.setOffline(true);
  await check('offline, a kept navbar page answers from its copy', async () => {
    await offlinePage.goto(on.base + '/users/', { timeout: 4000 });
    assert.ok(await activeNav(offlinePage, '/users/'), 'Users page shown');
  });
  for (const href of ['/themes/', '/docs/']) {
    // A fresh tab each time: on a busy machine Chromium itself can request the previous address
    // again, which cancels the next navigation in the same tab.
    await offlinePage.close();
    offlinePage = await context.newPage();
    await check(`offline, ${href} never visited lands in the site, not a browser error`, async () => {
      const response = await offlinePage.goto(on.base + href, { timeout: 4000 });
      assert.ok(response, 'a response from the worker');
      assert.ok(await offlinePage.locator('.site-header').count() > 0, 'the site nav is shown');
      assert.ok(await offlinePage.locator('[data-offline-missing]').count() > 0, 'the not-on-device page');
      const card = await offlinePage.textContent('[data-offline-missing-state="offline"]');
      assert.ok(card.includes("isn't saved here") && !card.includes(href), 'says so in plain words, without the address');
    });
  }
  await check('back online, the not-on-device page opens the address again', async () => {
    await offlinePage.evaluate(() => { window.__beforeOnline = true; });
    await context.setOffline(false);
    await until(() => offlinePage.evaluate(() => window.__beforeOnline !== true).catch(() => false), 'page reloaded', 8000);
    assert.equal(new URL(offlinePage.url()).pathname, '/docs/');
  });

  await context.close();

  // A fresh site: a launch after the worker is gone (Safari can remove it) is recorded and reported.
  {
    const again = await site(); servers.push(again.server);
    const fresh = await browser.newContext({ viewport: { width: 375, height: 667 } });
    await fresh.addInitScript(standalone);
    const tab = await fresh.newPage();
    await tab.goto(again.base + '/');
    await until(() => tab.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
    await tab.reload(); await tab.waitForLoadState('load');
    await check('a launch without the worker is reported on the Offline Reading page', async () => {
      await tab.evaluate(async () => { for (const registration of await navigator.serviceWorker.getRegistrations()) await registration.unregister(); });
      await tab.goto(again.base + '/users/'); await tab.waitForLoadState('load');
      await tab.goto(again.base + '/offline/'); await tab.waitForLoadState('load');
      const row = tab.locator('[data-role="offline-worker-checks"] tr', { hasText: 'Launches without a worker' });
      const recorded = await tab.evaluate(() => JSON.parse(localStorage.getItem('zenmemes-offline-worker-missing') || '[]').map((item) => item.path));
      assert.ok(recorded.includes('/users/'), `recorded: ${recorded.join(', ')}`);
      // The page redraws its checks as it goes; wait for the row's final text.
      await until(() => row.first().textContent({ timeout: 1000 }).then((text) => /\d+ recently; last .* \((online|offline)\)/.test(text || ''), () => false),
        'missing-worker row', 20000);
    });
    await fresh.close();
  }

  if (failures.length) {
    console.log(`instant_taps: ${failures.length} failing`);
    process.exitCode = 1;
  } else {
    console.log('instant_taps: ok');
  }
} finally {
  for (const server of servers) server.kill('SIGKILL');
  await Promise.race([browser.close(), new Promise((done) => setTimeout(done, 5000))]);
  process.exit(process.exitCode || 0);
}
