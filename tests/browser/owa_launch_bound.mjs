// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/owa_launch_bound.mjs
// Installed app never opens blank (owa_launch_bound, then owa_never_blank): in the installed app,
// a page with no kept copy never waits on the network before first paint. A page the offline
// reader can't show (here /search) gets the Still loading page at its own address at once, which
// opens the page once the answer lands, without asking the server again. A reader route gets the
// reader at once, even when its body trickles. Replays the reported condition with a proxy that holds answers.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import http from 'node:http';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const SLOW_PAGE = '/search?q=zen';
const SLOW_PAGE_FOR_LOG = SLOW_PAGE;
// Not linked from the board, so idle pre-saving (reader_online_preview) never keeps it first.
const TRICKLE_THREAD = '/threads/thread-not-linked-anywhere';
const HOLD_MS = 6000;

async function freePort() {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise((done) => socket.close(done));
  return port;
}

async function site() {
  const root = mkdtempSync(join(tmpdir(), 'owa-launch-bound-'));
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
      FORUM_OWA_RESUME_ENABLED: 'true', FORUM_NAV_CACHED_COPY_ENABLED: 'false', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'true',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  return { port, server };
}

// A proxy in front of the site. `mode.slow` holds a whole answer; `mode.trickle` sends the
// headers and a first scrap at once and the rest later. Counts requests per address.
function proxy(upstreamPort, mode) {
  const seen = new Map();
  const server = http.createServer((request, response) => {
    seen.set(request.url, (seen.get(request.url) || 0) + 1);
    const forward = () => {
      const upstream = http.request({ host: '127.0.0.1', port: upstreamPort, path: request.url, method: request.method, headers: request.headers }, (answer) => {
        if (mode.trickle === request.url || mode.trickleAll) {
          const chunks = [];
          answer.on('data', (chunk) => chunks.push(chunk));
          answer.on('end', () => {
            const body = Buffer.concat(chunks);
            const headers = { ...answer.headers }; delete headers['content-length'];
            response.writeHead(answer.statusCode, headers);
            response.write(body.subarray(0, 64));
            setTimeout(() => response.end(body.subarray(64)), mode.trickleAll ? 30000 : HOLD_MS);
          });
          return;
        }
        response.writeHead(answer.statusCode, answer.headers);
        answer.pipe(response);
      });
      upstream.on('error', () => { response.destroy(); });
      request.pipe(upstream);
    };
    if (mode.stall) return; // the connection stalls: accepted, never answered
    if (mode.failMatch && mode.failMatch(request.url)) { response.writeHead(500); response.end('busy'); return; }
    if (mode.slow === request.url || (mode.holdMatch && mode.holdMatch(request.url))) setTimeout(forward, HOLD_MS); else forward();
  });
  return { server, seen };
}

const until = async (check, label, timeout = 30000) => {
  const end = Date.now() + timeout;
  while (Date.now() < end) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
};

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const standalone = () => Object.defineProperty(window.navigator, 'standalone', { value: true, configurable: true });
const { port, server } = await site();
const mode = {};
const front = proxy(port, mode);
front.server.listen(0, '127.0.0.1'); await once(front.server, 'listening');
const base = `http://127.0.0.1:${front.server.address().port}`;

try {
  const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
  await context.addInitScript(standalone);
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  // Saving for offline (owa_refresh_once): on a fresh install the worker's snapshot download is
  // held back; Offline Reading says SAVING with a count, never PARTIAL, then READY.
  mode.holdMatch = (url) => url.startsWith('/offline/snapshot.sqlite3?__offline_bootstrap');
  await page.goto(base + '/');
  await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
  {
    const health = await context.newPage();
    await health.goto(base + '/offline/');
    const seen = new Set();
    await until(async () => {
      const text = (await health.locator('[data-role="offline-health-status"]').textContent().catch(() => '')) || '';
      seen.add(text.trim());
      return text.trim() === 'READY';
    }, 'Offline Reading reaches READY', 45000);
    assert.ok(seen.has('SAVING'), 'SAVING was shown while the refresh ran: ' + [...seen].join(', '));
    assert.ok(!seen.has('PARTIAL'), 'PARTIAL was shown during a running save: ' + [...seen].join(', '));
    await health.close();
  }
  delete mode.holdMatch;

  // snapshot_retry: the saved snapshot is gone and its download fails. Offline Reading names the
  // failure; once the server answers again, the next visit saves it (no deploy needed).
  {
    const health = await context.newPage();
    await health.goto(base + '/offline/');
    await health.evaluate(async () => {
      const cache = await caches.open(window.forumBrowserRuntime.offlineCacheName);
      await cache.delete(location.origin + '/offline/snapshot.sqlite3');
    });
    mode.failMatch = (url) => url.startsWith('/offline/snapshot.sqlite3?__offline_bootstrap');
    await health.reload();
    await until(async () => (await health.locator('[data-role="offline-health-status"]').textContent()).trim() === 'PARTIAL', 'PARTIAL after a failed snapshot', 30000);
    await until(async () => /HTTP 500/.test(await health.locator('[data-role="offline-archive-checks"]').innerText()), 'the failed download is named', 15000);
    delete mode.failMatch;
    await health.reload();
    await until(async () => (await health.locator('[data-role="offline-health-status"]').textContent()).trim() === 'READY', 'READY once the snapshot downloads', 45000);
    assert.doesNotMatch(await health.locator('[data-role="offline-archive-checks"]').innerText(), /Last snapshot download/, 'the old failure is gone');
    await health.close();
  }
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/missing/'))), 'not-on-device page cached', 45000);
  await page.reload(); await page.waitForLoadState('load');
  await until(() => page.evaluate(async () => {
    const name = window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy';
    return (await caches.has(name)) && !!(await (await caches.open(name)).match(location.origin + '/__instant_launch__'));
  }), 'instant-launch marker');

  // A page the reader can't show, held for 6 s: Still loading at its own address at once (owa_never_blank),
  // then the page itself once the answer lands, taken from the worker (one request in all).
  mode.slow = SLOW_PAGE;
  let started = Date.now();
  await page.goto(base + SLOW_PAGE, { timeout: 8000 });
  let waited = Date.now() - started;
  assert.ok(waited < 1500, `Still loading at once, took ${waited} ms`);
  assert.equal(await page.title(), 'Still loading', 'the Still loading page');
  assert.ok(await page.locator('[data-offline-missing-state="slow"]').isVisible(), 'its slow card shows');
  assert.equal(await page.locator('[data-offline-missing-state="offline"]').isVisible(), false, 'the offline card is hidden');
  assert.equal(await page.locator('[data-offline-missing-state="slow"] [data-role="offline-missing-address"]').textContent(), SLOW_PAGE);
  assert.equal(new URL(page.url()).pathname + new URL(page.url()).search, SLOW_PAGE, 'at its own address');
  if (process.env.SCREENSHOT) await page.screenshot({ path: process.env.SCREENSHOT });
  await until(async () => (await page.title().catch(() => '')) !== 'Still loading' && (await page.locator('[data-offline-missing]').count().catch(() => 1)) === 0, 'the page opens once it lands', 15000);
  // The reload takes the held answer at once. (With fast navigation on, the browser's navigation
  // preload may still send its own request, which the proxy would hold another 6 s.)
  const opened = Date.now() - started;
  assert.ok(opened < HOLD_MS + 2500, `the page opened ${opened} ms after the tap; the held answer landed at ${HOLD_MS} ms`);
  delete mode.slow;

  // A reader route never opened whose body trickles: the reader, not a white page.
  mode.trickle = TRICKLE_THREAD;
  started = Date.now();
  await page.goto(base + TRICKLE_THREAD, { timeout: 8000 });
  waited = Date.now() - started;
  assert.ok(waited < 1500, `reader at once, took ${waited} ms`);
  assert.ok(await page.locator('[data-offline-reader]').count() > 0, 'a trickling page gets the reader');
  delete mode.trickle;

  // A fast page outside the reader routes: Still loading at once, then the page within moments.
  started = Date.now();
  await page.goto(base + '/search?q=rules', { timeout: 8000 });
  await until(async () => (await page.locator('[data-offline-missing]').count().catch(() => 1)) === 0, 'a fast page opens', 5000);
  assert.ok(Date.now() - started < 2500, 'a fast page opened quickly');

  // Resume (owa_never_blank Stage 5), every request stalled as in the recording: a launch returns
  // to the page left when the device keeps it, and stays on / when it doesn't, without waiting.
  const resumeKey = await page.evaluate(() => 'forum-' + window.forumBrowserRuntime.namespace + '-resume');
  const keptCopy = (address) => page.evaluate(async (target) => {
    const cache = await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy');
    return !!(await cache.match(location.origin + target));
  }, address);
  await until(() => keptCopy(SLOW_PAGE), 'the slow page was kept after it landed');
  await until(() => keptCopy('/'), 'the home page is kept');
  mode.stall = true;
  const launchAt = async (address) => {
    const tab = await context.newPage(); // a new tab is a fresh launch (sessionStorage)
    await tab.addInitScript(([name, target]) => {
      if (sessionStorage.getItem(name) === null) localStorage.setItem(name, JSON.stringify({ address: target, y: 0, at: Date.now() }));
    }, [resumeKey, address]);
    const begun = Date.now();
    await tab.goto(base + '/', { timeout: 4000 });
    return { tab, begun };
  };
  let launched = await launchAt(SLOW_PAGE);
  // The page drawn from the device is the point; under a stall an image it names may never load,
  // so "load" can wait forever (it made this check flaky). Wait for the document instead.
  await launched.tab.waitForURL((url) => url.pathname + url.search === SLOW_PAGE, { timeout: 3000, waitUntil: 'domcontentloaded' });
  assert.ok(Date.now() - launched.begun < 2500, `resume to a kept page took ${Date.now() - launched.begun} ms`);
  assert.equal(await launched.tab.locator('[data-offline-missing]').count(), 0, 'the kept page, not Still loading');
  await launched.tab.close();
  launched = await launchAt('/search?q=never-opened');
  await launched.tab.waitForLoadState('load', { timeout: 3000 });
  await launched.tab.waitForTimeout(400);
  assert.equal(new URL(launched.tab.url()).pathname, '/', 'resume to a page the device lacks stays on /');
  assert.ok(await launched.tab.evaluate(() => document.documentElement.style.visibility !== 'hidden'), 'the home page is shown');
  await launched.tab.close();
  delete mode.stall;

  // The recording (2026-12-17): every answer's headers arrive, then its body trickles for 30 s,
  // stylesheets and scripts included. A fresh launch must draw from the device within moments.
  mode.trickleAll = true;
  const replay = await context.newPage();
  const replayStart = Date.now();
  await replay.goto(base + '/', { timeout: 4000 });
  const replayMs = Date.now() - replayStart;
  assert.ok(replayMs < 2500, `launch under a 30 s trickle loaded in ${replayMs} ms`);
  assert.equal(await replay.locator('[data-offline-missing]').count(), 0, 'the kept home page, not Still loading');
  assert.ok(await replay.evaluate(() => getComputedStyle(document.body).backgroundColor !== '' && document.styleSheets.length > 0), 'styled');
  await replay.close();
  delete mode.trickleAll;

  // reader_online_preview A: threads linked from the board are pre-saved while idle, so with the
  // server stalled a tap opens the thread page itself, not the offline reader.
  {
    const board = await context.newPage();
    await board.goto(base + '/');
    const linked = await board.evaluate(() => [...document.querySelectorAll('a[href^="/threads/"]')]
      .map((link) => new URL(link.href).pathname).filter((path) => /^\/threads\/[^/]+\/?$/.test(path))[0] || null);
    assert.ok(linked, 'the board links a thread');
    await until(() => board.evaluate(async (target) => {
      const cache = await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'nav-copy');
      return !!(await cache.match(location.origin + target));
    }, linked), 'the linked thread is kept while idle', 30000);
    mode.stall = true;
    const tap = await context.newPage();
    await tap.goto(base + linked, { timeout: 4000 });
    assert.equal(await tap.locator('[data-offline-reader]').count(), 0, 'the thread page itself, not the reader');
    await tap.close();
    delete mode.stall;
    await board.close();
  }

  // reader_online_preview B: the reader's Offline bar shows only while the phone is offline.
  {
    const reader = await context.newPage();
    await reader.goto(base + '/tags/never-opened-tag');
    await reader.locator('[data-offline-reader]').waitFor({ timeout: 10000 });
    await reader.waitForTimeout(500);
    assert.equal(await reader.locator('[data-role="offline-mode-bar"]').isVisible(), false, 'no Offline bar while online');
    await context.setOffline(true);
    await until(() => reader.locator('[data-role="offline-mode-bar"]').isVisible(), 'the Offline bar once offline', 5000);
    await context.setOffline(false);
    await until(async () => !(await reader.locator('[data-role="offline-mode-bar"]').isVisible()), 'the Offline bar gone once online', 5000);
    await reader.close();
  }

  // Launch log (owa_never_blank Stage 6): each new tab above was a launch. Offline Reading shows
  // them to an operator's browser only (a saved key in the page's operator list), and the
  // copyable report includes them; anyone else sees no Launches card and no report section.
  const offline = await context.newPage();
  await offline.goto(base + '/offline/');
  const operators = (await offline.getAttribute('[data-role="offline-launches-card"]', 'data-operators')) || '';
  assert.equal(await offline.locator('[data-role="offline-launches-card"]').isVisible(), false, 'hidden from a member');
  const launchLog = await offline.evaluate(() => JSON.parse(localStorage.getItem(window.forumBrowserRuntime.namespace + '-launches') || '[]'));
  assert.ok(launchLog.some((launch) => launch.path === SLOW_PAGE_FOR_LOG && launch.answer === 'kept copy'), 'the resume launch was logged as a kept copy: ' + JSON.stringify(launchLog));
  assert.ok(launchLog.every((launch) => typeof launch.paintMs === 'number' && typeof launch.headersMs === 'number'), 'timings recorded');
  if (operators.trim()) {
    const fingerprint = operators.trim().split(' ')[0];
    await offline.evaluate((value) => { localStorage.setItem('forum_pki_fingerprint', value); localStorage.setItem('forum_pki_private_key', 'test'); }, fingerprint);
    await offline.reload();
    await until(async () => (await offline.locator('[data-role="offline-launches"] tr').count()) > 0, 'launch rows for an operator', 15000);
    assert.ok(await offline.locator('[data-role="offline-launches-card"]').isVisible(), 'shown to an operator');
    if (process.env.SCREENSHOT_LAUNCHES) await offline.locator('[data-role="offline-launches-card"]').screenshot({ path: process.env.SCREENSHOT_LAUNCHES });
    await until(async () => (await offline.locator('[data-role="offline-health-report"]').inputValue().catch(() => '')).includes('Launches:'), 'launches in the report', 15000);
    await offline.evaluate(() => { localStorage.removeItem('forum_pki_fingerprint'); localStorage.removeItem('forum_pki_private_key'); });
  } else {
    console.log('owa_launch_bound: fixture has no operator; operator view not checked here');
  }
  await offline.close();

  assert.deepEqual(errors.filter((message) => !/Failed to fetch|NetworkError|network/i.test(message)), []);
  await context.close();
  console.log('owa_launch_bound: ok');
} finally {
  await browser.close();
  front.server.close();
  server.kill('SIGKILL');
}
