// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/layer_switch.mjs
// Layered interface: the π works with and without scripts. The item page starts in the basic view
// (top section hidden, Back to thread shown); the π, by mouse and by keyboard, turns advanced on
// and off again, and is lit while advanced is on.
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'layer-switch-'));
const env = { ...process.env, LAYER_SWITCH_BROWSER_ROOT: root, FORUM_INSTANCE_CONFIG_FILE: join(root, 'unused.php') };
const fixture = spawnSync('php', [join(project, 'tests/Support/layer_switch_browser_fixture.php'), root], { cwd: project, env, encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { reply } = JSON.parse(fixture.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/layer_switch_browser_router.php')], { cwd: project, env });
// Drain the PHP server's pipes: a full stderr buffer otherwise blocks later HTTP requests.
let serverOutput = '';
server.stdout.on('data', chunk => { serverOutput = (serverOutput + chunk).slice(-8000); });
server.stderr.on('data', chunk => { serverOutput = (serverOutput + chunk).slice(-8000); });
let browser;
try {
  for (let i = 0; i < 100; i++) { try { if ((await fetch(base + '/api/version')).ok) break; } catch {} await new Promise(r => setTimeout(r, 50)); }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  for (const javaScriptEnabled of [false, true]) {
    const label = javaScriptEnabled ? 'with scripts' : 'without scripts';
    const page = await (await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } })).newPage();
    const itemUrl = `${base}/posts/${reply}`;
    await page.goto(itemUrl);
    const top = page.locator('article.card.layer-advanced').first();
    const pi = page.locator('.layer-pi');
    assert.equal(await top.isVisible(), false, `${label}: top section hidden in the basic view`);
    assert.equal(await page.getByText('Back to thread').isVisible(), true, `${label}: Back to thread shown`);
    const box = await pi.boundingBox();
    assert.ok(box && box.width >= 44 && box.height >= 44, `${label}: π tap target is at least 44px`);
    assert.notEqual(await pi.evaluate(el => getComputedStyle(el).opacity), '1', `${label}: π dim in basic`);

    await pi.click();
    await page.waitForURL(itemUrl);
    await top.waitFor({ state: 'visible', timeout: 2000 }).catch(() => {});
    assert.equal(await top.isVisible(), true, `${label}: top section shown after the π`);
    await page.mouse.move(0, 0);
    assert.equal(await pi.evaluate(el => getComputedStyle(el).opacity), '1', `${label}: π lit in advanced`);

    let focused = false;
    for (let i = 0; i < 120 && !focused; i++) {
      await page.keyboard.press('Tab');
      focused = await page.evaluate(() => document.activeElement?.classList.contains('layer-pi') ?? false);
    }
    assert.ok(focused, `${label}: π reachable by keyboard`);
    await page.keyboard.press('Enter');
    await page.waitForURL(itemUrl);
    await top.waitFor({ state: 'hidden', timeout: 2000 }).catch(() => {});
    assert.equal(await top.isVisible(), false, `${label}: back to basic after the second π`);
    console.log(`ok ${label}`);
  }

  // Stage 4, with scripts: the π switches without a page load, other tabs follow within a second,
  // and on load the newer copy (cookie or localStorage) wins.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const itemUrl = `${base}/posts/${reply}`;
    const a = await context.newPage();
    const b = await context.newPage();
    await a.goto(itemUrl);
    await b.goto(itemUrl);
    const key = await a.locator('.layer-pi').getAttribute('data-layer-storage-key');
    await a.evaluate(() => { window.__sameDocument = true; });
    await a.locator('.layer-pi').click();
    await a.locator('article.card.layer-advanced').first().waitFor({ state: 'visible', timeout: 2000 });
    assert.equal(await a.evaluate(() => window.__sameDocument === true), true, 'π switched without a page load');
    const stored = await a.evaluate(k => localStorage.getItem(k), key);
    assert.match(stored, /^1\.1\.\d+$/, 'localStorage holds the new setting');
    const started = Date.now();
    await b.locator('article.card.layer-advanced').first().waitFor({ state: 'visible', timeout: 1000 });
    console.log(`ok other tab followed in ${Date.now() - started} ms`);

    // localStorage newer than the cookie (as after the cookie was cleared): the page follows localStorage.
    await context.clearCookies();
    await a.evaluate(k => localStorage.setItem(k, '1.1.' + Date.now()), key);
    await a.reload();
    await a.locator('article.card.layer-advanced').first().waitFor({ state: 'visible', timeout: 2000 });
    const cookies = await context.cookies(base);
    assert.match(cookies.find(c => c.name === 'layer-hint')?.value ?? '', /^1\.1\.\d+$/, 'cookie rewritten from localStorage');

    // Cookie newer (as after iPhone Safari cleared localStorage): localStorage is rewritten from the cookie.
    await a.evaluate(k => localStorage.removeItem(k), key);
    await context.addCookies([{ name: 'layer-hint', value: '1.0.' + Date.now(), url: base }]);
    await a.reload();
    assert.equal(await a.locator('article.card.layer-advanced').first().isVisible(), false, 'cookie setting (basic) applied');
    assert.match(await a.evaluate(k => localStorage.getItem(k), key) ?? '', /^1\.0\.\d+$/, 'localStorage rewritten from the cookie');
    console.log('ok newer copy wins on load');
    await context.close();
  }

  // Stage 6, Ilya's iPhone case: Safari cleared localStorage after a week away, but the cookie still
  // says advanced. The page must start in advanced (before any click) and write localStorage back.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 390, height: 844 } });
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + (Date.now() - 8 * 86400000), url: base }]);
    const page = await context.newPage();
    await page.goto(`${base}/posts/${reply}`);
    const key = await page.locator('.layer-pi').getAttribute('data-layer-storage-key');
    assert.equal(await page.evaluate(k => localStorage.getItem(k), key), '1.1.' + (await context.cookies(base)).find(c => c.name === 'layer-hint').value.split('.')[2], 'localStorage rewritten from the surviving cookie');
    assert.equal(await page.locator('article.card.layer-advanced').first().isVisible(), true, 'starts in advanced from the cookie alone');
    assert.equal(await page.locator('.layer-pi').evaluate(el => getComputedStyle(el).opacity), '1', 'π lit from the first paint');
    await page.reload();
    assert.equal(await page.locator('article.card.layer-advanced').first().isVisible(), true, 'still advanced after a reload');
    console.log('ok iPhone replay: cookie survives, localStorage cleared');
    await context.close();
  }

  // Stage 5: the beginner shortcuts show by default; ✕ hides them and leaves advanced as it was.
  for (const javaScriptEnabled of [false, true]) {
    const label = javaScriptEnabled ? 'with scripts' : 'without scripts';
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } });
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
    const page = await context.newPage();
    const boardUrl = `${base}/threads/`;
    await page.goto(boardUrl);
    const shortcuts = page.locator('.layer-shortcuts');
    assert.equal(await shortcuts.isVisible(), true, `${label}: shortcuts shown while beginner is on`);
    const dismiss = shortcuts.locator('.layer-dismiss');
    const box = await dismiss.boundingBox();
    assert.ok(box && box.width >= 44 && box.height >= 44, `${label}: ✕ tap target is at least 44px`);
    await dismiss.click();
    await page.waitForURL(boardUrl);
    await shortcuts.waitFor({ state: 'hidden', timeout: 2000 }).catch(() => {});
    assert.equal(await shortcuts.isVisible(), false, `${label}: shortcuts hidden after ✕`);
    const cookie = (await context.cookies(base)).find(c => c.name === 'layer-hint')?.value ?? '';
    assert.match(cookie, /^0\.1\.\d+$/, `${label}: ✕ turned beginner off and left advanced on`);
    assert.equal(await page.locator('.board-toolbar, .board-controls-nav').first().isVisible(), true, `${label}: advanced controls still shown`);
    console.log(`ok ✕ ${label}`);
    await context.close();
  }
  // Remembered advanced mode is applied while the real page is parsed, before deferred code.
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
    await context.addInitScript(() => {
      window.layerFrames = [];
      function sample() {
        const nodes = [...document.querySelectorAll('details[data-layer-expand]')];
        if (nodes.length) window.layerFrames.push(nodes.every(n => n.open));
        requestAnimationFrame(sample);
      }
      requestAnimationFrame(sample);
    });
    const page = await context.newPage();
    await page.route('**/assets/layer_switch.js*', async route => {
      await new Promise(r => setTimeout(r, 250)); await route.continue();
    });
    await page.goto(`${base}/posts/${reply}`);
    assert.equal(await page.locator('#records').evaluate(n => n.open), true);
    assert.ok(await page.evaluate(() => layerFrames.length && layerFrames.every(Boolean)), 'no sampled closed frame');
    await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend',
      '<details data-layer-expand id="outer"><summary>Outer</summary><details data-layer-expand id="inner"><summary>Inner</summary>Evidence</details><details id="secret"><summary>Secret</summary>Deliberate reveal</details></details>'));
    await page.waitForFunction(() => document.querySelector('#inner').open);
    assert.equal(await page.locator('#secret').evaluate(n => n.open), false);
    await page.locator('#outer > summary').click();
    assert.equal(await page.locator('#outer').evaluate(n => n.open), false);
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !window.forumLayer.advanced);
    assert.equal(await page.locator('#outer').evaluate(n => n.open), false, 'manual close preserved off');
    assert.equal(await page.locator('#inner').evaluate(n => n.open), false, 'automatic child opening reversed');
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => window.forumLayer.advanced && document.querySelector('#outer').open);
    assert.equal(await page.locator('#inner').evaluate(n => n.open), true, 'reactivation reopens nested details');
    await page.locator('#outer > summary').click();
    await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'unrelated' })));
    assert.equal(await page.locator('#outer').evaluate(n => n.open), false, 'unrelated storage leaves manual choice');
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !window.forumLayer.advanced);
    await page.locator('#outer > summary').click();
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => window.forumLayer.advanced);
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !window.forumLayer.advanced);
    assert.equal(await page.locator('#outer').evaluate(n => n.open), true, 'manual opening before activation restored');
    console.log('ok initial/nested/inserted expansion; manual close/open restoration; reactivation; exclusions');
    await context.close();
  }
  // A failed replacement keeps the working sheet, allows retry, and reports the real step.
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.goto(`${base}/posts/${reply}`);
    await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend', '<p>Long page content.</p>'.repeat(80)));
    await page.route('**/layer.css?*', route => route.abort('failed'));
    await page.locator('.layer-pi').click();
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#layer-stylesheet').count(), 1, 'working sheet retains its ID');
    const failureBox = await page.locator('[data-layer-failure]').boundingBox();
    assert.ok(failureBox.y >= 0 && failureBox.y + failureBox.height <= page.viewportSize().height, 'recovery stays in view on a long page');
    assert.equal(await page.evaluate(() => forumLayer.advanced), false, 'failed switch keeps basic applied');
    assert.equal(await page.locator('[data-layer-failure] details').evaluate(n => n.open), false);
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /Step: layer stylesheet/);
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /Version:/);
    assert.doesNotMatch(await page.locator('[data-layer-error-text]').textContent(), /layer-hint=|forum_pki_private_key/);
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /StylesheetError/);
    // The details name what the error event hides: URL, page, time, version, trigger and a probe.
    await page.waitForFunction(() => !/Probe: checking/.test(document.querySelector('[data-layer-error-text]').textContent));
    const details = await page.locator('[data-layer-error-text]').textContent();
    assert.match(details, /^Stylesheet: http:\/\/127\.0\.0\.1:\d+\/layer\.css\?t=\d+$/m);
    assert.match(details, new RegExp(`^Page: /posts/${reply}$`, 'm'));
    assert.match(details, /^Time: \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/m);
    assert.match(details, /^Version: (?!unavailable).+$/m, 'version filled without the notification flag');
    assert.match(details, /^Trigger: this tab's switch$/m);
    assert.match(details, /^Previous view: beginner on, advanced off$/m);
    assert.match(details, /^Requested view: beginner on, advanced on$/m);
    assert.match(details, /^Timing: /m);
    assert.match(details, /^Probe: TypeError: /m, 'probe reports the network failure');
    assert.match(details, /^Service worker: none$/m);
    assert.match(details, /^Online \(browser says\): true$/m);
    await page.locator('[data-layer-failure] summary').click();
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', { configurable: true,
      value: { writeText: () => Promise.reject(new Error('Permission denied')) } }));
    await page.locator('[data-layer-copy]').click();
    await page.locator('[data-layer-copy-status]').waitFor({ state: 'visible' });
    assert.match(await page.locator('[data-layer-copy-status]').textContent(), /Select the details and copy them/);

    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await page.waitForFunction(() => forumLayer.advanced);
    assert.equal(await page.locator('[data-layer-failure]').isVisible(), false, 'retry recovers');
    // A server answering with an HTML 404: the probe surfaces the status and type.
    await page.route('**/layer.css?*', route => route.fulfill({ status: 404, contentType: 'text/html', body: '<p>Not here</p>' }));
    await page.locator('.layer-pi').click();
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    await page.waitForFunction(() => /Probe: HTTP/.test(document.querySelector('[data-layer-error-text]').textContent));
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /^Probe: HTTP 404\b.*Content-Type text\/html$/m);
    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await page.waitForFunction(() => !forumLayer.advanced);
    assert.equal(await page.locator('[data-layer-failure]').isVisible(), false, 'retry after 404 recovers');
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => forumLayer.advanced);
    // A stalled request also ends with a named timeout, then can retry.
    await page.route('**/layer.css?*', async route => {
      await new Promise(r => setTimeout(r, 10500));
      await route.abort().catch(() => {});
    });
    await page.locator('.layer-pi').click();
    await page.locator('[data-layer-failure]').waitFor({ state: 'visible', timeout: 12000 });
    assert.match(await page.locator('[data-layer-error-text]').textContent(), /Timeout: No answer after 10 s/);
    assert.equal(await page.evaluate(() => forumLayer.advanced), true, 'timeout keeps working advanced view');
    await page.unroute('**/layer.css?*');
    await page.locator('[data-layer-retry]').click();
    await page.waitForFunction(() => !forumLayer.advanced);
    await page.locator('.layer-pi').click(); await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !forumLayer.advanced);
    assert.equal(await page.locator('#layer-stylesheet').count(), 1);
    await context.close();
    const initialContext = await browser.newContext({ serviceWorkers: 'block' });
    const initialPage = await initialContext.newPage();
    await initialPage.route('**/layer.css', route => route.abort('failed'));
    await initialPage.goto(`${base}/posts/${reply}`);
    await initialPage.locator('[data-layer-failure]').waitFor({ state: 'visible' });
    assert.equal(await initialPage.locator('#layer-fallback').count(), 1, 'initial error gets canonical basic rules');
    const initialDetails = await initialPage.locator('[data-layer-error-text]').textContent();
    assert.match(initialDetails, /^Trigger: page load$/m);
    assert.match(initialDetails, /^Previous view: none$/m);
    assert.match(initialDetails, /^Stylesheet: http:\/\/127\.0\.0\.1:\d+\/layer\.css$/m);
    await initialPage.locator('[data-layer-retry]').click();
    await initialPage.locator('[data-layer-failure]').waitFor({ state: 'hidden' });
    assert.equal(await initialPage.locator('#layer-stylesheet').count(), 1, 'initial failure recovered');
    // A newer choice in another tab must survive a stale local request failure.
    const owner = await initialContext.newPage();
    await owner.goto(`${base}/posts/${reply}`);
    await owner.route('**/layer.css?*', async route => {
      await new Promise(r => setTimeout(r, 300)); await route.abort().catch(() => {});
    });
    await owner.locator('.layer-pi').click();
    await initialPage.locator('.layer-pi').click();
    await initialPage.waitForFunction(() => !forumLayer.advanced);
    await owner.waitForTimeout(500);
    assert.match((await initialContext.cookies(base)).find(c => c.name === 'layer-hint').value, /^1\.0\./,
      'stale request must not roll back the other tab choice');
    console.log('ok stylesheet error/timeout/initial failure/rapid switches, denied copy, competing tab and retry');
    await initialContext.close();
  }
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/gallery/`);
    const info = page.locator('.gallery-tile__meta').first();
    assert.equal(await info.isVisible(), false);
    await page.locator('.layer-pi').click();
    await info.waitFor({ state: 'visible' });
    assert.match(await info.textContent(), /960 × 480/);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await page.goto(`${base}/tracks/`);
    assert.equal(await page.locator('.music-source').first().isVisible(), true);
    assert.equal(await page.locator('.music-page a[href="https://www.youtube.com/watch?v=GQLciY_ityU"]').count(), 1, 'original URL appears once');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    console.log('ok Gallery/Music advanced metadata through ordinary pages');
    await context.close();
  }
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/calendar`);
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => document.querySelector('.calendar').classList.contains('calendar--titles'));
    assert.equal(await page.locator('[data-calendar-subscribe]').evaluate(n => n.open), true);
    await page.locator('.calendar-day__entries').filter({ hasText: 'Club cypher' }).first().waitFor({ state: 'visible' });
    assert.equal(await page.locator('[data-calendar-titles]').isVisible(), false, 'no conflicting title control');
    assert.equal(await page.evaluate(() => localStorage.getItem('calendar-titles')), null, 'pi does not write title preference');
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !document.querySelector('.calendar').classList.contains('calendar--titles'));
    await page.locator('[data-calendar-titles]').click();
    assert.equal(await page.evaluate(() => localStorage.getItem('calendar-titles')), 'on');
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => forumLayer.advanced);
    await page.locator('.layer-pi').click();
    await page.waitForFunction(() => !forumLayer.advanced);
    assert.equal(await page.locator('.calendar').evaluate(n => n.classList.contains('calendar--titles')), true, 'existing preference survives');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    console.log('ok Calendar titles/Subscribe and independent preference');
    await context.close();
  }
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/users/`);
    assert.equal(await page.locator('.crew-identities').first().isVisible(), false);
    await page.locator('.layer-pi').click();
    await page.locator('.crew-identities').first().waitFor({ state: 'visible' });
    assert.equal(await page.locator('[data-user-name="club member"] .crew-identities a').count(), 2, 'multiple approved identities; pending excluded');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await page.locator('[data-users-search]').fill('unmatched');
    assert.equal(await page.locator('.crew-identities').first().isVisible(), false, 'search hides the whole row');
    console.log('ok Crew multiple public identities/search/phone overflow');
    await context.close();
  }
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/about/`);
    const extra = page.locator('[data-about-section=advanced]');
    assert.equal(await extra.isVisible(), false);
    await page.locator('.layer-pi').click();
    await extra.waitFor({ state: 'visible' });
    const links = await extra.locator('a').evaluateAll(nodes => nodes.map(n => n.getAttribute('href')));
    for (const path of links) {
      const response = await context.request.get(base + path);
      assert.ok(response.ok(), `${path} is an available entry point (${response.status()})`);
    }
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    console.log('ok About useful links and their ordinary destinations');
    await context.close();
  }
  {
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled: false, viewport: { width: 375, height: 667 } });
    await context.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
    const page = await context.newPage();
    for (const path of ['/gallery/', '/tracks/', '/calendar', '/users/', '/about/']) {
      await page.goto(base + path);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `no-script ${path} overflow`);
    }
    await page.goto(`${base}/posts/${reply}`);
    assert.equal(await page.locator('#records').evaluate(n => n.open), false, 'no-script details remain deliberate');
    await page.locator('#records > summary').click();
    assert.equal(await page.locator('#records').evaluate(n => n.open), true, 'native disclosure still works');
    await context.close();
    const blocked = await browser.newContext({ serviceWorkers: 'block' });
    await blocked.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
    await blocked.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Storage blocked', 'SecurityError'); } }));
    const blockedPage = await blocked.newPage(); await blockedPage.goto(`${base}/posts/${reply}`);
    assert.equal(await blockedPage.locator('#records').evaluate(n => n.open), true, 'cookie works with blocked storage');
    await blockedPage.locator('.layer-pi').click(); await blockedPage.waitForFunction(() => !forumLayer.advanced);
    await blocked.close();
    const draftContext = await browser.newContext({ serviceWorkers: 'block' });
    const draftPage = await draftContext.newPage(); await draftPage.goto(`${base}/tracks/`);
    const draft = draftPage.locator('textarea[name=body]').first();
    await draft.fill('Keep this draft while changing views');
    await draftPage.locator('.layer-pi').click(); await draftPage.waitForFunction(() => forumLayer.advanced);
    assert.equal(await draft.inputValue(), 'Keep this draft while changing views');
    await draftPage.locator('.layer-pi').click(); await draftPage.waitForFunction(() => !forumLayer.advanced);
    assert.equal(await draft.inputValue(), 'Keep this draft while changing views');
    await draftContext.close();
    console.log('ok no-script public pages/native disclosure, blocked storage, and ordinary draft retention');
  }
  if (process.env.PI_THEME_MATRIX === '1') {
    let checked = 0;
    const inheritedOverflow = [];
    for (const width of [375, 1280]) {
      const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width, height: 900 } });
      await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
      await context.addCookies([{ name: 'layer-hint', value: '1.1.' + Date.now(), url: base }]);
      const page = await context.newPage();
      await page.goto(`${base}/about/`);
      const themes = await page.locator('[data-theme-option]').evaluateAll(nodes => [...new Set([...nodes.map(n => n.dataset.themeOption), 'zalgo', 'vaporgeist'])]);
      for (const theme of themes) {
        await page.evaluate(theme => localStorage.setItem(forumBrowserRuntime.themeStorageKey, theme), theme);
        for (const path of (process.env.PI_THEME_PAGES ? process.env.PI_THEME_PAGES.split(',') : ['/gallery/', '/tracks/', '/calendar', '/users/', '/about/', '/threads/', `/threads/thread-layer-01`, `/posts/${reply}`])) {
          await page.goto(base + path);
          const geometry = await page.evaluate(() => {
            const pi = document.querySelector('.layer-pi'); const style = getComputedStyle(pi); const box = pi.getBoundingClientRect();
            return { overflow: document.documentElement.scrollWidth > innerWidth + 1,
              color: style.color, background: style.backgroundColor, width: box.width, height: box.height };
          });
          assert.ok(geometry.width >= 44 && geometry.height >= 44, `${theme} ${width} π target`);
          assert.notEqual(geometry.color, geometry.background, `${theme} ${width} π ink`);
          if (path === '/users/' || path === '/tracks/') {
            const readable = await page.locator('.thread-row').evaluateAll(rows => rows.every(row => {
              const title = row.querySelector('.thread-row__title');
              return !title || title.getBoundingClientRect().width >= row.getBoundingClientRect().width * 0.55;
            }));
            assert.ok(readable, `${theme} ${width} ${path}: names/titles must not be squeezed by metadata`);
          }
          if (geometry.overflow) {
            await page.setExtraHTTPHeaders({ 'X-Layer-Test-Off': '1' });
            await page.goto(base + path);
            const baseline = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
            await page.setExtraHTTPHeaders({});
            assert.ok(baseline, `${theme} ${width} ${path}: new page overflow`);
            inheritedOverflow.push(`${theme}/${width}${path}`);
          }
          if (['underground', 'undergrounddark', 'light'].includes(theme) && ['/gallery/', '/tracks/', '/calendar', '/users/', '/about/'].includes(path)) {
            await page.screenshot({ path: `/tmp/pi-${theme}-${width}-${path.replaceAll('/', '')}.png`, fullPage: true });
          }
          checked++;
        }
        // Check the unlit state in every offered theme too, through the actual switch.
        await page.goto(`${base}/about/`);
        await page.locator('.layer-pi').click();
        await page.waitForFunction(() => !forumLayer.advanced);
        const ink = await page.locator('.layer-pi').evaluate(n => { const s=getComputedStyle(n); return [s.color,s.backgroundColor]; });
        assert.notEqual(ink[0], ink[1], `${theme} ${width} unlit π ink`);
        await page.locator('.layer-pi').click();
        await page.waitForFunction(() => forumLayer.advanced);
      }
      console.log(`ok ${width}px theme matrix: ${themes.join(', ')}`);
      await context.close();
    }
    console.log(`ok ${checked} theme/page/viewport renders; inherited overflow: ${inheritedOverflow.join(', ') || 'none'}`);
    // Verify a shared consumer and flag-off markup through ordinary server entry.
    const other = await browser.newContext({ extraHTTPHeaders: { 'X-Layer-Test-Site': 'zenmemes' }, serviceWorkers: 'block' });
    const otherPage = await other.newPage(); await otherPage.goto(`${base}/about/`);
    assert.equal(await otherPage.locator('[data-about-section=advanced]').count(), 0);
    await otherPage.goto(`${base}/posts/${reply}`); await otherPage.locator('.layer-pi').click();
    await otherPage.waitForFunction(() => document.querySelector('#records').open);
    await other.close();
    const off = await browser.newContext({ extraHTTPHeaders: { 'X-Layer-Test-Off': '1' }, serviceWorkers: 'block' });
    const offPage = await off.newPage(); await offPage.goto(`${base}/about/`);
    assert.equal(await offPage.locator('.layer-pi, [data-about-section=advanced], [data-layer-expand]').count(), 0);
    await off.close();
    console.log('ok enabled shared profile and flag-off server entry');
  }
} catch (error) {
  process.stderr.write(serverOutput);
  throw error;
} finally {
  await browser?.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
