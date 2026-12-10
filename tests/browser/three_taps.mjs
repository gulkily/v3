// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/three_taps.mjs [--screenshots=/tmp/three-taps]
// Three Taps at phone size: one question at a time, "Into it" and "Not for me" exclude each
// other, the progress lines, landing in the room, a blocked room request, and no script.
import assert from 'node:assert/strict';
import { mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = (process.argv.find(a => a.startsWith('--screenshots=')) || '').slice('--screenshots='.length);
const root = await mkdtemp(join(tmpdir(), 'three-taps-'));
const env = { ...process.env, FORUM_SITE_ID: 'zenmemes', SIGNED_REACTION_TEST_ROOT: root, FORUM_THREE_TAPS_ENABLED: '1',
  FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const seeded = spawnSync('php', [join(project, 'tests/Support/three_taps_browser_fixture.php'), root], { encoding: 'utf8', env });
assert.equal(seeded.status, 0, seeded.stderr + seeded.stdout);
const rooms = JSON.parse(seeded.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/signed_reaction_browser_router.php')], { env, stdio: ['ignore', 'ignore', 'pipe'] });
let serverLog = ''; server.stderr.on('data', d => { serverLog += d; });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
const open = async (javaScriptEnabled = true) => {
  const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  return { context, page, errors };
};
const tap = async (page, name, value) => {
  const input = page.locator(`input[name="${name}[]"][value="${value}"]`);
  await input.evaluate(el => el.scrollIntoView({ block: 'center' }));
  await input.click();
};
const next = page => page.locator('.three-taps-step.is-current [data-three-taps-next]').click();

try {
  for (let i = 0; i < 60; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }

  const { context, page, errors } = await open();
  await page.goto(base + '/');
  await page.locator('[data-visitor-intro] a', { hasText: 'Find your people' }).click();
  await page.waitForURL('**/find-your-people/');
  assert.equal(await page.locator('.three-taps-step:visible').count(), 1, 'one question at a time');
  assert.equal(await page.locator('[data-three-taps-submit-row]').isVisible(), false);
  const nextButton = page.locator('.three-taps-step.is-current [data-three-taps-next]');
  assert.equal(await nextButton.isDisabled(), true, 'Next waits for an answer');
  await tap(page, 'ai', 'into');
  await tap(page, 'ai', 'not');
  assert.equal(await page.locator('input[name="ai[]"][value="into"]').isChecked(), false, '"Not for me" unchecks "Into it"');
  await tap(page, 'ai', 'mixed');
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'no sideways scroll at 375');
  if (shots) await page.screenshot({ path: join(shots, '1-ai.png') });
  await next(page);
  await tap(page, 'here', 'talk');
  await tap(page, 'here', 'look');
  await next(page);
  await tap(page, 'likes', 'ideas');
  await tap(page, 'likes', 'music');
  if (shots) await page.screenshot({ path: join(shots, '3-likes.png') });
  await Promise.all([page.waitForURL(`**/threads/${rooms['human-first-talkers']}?**`), next(page)]);
  assert.equal(new URL(page.url()).search, '?ai=mixed,not&here=talk,look&likes=music,ideas');
  assert.match(await page.title(), /Human-first Talkers/);
  // The room: the offer and the rooms these answers also fit, shown before paint.
  const card = page.locator('[data-three-taps-room="human-first-talkers"]');
  assert.equal(await card.isVisible(), true);
  assert.deepEqual(await card.locator('[data-three-taps-neighbours] a:visible').allTextContents(), ['Curious Talkers', 'Curious Lookers', 'Quiet Readers']);
  assert.equal(await card.locator('[data-three-taps-technical]').isVisible(), false, 'no code links without build or code');
  if (shots) await page.screenshot({ path: join(shots, '6-room.png') });
  await card.locator('[data-three-taps-introduce]').click();
  const body = page.locator('[data-compose-root] textarea[name="body"]');
  assert.equal(await body.inputValue(), 'Hi! AI is mostly not for me. I came to talk and look around. Music and ideas light me up.');
  assert.equal(await page.locator('article.post-card').count(), 1, 'nothing posted before the tap');
  await page.locator('[data-compose-root] button[type="submit"]:visible', { hasText: 'Post reply' }).click();
  await page.waitForURL('**created_post_id=**', { timeout: 20000 });
  assert.match(await page.locator('main').textContent(), /AI is mostly not for me\. I came to talk and look around\./, 'the introduction is in the room');
  assert.equal(await page.locator('[data-three-taps-room]').isVisible(), false, 'no offer without answers in the address');
  if (shots) await page.screenshot({ path: join(shots, '7-posted.png'), fullPage: true });
  assert.deepEqual(errors, []);
  await context.close();

  // The room request fails: the line names its step, with Retry, the board and closed Details.
  const failing = await open();
  await failing.page.route('**/threads/**', route => route.abort());
  await failing.page.goto(base + '/find-your-people/');
  await tap(failing.page, 'ai', 'into'); await next(failing.page);
  await tap(failing.page, 'here', 'build'); await next(failing.page);
  await next(failing.page);
  const failed = failing.page.locator('[data-three-taps-progress] [data-state="failed"]');
  await failed.waitFor();
  assert.match(await failed.textContent(), /didn’t load/);
  assert.equal(await failed.locator('button', { hasText: 'Retry' }).count(), 1);
  assert.equal(await failed.locator('a[href="/"]').count(), 1);
  assert.equal(await failed.locator('details').getAttribute('open'), null, 'Details starts closed');
  assert.match(await failed.locator('details pre').textContent(), /Step: Opening Agent Builders/);
  if (shots) await failing.page.screenshot({ path: join(shots, '4-failed.png') });
  await failing.context.close();

  // Without a script: all three questions, one submit, the same room.
  const plain = await open(false);
  await plain.page.goto(base + '/find-your-people/');
  if (shots) await plain.page.screenshot({ path: join(shots, '5-plain.png'), fullPage: true });
  assert.equal(await plain.page.locator('.three-taps-step:visible').count(), 3);
  assert.equal(await plain.page.locator('[data-three-taps-next]:visible').count(), 0, 'no Next buttons without a script');
  await tap(plain.page, 'ai', 'not');
  await tap(plain.page, 'here', 'look');
  await Promise.all([plain.page.waitForURL(`**/threads/${rooms['quiet-readers']}?**`), plain.page.locator('button[type="submit"]').click()]);
  await plain.context.close();
  console.log('PASS three_taps browser check');
} catch (error) {
  console.error(serverLog.slice(-2000));
  throw error;
} finally {
  await browser.close();
  server.kill();
}
