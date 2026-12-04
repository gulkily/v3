// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/music_slides.mjs
// Music slides (mitrapclub): every playable track, newest shared first, one big slide at a time,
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
const { ids, textOnly, themes } = JSON.parse(fixture.stdout);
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
      await page.goto(base + '/tracks/');
      await page.evaluate(theme => localStorage.setItem('forum-mitrapclub-theme', theme), theme);
    }
    return { context, page, frames, seen };
  };
  const noSideways = page => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);

  // A projector, a small projector and a phone, in the club's two themes.
  for (const theme of ['underground', 'undergrounddark']) {
    for (const [width, height] of [[1920, 1080], [1280, 720], [390, 844]]) {
      const { context, page, seen } = await open({ width, height, theme });
      await page.goto(base + '/tracks/slides/');
      assert.equal(await page.locator('html').getAttribute('data-resolved-theme'), theme);
      assert.equal(await page.locator('.music-slide').getAttribute('id'), 'post-' + ids[0], 'the queue opens on its newest track');
      assert.equal((await page.locator('.music-slides__position').textContent()).trim(), `1 / ${ids.length}`);
      assert.equal(await page.locator('.music-slide .media-embed-card--poster').count(), 1, 'the first track shows its poster');
      assert.equal(await noSideways(page), true, `${theme} ${width}: nothing scrolls sideways`);
      // The player is open on arrival and fills the poster's 16:9 space.
      await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
      const frame = await page.locator('.music-slide iframe').boundingBox();
      const media = await page.locator('.music-slide__media').boundingBox();
      assert(frame && frame.width >= media.width - 2 && frame.height >= frame.width * 0.5, `${theme} ${width}: player frame ${JSON.stringify(frame)} in ${JSON.stringify(media)}`);
      if (width === 1920) {
        const size = await page.locator('.music-slide__title').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
        assert(size >= 48, `${theme}: title is ${size}px at 1920`);
        const box = await page.locator('.music-slide').boundingBox();
        assert(box.y + box.height <= height, `${theme}: the slide fits the projector without scrolling`);
      }
      await page.screenshot({ path: join(shots, `music-slides-${theme}-${width}.png`) });
      // A provider without a poster: the bar sits in a panel of the same shape.
      await page.goto(base + `/tracks/slides/${ids[1]}`);
      assert.equal(await page.locator('.music-slide [data-provider="spotify"]').count(), 1);
      assert.equal(await noSideways(page), true, `${theme} ${width}: bar slide scrolls sideways`);
      if (width === 1920) await page.screenshot({ path: join(shots, `music-slides-${theme}-${width}-bar.png`) });
      assert.deepEqual(seen.errors, []);
      await context.close();
    }
  }

  // Play all on /tracks/ opens the queue: two taps from the Music page's nav item.
  {
    const { context, page } = await open({ width: 390 });
    await page.goto(base + '/tracks/');
    const listen = page.locator('a.music-listen');
    assert.match(await listen.textContent(), new RegExp(`Play all\\s+${ids.length} tracks$`));
    await page.screenshot({ path: join(shots, 'music-listen-390.png') });
    // Play next on a row: posts its mark and comes back with that row marked Queued.
    const row = page.locator(`#post-${ids[2]}`);
    await row.getByRole('button', { name: 'Play next' }).click();
    await page.waitForURL(new RegExp(`/tracks/\\?queued=${ids[2]}`));
    assert.equal((await page.locator(`#post-${ids[2]} .music-queued`).textContent()).trim(), 'Queued');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), true, 'rows with Play next fit at 390px');
    await page.screenshot({ path: join(shots, 'music-play-next-390.png') });
    await listen.click();
    await page.waitForURL(/\/tracks\/slides\/$/);
    assert.equal(await page.locator('.music-slide').getAttribute('id'), 'post-' + ids[0]);
    await context.close();
  }

  // With script: Next, Back, a tile and the arrow keys change the slide in place.
  {
    const { context, page, frames, seen } = await open({ width: 1280, height: 720 });
    await page.goto(base + '/tracks/slides/');
    await page.evaluate(() => { window.__sameDocument = true; });
    await page.locator('a[data-music-slides-step="next"]').click();
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[1]);
    assert.equal(await page.evaluate(() => window.__sameDocument), true, 'Next swaps without a page load');
    assert.match(page.url(), new RegExp(`/tracks/slides/${ids[1]}$`), 'the address follows');
    assert.equal((await page.locator('.music-slides__position').textContent()).trim(), `2 / ${ids.length}`);
    await page.goBack();
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[0]);
    assert.equal(await page.evaluate(() => window.__sameDocument), true, 'Back stays in the page');
    await page.locator('.music-slides__tiles a').nth(4).click();
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[4]);
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[5]);
    await page.keyboard.press('ArrowLeft');
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[4]);
    // A playing track stops when the slide changes: one player at most, and no hidden frame left loaded.
    // (Previous started this slide's player, as every move does.)
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
    await page.locator('a[data-music-slides-step="next"]').click();
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[5]);
    assert(await page.locator('details[data-media-embed-card][open]').count() <= 1);
    assert.deepEqual(seen.errors, []);
    await context.close();
  }

  // Next starts the next track: the start request YouTube and SoundCloud honour, a ready
  // player for Spotify; Back shows a slide without starting it; one player at a time.
  {
    const { context, page, frames, seen } = await open({ width: 1280, height: 720 });
    const frameSrc = () => page.locator('.music-slide iframe').getAttribute('src');
    const waitFor = id => page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, id);
    await page.goto(base + `/tracks/slides/${ids[3]}`);
    // On arrival the player is open and loaded, without the start request.
    await page.waitForFunction(() => document.querySelector('.music-slide details[data-media-embed-card]')?.open && document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.doesNotMatch(await frameSrc(), /autoplay=1/, 'arriving does not start the track');
    assert.equal(await page.locator('.music-slide details[data-media-embed-card]').evaluate(d => d.dataset.tapped), undefined);
    // Browsers let a frame start with sound only while the tap's activation is live.
    await page.evaluate(() => document.addEventListener('toggle', e => { if (e.target.open) window.__activeAtOpen = navigator.userActivation.isActive; }, true));
    await page.locator('a[data-music-slides-step="next"]').click();
    await waitFor(ids[4]);
    await page.waitForFunction(() => window.__activeAtOpen !== undefined);
    assert.equal(await page.evaluate(() => window.__activeAtOpen), true, 'the player opens while the tap still counts');
    assert.match(await page.locator('.music-slide iframe').getAttribute('allow'), /autoplay/, 'the frame may autoplay');
    await page.waitForFunction(() => document.querySelector('.music-slide details[data-media-embed-card]')?.open && document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.match(await frameSrc(), /youtube[^"]*autoplay=1/, 'YouTube is asked to start');
    await page.keyboard.press('ArrowRight');
    await waitFor(ids[5]);
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.match(await frameSrc(), /autoplay=1/, 'an arrow key starts the track too');
    assert.equal(await page.locator('details[data-media-embed-card][open]').count(), 1, 'one player at a time');
    await page.goto(base + `/tracks/slides/${ids[1]}`);
    await page.locator('a[data-music-slides-step="next"]').click();
    await waitFor(ids[2]);
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.match(await frameSrc(), /soundcloud[^"]*auto_play=true/, 'SoundCloud is asked to start');
    await page.locator('a[data-music-slides-step="previous"]').click();
    await waitFor(ids[1]);
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.match(await frameSrc(), /open\.spotify\.com\/embed/, 'Spotify opens loaded and ready for one tap');
    await page.goBack();
    await waitFor(ids[2]);
    // Back shows the player open and loaded, one click from playing, without the start request.
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src'));
    assert.doesNotMatch(await frameSrc(), /auto_play=true|autoplay=1/, 'Back does not start a track');
    assert(frames.some(url => /autoplay=1/.test(url)), 'the started frame was requested');
    assert.deepEqual(seen.errors, []);
    await context.close();
  }

  // A clearly sideways swipe moves; a mostly vertical one (a scroll) does not.
  {
    const { context, page } = await open({ width: 390 });
    await page.goto(base + '/tracks/slides/');
    const swipe = (dx, dy) => page.evaluate(([dx, dy]) => {
      const target = document.querySelector('.music-slide');
      const point = (x, y) => new Touch({ identifier: 1, target, clientX: x, clientY: y });
      target.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: [point(200, 300)], changedTouches: [point(200, 300)] }));
      target.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: [point(200 + dx, 300 + dy)] }));
    }, [dx, dy]);
    await swipe(-40, -200);
    await page.waitForTimeout(300);
    assert.equal(await page.locator('.music-slide').getAttribute('id'), 'post-' + ids[0], 'a scroll is not a swipe');
    await swipe(-150, 10);
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[1]);
    await swipe(150, 10);
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[0]);
    await context.close();
  }

  // A fetch that fails falls back to following the link.
  {
    const { context, page } = await open({ width: 1280, height: 720 });
    await page.route(`**/tracks/slides/${ids[1]}*`, route => route.request().resourceType() === 'fetch' ? route.abort() : route.continue());
    await page.goto(base + '/tracks/slides/');
    await page.evaluate(() => { window.__sameDocument = true; });
    await page.locator('a[data-music-slides-step="next"]').click();
    await page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, ids[1]);
    assert.equal(await page.evaluate(() => window.__sameDocument), undefined, 'a full page load');
    await context.close();
  }

  // Without script the same moves are links.
  {
    const { context, page } = await open({ width: 390, javaScriptEnabled: false });
    await page.goto(base + '/tracks/slides/');
    await page.locator('a[data-music-slides-step="next"]').click();
    await page.waitForURL(new RegExp(`/tracks/slides/${ids[1]}$`));
    await page.locator('a[data-music-slides-step="previous"]').click();
    await page.waitForURL(new RegExp(`/tracks/slides/${ids[0]}$`));
    assert.equal((await page.locator('.music-slides__position').textContent()).trim(), `1 / ${ids.length}`);
    assert.equal(await page.locator(`a[href="/tracks/slides/${textOnly}"]`).count(), 0, 'a text-only post has no slide');
    await context.close();
  }

  // The Music queue: a share and a #playnext mark made from other devices after the slides
  // open go next, in that order; then the queue resumes and skips the brought-forward track.
  {
    const post = async (path, fields) => {
      const response = await fetch(base + path, { method: 'POST', redirect: 'manual', body: new URLSearchParams({ body_format: 'plain', ...fields }) });
      assert(response.status >= 300 && response.status < 400, `${path}: ${response.status} ${await response.text()}`);
      return response.headers.get('location') || '';
    };
    const mark = (id, body = '#playnext') => post('/compose/reply', { thread_id: id, parent_id: id, body });
    await mark(ids[5]); // before the slides open: never inserted
    const { context, page, seen } = await open({ width: 1280, height: 720 });
    await page.clock.install();
    const waitFor = id => page.waitForFunction(id => document.querySelector('.music-slide')?.id === 'post-' + id, id);
    await page.goto(base + `/tracks/slides/${ids[3]}`);
    await new Promise(r => setTimeout(r, 1100)); // the server's clock moves past the page's opening second
    const shared = new URL(await post('/compose/thread', { body: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', subject: 'Queued Artist - Shared During The Meeting', board_tags: 'music', return_to: '/tracks/' }), base).searchParams.get('created_post_id');
    assert(shared, 'the share returned its thread');
    await mark(ids[7]);
    await page.clock.runFor(10500);
    await page.waitForFunction(() => document.querySelector('[data-music-queue-upnext]')?.textContent.includes('Shared During The Meeting'));
    const upNext = await page.locator('[data-music-queue-upnext]').textContent();
    assert.match(upNext, /Up next\s+Queued Artist - Shared During The Meeting\s+Jay Electronica, Ronald Reagan - Real Magic/, `in the order added: ${upNext}`);
    assert(!upNext.includes('DC3'), 'a mark made before the slides opened is not inserted');
    await page.screenshot({ path: join(shots, 'music-queue-upnext-1280.png') });
    await page.locator('a[data-music-slides-step="next"]').click();
    await waitFor(shared);
    await page.waitForFunction(() => document.querySelector('.music-slide iframe')?.getAttribute('src')?.includes('autoplay=1'));
    await page.keyboard.press('ArrowRight');
    await waitFor(ids[7]);
    assert.equal(await page.locator('[data-music-queue-upnext]').count(), 0, 'Up next empties as it plays');
    await page.keyboard.press('ArrowRight');
    await waitFor(ids[4]);
    await page.keyboard.press('ArrowLeft');
    await waitFor(ids[7]);
    await page.keyboard.press('ArrowLeft');
    await waitFor(shared);
    await page.keyboard.press('ArrowLeft');
    await waitFor(ids[3]);
    // Back in the queue: a track already played from Up next is skipped when the queue reaches it.
    for (const id of [ids[4], ids[5], ids[6], ids[8]]) {
      await page.keyboard.press('ArrowRight');
      await waitFor(id);
    }
    // A check that keeps failing shows a notice with Details, and a good check clears it.
    await page.route('**/tracks/slides/added.txt*', route => route.abort());
    await page.clock.runFor(20500);
    await page.waitForSelector('[data-music-queue-notice]');
    assert.match(await page.locator('[data-music-queue-notice] pre').textContent(), /Step: music queue check/);
    await page.unroute('**/tracks/slides/added.txt*');
    await page.clock.runFor(10500);
    await page.waitForFunction(() => !document.querySelector('[data-music-queue-notice]'));
    assert.deepEqual(seen.errors, []);
    await context.close();
  }

  // Every theme mitrapclub permits: no sideways scroll at phone width, on a poster and a bar slide.
  for (const theme of themes) {
    const { context, page } = await open({ width: 390, theme });
    for (const id of [ids[0], ids[1]]) {
      await page.goto(base + `/tracks/slides/${id}`);
      if (theme === 'zalgo') await page.addStyleTag({ content: '* { transform: none !important; transition: none !important; }' });
      assert.equal(await noSideways(page), true, `${theme} ${id}: sideways scroll`);
    }
    await context.close();
  }
  console.log('PASS music slides: newest-first queue, playable only, layout, Play all, in-place moves, swipe, fallback, no-script, queue inserts');
} catch (error) {
  console.error(serverLog.slice(-4000));
  throw error;
} finally {
  await browser?.close();
  server.kill();
}
