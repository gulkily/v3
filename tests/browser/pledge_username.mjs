// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/pledge_username.mjs [--screenshots=/tmp/pledge-username]
// Pledging needs a username: a browser without one types it in the pledge form, and one press
// claims it and posts the pledge under it. Empty and taken usernames keep the draft; a post that
// fails after the claim goes through on the next press without a second claim; a named browser
// never sees the field; without JavaScript the form says so and offers no Post pledge.
import assert from 'node:assert/strict';
import { mkdtemp, readdir, readFile } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = (process.argv.find(a => a.startsWith('--screenshots=')) || '').slice('--screenshots='.length);
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const people = [];
for (const [name, approved] of [['ilya', true], ['rin', true]]) {
  const keys = await globalThis.openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored' });
  people.push({ name, approved, publicKey: keys.publicKey });
}
const root = await mkdtemp(join(tmpdir(), 'pledge-username-'));
const env = { ...process.env, FORUM_SITE_ID: 'zenmemes', SIGNED_REACTION_TEST_ROOT: root, FORUM_PLEDGES_ENABLED: '1',
  FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const seeded = spawnSync('php', [join(project, 'tests/Support/support_wall_browser_fixture.php'), root], { input: JSON.stringify({ people, pledges: [['rin', '1', '']] }), encoding: 'utf8', env });
assert.equal(seeded.status, 0, seeded.stderr + seeded.stdout);
const { thread } = JSON.parse(seeded.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/support_wall_browser_router.php')], { env, stdio: ['ignore', 'ignore', 'pipe'] });
let serverLog = ''; server.stderr.on('data', d => { serverLog += d; });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
const open = async (javaScriptEnabled = true, width = 375, height = 667) => {
  const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width, height } });
  const page = await context.newPage();
  const seen = { errors: [] };
  page.on('dialog', d => { void d.dismiss(); });
  page.on('pageerror', e => seen.errors.push(e.message));
  return { context, page, seen };
};
const form = page => page.locator('[data-pledge-form]');
const blocks = page => page.locator('.support-wall__square--first').evaluateAll(els => els.map(el => ({
  name: el.querySelector('.support-wall__name').textContent.trim(),
  squares: document.querySelectorAll(`.support-wall__square[data-block="${el.dataset.block}"]`).length,
  state: el.dataset.state,
})));
const nameRecords = async username => {
  let count = 0;
  for (const file of await readdir(join(root, 'repository/records/profile-names')).catch(() => [])) {
    if (file.endsWith('.txt') && (await readFile(join(root, 'repository/records/profile-names', file), 'utf8')).includes(`Username: ${username}\n`)) count++;
  }
  return count;
};
const posting = /\/api\/(prepare_reply|create_signed_post|create_prepared_post)/;

try {
  for (let i = 0; i < 60; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }

  // A fresh browser: Username shows; one press claims "zoe" and posts the pledge under it.
  const fresh = await open();
  await fresh.page.goto(base + '/support/');
  assert.equal(await form(fresh.page).locator('.pledge-username').isVisible(), true, 'a fresh browser sees Username');
  assert.equal(await form(fresh.page).locator('.compose-guest-note').isVisible(), false, 'no guest note in the pledge form');
  if (shots) await fresh.page.screenshot({ path: join(shots, 'fresh-375.png'), fullPage: true });
  await form(fresh.page).getByRole('button', { name: /^Pledge 3/ }).click();
  await form(fresh.page).locator('[data-role="pledge-username"]').fill('zoe');
  await form(fresh.page).getByRole('button', { name: 'Post pledge' }).click();
  await fresh.page.waitForURL(/\/support\/\?created_post_id=/, { timeout: 30000 });
  assert.deepEqual((await blocks(fresh.page)).filter(b => b.name === 'zoe'), [{ name: 'zoe', squares: 3, state: 'pending' }], 'a pending 3-square block under zoe');
  assert.equal((await blocks(fresh.page)).some(b => b.name === 'guest'), false, 'nothing under guest');
  assert.equal(await nameRecords('zoe'), 1);
  await fresh.page.goto(base + '/support/');
  assert.equal(await form(fresh.page).locator('.pledge-username').isVisible(), false, 'named now: no Username field');
  // First paint: the head script hides the field before any other script runs.
  await fresh.page.goto(base + '/threads/' + thread, { waitUntil: 'commit' });
  await fresh.page.waitForSelector('[data-pledge-form] .pledge-username', { state: 'attached' });
  assert.equal(await fresh.page.evaluate(() => getComputedStyle(document.querySelector('[data-pledge-form] .pledge-username')).display), 'none', 'hidden on first paint');
  assert.deepEqual(fresh.seen.errors, []);

  // Empty username: nothing sent, the amount kept, and the reason shown.
  const empty = await open();
  await empty.page.goto(base + '/support/');
  await form(empty.page).getByRole('button', { name: /^Pledge 5/ }).click();
  await form(empty.page).getByRole('button', { name: 'Post pledge' }).click();
  await assertStatus(empty.page, 'Type a username first.');
  assert.match(empty.page.url(), /\/support\/$/);
  assert.equal(await form(empty.page).locator('[data-role="pledge-amount"]').inputValue(), '5');

  // A username the rules don't allow: its message, draft kept, nothing posted.
  await form(empty.page).locator('[data-role="pledge-username"]').fill('!!!');
  await form(empty.page).locator('textarea[name="body"]').fill('pledge: 5\n\nKept draft.');
  await form(empty.page).getByRole('button', { name: 'Post pledge' }).click();
  await assertStatus(empty.page, /^Enter a username using letters, numbers/);
  assert.equal(await form(empty.page).locator('[data-role="pledge-username-status"] details').count(), 0, 'a rule message has no Details');

  // The claim fails at the server: a plain message, closed Details naming the step, nothing posted.
  await empty.page.route(/\/api\/prepare_profile_name/, route => route.fulfill({ status: 500, contentType: 'application/json', body: '{"status":"error","error":"Server busy"}' }));
  await form(empty.page).locator('[data-role="pledge-username"]').fill('ana');
  await form(empty.page).getByRole('button', { name: 'Post pledge' }).click();
  await assertStatus(empty.page, /^Couldn't save your username\. Your pledge is still here/);
  const details = form(empty.page).locator('[data-role="pledge-username-status"] details');
  assert.equal(await details.getAttribute('open'), null, 'Details starts closed');
  assert.match(await details.locator('pre').textContent(), /Step: pledge username claim[\s\S]*Server busy/);
  assert.match(empty.page.url(), /\/support\/$/);
  assert.equal(await form(empty.page).locator('[data-role="pledge-amount"]').inputValue(), '5');
  assert.match(await form(empty.page).locator('textarea[name="body"]').inputValue(), /Kept draft\./);
  assert.equal(await nameRecords('ana'), 0);
  // Pressing again once the server answers claims and posts.
  await empty.page.unroute(/\/api\/prepare_profile_name/);
  await form(empty.page).getByRole('button', { name: 'Post pledge' }).click();
  await empty.page.waitForURL(/\/support\/\?created_post_id=/, { timeout: 30000 });
  assert.deepEqual((await blocks(empty.page)).filter(b => b.name === 'ana').map(b => b.squares), [5]);
  if (shots) await empty.page.screenshot({ path: join(shots, 'after-retry-375.png'), fullPage: true });

  // The claim works and the post fails: the next press posts without a second claim.
  const flaky = await open();
  await flaky.page.goto(base + '/support/');
  await flaky.page.route(posting, route => route.fulfill({ status: 500, contentType: 'application/json', body: '{"status":"error","error":"Server busy"}' }));
  await form(flaky.page).getByRole('button', { name: /^Pledge 1 / }).click();
  await form(flaky.page).locator('[data-role="pledge-username"]').fill('yan');
  await form(flaky.page).getByRole('button', { name: 'Post pledge' }).click();
  await flaky.page.waitForFunction(() => document.documentElement.hasAttribute('data-viewer-named'), null, { timeout: 30000 });
  await flaky.page.waitForTimeout(2500);
  assert.match(flaky.page.url(), /\/support\/$/, 'the failed post stays on the page');
  assert.equal(await nameRecords('yan'), 1, 'the claim went through');
  await flaky.page.unroute(posting);
  await form(flaky.page).getByRole('button', { name: 'Post pledge' }).click();
  await flaky.page.waitForURL(/\/support\/\?created_post_id=/, { timeout: 30000 });
  assert.deepEqual((await blocks(flaky.page)).filter(b => b.name === 'yan').map(b => b.squares), [1]);
  assert.equal(await nameRecords('yan'), 1, 'no second claim');

  // Without JavaScript: the line, no Post pledge, no Username field.
  const plain = await open(false, 1280, 900);
  await plain.page.goto(base + '/support/');
  assert.equal(await form(plain.page).getByText('Pledging needs JavaScript.').isVisible(), true);
  assert.equal(await form(plain.page).getByRole('button', { name: 'Post pledge' }).isVisible(), false);
  assert.equal(await form(plain.page).locator('.pledge-username').isVisible(), false);
  await plain.page.goto(base + '/threads/' + thread);
  assert.equal(await form(plain.page).getByText('Pledging needs JavaScript.').isVisible(), true);
  // The thread's regular reply form still posts without script.
  assert.ok(await plain.page.locator('form[data-compose-form]:not([data-pledge-form])').getByRole('button', { name: 'Post reply' }).count() >= 1);

  // Every theme, a fresh browser: the field fits, nothing overflows.
  for (const theme of ['light', 'dark', 'gloss', 'glossdark', 'underground', 'undergrounddark', 'console', 'lcd', 'chicago', 'vapor', 'forge', 'sticker', 'arena', 'thermal', 'whitehot', 'word97', 'midnight', 'bubblegum', 'spearmint', 'engagify', 'ochre']) {
    for (const [width, height] of [[375, 667], [1280, 900]]) {
      const view = await open(true, width, height);
      await view.page.addInitScript(theme => {
        for (const key of ['zenmemes-theme', ...Object.keys(localStorage).filter(k => k.endsWith('-theme'))]) localStorage.setItem(key, theme);
      }, theme);
      await view.page.goto(base + '/support/');
      const applied = await view.page.locator('html').getAttribute('data-theme');
      if (applied !== theme) { console.log(`SKIP ${theme}: not offered (page shows ${applied})`); await view.context.close(); break; }
      assert.ok(await view.page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${theme} ${width}px: no overflow`);
      const field = await form(view.page).locator('.pledge-username input').boundingBox();
      const box = await form(view.page).boundingBox();
      assert.ok(field && field.x >= box.x && field.x + field.width <= box.x + box.width + 1, `${theme} ${width}px: the field fits the form`);
      if (shots) await form(view.page).screenshot({ path: join(shots, `form-${theme}-${width}.png`) });
      await view.context.close();
    }
  }
  console.log('pledge username: ok');
} catch (error) {
  console.error(serverLog.slice(-3000));
  throw error;
} finally {
  await browser.close();
  server.kill();
}

async function assertStatus(page, expected) {
  const message = form(page).locator('[data-role="pledge-username-status"] > p');
  await message.waitFor({ state: 'visible', timeout: 30000 });
  await page.waitForFunction(([selector, source, flags]) => new RegExp(source, flags).test(document.querySelector(selector)?.textContent || ''),
    ['[data-pledge-form] [data-role="pledge-username-status"] > p', expected instanceof RegExp ? expected.source : '^' + expected.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$', expected instanceof RegExp ? expected.flags : ''], { timeout: 30000 });
}
