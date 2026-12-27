// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/loading_indicator.mjs
// Meditate while loading (FORUM_LOADING_INDICATOR_ENABLED): "Meditate…" from first paint, "Ready."
// that dims and goes, "Meditate…" again on a tap that leaves, and nothing left stuck.
// SHOTS=dir also saves every ZenMemes theme at 375 and 1280 px, both states.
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

async function site(enabled) {
  const root = mkdtempSync(join(tmpdir(), 'loading-indicator-'));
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
      FORUM_OPEN_BESIDE_ENABLED: 'true', FORUM_ZALGO_THEME_ENABLED: 'true', FORUM_VAPORGEIST_THEME_ENABLED: 'true', FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_LOADING_INDICATOR_ENABLED: enabled ? 'true' : 'false',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  return { base, server };
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
const servers = [];
const THREAD = 'a[href^="/threads/"]:not([href="/threads/"]):not([href*="?"])';
const label = (page) => page.evaluate(() => {
  const element = document.querySelector('.loading-indicator');
  return element ? { text: element.textContent, opacity: getComputedStyle(element).opacity } : null;
});

// The clock is faked where a check waits on the label's own timers.
async function open(base, path = '/threads/', { width = 375, clock = false, theme = 'gloss' } = {}) {
  const context = await browser.newContext({ viewport: { width, height: 800 }, serviceWorkers: 'block' });
  await context.addInitScript((name) => { try { localStorage.setItem('forum-zenmemes-theme', name); } catch (error) {} }, theme);
  const page = await context.newPage();
  const errors = []; page.on('pageerror', (error) => errors.push(error.message));
  if (clock) await page.clock.install();
  await page.goto(base + path, { waitUntil: 'load' });
  return { context, page, errors };
}
// Holds a page asset back, so the page can be read while it loads.
async function hold(page, pattern) {
  let release; const held = new Promise((done) => { release = done; });
  await page.route(pattern, async (route) => { await held; await route.continue().catch(() => {}); });
  return release;
}
// Answers a navigation with 204: the browser stays on the page, as with a download or a stopped load.
const neverLeaves = (page, pattern) => page.route(pattern, (route) => route.fulfill({ status: 204 }));

try {
  const off = await site(false); servers.push(off.server);
  {
    const { context, page } = await open(off.base);
    assert.equal(await label(page), null, 'flag off: no label');
    assert.equal(await page.locator('script[src*="loading_indicator"]').count(), 0, 'flag off: no script');
    await context.close();
  }

  const on = await site(true); servers.push(on.server);

  // Arriving: in the first paint, while a page asset is still on its way; then Ready and its steps.
  {
    const context = await browser.newContext({ viewport: { width: 375, height: 800 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.clock.install();
    const release = await hold(page, '**/assets/table_zoom*.js');
    await page.goto(on.base + '/threads/', { waitUntil: 'commit' });
    await page.waitForSelector('.loading-indicator');
    assert.equal((await label(page)).text, 'Meditate…', 'arriving label');
    const style = await page.evaluate(() => { const s = getComputedStyle(document.querySelector('.loading-indicator')); return [s.position, s.top, s.left, s.pointerEvents]; });
    assert.deepEqual(style, ['fixed', '0px', '0px', 'none'], 'styled before the scripts run');
    const before = await page.evaluate(() => document.querySelector('.shell').getBoundingClientRect().top);
    await page.clock.pauseAt(new Date(Date.now() + 1000));
    release();
    await page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Ready.');
    assert.equal((await label(page)).opacity, '1');
    for (const [ms, opacity] of [[500, '0.9'], [1500, '0.7'], [1000, '0.6'], [1000, '0.5']]) {
      await page.clock.runFor(ms);
      assert.equal((await label(page)).opacity, opacity, 'dimming step');
    }
    await page.clock.runFor(1000);
    assert.equal(await label(page), null, 'gone at 5 s');
    assert.equal(await page.evaluate(() => document.querySelector('.shell').getBoundingClientRect().top), before, 'the page did not move');
    await context.close();
  }

  // Leaving: a thread link during Ready goes back to full-strength Meditate; the time limit clears it.
  {
    const { context, page, errors } = await open(on.base, '/threads/', { clock: true });
    await page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Ready.');
    await page.clock.runFor(2500);
    await neverLeaves(page, /\/threads\/[^?]+$/);
    await page.locator(THREAD).first().click({ noWaitAfter: true });
    assert.deepEqual(await label(page), { text: 'Meditate…', opacity: '1' }, 'tap during Ready');
    assert.equal(await page.locator('div.visually-hidden[role="status"]', { hasText: 'Meditate…' }).count(), 1, 'spoken once');
    await page.clock.runFor(19000);
    assert.equal((await label(page))?.text, 'Meditate…', 'still up at 19 s');
    await page.clock.runFor(1500);
    assert.equal(await label(page), null, 'time limit clears a load that never leaves');
    assert.deepEqual(errors, []);
    await context.close();
  }

  // A plain form that loads a page.
  {
    const { context, page } = await open(on.base, '/threads/', { width: 1280 });
    await neverLeaves(page, /\/search\/?\?.*q=/);
    await page.evaluate(() => {
      const form = document.createElement('form'); form.id = 't-form'; form.action = '/search/';
      form.innerHTML = '<input name="q" value="hello"><button>Go</button>'; document.querySelector('main').prepend(form);
    });
    await page.locator('#t-form button').click({ noWaitAfter: true });
    assert.equal((await label(page))?.text, 'Meditate…', 'form');
    await context.close();
  }

  // Clicks that don't leave: nothing shows.
  {
    const { context, page } = await open(on.base, '/threads/', { clock: true });
    await page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Ready.');
    await page.clock.runFor(5100);
    assert.equal(await label(page), null);
    await page.evaluate(() => {
      const add = (id, html) => { const holder = document.createElement('div'); holder.innerHTML = html; holder.firstChild.id = id; document.querySelector('main').prepend(holder.firstChild); };
      add('t-hash', '<a href="#here">hash</a>');
      add('t-new', '<a href="/about/" target="_blank">new tab</a>');
      add('t-download', '<a href="/llms.txt" download>download</a>');
      add('t-mail', '<a href="mailto:a@example.invalid">mail</a>');
      add('t-handled', '<a href="/about/">handled</a>');
      document.getElementById('t-handled').addEventListener('click', (event) => event.preventDefault());
      add('t-dialog', '<form method="dialog"><button>close</button></form>');
    });
    for (const id of ['t-hash', 't-new', 't-download', 't-handled', 't-dialog button', 't-mail']) {
      await page.locator('#' + id).click({ noWaitAfter: true });
      assert.equal(await label(page), null, id);
    }
    await page.locator(THREAD).first().click({ modifiers: ['ControlOrMeta'], noWaitAfter: true });
    assert.equal(await label(page), null, 'modified click');
    await context.close();
  }

  // The beside pane takes the click, and its own page has no label.
  {
    const { context, page } = await open(on.base, '/threads/', { width: 1600 });
    await page.evaluate(() => { localStorage.setItem(window.forumBrowserRuntime.openBesideStorageKey, 'on'); });
    await page.reload({ waitUntil: 'load' });
    await page.waitForFunction(() => !document.querySelector('.loading-indicator'), null, { timeout: 8000 });
    await page.locator(THREAD).first().click();
    assert.equal(await label(page), null, 'opened beside: no label');
    const frame = await (await page.waitForSelector('iframe[name="forum-open-beside"]')).contentFrame();
    await frame.waitForSelector('.shell');
    assert.equal(await frame.locator('.loading-indicator').count(), 0, 'no label inside the pane');
    await context.close();
  }

  // Composers send the form themselves (preventDefault, then fetch or form.submit()), so the submit
  // listener never sees them leave: the composer shows the label, and a failed send clears it.
  const composeBody = (page) => page.locator('form[data-compose-form] textarea[name="body"]').first();
  const meditating = (page) => page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Meditate…', null, { timeout: 10000 });
  // Posting anonymously hands the form to form.submit(), which fires no submit event.
  {
    const { context, page, errors } = await open(on.base, '/compose/thread', { width: 1280 });
    await page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Ready.');
    await page.evaluate(() => { HTMLFormElement.prototype.submit = function () { window.submittedForm = true; }; });
    await composeBody(page).fill('Sent while meditating');
    await page.locator('form[data-compose-form] [data-action="submit-anonymous-compose"]').first()
      .evaluate((button) => button.closest('form').requestSubmit(button));
    await page.waitForFunction(() => window.submittedForm === true);
    assert.equal((await label(page))?.text, 'Meditate…', 'anonymous post: label while it leaves');
    assert.deepEqual(errors, []);
    await context.close();
  }
  // A signed post sends with fetch: the label shows while it sends, and goes when the send fails.
  {
    const { context, page, errors } = await open(on.base, '/compose/thread', { width: 1280 });
    await page.waitForFunction(() => document.querySelector('.loading-indicator')?.textContent === 'Ready.');
    let release; const held = new Promise((done) => { release = done; });
    // The account is created for real; the thread itself never reaches the server.
    await page.route('**/api/prepare_thread*', async (route) => { await held; await route.abort(); });
    await composeBody(page).fill('A send that fails');
    await page.locator('form[data-compose-form] button[type="submit"]:not([data-action])').first().click({ noWaitAfter: true });
    await meditating(page);
    release();
    await page.waitForFunction(() => !document.querySelector('.loading-indicator'), null, { timeout: 10000 });
    const status = page.locator('[data-role="compose-identity-status"]').first();
    assert.ok(await status.isVisible(), 'the error is shown');
    assert.ok((await status.textContent()).trim() !== '', 'the error has text');
    assert.deepEqual(errors, []);
    await context.close();
  }

  // Back from the back/forward cache: the label the click left behind is cleared.
  {
    const { context, page } = await open(on.base);
    await page.evaluate(() => {
      window.forumLoadingIndicator.show();
      window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
    });
    assert.equal(await label(page), null, 'cleared on Back');
    await context.close();
  }

  // Without its script the first label still goes.
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage(); await page.clock.install();
    await page.route('**/assets/loading_indicator*.js', (route) => route.abort());
    await page.goto(on.base + '/about/', { waitUntil: 'load' });
    assert.equal((await label(page))?.text, 'Meditate…');
    await page.clock.runFor(20500);
    assert.equal(await label(page), null, 'script missing: goes by itself');
    await context.close();
  }

  // Colors: every theme's label is readable, and the Windows themes wear the tooltip.
  {
    const first = await open(on.base);
    const names = await first.page.evaluate(() => Array.from(document.querySelectorAll('[data-theme-option]')).map((o) => o.getAttribute('data-theme-option')).filter((n, i, all) => n !== 'auto' && all.indexOf(n) === i));
    await first.context.close();
    assert.ok(names.length > 15, 'themes found');
    for (const name of names) {
      for (const width of process.env.SHOTS ? [375, 1280] : [375]) {
        const { context, page } = await open(on.base, '/threads/', { width, theme: name });
        assert.equal(await page.evaluate(() => document.documentElement.getAttribute('data-theme')), name);
        const colors = () => page.evaluate(() => { const s = getComputedStyle(document.querySelector('.loading-indicator')); return [s.backgroundColor, s.color]; });
        const shot = async (state) => { if (process.env.SHOTS) await page.screenshot({ path: join(process.env.SHOTS, `${name}-${width}-${state}.png`), clip: { x: 0, y: 0, width, height: 110 } }); };
        const read = {};
        assert.equal((await label(page)).text, 'Ready.');
        read.done = await colors(); await shot('ready');
        await page.evaluate(() => window.forumLoadingIndicator.show());
        read.busy = await colors(); await shot('busy');
        const place = await page.evaluate(() => { const e = document.querySelector('.loading-indicator'); const box = e.getBoundingClientRect(); const top = () => document.querySelector('.shell').getBoundingClientRect().top; const shown = top(); e.remove(); return { left: box.left, top: box.top, narrow: box.width < 160, moved: top() !== shown }; });
        assert.deepEqual(place, { left: 0, top: 0, narrow: true, moved: false }, `${name}: in the corner, moving nothing`);
        if (['chicago', 'word97', 'midnight'].includes(name)) assert.deepEqual(read.busy, ['rgb(255, 255, 225)', 'rgb(0, 0, 0)'], `${name}: tooltip`);
        const light = (color) => { const v = color.match(/[\d.]+/g).slice(0, 3).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
        for (const [ground, ink] of [read.busy, read.done]) {
          const [a, b] = [light(ground), light(ink)];
          assert.ok((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 4.5, `${name}: ${ground} on ${ink}`);
        }
        if (process.env.SHOTS) console.log(name, width, read.busy.join(' / '), '|', read.done.join(' / '));
        await context.close();
      }
    }
  }
  console.log('loading_indicator: ok');
} finally {
  await browser.close();
  for (const server of servers) server.kill();
}
