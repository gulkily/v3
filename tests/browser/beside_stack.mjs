import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { readFileSync } from 'node:fs';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
const playwright = await import(process.env.PLAYWRIGHT_MODULE || 'playwright-core');

// Beside stack (FORUM_BESIDE_STACK_ENABLED).
// With the Beside mode on, a page opened from the main page or from a stacked
// page is added at the bottom of the right column and scrolled to; a page
// already there is scrolled to instead. A list opens as the main page, from
// either column, and the stack comes back on it, scrolled where it was, with
// only the pages near the visible part loaded. Opening adds no Back step.
// Threads, posts and profiles show at full height, in every theme, and never
// keep growing; other pages are as tall as the column. Close removes one page,
// Open alone keeps the others, the toggle clears the stack. A page brought
// back from the page cache shows the newest stack. Visit history hangs a page
// under the page it was clicked in. A reply and the post menu work in a
// stacked page. With the mode off, or with the flag off,
// there is no stack (open_beside.mjs covers the single pane).
// Usage: node tests/browser/beside_stack.mjs [screenshot-dir]
// BROWSER=firefox runs it in Firefox (needs `npx playwright-core install firefox`).
const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = process.argv[2] || null;
const browserName = process.env.BROWSER || 'chromium';
const root = await mkdtemp(join(tmpdir(), 'beside-stack-browser-'));
const repo = join(root, 'repo');
const db = join(root, 'cache', 'read-model.sqlite3');
await cp(join(project, 'tests/fixtures/parity_minimal_v1'), repo, { recursive: true });
await mkdir(join(root, 'cache'));
if (shots) await mkdir(shots, { recursive: true });
const env = { ...process.env, FORUM_REPOSITORY_ROOT: repo, FORUM_DATABASE_PATH: db, FORUM_APP_VERSION_NOTIFICATION: 'false',
  FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_READING_MARGINS_ENABLED: 'true', FORUM_OPEN_BESIDE_ENABLED: 'true',
  FORUM_BESIDE_STACK_ENABLED: 'true', FORUM_VISIT_HISTORY_ENABLED: 'true', FORUM_ZALGO_THEME_ENABLED: 'true', FORUM_VAPORGEIST_THEME_ENABLED: 'true' };
const rebuild = spawnSync(join(project, 'v3'), ['rebuild', repo, db], { cwd: project, env, encoding: 'utf8' });
assert.equal(rebuild.status, 0, rebuild.stderr + rebuild.stdout);

const servers = [];
async function startServer(extra = {}) {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise(r => socket.close(r));
  const server = spawn(join(project, 'v3'), ['start', `127.0.0.1:${port}`, '--quiet'], { cwd: project, env: { ...env, ...extra }, detached: true });
  servers.push(() => { try { process.kill(-server.pid); } catch {} });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 200; i++) { try { await (await fetch(base + '/')).text(); break; } catch { await new Promise(r => setTimeout(r, 50)); } }
  return base;
}

let browser;
try {
  browser = browserName === 'firefox'
    ? await playwright.firefox.launch({ headless: true })
    : await playwright.chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const base = await startServer();
  // Reduced motion: scrolling jumps, so positions can be read at once.
  const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 2048, height: 900 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  const toggle = page.locator('[data-open-beside-toggle]');
  const items = page.locator('[data-open-beside-item]');

  const stack = () => page.evaluate(() => Array.from(document.querySelectorAll('[data-open-beside-item]')).map(item => {
    const frame = item.querySelector('iframe');
    const pane = item.parentElement.getBoundingClientRect();
    const at = frame && frame.contentWindow.location;
    return { address: at ? at.pathname + at.search + at.hash : null, link: item.querySelector('[data-open-beside-alone]').getAttribute('href'),
      title: item.querySelector('.open-beside__title').textContent, top: Math.round(item.getBoundingClientRect().top - pane.top),
      height: Math.round((frame || item.querySelector('.open-beside__waiting')).getBoundingClientRect().height) };
  }));
  const addresses = async () => (await stack()).map(item => item.link);
  const settled = count => page.waitForFunction(expected => {
    const all = Array.from(document.querySelectorAll('[data-open-beside-item]'));
    return all.length === expected && all.every(item => {
      const frame = item.querySelector('iframe');
      return !frame || (frame.contentWindow.location.href !== 'about:blank' && frame.contentDocument.readyState === 'complete' && item.querySelector('.open-beside__title').textContent !== '');
    });
  }, count).then(() => page.waitForTimeout(100));
  const frameAt = async index => (await items.nth(index).locator('iframe').elementHandle()).contentFrame();
  const link = (where, href, attributes = {}) => where.evaluate(([to, more]) => {
    document.querySelectorAll('[data-test-link]').forEach(old => old.remove());
    const node = document.createElement('a');
    node.href = to; node.textContent = 'test link'; node.setAttribute('data-test-link', '');
    Object.entries(more).forEach(([name, value]) => node.setAttribute(name, value));
    document.querySelector('.main').prepend(node);
  }, [href, attributes]).then(() => where.locator('[data-test-link]'));
  const follow = async (where, href) => (await link(where, href)).click();
  const historyLength = () => page.evaluate(() => history.length);
  const keys = async () => page.evaluate(() => window.forumBrowserRuntime);
  const atTop = (item, message) => assert.ok(Math.abs(item.top) <= 2, `${message} (top ${item.top}px)`);

  await page.goto(base + '/threads/');
  await toggle.click();

  // --- Items add up on the right, from either column ---
  const steps = await historyLength();
  const threads = ['/threads/root-001', '/threads/thread-zenmemes-rules'];
  assert.equal((await fetch(base + threads[1])).status, 200);
  await page.locator(`.main a[href="${threads[0]}"]`).first().click();
  await settled(1);
  await follow(page, threads[1]);
  await settled(2);
  let now = await stack();
  assert.deepEqual(now.map(item => item.address), threads, 'the second page is under the first');
  atTop(now[1], 'the new page is scrolled to the top of the column');
  assert.match(await page.locator('[data-open-beside-status]').textContent(), /^Opened beside: ./);
  // From the first page in the stack: still added at the bottom.
  await follow(await frameAt(0), '/posts/root-001');
  await settled(3);
  now = await stack();
  assert.deepEqual(now.map(item => item.address), [...threads, '/posts/root-001'], 'a link halfway up adds at the bottom');
  atTop(now[2], 'and is scrolled to');
  assert.equal(await historyLength(), steps, 'opening pages adds no Back step');
  assert.equal(new URL(page.url()).pathname, '/threads/', 'the main page stayed');
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth), false, 'no sideways scrolling');
  // One scrollbar: the frames themselves have nothing to scroll.
  assert.deepEqual(await page.evaluate(() => Array.from(document.querySelectorAll('.open-beside__frame')).map(frame => {
    const inner = frame.contentDocument.documentElement; return inner.scrollHeight - inner.clientHeight;
  })), [0, 0, 0], 'full-height pages do not scroll inside their frames');
  if (shots) await page.screenshot({ path: join(shots, `stack-${browserName}.png`) });

  // --- A page already there is not opened twice ---
  await follow(page, threads[0]);
  await page.waitForTimeout(200);
  now = await stack();
  assert.equal(now.length, 3, 'no second copy');
  atTop(now[0], 'the open page is scrolled to');
  assert.match(await page.locator('[data-open-beside-status]').textContent(), /^Already open beside: ./);

  // --- Links left alone ---
  for (const [where, name] of [[page, 'main'], [await frameAt(0), 'stack']]) {
    const tab = context.waitForEvent('page');
    await (await link(where, '/profiles/none')).click({ modifiers: ['ControlOrMeta'] });
    await (await tab).close();
    assert.equal(await items.count(), 3, `Ctrl-click in the ${name} adds nothing`);
  }
  // A page's own next page and spots stay in its place.
  await follow(await frameAt(1), threads[1] + '?page=2');
  await page.waitForFunction(() => document.querySelectorAll('.open-beside__frame')[1].contentWindow.location.search === '?page=2');
  await settled(3);
  assert.deepEqual(await addresses(), [threads[0], threads[1] + '?page=2', '/posts/root-001'], 'a next page loads in place');

  // --- A page that is not full height is as tall as the column ---
  await follow(page, '/tools/preferences/');
  await settled(4);
  const column = await page.evaluate(() => { const pane = document.querySelector('[data-open-beside-pane]'); return pane.clientHeight - pane.querySelector('.open-beside__bar').offsetHeight; });
  now = await stack();
  assert.ok(Math.abs(now[3].height - column) <= 2, `Preferences is as tall as the column (${now[3].height} of ${column}px)`);
  await items.nth(3).locator('[data-open-beside-close]').click();
  assert.equal(await items.count(), 3, 'Close removes one page');

  // --- Lists go left, from either column, and the stack comes back ---
  const kept = await addresses();
  await follow(page, '/tags/bug');
  await page.waitForURL('**/tags/bug');
  await settled(3);
  assert.deepEqual(await addresses(), kept, 'a list opened from the main page: the stack is back');
  await items.nth(0).evaluate(item => { item.parentElement.scrollTop = 0; });
  await page.waitForTimeout(300);
  await follow(await frameAt(0), '/threads/');
  await page.waitForURL('**/threads/');
  await settled(3);
  assert.deepEqual(await addresses(), kept, 'a list opened from the stack: the stack is back');
  for (const list of ['/', '/activity/', '/users/', '/tools/', '/calendar/']) {
    await follow(page, list);
    await page.waitForURL(url => url.pathname === list);
    assert.equal(await items.count(), 3, `${list} opened on the left`);
  }

  // --- A long stack comes back where it was, and loads only what is near ---
  await page.goto(base + '/threads/');
  await settled(3);
  for (let i = 0; i < 12; i++) await follow(page, `/threads/root-001?copy=${i}`);
  await settled(15);
  const target = await page.evaluate(() => { const pane = document.querySelector('[data-open-beside-pane]'); const item = pane.children[7]; pane.scrollTop = item.offsetTop + 40; return item.querySelector('[data-open-beside-alone]').getAttribute('href'); });
  await page.waitForTimeout(400);
  await page.reload();
  await page.waitForTimeout(1200);
  now = await stack();
  assert.equal(now.length, 15, 'all the pages are back');
  assert.equal(now[7].link, target);
  assert.ok(Math.abs(now[7].top + 40) <= 4, `the column is where it was (top ${now[7].top}px)`);
  assert.ok(now[7].address !== null, 'the visible page is loaded');
  const waiting = now.filter(item => item.address === null).length;
  assert.ok(waiting >= 3, `pages out of reach are not loaded (${waiting} waiting)`);
  assert.ok(now.every(item => item.title !== ''), 'a page not loaded yet still shows its title');
  await page.evaluate(() => { const pane = document.querySelector('[data-open-beside-pane]'); pane.scrollTop = pane.scrollHeight; });
  await page.waitForFunction(() => document.querySelector('[data-open-beside-item]:last-child iframe') !== null);
  assert.equal(await page.locator('[data-open-beside-status]').textContent(), '', 'a restored stack is not announced');

  // --- Clearing ---
  const storage = await keys();
  const saved = key => page.evaluate(name => localStorage.getItem(name), key);
  await toggle.click();
  assert.equal(await items.count(), 0, 'the toggle clears the stack');
  assert.equal(await saved(storage.openBesideStackStorageKey), null, 'and forgets it');

  // --- Close by keyboard, and Open alone ---
  await toggle.click();
  for (const address of [...threads, '/posts/root-001']) await follow(page, address);
  await settled(3);
  await items.nth(1).locator('[data-open-beside-close]').focus();
  await page.keyboard.press('Enter');
  assert.deepEqual(await addresses(), [threads[0], '/posts/root-001']);
  assert.equal(await page.evaluate(() => Array.from(document.querySelectorAll('[data-open-beside-close]')).indexOf(document.activeElement)), 1, 'focus moves to the page that took its place');
  await items.nth(0).locator('[data-open-beside-alone]').click();
  await page.waitForURL('**' + threads[0]);
  await settled(1);
  assert.deepEqual(await addresses(), ['/posts/root-001'], 'Open alone keeps the other pages');
  await page.locator('[data-open-beside-close]').click();
  assert.equal(await page.locator('[data-open-beside-pane]').count(), 0, 'closing the last page removes the column');
  assert.equal(await saved(storage.openBesideStackStorageKey), null);

  // --- A spot on a page, and a page that changes height ---
  await page.goto(base + '/threads/');
  const spot = await page.evaluate(async address => {
    const body = new DOMParser().parseFromString(await (await fetch(address)).text(), 'text/html');
    const ids = Array.from(body.querySelectorAll('.main article[id], .main [id^="post-"]')).map(node => node.id);
    return ids[ids.length - 1];
  }, '/threads/root-001');
  assert.ok(spot, 'the thread has a post to link to');
  await page.setViewportSize({ width: 2048, height: 420 });
  await follow(page, '/threads/root-001#' + spot);
  await settled(1);
  const spotTop = await page.evaluate(id => {
    const pane = document.querySelector('[data-open-beside-pane]'); const frame = pane.querySelector('iframe');
    return { top: frame.getBoundingClientRect().top + frame.contentDocument.getElementById(id).getBoundingClientRect().top - pane.getBoundingClientRect().top,
      bar: pane.querySelector('.open-beside__bar').offsetHeight, end: pane.scrollTop + pane.clientHeight >= pane.scrollHeight - 2 };
  }, spot);
  assert.ok(Math.abs(spotTop.top - spotTop.bar) <= 3 || spotTop.end, `the post linked to is at the top, under the bar (${JSON.stringify(spotTop)})`);
  const before = (await stack())[0].height;
  await (await frameAt(0)).evaluate(() => { const block = document.createElement('div'); block.id = 'grown'; block.style.height = '300px'; document.querySelector('.main').append(block); });
  await page.waitForTimeout(200);
  assert.ok((await stack())[0].height >= before + 300, 'the frame follows a page that grows');
  await (await frameAt(0)).evaluate(() => document.getElementById('grown').remove());
  await page.waitForTimeout(200);
  assert.equal((await stack())[0].height, before, 'and one that shrinks');
  await page.setViewportSize({ width: 2048, height: 900 });

  // --- Visit history: each page hangs under the page it was clicked in ---
  await page.evaluate(() => window.forumVisitHistory.clear());
  await page.locator('[data-open-beside-close]').click();
  await page.goto(base + '/threads/');
  await follow(page, threads[0]); await settled(1);
  await follow(page, threads[1]); await settled(2);
  await follow(await frameAt(0), '/posts/root-001'); await settled(3);
  const visits = () => page.evaluate(() => {
    const all = window.forumVisitHistory.visits();
    return all.map(visit => [visit.url, (all.find(other => other.id === visit.parent) || {}).url || null]);
  });
  const tree = [['/threads/', null], [threads[0], '/threads/'], [threads[1], '/threads/'], ['/posts/root-001', threads[0]]];
  assert.deepEqual(await visits(), tree);
  await page.reload(); await settled(3);
  assert.deepEqual(await visits(), tree, 'restoring several pages at once adds no visits');

  // --- The page cache: a page that comes back shows the newest stack ---
  await page.evaluate(() => {
    // What another page of the site saved while this one was in the cache.
    const key = window.forumBrowserRuntime.openBesideStackStorageKey;
    const stack = JSON.parse(localStorage.getItem(key));
    stack.pages.push({ address: '/profiles/none', title: 'Added later', height: 0 });
    localStorage.setItem(key, JSON.stringify(stack));
    window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
  });
  assert.equal(await items.count(), 4, 'the page added since is there');
  // Saved values that are not pages of this site are dropped.
  await toggle.click(); await toggle.click();
  await page.evaluate(() => localStorage.setItem(window.forumBrowserRuntime.openBesideStackStorageKey, JSON.stringify({ pages: [{ address: '//elsewhere.example/' }, { address: 'javascript:alert(1)' }, null] })));
  await page.reload();
  assert.equal(await items.count(), 0);
  await page.evaluate(() => localStorage.setItem(window.forumBrowserRuntime.openBesideStackStorageKey, '{broken'));
  await page.reload();
  assert.equal(await items.count(), 0);

  // --- Every theme: full height is found, and does not creep ---
  const themes = await page.locator('[data-theme-option]').evaluateAll(all => [...new Set(all.map(node => node.value || node.getAttribute('data-theme-option')).filter(name => name && name !== 'auto'))]);
  assert.ok(themes.length >= 8, `themes found: ${themes}`);
  await follow(page, threads[1]); await settled(1);
  await follow(page, threads[0]); await settled(2);
  for (const theme of themes) {
    await page.evaluate(name => window.forumSelectTheme(name), theme);
    await page.waitForFunction(name => Array.from(document.querySelectorAll('.open-beside__frame')).every(frame => {
      const inner = frame.contentDocument; return inner && inner.readyState === 'complete' && inner.documentElement.getAttribute('data-theme') === name && inner.documentElement.hasAttribute('data-beside-full-height');
    }), theme);
    await page.waitForTimeout(250);
    const heights = (await stack()).map(item => item.height);
    const slack = await page.evaluate(() => Array.from(document.querySelectorAll('.open-beside__frame')).map(frame => {
      const main = frame.contentDocument.querySelector('.main').getBoundingClientRect(); return Math.round(frame.getBoundingClientRect().height - main.bottom);
    }));
    await page.waitForTimeout(250);
    assert.deepEqual((await stack()).map(item => item.height), heights, `${theme}: heights hold still`);
    assert.ok(slack.every(rest => rest >= -1 && rest < 400), `${theme}: the frame ends with its page (${slack}px left)`);
    if (shots) await page.screenshot({ path: join(shots, `stack-${browserName}-${theme}.png`) });
  }

  // --- The mode off: the Tools page keeps its single pane ---
  await toggle.click();
  await page.goto(base + '/tools/');
  for (const path of ['/tools/preferences/', '/tools/codebase/']) {
    await page.locator(`.tool-launcher-button[href^="${path.slice(0, -1)}"]`).first().click();
    await settled(1);
  }
  assert.equal(await items.count(), 1, 'mode off: one page at a time');
  // Turned on with that page open, it becomes the first of a stack.
  await toggle.click();
  await follow(page, threads[0]);
  await settled(2);

  // --- No room, and Reset all ---
  await page.setViewportSize({ width: 900, height: 900 });
  await page.waitForFunction(() => document.querySelector('[data-open-beside-pane]').hidden);
  await page.setViewportSize({ width: 2048, height: 900 });
  await page.waitForFunction(() => !document.querySelector('[data-open-beside-pane]').hidden);
  assert.equal(await items.count(), 2, 'no room hides the stack and keeps it');
  await page.goto(base + '/tools/preferences/');
  await Promise.all([page.waitForEvent('load'), page.locator('[data-preference-reset="all"]').click()]);
  assert.equal(await page.evaluate(() => Object.keys(localStorage).filter(key => key.includes('open-beside')).length), 0, 'Reset all: nothing is left');

  // --- The flag off: links in the pane load in the pane, one page at a time ---
  const off = await startServer({ FORUM_BESIDE_STACK_ENABLED: 'false' });
  await page.goto(off + '/threads/');
  await toggle.click();
  await follow(page, threads[0]); await settled(1);
  await follow(page, '/tags/bug'); await settled(1);
  assert.deepEqual(await addresses(), ['/tags/bug'], 'flag off: a list opens in the pane, in place of the thread');

  // --- A reply and the post menu in a stacked page (the signing fixture, which can accept posts) ---
  {
    runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
    const seedKeys = await globalThis.openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'seed' }], format: 'armored' });
    const postRoot = await mkdtemp(join(tmpdir(), 'beside-stack-post-'));
    const postEnv = { ...process.env, FORUM_SITE_ID: 'zenmemes', SIGNED_REACTION_TEST_ROOT: postRoot,
      FORUM_SECRETS_PATH: join(postRoot, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(postRoot, 'visitors.sqlite3'),
      FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'true', FORUM_READING_MARGINS_ENABLED: 'true', FORUM_OPEN_BESIDE_ENABLED: 'true', FORUM_BESIDE_STACK_ENABLED: 'true' };
    const seeded = spawnSync('php', [join(project, 'tests/Support/prompt_card_like_browser_fixture.php'), postRoot], { input: JSON.stringify(seedKeys), encoding: 'utf8', env: postEnv });
    assert.equal(seeded.status, 0, seeded.stderr);
    const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
    const port = socket.address().port; await new Promise(r => socket.close(r));
    const postBase = `http://127.0.0.1:${port}`;
    const postServer = spawn('php', ['-d', `session.save_path=${postRoot}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/signed_reaction_browser_router.php')], { env: postEnv, stdio: 'ignore' });
    servers.push(() => { postServer.kill(); return rm(postRoot, { recursive: true, force: true }); });
    for (let i = 0; i < 60; i++) { try { await fetch(postBase + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
    await page.goto(postBase + '/threads/');
    await toggle.click();
    await follow(page, '/about/'); await settled(1);
    await follow(page, '/threads/root-001'); await settled(2);
    const pane = await frameAt(1);
    // The post menu opens where the reader can see it.
    const menu = pane.locator('article summary, article [aria-haspopup]').first();
    if (await menu.count()) {
      await menu.click();
      if (shots) await page.screenshot({ path: join(shots, `stack-${browserName}-menu.png`) });
      await page.keyboard.press('Escape');
    }
    await pane.waitForFunction(() => window.__forumBrowserIdentity && window.__forumBrowserIdentity.storedVoteIdentityReadinessState() !== 'idle');
    const form = pane.locator('[data-compose-kind="reply"]').first();
    await form.locator('textarea[name="body"]').click();
    await page.keyboard.type('Written in the stack');
    const created = page.waitForResponse(r => /\/api\/create_prepared_post$/.test(r.url()), { timeout: 45000 });
    created.catch(() => {}); // a failure before the await below reports itself, not this
    await form.locator('.compose-form-actions > button[type="submit"]').click();
    assert.match(await (await created).text(), /ok/);
    await page.waitForFunction(() => /Written in the stack/.test(document.querySelectorAll('.open-beside__frame')[1].contentDocument.querySelector('.main').innerText), null, { timeout: 30000 });
    await settled(2);
    assert.deepEqual((await addresses()).map(address => address.split(/[?#]/)[0]), ['/about/', '/threads/root-001'], 'the reply stays in its page');
    assert.equal(new URL(page.url()).pathname, '/threads/', 'and the main page stays');
    if (shots) await page.screenshot({ path: join(shots, `stack-${browserName}-reply.png`) });
  }

  assert.deepEqual(errors, [], 'no page errors');
  console.log(`beside_stack (${browserName}): ok`);
} finally {
  if (browser) await browser.close();
  for (const stop of servers) await stop();
  await rm(root, { recursive: true, force: true });
}
