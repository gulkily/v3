// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/layer_switch.mjs
// Layered interface, beginner switch ("I already know this stuff"): works with and without scripts,
// other tabs follow, the newer copy (cookie or localStorage) wins, and a failed stylesheet change
// keeps the working view with a copyable Details report and Retry. Advanced parts follow each
// dialog's own π (tests/browser/dialog_pi.mjs); this switch always writes advanced off.
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'layer-switch-'));
const env = { ...process.env, LAYER_SWITCH_BROWSER_ROOT: root, FORUM_INSTANCE_CONFIG_FILE: join(root, 'unused.php') };
const fixture = spawnSync('php', [join(project, 'tests/Support/layer_switch_browser_fixture.php'), root], { cwd: project, env, encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { reply } = JSON.parse(fixture.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/layer_switch_browser_router.php')], { cwd: project, env });
// Drain the PHP server's pipes: a full stderr buffer otherwise blocks later HTTP requests.
let serverOutput = '';
server.stdout.on('data', chunk => { serverOutput = (serverOutput + chunk).slice(-8000); });
server.stderr.on('data', chunk => { serverOutput = (serverOutput + chunk).slice(-8000); });
let browser;
try {
  for (let i = 0; i < 100; i++) { try { if ((await fetch(base + '/api/version')).ok) break; } catch {} await new Promise(r => setTimeout(r, 50)); }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const boardUrl = `${base}/threads/`;
  const shortcuts = page => page.locator('.layer-shortcuts');
  // Any [data-layer-beginner] link drives the switch; the board only offers ✕ (off), so add an "on" too.
  async function setBeginner(page, on) {
    await page.evaluate(on => {
      const link = document.createElement('a');
      link.href = '#'; link.setAttribute('data-layer-beginner', on ? '1' : '0'); link.textContent = 'switch';
      link.id = 'test-beginner-' + (on ? 'on' : 'off');
      document.querySelector('main').appendChild(link);
    }, on);
    await page.locator('#test-beginner-' + (on ? 'on' : 'off')).click();
    await page.evaluate(id => document.getElementById(id)?.remove(), 'test-beginner-' + (on ? 'on' : 'off'));
  }

  // The ✕ hides the beginner shortcuts, with and without scripts, and writes advanced off.
  for (const javaScriptEnabled of [false, true]) {
    const label = javaScriptEnabled ? 'with scripts' : 'without scripts';
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } });
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
    const page = await context.newPage();
    await page.goto(boardUrl);
    assert.equal(await page.locator('.layer-pi').count(), 0, `${label}: no global corner π`);
    assert.equal(await shortcuts(page).isVisible(), true, `${label}: shortcuts shown while beginner is on`);
    const dismiss = shortcuts(page).locator('.layer-dismiss');
    const box = await dismiss.boundingBox();
    assert.ok(box && box.width >= 44 && box.height >= 44, `${label}: ✕ tap target is at least 44px`);
    await dismiss.click();
    await page.waitForURL(boardUrl);
    await shortcuts(page).waitFor({ state: 'hidden', timeout: 2000 }).catch(() => {});
    assert.equal(await shortcuts(page).isVisible(), false, `${label}: shortcuts hidden after ✕`);
    const cookie = (await context.cookies(base)).find(c => c.name === 'layer-hint')?.value ?? '';
    assert.match(cookie, /^0\.0\.\d+$/, `${label}: ✕ turned beginner off and wrote advanced off`);
    console.log(`ok ✕ ${label}`);
    await context.close();
  }

  // With scripts: no page load, other tabs follow within a second, and on load the newer copy wins.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const a = await context.newPage();
    const b = await context.newPage();
    await a.goto(boardUrl);
    await b.goto(boardUrl);
    const key = await a.locator('[data-layer-failure]').getAttribute('data-layer-storage-key');
    await a.evaluate(() => { window.__sameDocument = true; });
    await shortcuts(a).locator('.layer-dismiss').click();
    await shortcuts(a).waitFor({ state: 'hidden', timeout: 2000 });
    assert.equal(await a.evaluate(() => window.__sameDocument === true), true, '✕ switched without a page load');
    assert.match(await a.evaluate(k => localStorage.getItem(k), key), /^0\.0\.\d+$/, 'localStorage holds the new setting');
    const started = Date.now();
    await shortcuts(b).waitFor({ state: 'hidden', timeout: 1000 });
    console.log(`ok other tab followed in ${Date.now() - started} ms`);

    // localStorage newer than the cookie (as after the cookie was cleared): the page follows localStorage.
    await context.clearCookies();
    await a.evaluate(k => localStorage.setItem(k, '0.0.' + Date.now()), key);
    await a.reload();
    await shortcuts(a).waitFor({ state: 'hidden', timeout: 2000 });
    assert.match((await context.cookies(base)).find(c => c.name === 'layer-hint')?.value ?? '', /^0\.0\.\d+$/, 'cookie rewritten from localStorage');

    // Cookie newer (as after iPhone Safari cleared localStorage after a week away): localStorage follows the cookie.
    await a.evaluate(k => localStorage.removeItem(k), key);
    await context.addCookies([{ name: 'layer-hint', value: '1.0.' + Date.now(), url: base }]);
    await a.reload();
    assert.equal(await shortcuts(a).isVisible(), true, 'cookie setting (beginner on) applied');
    assert.match(await a.evaluate(k => localStorage.getItem(k), key) ?? '', /^1\.0\.\d+$/, 'localStorage rewritten from the cookie');
    // An old cookie with advanced on is ignored: no part of any dialog opens from it.
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + (Date.now() + 1000), url: base }]);
    await a.reload();
    assert.equal(await a.locator('[data-pi-open]').count(), 0, 'old advanced cookie opens nothing');
    console.log('ok newer copy wins on load; old advanced cookie ignored');
    await context.close();
  }

  // A failed stylesheet change keeps the working sheet, allows retry, and reports the real step.
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.goto(boardUrl);
    await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend', '<p>Long page content.</p>'.repeat(80)));
    await page.route('**/layer.css?*', route => route.abort('failed'));
    await setBeginner(page, false);
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#layer-stylesheet').count(), 1, 'working sheet retains its ID');
    const failureBox = await page.locator('[data-layer-failure]').boundingBox();
    assert.ok(failureBox.y >= 0 && failureBox.y + failureBox.height <= page.viewportSize().height, 'recovery stays in view on a long page');
    assert.equal(await shortcuts(page).isVisible(), true, 'failed switch keeps the working view');
    assert.equal(await page.locator('[data-layer-failure] details').evaluate(n => n.open), false);
    assert.equal(await page.locator('[data-layer-message]').textContent(), "The new view's styles didn't load, so the page kept the current view. Retry or reload the page.");
    await page.waitForFunction(() => !/Probe: checking/.test(document.querySelector('[data-layer-error-text]').textContent));
    const details = await page.locator('[data-layer-error-text]').textContent();
    assert.match(details, /Step: layer stylesheet/);
    assert.match(details, /StylesheetError/);
    assert.doesNotMatch(details, /layer-hint=|forum_pki_private_key/);
    assert.match(details, /^Stylesheet: http:\/\/127\.0\.0\.1:\d+\/layer\.css\?t=\d+$/m);
    assert.match(details, /^Page: \/threads\/$/m);
    assert.match(details, /^Time: \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/m);
    assert.match(details, /^Version: (?!unavailable).+$/m);
    assert.match(details, /^Trigger: this tab's switch$/m);
    assert.match(details, /^Requested view: beginner off, advanced off$/m);
    assert.match(details, /^Probe: TypeError: /m);
    await page.locator('[data-layer-failure] summary').click();
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', { configurable: true,
      value: { writeText: () => Promise.reject(new Error('Permission denied')) } }));
    await page.locator('[data-layer-copy]').click();
    await page.locator('[data-layer-copy-status]').waitFor({ state: 'visible' });
    assert.match(await page.locator('[data-layer-copy-status]').textContent(), /Select the details and copy them/);

    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await shortcuts(page).waitFor({ state: 'hidden', timeout: 2000 });
    assert.equal(await page.locator('[data-layer-failure]').isVisible(), false, 'retry recovers');
    // A server answering with an HTML 404: the probe surfaces the status and type.
    await page.route('**/layer.css?*', route => route.fulfill({ status: 404, contentType: 'text/html', body: '<p>Not here</p>' }));
    await setBeginner(page, true);
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    await page.waitForFunction(() => /Probe: HTTP/.test(document.querySelector('[data-layer-error-text]').textContent));
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /^Probe: HTTP 404\b.*Content-Type text\/html$/m);
    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await shortcuts(page).waitFor({ state: 'visible', timeout: 2000 });
    // Close hides the card, keeps the working view and drops the retry; the next failure shows it again.
    await page.route('**/layer.css?*', route => route.abort('failed'));
    await setBeginner(page, false);
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    await page.locator('[data-layer-close]').click();
    assert.equal(await page.locator('[data-layer-failure]').isVisible(), false, 'close hides the card');
    assert.equal(await shortcuts(page).isVisible(), true, 'close keeps the working view');
    assert.equal(await page.evaluate(() => /(?:^|;\s*)layer-hint=1\./.test(document.cookie)), true, 'the saved choice stays the working view');
    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').evaluate(n => n.click());
    await page.waitForTimeout(300);
    assert.equal(await shortcuts(page).isVisible(), true, 'a closed card leaves no retry armed');
    assert.equal(await page.locator('[data-layer-failure]').isVisible(), false);
    // A stalled request ends with a named timeout.
    await page.route('**/layer.css?*', async route => { await new Promise(r => setTimeout(r, 10500)); await route.abort().catch(() => {}); });
    await setBeginner(page, false);
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible', timeout: 12000 });
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /Timeout: No answer after 10 s/);
    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await shortcuts(page).waitFor({ state: 'hidden', timeout: 2000 });
    assert.equal(await page.locator('#layer-stylesheet').count(), 1);
    await context.close();

    // The first stylesheet fails to load: canonical fallback rules, Details, Retry.
    const initialContext = await browser.newContext({ serviceWorkers: 'block' });
    const initialPage = await initialContext.newPage();
    await initialPage.route('**/layer.css', route => route.abort('failed'));
    await initialPage.goto(boardUrl);
    await initialPage.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    assert.equal(await initialPage.locator('#layer-fallback').count(), 1, 'initial error gets canonical rules');
    const initialDetails = await initialPage.locator('[data-layer-error-text]').textContent();
    assert.match(initialDetails, /^Trigger: page load$/m);
    assert.equal(await initialPage.locator('[data-layer-message]').textContent(), "This view's styles didn't load, so the page shows the default view. Retry or reload the page.");
    assert.match(initialDetails, /^Stylesheet: http:\/\/127\.0\.0\.1:\d+\/layer\.css$/m);
    await initialPage.locator('[data-layer-retry]').click();
    await initialPage.locator('[data-layer-failure]').waitFor({ state: 'hidden' });
    assert.equal(await initialPage.locator('#layer-stylesheet').count(), 1, 'initial failure recovered');
    console.log('ok stylesheet error/404/timeout/initial failure, denied copy and retry');
    await initialContext.close();
  }

  // Blocked storage: the cookie alone still works.
  {
    const blocked = await browser.newContext({ serviceWorkers: 'block' });
    await blocked.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Storage blocked', 'SecurityError'); } }));
    const page = await blocked.newPage();
    await page.goto(boardUrl);
    await shortcuts(page).locator('.layer-dismiss').click();
    await shortcuts(page).waitFor({ state: 'hidden', timeout: 2000 });
    assert.match((await blocked.cookies(base)).find(c => c.name === 'layer-hint')?.value ?? '', /^0\.0\.\d+$/);
    console.log('ok blocked storage');
    await blocked.close();
  }
} catch (error) {
  process.stderr.write(serverOutput);
  throw error;
} finally {
  await browser?.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
