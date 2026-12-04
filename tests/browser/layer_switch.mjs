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
    assert.equal(await top.isVisible(), true, `${label}: top section shown after the π`);
    assert.equal(await pi.evaluate(el => getComputedStyle(el).opacity), '1', `${label}: π lit in advanced`);

    let focused = false;
    for (let i = 0; i < 120 && !focused; i++) {
      await page.keyboard.press('Tab');
      focused = await page.evaluate(() => document.activeElement?.classList.contains('layer-pi') ?? false);
    }
    assert.ok(focused, `${label}: π reachable by keyboard`);
    await page.keyboard.press('Enter');
    await page.waitForURL(itemUrl);
    assert.equal(await top.isVisible(), false, `${label}: back to basic after the second π`);
    console.log(`ok ${label}`);
  }
} finally {
  await browser?.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
