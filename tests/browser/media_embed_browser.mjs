import { createHash } from 'node:crypto';
import assert from 'node:assert/strict';
import { mkdtemp, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

// Default: deterministic forum checks. --live: also exercise public providers.

const project = resolve(new URL('../..', import.meta.url).pathname);
const live = process.argv.includes('--live');
const root = await mkdtemp(join(tmpdir(), 'media-embed-browser-'));
const env = { ...process.env, MEDIA_EMBED_BROWSER_ROOT: root, FORUM_INSTANCE_CONFIG_FILE: join(root, 'unused.php') };
const fixture = spawnSync('php', [join(project, 'tests/Support/media_embed_browser_fixture.php'), root], { cwd: project, env, encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { themes, mitrapclubThemes } = JSON.parse(fixture.stdout);
let flags = { cards: true, players: true, site: 'mitrapclub' };
const setFlags = async changes => { flags = { ...flags, ...changes }; await writeFile(join(root, 'flags.json'), JSON.stringify(flags)); };
await setFlags({});
const socket = createServer().listen(0, '127.0.0.1');
await once(socket, 'listening');
const port = socket.address().port;
await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/media_embed_browser_router.php')], { cwd: project, env });
let serverLog = '';
server.stderr.on('data', b => { serverLog += b; });
let browser;
const urls = [
  'https://www.youtube.com/watch?v=M7lc1UVf-VE',
  'https://youtube.com/shorts/qwUM4Sk1_nE',
  'https://open.spotify.com/track/11dFghVXANMlKmJXsNCbNl',
  'https://open.spotify.com/album/1A2GTWGtFfWp7KSQTwWOyo',
  'https://open.spotify.com/playlist/37i9dQZF1DX4JAvHpjipBk',
  'https://www.tiktok.com/@scout2015/video/6718335390845095173',
  'https://instagram.com/p/CachedPreview/',
  'https://instagram.com/reel/FailedPreview/',
  'https://soundcloud.com/forss/flickermood',
  'https://soundcloud.com/justinhasanhickman/sets/forss-512437271',
  'https://lyndseyscott.bandcamp.com/album/well-held',
  'https://lyndseyscott.bandcamp.com/track/plz-plz-universal-soul',
];
try {
  for (let i = 0; i < 100; i++) {
    try { if ((await fetch(base + '/api/version')).ok) break; } catch {}
    await new Promise(r => setTimeout(r, 50));
  }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 360, height: 800 } });
  const playerRequests = [];
  await context.route('**/*', async route => {
    const url = route.request().url();
    if (url.startsWith(base)) return route.continue();
    if (route.request().isNavigationRequest()) playerRequests.push(url);
    return route.fulfill({ contentType: 'text/html', body: '<p>Provider content unavailable</p>' });
  });
  async function post(path, data) {
    const response = await context.request.post(base + path, { form: data });
    const body = await response.text();
    assert.equal(response.status(), 200, body);
    return Object.fromEntries(body.trim().split('\n').map(line => line.split('=', 2)));
  }
  const mixed = await post('/api/create_thread', { subject: 'Media browser acceptance', body: urls.join('\n') });
  await post('/api/create_reply', { thread_id: mixed.thread_id, parent_id: mixed.post_id, body: urls.join('\n') });
  const spotify = await post('/api/create_thread', { body: urls[2] });
  const tiktok = await post('/api/create_thread', { body: urls[5] });
  const unsupported = await post('/api/create_thread', { subject: 'Unsupported URLs', body: 'https://vm.tiktok.com/Zabc/ https://youtube.com/live/M7lc1UVf-VE https://open.spotify.com/artist/11dFghVXANMlKmJXsNCbNl' });
  for (const [index, url] of urls.entries()) await post('/api/create_thread', { subject: 'Single media ' + index, body: url });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  await page.goto(base + '/threads/' + mixed.thread_id);
  assert.equal(await page.locator('details[data-media-embed-card]').count(), 20);
  assert.equal(await page.locator('.media-embed-card--preview').count(), 2);
  assert.equal(playerRequests.length, 0, 'collapsed players must not navigate');
  assert(await page.locator('[data-provider="instagram"]:not(.media-embed-card--preview)').first().isVisible());
  for (const source of await page.locator('.media-embed-card__source a').all()) assert(await source.isVisible());
  // One tap opens a player and asks it to start; it closes and silences any other.
  for (const details of await page.locator('details[data-media-embed-card]').all()) {
    await details.locator('summary').focus();
    await page.keyboard.press('Enter');
    await details.locator('iframe').waitFor({ state: 'visible' });
    await page.waitForFunction(el => el.querySelector('iframe').getAttribute('src'), await details.elementHandle());
    assert.equal(await page.locator('details[data-media-embed-card][open]').count(), 1, 'only one player open at a time');
    assert.equal(await page.locator('details[data-media-embed-card]:not([open]) iframe[src]:not([src=""])').count(), 0, 'a closed player must not keep playing');
  }
  await page.waitForTimeout(200);
  assert.equal(playerRequests.length, 20);
  assert(playerRequests.some(url => url.includes('youtube-nocookie.com/embed/') && url.includes('autoplay=1')), 'a tapped YouTube player starts');
  const firstSummary = page.locator('details[data-media-embed-card] summary').first();
  await firstSummary.click();
  await page.waitForFunction(() => document.querySelector('details[data-media-embed-card] iframe').getAttribute('src'));
  await firstSummary.click();
  await page.waitForFunction(() => document.querySelector('details[data-media-embed-card] iframe').getAttribute('src') === '');
  await page.locator('details[data-media-embed-card]').evaluateAll(ds => ds.forEach(d => { d.open = true; }));
  await page.waitForFunction(() => [...document.querySelectorAll('iframe[data-media-embed-iframe]')].every(i => i.getAttribute('src')));
  for (const iframe of await page.locator('iframe[data-media-embed-iframe]').all()) {
    const box = await iframe.boundingBox();
    assert(box.width <= 360 && box.width > 100, JSON.stringify(box));
  }
  const image = await page.locator('.media-embed-card__thumbnail').first().boundingBox();
  assert(image.width <= 360, `Instagram thumbnail overflow: ${image.width}`);
  for (const id of [spotify.thread_id, tiktok.thread_id]) {
    await page.goto(base + '/threads/' + id);
    assert.equal(await page.locator('details[data-media-embed-card]').count(), 1, 'bare URL body must remain visible');
    // Titles are fetched for every supported provider (mitrapclub_music), so an untitled bare link gets one beacon.
    assert.equal(await page.locator('[data-media-embed-warm-beacon]').count(), 1);
    assert.notEqual(await page.getByRole('heading', { level: 1 }).innerText(), 'Untitled');
  }
  // A late lookup must not load a closed player or duplicate pending work.
  await page.goto(base + '/threads/' + mixed.thread_id);
  let releaseLookup, signalLookup;
  const lookupGate = new Promise(resolve => { releaseLookup = resolve; });
  const lookupStarted = new Promise(resolve => { signalLookup = resolve; });
  let lookups = 0;
  const resolvePattern = '**/internal/media-embeds/bandcamp-player?*';
  await page.route(resolvePattern, async route => {
    lookups++; signalLookup(); await lookupGate;
    await route.fulfill({ json: { status: 'ready', embedSrc: 'https://bandcamp.com/EmbeddedPlayer/album=1043068150/size=large/bgcol=ffffff/linkcol=0687f5/tracklist=true/artwork=small/transparent=true/' } });
  });
  const albumDetails = page.locator('details[data-provider="bandcamp"]').first();
  await albumDetails.locator('summary').click(); await lookupStarted;
  await albumDetails.locator('summary').click();
  await albumDetails.locator('summary').click();
  await albumDetails.locator('summary').click();
  assert.equal(lookups, 1);
  releaseLookup();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('data-embed-src'));
  assert.equal(await albumDetails.locator('iframe').getAttribute('src'), '');
  await albumDetails.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src'));
  assert((await albumDetails.locator('iframe').getAttribute('src')).startsWith('https://bandcamp.com/EmbeddedPlayer/'));
  assert.equal(lookups, 1);
  await page.unroute(resolvePattern);
  // Never accept a foreign player destination, even from a successful response.
  await page.goto(base + '/threads/' + mixed.thread_id);
  await page.route(resolvePattern, route => route.fulfill({ json: { status: 'ready', embedSrc: 'https://evil.test/player' } }));
  await page.locator('details[data-provider="bandcamp"] summary').first().click();
  await page.locator('[data-media-embed-status]').filter({ hasText: 'Player unavailable' }).waitFor();
  assert.equal(await page.locator('details[data-provider="bandcamp"] iframe').first().getAttribute('src'), '');
  await page.unroute(resolvePattern);
  const failed = await post('/api/create_thread', { subject: 'Unavailable Bandcamp', body: 'https://artist.bandcamp.com/album/unavailable' });
  await page.goto(base + '/threads/' + failed.thread_id);
  await page.locator('details[data-media-embed-card] summary').click();
  await page.locator('[data-media-embed-status]').filter({ hasText: 'Player unavailable' }).waitFor();
  assert(await page.locator('.media-embed-card__source a').isVisible());
  assert.equal(await page.locator('iframe').getAttribute('src'), '');
  await page.goto(base + '/threads/' + unsupported.thread_id);
  assert.equal(await page.locator('[data-media-embed-card], [data-media-embed-warm-beacon]').count(), 0);
  await setFlags({ players: false });
  await page.goto(base + '/threads/' + mixed.thread_id);
  assert.equal(await page.locator('[data-media-embed-card]').count(), 24);
  assert.equal(await page.locator('iframe[data-media-embed-iframe], .media-embed-card__thumbnail').count(), 0);
  await setFlags({ cards: false, players: true });
  await page.goto(base + '/threads/' + mixed.thread_id);
  assert.equal(await page.locator('[data-media-embed-card], [data-media-embed-warm-beacon]').count(), 0);
  assert.equal(await page.locator('script[src*="media_embed_inline_player"]').count(), 0);
  assert((await page.locator('main').innerText()).includes(urls[2]));
  await setFlags({ cards: true, players: true });
  await page.goto(base + '/threads/?view=all');
  assert(await page.locator('[data-provider="spotify"]').count() >= 4);
  await page.goto(base + '/forte?view=all&selected=' + mixed.thread_id);
  const forte = page.locator(`[data-paned-board-content-post-id="${mixed.thread_id}"]`);
  assert.equal(await forte.locator('details[data-media-embed-card]').count(), 20);
  await forte.locator('summary').first().click();
  await page.waitForFunction(id => document.querySelector(`[data-paned-board-content-post-id="${id}"] iframe`)?.getAttribute('src'), mixed.thread_id);
  assert(await forte.locator('iframe').first().getAttribute('src'));
  await page.goto(base + '/compose/reply?thread_id=' + mixed.thread_id + '&parent_id=' + mixed.post_id);
  assert(await page.locator('[data-media-embed-card]').count() >= 12, 'reply context should use shared embeds');
  await setFlags({ site: 'qdb' });
  const quote = await post('/api/create_quote', { body: urls.join('\n') });
  await post('/api/create_thread', { subject: 'Media news', board_tags: 'news', body: urls.join('\n') });
  await page.goto(base + '/latest');
  assert.equal(await page.locator(`[data-post-id="${quote.post_id}"] [data-media-embed-card]`).count(), 12);
  await page.goto(base + '/');
  assert.equal(await page.locator('.qdb-news-item [data-media-embed-card]').count(), 12);
  for (const theme of themes) {
    await setFlags({ site: ['chouse', 'qdb', 'mitrapclub'].includes(theme) ? theme : mitrapclubThemes.includes(theme) ? 'mitrapclub' : 'zenmemes' });
    await context.addCookies([{ name: 'theme-hint', value: theme, url: base }]);
    await page.evaluate(theme => {
      for (const site of ['mitrapclub', 'chouse', 'qdb', 'zenmemes']) localStorage.setItem('forum-' + site + '-theme', theme);
    }, theme);
    for (const width of [360, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(base + '/threads/' + mixed.thread_id);
      await page.waitForFunction(expected => document.documentElement.dataset.resolvedTheme === expected
        && [...document.querySelectorAll('link[data-theme-name]')].some(link => link.dataset.themeName === expected && link.sheet), theme === 'auto' ? 'light' : theme);
      assert.equal(await page.locator('html').getAttribute('data-resolved-theme'), theme === 'auto' ? 'light' : theme);
      for (const provider of ['youtube', 'soundcloud', 'bandcamp']) {
        const control = page.locator(`details[data-provider="${provider}"] summary`).first();
        await control.focus();
        const outline = await control.evaluate(el => ({ style: getComputedStyle(el).outlineStyle, width: getComputedStyle(el).outlineWidth }));
        assert(outline.style !== 'none' && parseFloat(outline.width) > 0, `${theme} ${provider}: invisible keyboard focus`);
      }
      await page.locator('details[data-media-embed-card]').evaluateAll(ds => ds.forEach(d => { d.open = true; }));
      await page.waitForFunction(() => [...document.querySelectorAll('iframe[data-media-embed-iframe]')].every(i => i.getAttribute('src')));
      const expectedPalette = { light: ['ffffff', '0b3ea8'], dark: ['333333', 'd9e7ff'], mitrapclub: ['333333', 'ff7a45'] }[theme === 'auto' ? 'light' : theme];
      if (expectedPalette) {
        for (const iframe of await page.locator('details[data-provider="bandcamp"] iframe').all()) {
          const src = await iframe.getAttribute('src');
          assert(src.includes(`/bgcol=${expectedPalette[0]}/linkcol=${expectedPalette[1]}/`), `${theme}: incorrect Bandcamp palette: ${src}`);
        }
      }
      // Zalgo skews every card on purpose; on this test's very tall card the skew alone moves
      // players sideways by many pixels, so measure layout overflow with the skew removed.
      if (theme === 'zalgo') await page.addStyleTag({ content: ':root[data-theme="zalgo"] .card { transform: none !important; transition: none !important; }' });
      for (const iframe of await page.locator('iframe[data-media-embed-iframe]').all()) {
        const box = await iframe.boundingBox();
        assert(box.x >= -1 && box.x + box.width <= width + 1, `${theme} ${width}: ${JSON.stringify(box)}`);
      }
      if (['dark', 'mitrapclub'].includes(theme)) await page.screenshot({ path: join(tmpdir(), `media-embed-${theme}-${width}.png`) });
    }
  }
  // Theme changes preserve open players; the next expansion picks up new colors.
  await setFlags({ site: 'mitrapclub' });
  await page.evaluate(() => localStorage.setItem('forum-mitrapclub-theme', 'light'));
  await page.goto(base + '/threads/' + mixed.thread_id);
  await page.waitForFunction(() => document.documentElement.dataset.resolvedTheme === 'light');
  const themedAlbum = page.locator('details[data-provider="bandcamp"]').first();
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src')?.includes('/bgcol=ffffff/'));
  const lightSource = await themedAlbum.locator('iframe').getAttribute('src');
  const selectTheme = async theme => {
    // The menu stays open after a choice; open it only when it is closed.
    const toggle = page.locator('[data-action="theme-toggle"]');
    if (await toggle.getAttribute('aria-expanded') !== 'true') await toggle.click();
    await page.locator(`[data-theme-option="${theme}"]`).click();
    await page.waitForFunction(theme => document.documentElement.dataset.resolvedTheme === theme, theme === 'auto' ? 'light' : theme);
  };
  await selectTheme('dark');
  const darkNavigation = page.waitForEvent('requestfinished', { predicate: request => request.url().includes('bandcamp.com/EmbeddedPlayer/') && request.url().includes('/bgcol=333333/') });
  assert.equal(await themedAlbum.locator('iframe').getAttribute('src'), lightSource, 'theme change interrupted an open player');
  await themedAlbum.locator('summary').click();
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src')?.includes('/bgcol=333333/linkcol=d9e7ff/'));
  await darkNavigation;
  // Closing stops a player, so reopening loads it again, in the same palette.
  const darkSource = await themedAlbum.locator('iframe').getAttribute('src');
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src') === '');
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src'));
  assert.equal(await themedAlbum.locator('iframe').getAttribute('src'), darkSource, 'reopening changed an unchanged palette');
  await selectTheme('auto');
  const autoLightSource = await themedAlbum.locator('iframe').getAttribute('src');
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.waitForFunction(() => document.documentElement.dataset.resolvedTheme === 'dark');
  assert.equal(await themedAlbum.locator('iframe').getAttribute('src'), autoLightSource, 'system theme change interrupted an open player');
  await themedAlbum.locator('summary').click();
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src')?.includes('/bgcol=333333/'));
  await page.emulateMedia({ colorScheme: 'light' });
  await page.waitForFunction(() => document.documentElement.dataset.resolvedTheme === 'light');
  await themedAlbum.locator('summary').click();
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src')?.includes('/bgcol=ffffff/'));
  // Translucent surfaces are composited; unreadable theme links get a safe fallback.
  await themedAlbum.evaluate(details => {
    details.style.setProperty('--panel', 'rgba(0, 0, 0, 0.5)');
    details.previousElementSibling.querySelector('a').style.color = 'rgb(255, 255, 255)';
  });
  await themedAlbum.locator('summary').click();
  await themedAlbum.locator('summary').click();
  await page.waitForFunction(() => /\/bgcol=ffffff\/linkcol=000000\//.test(document.querySelector('details[data-provider="bandcamp"] iframe').getAttribute('src')));
  assert((await themedAlbum.locator('iframe').getAttribute('data-embed-src')).includes('/bgcol=ffffff/linkcol=0687f5/'), 'theme colors leaked into the neutral cached player source');
  assert.deepEqual(errors, []);
  const liveResults = [];
  if (live) {
    await setFlags({ site: 'mitrapclub' });
    const liveContext = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 360, height: 800 } });
    const livePage = await liveContext.newPage();
    for (const [index, kind] of ['youtube', 'shorts', 'spotify-track', 'spotify-album', 'spotify-playlist', 'tiktok'].entries()) {
      const navigations = [];
      const record = request => { if (request.isNavigationRequest() && !request.url().startsWith(base)) navigations.push(request.url()); };
      livePage.on('request', record);
      await livePage.goto(base + '/threads/' + mixed.thread_id);
      assert.equal(navigations.length, 0, kind + ' loaded while collapsed');
      const details = livePage.locator('details[data-media-embed-card]').nth(index);
      await details.locator('summary').click();
      await livePage.waitForFunction(index => document.querySelectorAll('iframe[data-media-embed-iframe]')[index]?.getAttribute('src'), index);
      const target = await details.locator('iframe').getAttribute('src');
      let frame;
      for (let i = 0; i < 100; i++) {
        frame = livePage.frames().find(f => f.url().startsWith(target));
        if (frame) break;
        await livePage.waitForTimeout(100);
      }
      assert(frame, kind + ' did not load');
      await frame.getByRole('button', { name: kind.startsWith('spotify') ? 'Play' : 'Play video', exact: true }).first().click({ timeout: 20000 });
      if (kind.startsWith('spotify')) {
        await frame.getByRole('button', { name: 'Pause', exact: true }).first().waitFor({ timeout: 20000 });
      } else {
        await frame.waitForFunction(() => [...document.querySelectorAll('video')].some(v => !v.paused && v.currentTime > 1), null, { timeout: 20000 });
      }
      const count = navigations.length;
      await details.locator('summary').click();
      assert(await livePage.locator('.media-embed-card__source a').nth(index).isVisible());
      await details.locator('summary').click();
      await livePage.waitForTimeout(200);
      assert.equal(navigations.length, count, kind + ' reloaded on reopening');
      liveResults.push({ kind, playback: 'confirmed', width: (await details.locator('iframe').boundingBox()).width });
      livePage.off('request', record);
    }
    for (const [offset, kind] of ['soundcloud-track', 'soundcloud-set', 'bandcamp-album', 'bandcamp-track'].entries()) {
      const index = offset + 6;
      if (kind.startsWith('bandcamp')) {
        await rm(join(root, 'state/cache/bandcamp_players', createHash('sha256').update(urls[offset + 8]).digest('hex') + '.json'), { force: true });
      }
      await livePage.goto(base + '/threads/' + mixed.thread_id);
      const details = livePage.locator('details[data-media-embed-card]').nth(index);
      assert.equal(await details.locator('iframe').getAttribute('src'), '');
      await details.locator('summary').focus();
      await livePage.keyboard.press('Enter');
      await livePage.waitForFunction(index => document.querySelectorAll('iframe[data-media-embed-iframe]')[index]?.getAttribute('src'), index);
      const target = await details.locator('iframe').getAttribute('src');
      let frame;
      for (let i = 0; i < 150; i++) {
        frame = livePage.frames().find(f => f.url() === target);
        if (frame) break;
        await livePage.waitForTimeout(100);
      }
      assert(frame, kind + ' did not load');
      if (kind.startsWith('bandcamp')) {
        await frame.locator('#big_play_button').click({ timeout: 20000 });
        await frame.waitForFunction(() => [...document.querySelectorAll('audio')].some(a => !a.paused && a.currentTime > 1), null, { timeout: 20000 });
        assert((await frame.locator('body').innerText()).includes(kind === 'bandcamp-track' ? 'PLZ PLZ Universal Soul' : 'Well Held'));
      } else {
        await frame.locator('button[title="Play"]').first().click({ timeout: 20000 });
        await frame.locator('button[title="Pause"]').first().waitFor({ timeout: 20000 });
        await livePage.addScriptTag({ url: 'https://w.soundcloud.com/player/api.js' });
        const position = await details.locator('iframe').evaluate(iframe => new Promise((resolve, reject) => {
          const widget = SC.Widget(iframe);
          const timer = setTimeout(() => reject(new Error('SoundCloud playback did not advance')), 20000);
          const poll = () => widget.getPosition(position => {
            if (position > 1000) { clearTimeout(timer); resolve(position); }
            else setTimeout(poll, 250);
          });
          poll();
        }));
        assert(position > 1000);
      }
      const src = await details.locator('iframe').getAttribute('src');
      await details.locator('summary').click();
      assert(await livePage.locator('.media-embed-card__source a').nth(index).isVisible());
      await details.locator('summary').click();
      assert.equal(await details.locator('iframe').getAttribute('src'), src);
      await details.screenshot({ path: join(tmpdir(), `media-embed-${kind}-360.png`) });
      liveResults.push({ kind, playback: 'confirmed', width: (await details.locator('iframe').boundingBox()).width });
    }
    for (const url of ['https://www.instagram.com/p/DXufGLmgRB3/', 'https://www.instagram.com/reel/DFSwVgSuunz/']) {
      const thread = await post('/api/create_thread', { subject: 'Live Instagram preview', body: url });
      const first = await liveContext.request.get(base + '/threads/' + thread.thread_id);
      assert((await first.text()).includes('data-media-embed-warm-beacon'));
      const warm = await liveContext.request.get(base + '/internal/media-embeds/warm-preview?provider=instagram&url=' + encodeURIComponent(url));
      assert.equal(warm.status(), 204);
      await livePage.goto(base + '/threads/' + thread.thread_id);
      assert.equal(await livePage.locator('.media-embed-card--preview').count(), 1, 'live Instagram metadata unavailable');
      const thumb = livePage.locator('.media-embed-card__thumbnail');
      await thumb.evaluate(img => img.complete || new Promise(resolve => { img.onload = resolve; img.onerror = resolve; }));
      assert((await thumb.boundingBox()).width <= 360);
      liveResults.push({ kind: url.includes('/reel/') ? 'instagram-reel' : 'instagram-post', preview: 'confirmed' });
    }
    const short = await post('/api/create_thread', { body: urls[1] });
    const first = await liveContext.request.get(base + '/threads/' + short.thread_id);
    assert((await first.text()).includes('>Untitled<'));
    const warm = await liveContext.request.get(base + '/internal/media-embeds/warm-preview?provider=youtube&url=' + encodeURIComponent(urls[1]) + '&thread_id=' + short.thread_id);
    assert.equal(warm.status(), 204);
    await livePage.goto(base + '/threads/' + short.thread_id);
    assert.notEqual(await livePage.getByRole('heading', { level: 1 }).innerText(), 'Untitled');
    assert.equal(await livePage.locator('details[data-media-embed-card]').count(), 1);
    liveResults.push({ kind: 'shorts-title', backfill: 'confirmed' });
    await liveContext.close();
  }
  console.log(JSON.stringify({ result: 'passed', themes: themes.length, widths: [360, 1280], sharedViews: ['board', 'thread/root/reply', 'Forte', 'reply context', 'QDB quote/news'], providers: ['youtube', 'instagram', 'spotify', 'tiktok', 'soundcloud', 'bandcamp'], liveResults }));
} catch (error) {
  console.error(serverLog.slice(-4000));
  throw error;
} finally {
  if (browser) await browser.close();
  if (server.exitCode === null && server.signalCode === null) {
    server.kill();
    await once(server, 'exit');
  }
  await rm(root, { recursive: true, force: true });
}
