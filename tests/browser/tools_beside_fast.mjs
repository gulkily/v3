import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer, request as httpRequest } from 'node:http';
import { createServer as createSocket } from 'node:net';
import { once } from 'node:events';
const playwright = await import(process.env.PLAYWRIGHT_MODULE || 'playwright-core');

// Tools pages open beside within a second (next_page_prefetch.js, service_worker.js).
// Every page is served through a proxy that holds page requests for 1.5 s, like a slow host.
// With room for the pane, the Tools page has the worker fetch the marked pages one at a time,
// so a click shows its page in the pane in under a second. A page that is never kept (no-store)
// is requested when the pointer rests on its button. A write from this browser makes the copies
// unusable, and coming back to the buttons fetches them again. Without room nothing is fetched.
// Usage: node tests/browser/tools_beside_fast.mjs
const project = resolve(new URL('../..', import.meta.url).pathname);
const HOLD = 1500;
const root = await mkdtemp(join(tmpdir(), 'tools-beside-fast-'));
const repo = join(root, 'repo');
const db = join(root, 'cache', 'read-model.sqlite3');
await cp(join(project, 'tests/fixtures/parity_minimal_v1'), repo, { recursive: true });
await mkdir(join(root, 'cache'));
const env = { ...process.env, FORUM_REPOSITORY_ROOT: repo, FORUM_DATABASE_PATH: db, FORUM_APP_VERSION_NOTIFICATION: 'false',
  FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_READING_MARGINS_ENABLED: 'true', FORUM_OPEN_BESIDE_ENABLED: 'true',
  FORUM_NEXT_PAGE_PREFETCH_ENABLED: 'true', VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const rebuild = spawnSync(join(project, 'v3'), ['rebuild', repo, db], { cwd: project, env, encoding: 'utf8' });
assert.equal(rebuild.status, 0, rebuild.stderr + rebuild.stdout);

const socket = createSocket().listen(0, '127.0.0.1'); await once(socket, 'listening');
const port = socket.address().port; await new Promise((done) => socket.close(done));
const server = spawn(join(project, 'v3'), ['start', `127.0.0.1:${port}`, '--quiet'], { cwd: project, env, detached: true });
for (let i = 0; i < 200; i++) { try { await (await fetch(`http://127.0.0.1:${port}/`)).text(); break; } catch { await new Promise((r) => setTimeout(r, 50)); } }

const seen = [];
let hold = 0, running = 0, most = 0;
const proxy = createServer((req, res) => {
  const path = req.url.split('?')[0];
  const page = req.method === 'GET' && /text\/html/.test(req.headers.accept || '');
  // The browser's own navigation preload goes out with every click, whoever answers it.
  if (page && !req.headers['service-worker-navigation-preload']) { seen.push(path); running++; most = Math.max(most, running); res.on('close', () => { running--; }); }
  setTimeout(() => {
    const upstream = httpRequest({ host: '127.0.0.1', port, path: req.url, method: req.method, headers: req.headers }, (answer) => {
      res.writeHead(answer.statusCode, answer.headers); answer.pipe(res);
    });
    upstream.on('error', () => res.destroy());
    req.pipe(upstream);
  }, page ? hold : 0);
}).listen(0, '127.0.0.1');
await once(proxy, 'listening');
const base = `http://127.0.0.1:${proxy.address().port}`;
const count = (path) => seen.filter((other) => other === path).length;
const until = async (check, label, ms = 60000) => {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 50));
  }
  assert.fail(`timed out: ${label}`);
};

let browser;
try {
  browser = await playwright.chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const context = await browser.newContext({ viewport: { width: 2048, height: 1280 } });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  const kept = () => page.evaluate(async () => {
    const name = (await caches.keys()).find((other) => other.endsWith('-prefetch'));
    return name ? (await (await caches.open(name)).keys()).map((request) => new URL(request.url).pathname) : [];
  });
  const button = (path) => page.locator(`.tool-launcher-button[href="${path}"]`);
  // From the click until the page is in the pane and laid out.
  const clickTime = async (path) => {
    const started = Date.now();
    await button(path).click();
    await until(() => page.evaluate((at) => {
      const frame = document.querySelector('.open-beside__frame');
      const inner = frame && frame.contentDocument;
      return !!inner && frame.contentWindow.location.pathname === at && inner.readyState !== 'loading' && !!inner.querySelector('.main');
    }, path), `${path} beside Tools`);
    return Date.now() - started;
  };

  await page.goto(base + '/tools/');
  await until(() => page.evaluate(() => !!navigator.serviceWorker.controller), 'worker in control');
  await page.waitForTimeout(1500);

  // No room for the pane: nothing is fetched ahead.
  await page.setViewportSize({ width: 900, height: 900 });
  await page.reload();
  await page.waitForTimeout(2500);
  assert.deepEqual(await kept(), [], 'no room: nothing kept');

  // Room: every marked page is fetched, one at a time.
  await page.setViewportSize({ width: 2048, height: 1280 });
  await page.reload();
  const marked = await page.locator('[data-prefetch-ahead]').evaluateAll((links) => links
    .sort((a, b) => a.dataset.prefetchAhead - b.dataset.prefetchAhead).map((link) => new URL(link.href).pathname));
  assert.ok(marked.length > 10);
  seen.length = 0; most = 0;
  hold = 100;
  // Visitor Statistics answers 403 to a visitor, and an error page is never kept.
  const wanted = marked.filter((path) => path !== '/tools/visitor-statistics/');
  await until(async () => { const have = await kept(); return wanted.every((path) => have.includes(path)); }, 'marked pages kept');
  assert.equal(most, 1, 'one page request at a time');
  hold = HOLD;

  const times = {};
  for (const path of ['/tools/codebase/', '/docs/', '/activity/', '/tools/preferences/']) {
    const before = count(path);
    times[path] = await clickTime(path);
    assert.ok(times[path] < 1000, `${path} took ${times[path]} ms`);
    assert.equal(count(path), before, `${path} came from the kept copy`);
  }

  // A page that is never kept: requested while the pointer rests on its button, and once.
  assert.equal(await button('/tools/deploy/').getAttribute('data-prefetch-ahead'), null);
  seen.length = 0;
  await button('/tools/deploy/').hover();
  await until(() => count('/tools/deploy/') === 1, 'deploy requested on hover');
  await clickTime('/tools/deploy/');
  assert.equal(count('/tools/deploy/'), 1, 'the click used the request the hover started');

  // A write: the kept copy of Feature Flags is not used, the server is asked.
  await page.evaluate(() => fetch('/api/none', { method: 'POST' }));
  assert.ok((await kept()).includes('/tools/feature-flags/'), 'its copy is still on the device');
  assert.ok(await clickTime('/tools/feature-flags/') >= HOLD, 'after a write the page comes from the server');
  hold = 0;

  // Coming back to the buttons later fetches the used and dropped ones again.
  await page.waitForTimeout(3200);
  await page.mouse.move(5, 5);
  seen.length = 0;
  await button('/tools/outbox/').hover();
  await until(() => ['/tools/codebase/', '/docs/', '/tools/feature-flags/'].every((path) => count(path) === 1), 'fetched again');
  assert.deepEqual(errors, []);
  console.log('tools_beside_fast: ok', times);
} finally {
  if (browser) await browser.close();
  proxy.close(); proxy.closeAllConnections();
  try { process.kill(-server.pid); } catch {}
  await rm(root, { recursive: true, force: true });
}
