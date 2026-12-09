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
} catch (error) {
  process.stderr.write(serverOutput);
  throw error;
} finally {
  await browser?.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
