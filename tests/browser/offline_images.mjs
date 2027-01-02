// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/offline_images.mjs
// Offline images (docs/plans/offline_images, FORUM_OFFLINE_IMAGES_ENABLED): the device saves small
// copies of recent images from numbered packs, in one request for each refresh; a removal and a
// closed pack reach the device; a cut-off answer changes nothing; a bad entry is downloaded again;
// offline, a saved thread shows its image and the Board shows a thumbnail.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { once } from 'node:events';
import { createServer as createHttpServer, request as httpRequest } from 'node:http';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const IMAGES = 'zenmemes-offline-reader-images';

async function freePort() {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise((done) => socket.close(done));
  return port;
}

async function site({ images }) {
  const root = mkdtempSync(join(tmpdir(), 'offline-images-'));
  const repository = join(root, 'repository');
  const imageRoot = join(root, 'images');
  mkdirSync(join(root, 'static'));
  cpSync(join(project, 'public/assets'), join(root, 'artifacts/assets'), { recursive: true });
  cpSync(join(project, 'tests/fixtures/parity_minimal_v1'), repository, { recursive: true });
  const fixture = (...args) => {
    const result = spawnSync('php', [join(project, 'tests/Support/offline_images_browser_fixture.php'), args[0], repository, imageRoot, ...args.slice(1).map(String)], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return result.stdout.trim();
  };
  const pictures = [1, 2, 3].map((number) => fixture('post', number));
  for (const args of [['init'], ['add', '.'], ['commit', '-m', 'Initialize']]) {
    const result = spawnSync('git', ['-C', repository, '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', ...args], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
  }
  const port = await freePort();
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(project, 'public'), join(project, 'public/router.php')], {
    cwd: project,
    env: { ...process.env, FORUM_SITE_ID: 'zenmemes', FORUM_REPOSITORY_ROOT: repository, FORUM_DATABASE_PATH: join(root, 'read.sqlite3'),
      FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'), FORUM_IMAGE_ROOT: imageRoot,
      FORUM_IMAGE_CONTENT_ENABLED: 'true', FORUM_OFFLINE_IMAGES_ENABLED: images ? 'true' : 'false',
      FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_FAST_NAVIGATION_ENABLED: 'false', FORUM_NAV_CACHED_COPY_ENABLED: 'false', FORUM_OWA_INSTANT_LAUNCH_ENABLED: 'false',
      FORUM_APP_VERSION_NOTIFICATION: 'false',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  // The browser reaches the site through a small pass-through server, which lists each pack request.
  // (The built-in PHP server does not log requests that its router answers.)
  const packRequests = [];
  const front = createHttpServer((incoming, outgoing) => {
    if (incoming.url.startsWith('/offline/images/')) packRequests.push(incoming.url);
    const forward = httpRequest({ host: '127.0.0.1', port, path: incoming.url, method: incoming.method, headers: incoming.headers }, (answer) => {
      outgoing.writeHead(answer.statusCode, answer.headers);
      answer.pipe(outgoing);
    });
    forward.on('error', () => { outgoing.writeHead(502); outgoing.end(); });
    incoming.pipe(forward);
  });
  const frontPort = await freePort();
  front.listen(frontPort, '127.0.0.1'); await once(front, 'listening');
  return { base: `http://127.0.0.1:${frontPort}`, server: { kill() { front.close(); server.kill(); } }, fixture, pictures, packRequests };
}

const until = async (check, label, ms = 30000) => {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
};

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const failures = [];
async function check(name, run) {
  try { await run(); console.log(`  ok   ${name}`); }
  catch (error) { failures.push(name); console.log(`  FAIL ${name}: ${String(error.message).split('\n').slice(0, process.env.VERBOSE ? 14 : 1).join('\n')}`); }
}

// What the device holds: image names, its pack and place, and the last failure.
const device = (page) => page.evaluate(async (cacheName) => {
  const images = await caches.open(cacheName);
  const names = [];
  const packs = {};
  for (const request of await images.keys()) {
    const path = new URL(request.url).pathname;
    if (!path.startsWith('/offline/image/')) continue;
    names.push(path.slice('/offline/image/'.length));
    packs[path.slice('/offline/image/'.length)] = (await images.match(request)).headers.get('X-Offline-Pack');
  }
  const state = await images.match('/__offline_images_state__');
  const text = state ? await state.text() : '';
  const error = await caches.match(location.origin + '/__offline_images_error__');
  return { names: names.sort(), packs, pack: Number((/^Pack: (\d+)$/m.exec(text) || [])[1] || 0), place: Number((/^Place: (\d+)$/m.exec(text) || [])[1] || 0), error: error ? await error.text() : null };
}, IMAGES);

// Asks the worker for a full refresh, as Offline Reading's button does, and waits for it.
const refresh = (page) => page.evaluate(() => new Promise((done, fail) => {
  const channel = new MessageChannel();
  const timeout = setTimeout(() => fail(new Error('the refresh did not report completion')), 40000);
  channel.port1.onmessage = (event) => { clearTimeout(timeout); done(event.data && event.data.status); };
  navigator.serviceWorker.controller.postMessage({ type: 'refresh-offline-reader', force: true }, [channel.port2]);
}));

// Opens the site once online, as a first visit does, and waits for the reader, the archive and the images.
async function firstVisit(started, expectImages) {
  const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
  const page = await context.newPage();
  await page.goto(started.base + '/');
  await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/reader/'))), 'reader shell cached', 45000);
  await until(() => page.evaluate(async () => !!(await caches.match(location.origin + '/offline/snapshot.sqlite3'))), 'archive saved', 45000);
  if (expectImages) await until(async () => (await device(page)).names.length >= expectImages, 'images saved', 45000);
  return { context, page };
}

const servers = [];
try {
  const on = await site({ images: true }); servers.push(on.server);
  const { fixture, pictures, packRequests } = on;
  const { page, context } = await firstVisit(on, 3);
  const asked = async (run) => { const before = packRequests.length; await run(); await new Promise((done) => setTimeout(done, 300)); return packRequests.slice(before); };

  await check('a first visit saves every image in the pack, as served images', async () => {
    const held = await device(page);
    assert.deepEqual(held.names, [...pictures].sort());
    assert.equal(held.pack, 1);
    assert.equal(held.place, Number(fixture('state').split(' ')[1]), 'the place is the end of the pack');
    assert.equal(held.error, null);
    const served = await page.evaluate(async (name) => {
      const response = await fetch('/offline/image/' + name);
      const bitmap = await createImageBitmap(await response.blob());
      return { status: response.status, type: response.headers.get('Content-Type'), width: bitmap.width, height: bitmap.height };
    }, pictures[0]);
    assert.deepEqual(served, { status: 200, type: 'image/webp', width: 480, height: 320 });
    const missing = await page.evaluate(async () => (await fetch('/offline/image/' + 'f'.repeat(64))).status);
    assert.equal(missing, 404);
  });

  await check('a refresh with no new image is one request and downloads no image bytes', async () => {
    const before = await device(page);
    const requests = await asked(() => refresh(page));
    assert.deepEqual(requests, ['/offline/images/1.pack?from=' + before.place]);
    assert.deepEqual(await device(page), before);
  });

  let fourth;
  await check('a refresh with one new image is one request for the new part only', async () => {
    const before = await device(page);
    fourth = fixture('add', 4);
    const added = Number(fixture('state').split(' ')[1]) - before.place;
    assert.ok(added > 0 && added < 100000, 'the new part is smaller than 100 KB: ' + added);
    const requests = await asked(() => refresh(page));
    assert.deepEqual(requests, ['/offline/images/1.pack?from=' + before.place]);
    const held = await device(page);
    assert.deepEqual(held.names, [...pictures, fourth].sort());
    assert.equal(held.place, before.place + added);
  });

  await check('a removed image leaves the device at the next refresh', async () => {
    assert.equal(fixture('remove', pictures[1]), 'removed');
    const requests = await asked(() => refresh(page));
    assert.equal(requests.length, 1);
    assert.deepEqual((await device(page)).names, [pictures[0], pictures[2], fourth].sort());
    assert.equal(await page.evaluate(async (name) => (await fetch('/offline/image/' + name)).status, pictures[1]), 404);
  });

  await check('an answer that is cut off in an entry changes nothing, and the next refresh completes it', async () => {
    const before = await device(page);
    const name = 'c'.repeat(64);
    const entry = Buffer.concat([Buffer.from(`Image ${name} webp 1000\n`), Buffer.alloc(1000, 7)]);
    fixture('append', entry.subarray(0, 400).toString('base64'));
    await refresh(page);
    assert.deepEqual(await device(page), before, 'a cut-off entry is not saved and the place does not move');
    fixture('append', entry.subarray(400).toString('base64'));
    await refresh(page);
    const held = await device(page);
    assert.ok(held.names.includes(name));
    assert.equal(held.place, before.place + entry.length);
  });

  await check('a line that is not an entry is named, and that pack is downloaded again', async () => {
    const good = Number(fixture('state').split(' ')[1]);
    const before = await device(page);
    fixture('append', Buffer.from('Junk line\n' + 'x'.repeat(200)).toString('base64'));
    await refresh(page);
    const broken = await device(page);
    assert.match(String(broken.error), /bad entry/);
    assert.deepEqual(broken.names, [], 'the images of that pack are dropped');
    assert.equal(broken.place, 0);
    // Offline Reading names the failure.
    const health = await context.newPage();
    await health.goto(on.base + '/offline/'); await health.waitForLoadState('load');
    const row = (label) => health.locator('[data-role="offline-archive-checks"] tr', { has: health.locator('th', { hasText: label }) });
    await until(() => row('Last image download').count().then((n) => n > 0), 'failure listed', 20000);
    assert.match(await row('Last image download').locator('td').innerText(), /bad entry/);
    assert.match(await row('Saved images').locator('td').innerText(), /^0 images; /);
    await health.close();
    fixture('truncate', good);
    const requests = await asked(() => refresh(page));
    assert.deepEqual(requests, ['/offline/images/1.pack?from=0']);
    const held = await device(page);
    assert.deepEqual(held.names, before.names);
    assert.equal(held.error, null);
    // Offline Reading shows how many images are saved, and no failure.
    const after = await context.newPage();
    await after.goto(on.base + '/offline/'); await after.waitForLoadState('load');
    const saved = after.locator('[data-role="offline-archive-checks"] tr', { has: after.locator('th', { hasText: 'Saved images' }) });
    await until(() => saved.count().then((n) => n > 0), 'saved images listed', 20000);
    assert.match(await saved.locator('td').innerText(), new RegExp('^' + before.names.length + ' images; [0-9.]+ [KM]i?B'));
    assert.equal(await after.locator('[data-role="offline-archive-checks"] tr th', { hasText: 'Last image download' }).count(), 0);
    if (process.env.SCREENSHOTS) await after.screenshot({ path: join(process.env.SCREENSHOTS, 'offline-reading.png'), fullPage: true });
    await after.close();
  });

  let fifth;
  await check('a pack that closed takes two requests, and the device goes on in the next pack', async () => {
    const before = await device(page);
    fixture('filler', 'a', 700000);   // fits in pack 1
    fixture('filler', 'b', 700000);   // does not fit: pack 2 starts
    fifth = fixture('add', 5);
    assert.equal(fixture('state').split(' ')[0], '2');
    const requests = await asked(() => refresh(page));
    assert.deepEqual(requests, ['/offline/images/1.pack?from=' + before.place, '/offline/images/2.pack?from=0']);
    const held = await device(page);
    assert.equal(held.pack, 2);
    assert.equal(held.packs[fifth], '2');
    assert.equal(held.packs[pictures[0]], '1', 'with two packs on the device, the first pack stays');
  });

  await check('when a third pack starts, the images of the first pack leave the device', async () => {
    fixture('filler', 'c', 700000);   // does not fit in pack 2: pack 3 starts
    const sixth = fixture('add', 6);
    const requests = await asked(() => refresh(page));
    assert.equal(requests.length, 2);
    const held = await device(page);
    assert.equal(held.pack, 3);
    assert.ok(!held.names.includes(pictures[0]), 'a pack 1 image is gone');
    assert.ok(held.names.includes(fifth) && held.names.includes(sixth));
    assert.deepEqual([...new Set(Object.values(held.packs))].sort(), ['2', '3']);
  });

  await check('a new device downloads the newest two packs, in two requests', async () => {
    const before = packRequests.length;
    const second = await firstVisit(on, 2);
    await until(async () => (await device(second.page)).pack === 3, 'second device at pack 3', 30000);
    await new Promise((done) => setTimeout(done, 500));
    assert.deepEqual(packRequests.slice(before), ['/offline/images/newest.pack?from=0', '/offline/images/2.pack?from=0']);
    const held = await device(second.page);
    assert.deepEqual([...new Set(Object.values(held.packs))].sort(), ['2', '3']);
    assert.ok(!held.names.includes(pictures[0]));
    await second.context.close();
  });

  await context.close();

  // Reading: a fresh site and device, then no connection.
  const reading = await site({ images: true }); servers.push(reading.server);
  const reader = await firstVisit(reading, 3);
  // One image is taken off the device, as an image older than the newest packs is.
  await reader.page.evaluate(async ([cacheName, name]) => (await caches.open(cacheName)).delete('/offline/image/' + name), [IMAGES, reading.pictures[2]]);
  await reader.context.setOffline(true);
  const openThread = async (number) => {
    await reader.page.goto(reading.base + '/threads/picture-' + number); await reader.page.waitForLoadState('load');
    await until(() => reader.page.locator('[data-offline-reader] .post-card').count().then((n) => n > 0), 'saved thread drawn', 15000);
  };

  await check('offline, a saved thread shows its image at the right shape', async () => {
    await openThread(1);
    const image = reader.page.locator('[data-offline-reader] .post-image img');
    assert.equal(await image.count(), 1);
    await until(() => image.evaluate((node) => node.complete && node.naturalWidth > 0), 'image drawn from the device', 10000);
    const drawn = await image.evaluate((node) => ({ src: node.getAttribute('src'), alt: node.alt, width: node.getAttribute('width'), height: node.getAttribute('height'),
      natural: node.naturalWidth, ratio: Math.round(node.clientWidth / node.clientHeight * 100) / 100, fits: node.clientWidth <= node.parentElement.parentElement.clientWidth }));
    assert.deepEqual(drawn, { src: '/offline/image/' + reading.pictures[0], alt: 'Picture 1', width: '600', height: '400', natural: 480, ratio: 1.5, fits: true });
    const body = await reader.page.locator('[data-offline-reader] .post-card').first().innerText();
    assert.ok(body.includes('Look at picture 1.'));
    assert.ok(!body.includes('Image unavailable offline'));
    assert.equal(await reader.page.locator('[data-offline-reader] .post-image a').count(), 0, 'no link: a tap does nothing');
    if (process.env.SCREENSHOTS) {
      const themeKey = await reader.page.evaluate(() => window.forumBrowserRuntime.themeStorageKey);
      for (const theme of ['gloss', 'glossdark', 'word97']) {
        await reader.page.evaluate(([key, name]) => localStorage.setItem(key, name), [themeKey, theme]);
        await openThread(1);
        await until(() => reader.page.locator('[data-offline-reader] .post-image img').evaluate((node) => node.complete && node.naturalWidth > 0), 'image drawn', 10000);
        await reader.page.screenshot({ path: join(process.env.SCREENSHOTS, `offline-thread-${theme}.png`) });
      }
    }
  });

  await check('offline, an image that is not on the device keeps its text line', async () => {
    await openThread(3);
    assert.equal(await reader.page.locator('[data-offline-reader] .post-image').count(), 0);
    const body = await reader.page.locator('[data-offline-reader] .post-card').first().innerText();
    assert.ok(body.includes('Image unavailable offline — Picture 3'), body);
  });
  const thumbOf = (locator) => locator.evaluate((node) => {
    const link = node.querySelector('.thread-row__thumb'); const image = link && link.querySelector('img');
    return link ? { href: link.getAttribute('href'), src: image.getAttribute('src'), loaded: image.complete && image.naturalWidth > 0,
      square: Math.round(link.getBoundingClientRect().width) === Math.round(link.getBoundingClientRect().height), side: Math.round(link.getBoundingClientRect().width),
      hidden: link.getAttribute('aria-hidden') === 'true' && link.getAttribute('tabindex') === '-1' } : null;
  });

  await check('offline, a Board card whose thread has a saved image shows its thumbnail', async () => {
    await reader.page.goto(reading.base + '/'); await reader.page.waitForLoadState('load');
    await until(() => reader.page.locator('[data-offline-reader] .thread-card').count().then((n) => n > 0), 'board drawn', 15000);
    const card = (number) => reader.page.locator('[data-offline-reader] .thread-card', { has: reader.page.locator(`a[href="/threads/picture-${number}"]`) }).first();
    await until(async () => { const thumb = await thumbOf(card(1)); return !!(thumb && thumb.loaded); }, 'thumbnail drawn from the device', 10000);
    assert.deepEqual(await thumbOf(card(1)), { href: '/threads/picture-1', src: '/offline/image/' + reading.pictures[0], loaded: true, square: true, side: 72, hidden: true });
    assert.equal(await thumbOf(card(3)), null, 'an image that is not on the device gives no thumbnail');
    const plain = reader.page.locator('[data-offline-reader] .thread-card', { has: reader.page.locator('a[href="/threads/root-001"]') }).first();
    assert.equal(await thumbOf(plain), null, 'a thread with no image has no thumbnail');
    assert.equal(await card(1).evaluate((node) => node.getBoundingClientRect().height >= node.querySelector('.thread-row__thumb').getBoundingClientRect().height), true, 'the card holds its thumbnail');
    if (process.env.SCREENSHOTS) {
      const themeKey = await reader.page.evaluate(() => window.forumBrowserRuntime.themeStorageKey);
      for (const theme of ['gloss', 'glossdark', 'word97']) {
        await reader.page.evaluate(([key, name]) => localStorage.setItem(key, name), [themeKey, theme]);
        await reader.page.goto(reading.base + '/'); await reader.page.waitForLoadState('load');
        await until(async () => { const thumb = await thumbOf(card(1)); return !!(thumb && thumb.loaded); }, 'thumbnail drawn', 10000);
        await card(2).scrollIntoViewIfNeeded();
        await reader.page.screenshot({ path: join(process.env.SCREENSHOTS, `offline-board-${theme}.png`) });
      }
      await reader.page.evaluate(([key]) => localStorage.setItem(key, 'gloss'), [themeKey]);
    }
  });

  await check('offline, a Recent row whose post has a saved image shows its thumbnail', async () => {
    await reader.page.goto(reading.base + '/recent/'); await reader.page.waitForLoadState('load');
    await until(() => reader.page.locator('.thread-rows > article.recent-entry').count().then((n) => n > 0), 'rows drawn', 15000);
    const row = (number) => reader.page.locator(`.thread-rows > article.recent-entry[data-post-id="picture-${number}"]`);
    await until(async () => { const thumb = await thumbOf(row(1)); return !!(thumb && thumb.loaded); }, 'thumbnail drawn from the device', 10000);
    const thumb = await thumbOf(row(1));
    assert.deepEqual([thumb.src, thumb.square, thumb.hidden], ['/offline/image/' + reading.pictures[0], true, true]);
    assert.equal(await row(1).evaluate((node) => node.classList.contains('thread-row--thumb')), true);
    assert.equal(await thumbOf(row(3)), null);
    assert.equal(await row(3).evaluate((node) => node.classList.contains('thread-row--thumb')), false);
    if (process.env.SCREENSHOTS) await reader.page.screenshot({ path: join(process.env.SCREENSHOTS, 'offline-recent-gloss.png') });
  });
  await reader.context.close();

  // The flag off: no pack request and nothing saved.
  const off = await site({ images: false }); servers.push(off.server);
  const visit = await firstVisit(off, 0);
  await check('with the flag off there is no pack request and no saved image', async () => {
    await refresh(visit.page);
    assert.deepEqual(off.packRequests, []);
    assert.deepEqual((await device(visit.page)).names, []);
    assert.equal(await visit.page.evaluate(async () => (await fetch('/offline/images/newest.pack')).status), 404);
  });
  await visit.context.close();
} finally {
  await browser.close();
  for (const server of servers) server.kill();
}
if (failures.length) { console.log(`\n${failures.length} failed`); process.exit(1); }
console.log('\nall passed');
