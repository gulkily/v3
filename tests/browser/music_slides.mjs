// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/music_slides.mjs
// Music slides (mitrapclub): the last week's tracks, oldest first, one big slide at a time,
// readable on a projector and on a phone, in every theme mitrapclub permits.
import assert from 'node:assert/strict';
import { mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'music-slides-'));
const env = { ...process.env, MUSIC_SLIDES_BROWSER_ROOT: root, FORUM_INSTANCE_CONFIG_FILE: join(root, 'unused.php') };
const fixture = spawnSync('php', [join(project, 'tests/Support/music_slides_browser_fixture.php'), root], { cwd: project, env, encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { ids, themes } = JSON.parse(fixture.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/music_slides_browser_router.php')], { cwd: project, env });
let serverLog = ''; server.stderr.on('data', b => { serverLog += b; });
const shots = process.env.MUSIC_SLIDES_SHOTS || tmpdir();
let browser;
try {
  for (let i = 0; i < 100; i++) { try { if ((await fetch(base + '/api/version')).ok) break; } catch {} await new Promise(r => setTimeout(r, 50)); }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox', '--autoplay-policy=user-gesture-required'] });
  const open = async ({ width, height = 844, javaScriptEnabled = true, theme = 'underground' }) => {
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width, height } });
    const frames = [];
    // No provider is contacted: player frames get a stub page, and their addresses are kept.
    await context.route('**/*', route => {
      const url = route.request().url();
      if (url.startsWith(base)) return route.continue();
      if (route.request().resourceType() === 'document') frames.push(url);
      return route.fulfill({ contentType: 'text/html', body: '<p>Provider stub</p>' });
    });
    await context.addCookies([{ name: 'theme-hint', value: theme, url: base }]);
    const page = await context.newPage();
    const seen = { errors: [] };
    page.on('pageerror', e => seen.errors.push(e.message));
    if (javaScriptEnabled) {
      await page.goto(base + '/music/');
      await page.evaluate(theme => localStorage.setItem('forum-mitrapclub-theme', theme), theme);
    }
    return { context, page, frames, seen };
  };
  const noSideways = page => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);

  // A projector, a small projector and a phone, in the club's two themes.
  for (const theme of ['underground', 'undergrounddark']) {
    for (const [width, height] of [[1920, 1080], [1280, 720], [390, 844]]) {
      const { context, page, seen } = await open({ width, height, theme });
      await page.goto(base + '/music/slides/');
      assert.equal(await page.locator('html').getAttribute('data-resolved-theme'), theme);
      assert.equal(await page.locator('.music-slide').getAttribute('id'), 'post-' + ids[0], 'the set opens on its oldest track');
      assert.equal((await page.locator('.music-slides__position').textContent()).trim(), `1 / ${ids.length}`);
      assert.equal(await page.locator('.music-slide .media-embed-card--poster').count(), 1, 'the first track shows its poster');
      assert.equal(await noSideways(page), true, `${theme} ${width}: nothing scrolls sideways`);
      if (width === 1920) {
        const size = await page.locator('.music-slide__title').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
        assert(size >= 48, `${theme}: title is ${size}px at 1920`);
        const box = await page.locator('.music-slide').boundingBox();
        assert(box.y + box.height <= height, `${theme}: the slide fits the projector without scrolling`);
      }
      await page.screenshot({ path: join(shots, `music-slides-${theme}-${width}.png`) });
      // A provider without a poster: the bar sits in a panel of the same shape.
      await page.goto(base + `/music/slides/${ids[1]}`);
      assert.equal(await page.locator('.music-slide [data-provider="spotify"]').count(), 1);
      assert.equal(await noSideways(page), true, `${theme} ${width}: bar slide scrolls sideways`);
      if (width === 1920) await page.screenshot({ path: join(shots, `music-slides-${theme}-${width}-bar.png`) });
      assert.deepEqual(seen.errors, []);
      await context.close();
    }
  }

  // Friday listen on /music/ opens the set: two taps from the Music page's nav item.
  {
    const { context, page } = await open({ width: 390 });
    await page.goto(base + '/music/');
    const listen = page.locator('a.music-listen');
    assert.match(await listen.textContent(), new RegExp(`Friday listen\\s+${ids.length} tracks since`));
    await page.screenshot({ path: join(shots, 'music-listen-390.png') });
    await listen.click();
    await page.waitForURL(/\/music\/slides\/\?since=\d{4}-\d{2}-\d{2}$/);
    assert.equal(await page.locator('.music-slide').getAttribute('id'), 'post-' + ids[0]);
    await context.close();
  }

  // Every theme mitrapclub permits: no sideways scroll at phone width, on a poster and a bar slide.
  for (const theme of themes) {
    const { context, page } = await open({ width: 390, theme });
    for (const id of [ids[0], ids[1]]) {
      await page.goto(base + `/music/slides/${id}`);
      if (theme === 'zalgo') await page.addStyleTag({ content: '* { transform: none !important; transition: none !important; }' });
      assert.equal(await noSideways(page), true, `${theme} ${id}: sideways scroll`);
    }
    await context.close();
  }
  console.log('music_slides: layout passed');
} catch (error) {
  console.error(serverLog.slice(-4000));
  throw error;
} finally {
  await browser?.close();
  server.kill();
}
