// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/forte_device_list.mjs
// Forte on a qdb.us-sized board (docs/plans/forte_device_list/): the page carries 100
// rows, the reader takes over the whole list without moving anything, draws only rows
// near the screen, sorts and switches folders from the data, revalidates the list on
// the next visit, and recovers from a failed list request. FORTE_THREADS sets the size.
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const threads = Number(process.env.FORTE_THREADS || 15000);
const root = await mkdtemp(join(tmpdir(), 'forte-device-list-'));
const env = { ...process.env, IMAGE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'),
  FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'),
  FAST_SCORING_ENABLED: 'false', FORUM_APP_VERSION_NOTIFICATION: 'false',
  VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const seeded = spawnSync('php', [join(project, 'tests/Support/forte_list_fixture.php'), root, String(threads)], { cwd: project, env, encoding: 'utf8' });
assert.equal(seeded.status, 0, seeded.stderr + seeded.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-d', 'memory_limit=512M', '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/image_browser_router.php')], { cwd: project, env, stdio: ['ignore', 'ignore', 'pipe'] });
let serverLog = ''; server.stderr.on('data', d => { serverLog += d; });
const total = threads + 1; // the bootstrap repository's welcome thread
const listBody = '[data-paned-board-list-body]';
let browser;
try {
  for (let i = 0; i < 100; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 50)); } }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });

  const html = await (await fetch(base + '/forte')).text();
  assert.equal((html.match(/data-paned-thread-id=/g) || []).length, 100, 'page carries 100 rows');
  assert.ok(html.length < 300 * 1024, `page is ${Math.round(html.length / 1024)} KB`);
  console.log(`PASS page carries 100 of ${total} rows in ${Math.round(html.length / 1024)} KB`);

  for (const width of [1280, 390]) {
    const context = await browser.newContext({ viewport: { width, height: 800 }, serviceWorkers: 'block' });
    const page = await context.newPage(); page.setDefaultTimeout(20000);
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    let release; const held = new Promise(r => { release = r; });
    let failNext = width === 390;
    await page.route('**/api/forte_thread_list', async route => {
      if (failNext) { failNext = false; await route.fulfill({ status: 500, body: 'list failed' }); return; }
      await held; await route.continue();
    });

    await page.goto(base + '/forte');
    if (width === 390) {
      // The list request fails: the page's rows still work, with Retry and Details.
      const more = page.locator('[data-paned-list-more]');
      await more.getByRole('button', { name: 'Retry' }).waitFor();
      assert.match(await more.innerText(), /didn't load/);
      assert.equal(await page.locator('[data-paned-list-more] + details summary').innerText(), 'Details');
      assert.match(await page.locator('[data-paned-list-more] + details pre').textContent(), /step: forte thread list[\s\S]*status: 500/);
      const row = page.locator('.paned-list-row').nth(1); const id = await row.getAttribute('data-paned-thread-id');
      await row.click(); await page.locator(`[data-paned-board-content-post-id="${id}"] .paned-content-subject`).waitFor();
      await more.getByRole('button', { name: 'Retry' }).click();
      console.log('PASS failed list keeps the page rows working, with Retry and Details');
    }

    // Takeover: hold the list, note where rows sit, release, compare.
    const where = ids => page.locator('.paned-list-row').evaluateAll((rows, ids) => rows
      .filter(e => !ids || ids.includes(e.dataset.panedThreadId)).slice(0, 10)
      .map(e => [e.dataset.panedThreadId, Math.round(e.getBoundingClientRect().top)]), ids);
    const before = await where(null);
    release();
    await page.waitForSelector('[data-paned-device-list]', { state: 'attached' });
    assert.deepEqual(await where(before.map(r => r[0])), before, 'rows moved at takeover');
    assert.ok(await page.locator('[data-paned-list-more]').isHidden(), 'closing line hidden once the list is on the device');
    console.log(`PASS ${width}px: takeover keeps every row in place`);

    // Sorting from the data: time from click to the next frame.
    const sortMs = await page.evaluate(sel => new Promise(resolve => {
      const button = document.querySelector('[data-paned-sort-column="subject"]');
      const start = performance.now(); button.click();
      requestAnimationFrame(() => resolve(performance.now() - start));
    }), listBody);
    const drawn = await page.locator('.paned-list-row').count();
    assert.ok(drawn < 150, `${drawn} rows drawn`);
    assert.match(page.url(), /sort=subject&dir=asc/);
    assert.equal(await page.locator('.paned-list-subject').first().innerText(), (await page.locator('.paned-list-subject').allInnerTexts()).sort()[0]);
    console.log(`PASS ${width}px: subject sort ${Math.round(sortMs)} ms, ${drawn} rows drawn`);
    if (width === 1280) assert.ok(sortMs < 100, `sort took ${Math.round(sortMs)} ms`);

    // Folders from the data, with counts.
    await page.locator('[data-paned-folder="best"]').click();
    assert.equal(await page.locator(listBody).getAttribute('data-paned-list-size'), String(Math.floor(threads / 50)));
    assert.match(await page.locator('[data-paned-board-status-count]').innerText(), new RegExp(`Showing ${Math.floor(threads / 50)} of ${total} threads`));
    await page.locator('[data-paned-folder=""]').click();

    // Scrolling to the end draws the last rows.
    await page.locator(listBody).evaluate(e => { e.scrollTop = e.scrollHeight; e.scrollIntoView({ block: 'end' }); window.scrollTo(0, document.body.scrollHeight); });
    await page.waitForTimeout(300);
    const subjects = await page.locator('.paned-list-subject').allInnerTexts();
    const titles = (await (await fetch(base + '/api/forte_thread_list')).json()).titles.map(t => t.toLowerCase()).sort();
    assert.equal(subjects[subjects.length - 1].toLowerCase(), titles[titles.length - 1], 'last row of the subject sort');
    console.log(`PASS ${width}px: folders and the end of the list`);

    assert.deepEqual(errors, []);
    await context.close();
  }

  // Next visit: the list comes from HTTP cache after a 304. (Routing turns
  // Playwright's cache off, so this context routes nothing.)
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage(); page.setDefaultTimeout(20000);
    const seen = [];
    page.on('response', async response => {
      if (response.url().endsWith('/api/forte_thread_list')) {
        await response.finished();
        seen.push([response.status(), (await response.request().allHeaders())['if-none-match'] || '', (await response.request().sizes()).responseBodySize]);
      }
    });
    await page.goto(base + '/forte'); await page.waitForSelector('[data-paned-device-list]', { state: 'attached' });
    await page.reload(); await page.waitForSelector('[data-paned-device-list]', { state: 'attached' });
    assert.equal(seen.length, 2, JSON.stringify(seen));
    assert.equal(seen[0][0], 200);
    assert.ok(seen[1][1].startsWith('"'), 'second visit sends If-None-Match: ' + JSON.stringify(seen));
    // The browser reports the cached body as 200; nothing came over the wire but the 304.
    assert.ok(seen[0][2] > 100000 && seen[1][2] === 0, 'bytes transferred: ' + JSON.stringify(seen));
    console.log('PASS the next visit revalidates the list (304)');
    await context.close();
  }
} finally {
  if (browser) await browser.close();
  server.kill(); await once(server, 'exit');
  if (process.env.KEEP_FORTE_ROOT) console.error('kept', root); else await rm(root, { recursive: true, force: true });
  if (process.exitCode && serverLog) console.error(serverLog.slice(-2000));
}
