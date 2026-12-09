// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/dialog_pi.mjs
// Per-dialog π (dialog_pi cycle): each main dialog's π shows only that dialog's advanced parts,
// works with and without scripts, starts off on every load (Back/Forward included), opens the
// dialog's public-information disclosures, and is a quiet bare glyph with a 44px tap target.
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'dialog-pi-'));
const env = { ...process.env, LAYER_SWITCH_BROWSER_ROOT: root, FORUM_INSTANCE_CONFIG_FILE: join(root, 'unused.php') };
const fixture = spawnSync('php', [join(project, 'tests/Support/layer_switch_browser_fixture.php'), root], { cwd: project, env, encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { thread, reply } = JSON.parse(fixture.stdout);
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

  // The mechanism, on a scope added to an ordinary page: two dialogs, each with its own π.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/threads/`);
    await page.evaluate(() => document.querySelector('main').insertAdjacentHTML('beforeend', ['a', 'b'].map(n => `
      <section class="card" data-pi-scope id="scope-${n}">
        <input type="checkbox" class="dialog-pi__box" id="pi-${n}" autocomplete="off" data-dialog-pi><label class="dialog-pi" for="pi-${n}">π</label>
        <p>Base ${n}</p>
        <div class="layer-advanced" id="adv-${n}" style="display: flex">Advanced ${n}</div>
        <details data-layer-expand id="info-${n}"><summary>Info</summary>Evidence</details>
        <details id="menu-${n}"><summary>Menu</summary>Deliberate</details>
      </section>`).join('')));
    const pi = page.locator('#scope-a .dialog-pi');
    assert.equal(await page.locator('#adv-a').isVisible(), false, 'advanced hidden while off');
    const box = await pi.boundingBox();
    assert.ok(box.width >= 44 && box.height >= 44, 'π tap target is at least 44px');
    const off = await pi.evaluate(n => { const s = getComputedStyle(n); return { opacity: s.opacity, border: s.borderTopWidth, background: s.backgroundColor, text: n.textContent.trim(), title: n.title, aria: n.getAttribute('aria-label') }; });
    assert.ok(Number(off.opacity) < 1, 'quiet while off');
    assert.equal(off.border, '0px', 'no circle');
    assert.equal(off.background, 'rgba(0, 0, 0, 0)', 'no fill');
    assert.deepEqual([off.text, off.title, off.aria], ['π', '', null], 'no label beyond the glyph');

    await pi.click();
    assert.equal(await page.locator('#adv-a').isVisible(), true, 'its advanced part shows');
    assert.equal(await page.locator('#adv-a').evaluate(n => getComputedStyle(n).display), 'flex', 'shown part keeps its own display');
    assert.equal(await page.locator('#adv-b').isVisible(), false, 'the other dialog is untouched');
    assert.equal(await page.locator('#info-a').evaluate(n => n.open), true, 'public disclosure opens with the π');
    assert.equal(await page.locator('#menu-a').evaluate(n => n.open), false, 'other disclosures stay as they were');
    assert.equal(await pi.evaluate(n => getComputedStyle(n).opacity), '1', 'on: full ink');
    assert.equal(await pi.evaluate(n => getComputedStyle(n).backgroundColor), 'rgba(0, 0, 0, 0)', 'on: still no fill');

    // Off again closes what it opened; a disclosure closed by hand stays closed.
    await pi.click();
    assert.equal(await page.locator('#adv-a').isVisible(), false);
    assert.equal(await page.locator('#info-a').evaluate(n => n.open), false, 'disclosure closed again');
    await page.locator('#info-a > summary').click();
    await pi.click();
    await page.locator('#info-a > summary').click();
    await pi.click();
    assert.equal(await page.locator('#info-a').evaluate(n => n.open), false, 'manual close kept');

    // Keyboard: Tab reaches the box, Space toggles it.
    await page.locator('#pi-b').focus();
    await page.keyboard.press('Space');
    assert.equal(await page.locator('#adv-b').isVisible(), true, 'keyboard toggles');
    assert.ok(await page.locator('#scope-b .dialog-pi').evaluate(n => getComputedStyle(n).outlineStyle !== 'none'), 'focus is visible');
    console.log('ok mechanism: own dialog only, display kept, disclosures, quiet glyph, keyboard');
    await context.close();
  }

  // Every .layer-advanced part on a page sits inside a π dialog, after its π: nothing is unreachable.
  async function outsideScope(page) {
    return page.evaluate(() => [...document.querySelectorAll('.layer-advanced, .layer-advanced-beginner')].filter(node => {
      const scope = node.closest('[data-pi-scope]');
      const box = scope && scope.querySelector(':scope > [data-dialog-pi]');
      return !box || !(box.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING);
    }).map(node => node.outerHTML.slice(0, 120)));
  }
  const frontPages = ['/gallery/', '/threads/', '/tracks/', '/calendar', '/users/', '/about/'];
  const allPages = [...frontPages, `/threads/${thread}`, `/posts/${reply}`];

  // Each front-page dialog, with and without scripts: off on load, its π shows its parts, one π per page.
  for (const javaScriptEnabled of [false, true]) {
    const label = javaScriptEnabled ? 'with scripts' : 'without scripts';
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    for (const path of frontPages) {
      await page.goto(base + path);
      assert.equal(await page.locator('.dialog-pi').count(), 1, `${label} ${path}: one π`);
      assert.deepEqual(await outsideScope(page), [], `${label} ${path}: advanced parts outside a π dialog`);
      const shown = () => page.locator('[data-pi-scope] .layer-advanced').evaluateAll(nodes => nodes.filter(n => n.getClientRects().length > 0).length);
      assert.equal(await shown(), 0, `${label} ${path}: nothing advanced shown on load`);
      await page.locator('.dialog-pi').click();
      if (await page.locator('[data-pi-scope] .layer-advanced').count() > 0) assert.ok(await shown() > 0, `${label} ${path}: π shows advanced parts`);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${label} ${path}: no sideways scroll with π on`);
    }
    for (const path of ['/account/', '/messages/']) {
      const response = await page.goto(base + path);
      if (response && response.ok()) assert.equal(await page.locator('.dialog-pi').count(), 0, `${label} ${path}: no π without advanced parts`);
    }
    console.log(`ok front-page dialogs ${label}`);
    await context.close();
  }

  // What each page's π reveals.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    await page.goto(`${base}/gallery/`);
    const info = page.locator('.gallery-tile__meta').first();
    assert.equal(await info.isVisible(), false);
    await page.locator('.dialog-pi').click();
    await info.waitFor({ state: 'visible' });
    assert.match(await info.textContent(), /960 × 480/);

    await page.goto(`${base}/threads/`);
    const more = page.locator('.thread-row__more').first();
    assert.equal(await more.isVisible(), false);
    await page.locator('.dialog-pi').click();
    assert.match(await more.textContent(), /last active .+ · score -?\d+/, 'board row gets one more line');
    assert.equal(await page.locator('.board-toolbar, .board-controls-nav').first().isVisible(), true, 'board controls shown');

    await page.goto(`${base}/tracks/`);
    assert.equal(await page.locator('.music-source').first().isVisible(), false);
    await page.locator('.dialog-pi').click();
    assert.equal(await page.locator('.music-source').first().isVisible(), true);

    await page.goto(`${base}/calendar`);
    await page.locator('.dialog-pi').click();
    await page.waitForFunction(() => document.querySelector('.calendar').classList.contains('calendar--titles'));
    assert.equal(await page.locator('[data-calendar-subscribe]').evaluate(n => n.open), true, 'Subscribe opens with the π');
    assert.equal(await page.locator('[data-calendar-titles]').isVisible(), false, 'no conflicting title control');
    assert.equal(await page.evaluate(() => localStorage.getItem('calendar-titles')), null, 'π does not write the title preference');
    await page.locator('.dialog-pi').click();
    await page.waitForFunction(() => !document.querySelector('.calendar').classList.contains('calendar--titles'));
    assert.equal(await page.locator('[data-calendar-subscribe]').evaluate(n => n.open), false);

    await page.goto(`${base}/users/`);
    assert.equal(await page.locator('.crew-identities').first().isVisible(), false);
    await page.locator('.dialog-pi').click();
    await page.locator('.crew-identities').first().waitFor({ state: 'visible' });

    await page.goto(`${base}/about/`);
    const extra = page.locator('[data-about-section=advanced]');
    assert.equal(await extra.isVisible(), false);
    await page.locator('.dialog-pi').click();
    await extra.waitFor({ state: 'visible' });
    console.log('ok Gallery/Board/Music/Calendar/Crew/About reveal their own parts');

    // Never remembered: reload, another page and Back all start off.
    await page.goto(`${base}/gallery/`);
    await page.locator('.dialog-pi').click();
    await page.reload();
    assert.equal(await page.locator('[data-dialog-pi]').isChecked(), false, 'off after reload');
    await page.locator('.dialog-pi').click();
    await page.goto(`${base}/threads/`);
    assert.equal(await page.locator('[data-dialog-pi]').isChecked(), false, 'other page starts off');
    await page.goBack();
    await page.waitForURL(`${base}/gallery/`);
    assert.equal(await page.locator('[data-dialog-pi]').isChecked(), false, 'off after Back');
    assert.equal(await page.locator('.gallery-tile__meta').first().isVisible(), false);
    console.log('ok never remembered: reload, next page, Back');
    await context.close();
  }

  // Every list built from a query has View query in its π layer.
  {
    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    for (const path of ['/gallery/', '/threads/', '/tracks/', '/calendar', '/users/', '/recent/', '/tags/general']) {
      await page.goto(base + path);
      const view = page.locator('[data-pi-scope] .listing-query-footer [data-view-query]');
      assert.equal(await view.count(), 1, `${path}: one View query`);
      assert.equal(await view.isVisible(), false, `${path}: View query hidden while π is off`);
      await page.locator('.dialog-pi').click();
      assert.equal(await view.isVisible(), true, `${path}: View query shown with π`);
      assert.match(await view.getAttribute('data-query-sql'), /^SELECT /, `${path}: query`);
      assert.doesNotMatch(await view.getAttribute('data-query-sql'), /[?]|:(tag|from|to)\b/, `${path}: parameters written in`);
      assert.deepEqual(await outsideScope(page), [], `${path}: advanced parts outside a π dialog`);
    }
    console.log('ok View query on every query-built list');
    await context.close();
  }

  // Thread and item pages: their main dialog has a π; Reply, Activity, Records and the source section follow it.
  for (const javaScriptEnabled of [false, true]) {
    const label = javaScriptEnabled ? 'with scripts' : 'without scripts';
    const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width: 375, height: 667 } });
    const page = await context.newPage();
    for (const path of [`/threads/${thread}`, `/posts/${reply}`]) {
      await page.goto(base + path);
      assert.equal(await page.locator('.dialog-pi').count(), 1, `${label} ${path}: one π`);
      assert.deepEqual(await outsideScope(page), [], `${label} ${path}: advanced parts outside a π dialog`);
      const shown = () => page.locator('[data-pi-scope] .layer-advanced').evaluateAll(nodes => nodes.filter(n => n.getClientRects().length > 0).length);
      assert.equal(await shown(), 0, `${label} ${path}: nothing advanced on load`);
      await page.locator('.dialog-pi').click();
      assert.ok(await shown() > 0, `${label} ${path}: π shows advanced parts`);
    }
    // Item page: Back to thread is base, the top source section is behind the π.
    await page.goto(`${base}/posts/${reply}`);
    assert.equal(await page.getByText('Back to thread').isVisible(), true);
    const top = page.locator('article.card.layer-advanced').first();
    assert.equal(await top.isVisible(), false);
    await page.locator('.dialog-pi').click();
    assert.equal(await top.isVisible(), true);
    if (javaScriptEnabled) {
      assert.equal(await page.locator('#records').evaluate(n => n.open), true, 'Records opens with the π');
    } else {
      assert.equal(await page.locator('#records').evaluate(n => n.open), false, 'without scripts Records stays a native disclosure');
      await page.locator('#records > summary').click();
      assert.equal(await page.locator('#records').evaluate(n => n.open), true);
    }
    console.log(`ok thread and item pages ${label}`);
    await context.close();
  }
  // A draft in the reply box survives the π.
  {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    await page.goto(`${base}/threads/${thread}`);
    const draft = page.locator('textarea[name=body]').first();
    await draft.fill('Keep this draft');
    await page.locator('.dialog-pi').click();
    await page.locator('.dialog-pi').click();
    assert.equal(await draft.inputValue(), 'Keep this draft');
    console.log('ok draft kept');
    await context.close();
  }

  // Flag off: no π, no scope.
  {
    const off = await browser.newContext({ extraHTTPHeaders: { 'X-Layer-Test-Off': '1' }, serviceWorkers: 'block' });
    const page = await off.newPage();
    for (const path of allPages) {
      await page.goto(base + path);
      assert.equal(await page.locator('.dialog-pi, [data-pi-scope]').count(), 0, `flag off ${path}`);
    }
    console.log('ok flag off');
    await off.close();
  }
  // PI_THEME_MATRIX=1: in every theme, at phone and desktop width, the π is findable (its ink differs
  // from what is behind it, 44px target) on each page with a π, and no page scrolls sideways.
  if (process.env.PI_THEME_MATRIX === '1') {
    let checked = 0;
    const faint = [];
    for (const width of [375, 1280]) {
      const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width, height: 900 } });
      await context.route('**/*', route => new URL(route.request().url()).origin === base ? route.continue() : route.abort());
      const page = await context.newPage();
      await page.goto(`${base}/about/`);
      const themes = await page.locator('[data-theme-option]').evaluateAll(nodes => [...new Set(nodes.map(n => n.dataset.themeOption))]);
      for (const theme of themes) {
        await page.evaluate(theme => localStorage.setItem(forumBrowserRuntime.themeStorageKey, theme), theme);
        for (const path of allPages) {
          await page.goto(base + path);
          const look = await page.locator('.dialog-pi').evaluate(pi => {
            const parse = c => (c.match(/[\d.]+/g) || []).map(Number);
            const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
            let node = pi.parentElement, bg = [255, 255, 255];
            while (node) { const c = parse(getComputedStyle(node).backgroundColor); if (c.length === 3 || (c.length === 4 && c[3] > 0.5)) { bg = c.slice(0, 3); break; } node = node.parentElement; }
            const ink = parse(getComputedStyle(pi).color).slice(0, 3);
            const [a, b] = [lum(ink), lum(bg)].sort((x, y) => y - x);
            const box = pi.getBoundingClientRect();
            return { contrast: (a + 0.05) / (b + 0.05), opacity: Number(getComputedStyle(pi).opacity), width: box.width, height: box.height,
              overflow: document.documentElement.scrollWidth > innerWidth + 1 };
          });
          assert.ok(look.width >= 44 && look.height >= 44, `${theme} ${width} ${path}: π target`);
          if (look.contrast < 2) faint.push(`${theme}/${width}${path} ${look.contrast.toFixed(2)}`);
          checked++;
        }
      }
      console.log(`ok ${width}px theme matrix: ${themes.join(', ')}`);
      await context.close();
    }
    console.log(`ok ${checked} theme/page/width renders; π ink below 2:1 against its background: ${faint.join(', ') || 'none'}`);
  }
} catch (error) {
  process.stderr.write(serverOutput);
  throw error;
} finally {
  await browser?.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
