// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/calendar_weeks.mjs [screenshot-dir]
// Week starts on (monday_first_calendar): a browser's choice in Preferences wins over the site's day,
// on a Sunday site (zenmemes) and a Monday site (the test site pack). Every date sits under its
// weekday, the squares keep their links and marks, a slow page never shows the other order, and
// Back to a calendar kept in memory follows a changed choice.
import assert from 'node:assert/strict';
import { mkdtemp, mkdir } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { createServer as createHttpServer } from 'node:http';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = process.argv[2] || null;
if (shots) await mkdir(shots, { recursive: true });
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const keys = await globalThis.openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'seed' }], format: 'armored' });
const operator = 'openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954';
const wait = ms => new Promise(done => setTimeout(done, ms));

async function site(settings) {
  const root = await mkdtemp(join(tmpdir(), 'calendar-weeks-'));
  const env = { ...process.env, ...settings, SIGNED_REACTION_TEST_ROOT: root, FORUM_EVENT_SUPPORT_ENABLED: 'true',
    FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
  const seeded = spawnSync('php', [join(project, 'tests/Support/signed_reaction_browser_fixture.php'), root], { input: JSON.stringify(keys), encoding: 'utf8', env });
  assert.equal(seeded.status, 0, seeded.stderr);
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
  const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/signed_reaction_browser_router.php')], { env, stdio: 'ignore' });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 60; i++) { try { await fetch(base + '/api/version'); break; } catch { await wait(100); } }
  for (const [subject, date, last] of [['Cypher night', '2026-11-01', ''], ['Long stay', '2026-11-29', '2026-12-02'], ['vera', '2026-11-10', ''], ['Busy one', '2026-11-25', ''], ['Busy two', '2026-11-25', '']]) {
    const response = await fetch(base + '/api/create_thread', { method: 'POST', body: new URLSearchParams({ board_tags: 'general', subject, body: 'x', event_date: date, event_end_date: last, author_identity_id: operator }) });
    assert.equal(response.ok, true, await response.text());
  }
  return { base, server };
}

// What the page shows: each month's weekday names, week rows and every square's own HTML by date.
const read = page => page.evaluate(() => [...document.querySelectorAll('.calendar-grid')].map(table => ({
  names: [...(table.tHead?.rows[0]?.cells ?? [])].map(cell => cell.textContent),
  rows: [...table.tBodies].flatMap(body => [...body.rows]).map(row => [...row.cells].map(cell => cell.getAttribute('data-calendar-day'))),
  squares: Object.fromEntries([...table.querySelectorAll('[data-calendar-day]')].map(cell => [cell.getAttribute('data-calendar-day'), cell.outerHTML])),
  hidden: getComputedStyle(table).visibility === 'hidden',
})));
const weekday = date => new Date(date + 'T00:00:00Z').toUTCString().slice(0, 3);
function checkWeeks(months, first, label) {
  for (const month of months) {
    assert.equal(month.hidden, false, `${label}: shown`);
    assert.equal(month.names[0], first, label);
    assert.equal(new Set(month.names).size, 7, label);
    for (const [index, row] of month.rows.entries()) {
      assert.equal(row.length, 7, label);
      assert.ok(row.some(Boolean), `${label}: no empty week`);
      row.forEach((date, column) => { if (date) assert.equal(weekday(date), month.names[column], `${label}: ${date} in week ${index}`); });
    }
    const dates = month.rows.flat().filter(Boolean);
    assert.deepEqual(dates, [...dates].sort(), `${label}: in order`);
    assert.equal(dates.length, new Date(Date.UTC(+dates[0].slice(0, 4), +dates[0].slice(5, 7), 0)).getUTCDate(), `${label}: every day once`);
  }
}

const sites = [
  { name: 'Sunday site', first: 'Sun', other: 'Mon', choice: 'monday', ...await site({ FORUM_SITE_ID: 'zenmemes' }) },
  { name: 'Monday site', first: 'Mon', other: 'Sun', choice: 'sunday', ...await site({ FORUM_SITE_PACK: join(project, 'tests/fixtures/site_pack') }) },
];
// Playwright turns the back/forward cache off by default; this check needs it.
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'], ignoreDefaultArgs: ['--disable-back-forward-cache'] });
const open = async (width = 1280, options = {}) => {
  const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width, height: 900 }, ...options });
  const page = await context.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  return { context, page, errors };
};
const choose = async (page, base, day) => {
  await page.goto(base + '/tools/preferences/');
  await page.locator('#preference-week-start').selectOption(day);
};

try {
  for (const { name, base, first, other, choice } of sites) {
    // Nothing chosen: the site's order, with and without JavaScript.
    for (const javaScriptEnabled of [true, false]) {
      const { context, page } = await open(1280, { javaScriptEnabled });
      await page.goto(base + '/calendar?month=2026-11');
      checkWeeks(await read(page), first, `${name}, nothing chosen, script ${javaScriptEnabled}`);
      await context.close();
    }

    // Chosen in Preferences: 24 months in the other order, with the same squares.
    {
      const own = await open(); const picked = await open();
      await picked.page.goto(base + '/tools/preferences/');
      assert.equal(await picked.page.locator('#preference-week-start').inputValue(), first === 'Sun' ? 'sunday' : 'monday', `${name}: the row shows the site's day`);
      await picked.page.locator('#preference-week-start').selectOption(choice);
      for (let index = 0; index < 24; index += 2) {
        const month = new Date(Date.UTC(2026, index, 1)).toISOString().slice(0, 7);
        await own.page.goto(`${base}/calendar?month=${month}`); await picked.page.goto(`${base}/calendar?month=${month}`);
        const [before, after] = [await read(own.page), await read(picked.page)];
        checkWeeks(after, other, `${name}, ${choice} chosen, ${month}`);
        assert.deepEqual(after.map(item => item.squares), before.map(item => item.squares), `${name} ${month}: the squares are unchanged`);
      }
      // The current month: the today ring moves with its square.
      await picked.page.goto(base + '/calendar');
      const [mark] = await picked.page.locator('.calendar-day--today').evaluateAll(cells => cells.map(cell => cell.getAttribute('data-calendar-day')));
      assert.equal(mark, await picked.page.evaluate(() => { const d = new Date(); return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-'); }));
      // A tag calendar follows too.
      await picked.page.goto(base + '/calendar/general?month=2026-11');
      checkWeeks(await read(picked.page), other, `${name}, tag calendar`);
      // Reset all preferences: back to the site's day.
      await picked.page.goto(base + '/tools/preferences/');
      await Promise.all([picked.page.waitForEvent('load'), picked.page.locator('[data-preference-reset="all"]').click()]);
      await picked.page.goto(base + '/calendar?month=2026-11');
      checkWeeks(await read(picked.page), first, `${name}, after Reset all`);
      assert.deepEqual([...own.errors, ...picked.errors], []);
      await own.context.close(); await picked.context.close();
    }

    // Storage blocked: the site's order, no script error.
    {
      const { context, page, errors } = await open();
      await page.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('blocked', 'SecurityError'); } }));
      await page.goto(base + '/calendar?month=2026-11');
      checkWeeks(await read(page), first, `${name}, storage blocked`);
      assert.deepEqual(errors.filter(message => /calendar|week/i.test(message)), []);
      await context.close();
    }

    // Back: the calendar kept in memory follows a choice made since.
    {
      const { context, page } = await open();
      await page.goto(base + '/calendar?month=2026-11');
      await page.evaluate(() => { window.keptInMemory = true; });
      await choose(page, base, choice);
      // Not page.goBack(): it waits for a load event, which a page restored from memory never sends.
      await page.evaluate(() => { setTimeout(() => history.back(), 0); });
      await page.waitForURL(/\/calendar\?month=2026-11$/, { waitUntil: 'commit' });
      await wait(500);
      checkWeeks(await read(page), other, `${name}, Back after choosing`);
      console.log(`${name}: Back came from memory: ${await page.evaluate(() => window.keptInMemory === true)}`);
      // The same restore, as an event, in case the browser loaded the page again above.
      await page.evaluate(day => { localStorage.setItem(window.forumBrowserRuntime.weekStartStorageKey, day); window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })); }, first === 'Sun' ? 'sunday' : 'monday');
      checkWeeks(await read(page), first, `${name}, restored after choosing back`);
      await context.close();
    }

    // A slow page, stalled at points through the grids: the site's order is never visible.
    {
      const html = await (await fetch(base + '/calendar?month=2026-11')).text();
      const cuts = ['data-calendar-day="2026-11-12"', '<caption>December 2026', 'data-calendar-day="2026-12-20"', 'forumCalendarWeeks();'].map(text => html.indexOf(text));
      assert.ok(cuts.every((cut, index) => cut > (cuts[index - 1] ?? 0)), 'cut points in order');
      let release;
      const slow = createHttpServer(async (request, response) => {
        if (!request.url.startsWith('/calendar')) { const real = await fetch(base + request.url); response.writeHead(real.status, { 'Content-Type': real.headers.get('content-type') || '' }); response.end(Buffer.from(await real.arrayBuffer())); return; }
        response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        let sent = 0;
        for (const cut of [...cuts, html.length]) { response.write(html.slice(sent, cut)); sent = cut; if (cut < html.length) await new Promise(next => { release = next; }); }
        response.end();
      }).listen(0, '127.0.0.1');
      await once(slow, 'listening');
      const slowBase = `http://127.0.0.1:${slow.address().port}`;
      const { context, page } = await open(390);
      await choose(page, slowBase, choice);
      const loading = page.goto(slowBase + '/calendar?month=2026-11');
      loading.catch(() => {}); // a failed check below is the error to report
      for (let stop = 0; stop < cuts.length; stop++) {
        await wait(500);
        const seen = await read(page);
        assert.ok(seen.length > 0 && seen.every(month => month.hidden), `${name}, stalled at ${stop}: grids hidden, not ${JSON.stringify(seen.map(month => [month.names[0], month.hidden]))}`);
        release();
      }
      await loading;
      checkWeeks(await read(page), other, `${name}, slow page`);
      await context.close(); slow.closeAllConnections(); slow.close();
    }
  }

  // Looks, in both orders: phone and desktop, no sideways overflow, titles and text size still work.
  const { base } = sites[0];
  for (const theme of ['gloss', 'glossdark', 'word97', 'bubblegum']) for (const width of [390, 1280]) for (const day of ['sunday', 'monday']) {
    const { context, page, errors } = await open(width);
    await page.goto(base + '/tools/preferences/');
    await page.evaluate(([name, day]) => { localStorage.setItem(window.forumBrowserRuntime.themeStorageKey, name); localStorage.setItem(window.forumBrowserRuntime.weekStartStorageKey, day); }, [theme, day]);
    await page.reload();
    if (shots && day === 'monday') await page.screenshot({ path: join(shots, `preferences-${theme}-${width}.png`) });
    await page.goto(base + '/calendar?month=2026-11');
    checkWeeks(await read(page), day === 'monday' ? 'Mon' : 'Sun', `${theme} ${width} ${day}`);
    const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
    assert.equal(await fits(), true, `${theme} ${width} ${day}: fits`);
    if (shots) await page.screenshot({ path: join(shots, `calendar-${theme}-${width}-${day}.png`) });
    if (width === 390) {
      await page.locator('[data-calendar-titles]').click();
      assert.equal(await page.locator('[data-calendar-day="2026-11-25"] li.calendar-entry').first().isVisible(), true, `${theme} ${day}: titles`);
      const larger = page.getByRole('button', { name: 'Larger' }).first();
      if (await larger.isVisible()) await larger.click();
      assert.equal(await fits(), true, `${theme} ${width} ${day}: fits with larger titles`);
      if (shots) await page.screenshot({ path: join(shots, `calendar-${theme}-${width}-${day}-titles.png`) });
    }
    assert.deepEqual(errors, [], `${theme} ${width} ${day}`);
    await context.close();
  }
  console.log('calendar weeks: ok');
} finally {
  await browser.close();
  for (const { server } of sites) server.kill();
}
