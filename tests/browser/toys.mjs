// Run with: node tests/browser/toys.mjs   (CHROMIUM_PATH sets another Chromium)
//   PLAYWRIGHT=/path/to/node_modules/playwright ENGINE=webkit node tests/browser/toys.mjs   runs it in WebKit or Firefox.
// Toys (docs/concepts/toy_pack.md): a toy runs in its sandboxed frame and reaches nothing of the
// site's, failures say what to do, and toys kept on the device play with the server gone.
// TOY_PACKS adds packs, for example TOY_PACKS=../v3-toy-trains; every listed toy must then play too.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { once } from 'node:events';

const project = resolve(new URL('../..', import.meta.url).pathname);
const engine = process.env.ENGINE || 'chromium';
const playwright = createRequire(import.meta.url)(process.env.PLAYWRIGHT || 'playwright-core');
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
  server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(project, 'public'), join(project, 'public/router.php')], {
    cwd: project, stdio: 'ignore',
    env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', FORUM_SITE_ID: 'zenmemes', FORUM_REPOSITORY_ROOT: join(root, 'repository'), FORUM_DATABASE_PATH: join(root, 'read.sqlite3'),
      FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3'),
      FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_FAST_NAVIGATION_ENABLED: 'true', FORUM_NAV_CACHED_COPY_ENABLED: 'true', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'true',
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
}
async function until(check, label, ms = 30000) {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
}

const failures = [];
async function check(name, run) {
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
} finally {
  await browser.close();
  await stop();
  rmSync(root, { recursive: true, force: true });
}
if (failures.length) { console.log(`\n${failures.length} failed`); process.exit(1); }
console.log('\nall passed');
