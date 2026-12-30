import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
const playwright = await import(process.env.PLAYWRIGHT_MODULE || 'playwright-core');

// Speaker byline (FORUM_SPEAKER_BYLINE_ENABLED).
// A reply that opens with a speaker line ("bfeld:") shows its byline under the body and above
// its buttons, in every theme, at phone width (375 px, iPhone SE) and at desktop width. A reply
// that opens with an exception word ("Update:") keeps the byline above the body. The byline
// keeps its left edge and does not overlap the body or the buttons.
// Usage: node tests/browser/speaker_byline.mjs [screenshot-dir]
const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = process.argv[2] || null;
const root = await mkdtemp(join(tmpdir(), 'speaker-byline-browser-'));
const repo = join(root, 'repo');
const db = join(root, 'cache', 'read-model.sqlite3');
await cp(join(project, 'tests/fixtures/parity_minimal_v1'), repo, { recursive: true });
await mkdir(join(root, 'cache'));
if (shots) await mkdir(shots, { recursive: true });
const post = (id, time, body, reply) => writeFile(join(repo, 'records/posts', `${id}.txt`),
  `Post-ID: ${id}\nCreated-At: 2026-05-01T${time}:00Z\nBoard-Tags: general\n`
  + (reply ? 'Thread-ID: spk-root\nParent-ID: spk-root\n' : 'Subject: Speaker byline check\n') + `\n${body}\n`);
await post('spk-root', '10:00', 'A plain first post.', false);
await post('spk-r1', '11:00', 'bfeld:\n\nThis morning, I named one of my Claude Code sessions the Dominator. Its job is to manage all of the others.\n\nThere could be over 30 sessions running on four different machines.', true);
await post('spk-r2', '12:00', 'Update:\n\nAn ordinary post that opens with a label word.', true);
const env = { ...process.env, FORUM_REPOSITORY_ROOT: repo, FORUM_DATABASE_PATH: db, FORUM_APP_VERSION_NOTIFICATION: 'false',
  FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_ZALGO_THEME_ENABLED: 'true', FORUM_VAPORGEIST_THEME_ENABLED: 'true' };
const rebuild = spawnSync(join(project, 'v3'), ['rebuild', repo, db], { cwd: project, env, encoding: 'utf8' });
assert.equal(rebuild.status, 0, rebuild.stderr + rebuild.stdout);

const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
const port = socket.address().port; await new Promise(r => socket.close(r));
const server = spawn(join(project, 'v3'), ['start', `127.0.0.1:${port}`, '--quiet'], { cwd: project, env, detached: true });
const base = `http://127.0.0.1:${port}`;
for (let i = 0; i < 200; i++) { try { await (await fetch(base + '/')).text(); break; } catch { await new Promise(r => setTimeout(r, 50)); } }

let browser;
try {
  browser = await playwright.chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const probe = await browser.newPage();
  await probe.goto(base + '/threads/spk-root');
  const html = await probe.content();
  const themes = JSON.parse(html.match(/var allowed = (\[[^\]]*\]);/)[1]);
  const storageKey = JSON.parse(html.match(/var browserRuntime = (\{.*?\});/)[1]).themeStorageKey;
  await probe.close();
  assert.ok(themes.length >= 10, 'expected the theme list');

  const measure = (page, id) => page.evaluate((postId) => {
    const card = document.getElementById('post-' + postId);
    const box = (el) => { const r = el.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, height: r.height }; };
    const byline = card.querySelector('[data-post-byline]');
    const actions = card.querySelector('.post-card-actions');
    return { byline: box(byline), body: box(card.querySelector('.body')), actions: actions ? box(actions) : null, card: box(card),
      bylineShown: getComputedStyle(byline).display !== 'none' && getComputedStyle(byline).visibility !== 'hidden' };
  }, id);

  for (const [width, height] of [[375, 667], [1280, 900]]) {
    for (const theme of themes) {
      const context = await browser.newContext({ viewport: { width, height } });
      await context.addInitScript(([key, value]) => { try { localStorage.setItem(key, value); } catch {} }, [storageKey, theme]);
      const page = await context.newPage();
      await page.goto(base + '/threads/spk-root');
      const where = `${theme} at ${width}px`;
      assert.equal(await page.evaluate(() => document.documentElement.getAttribute('data-theme')), theme, where);
      const speaker = await measure(page, 'spk-r1');
      const plain = await measure(page, 'spk-r2');
      assert.ok(speaker.bylineShown && speaker.byline.height > 0, `${where}: speaker byline is visible`);
      assert.ok(speaker.byline.top >= speaker.body.bottom - 1, `${where}: speaker byline is under the body`);
      if (speaker.actions) assert.ok(speaker.byline.bottom <= speaker.actions.top + 1, `${where}: speaker byline is above the buttons`);
      assert.ok(speaker.byline.left >= speaker.card.left && speaker.byline.right <= speaker.card.right + 1, `${where}: speaker byline is inside the card`);
      assert.ok(Math.abs(speaker.byline.left - speaker.body.left) <= 2, `${where}: speaker byline lines up with the body`);
      assert.ok(plain.byline.bottom <= plain.body.top + 1, `${where}: plain byline is above the body`);
      // The gap between body and byline is a normal paragraph gap, not zero and not a hole.
      const gap = speaker.byline.top - speaker.body.bottom;
      assert.ok(gap >= 0 && gap <= 40, `${where}: gap between body and byline is ${gap}px`);
      if (shots) await page.locator('#post-spk-r1').screenshot({ path: join(shots, `speaker-${theme}-${width}.png`) });
      await context.close();
    }
  }
  console.log(`speaker_byline: ${themes.length} themes at 375px and 1280px passed`);
} finally {
  if (browser) await browser.close();
  try { process.kill(-server.pid); } catch {}
  await rm(root, { recursive: true, force: true });
}
