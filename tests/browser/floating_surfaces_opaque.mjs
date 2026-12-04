// Floating surfaces (dialogs that sit over the page) must be opaque in every theme.
// A theme rule that makes `.card` see-through, such as Ochre's flat cards, has hidden
// the page behind the Pending summary, the file windows and the Deployed dialog in
// turn; this checks them all, plus a bare `dialog.card` for whatever comes next.
//
// How: each dialog opens over a full-page underlay; the test screenshots the middle
// of the dialog over a magenta underlay, then over a green one. An opaque dialog
// gives the same pixels both times, whatever its own colours or textures.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { readFile } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

const project = resolve(new URL('../..', import.meta.url).pathname);
// Each site profile offers its own themes; the flagged ones are turned on so every theme is reached.
const layout = (site) => execFileSync('php', [`${project}/tests/Support/app_layout_fixture.php`, 'board', '1', '1', '0', '1'],
  { encoding: 'utf8', env: { ...process.env, V3_FIXTURE_SITE: site, V3_FIXTURE_FLAG_THEMES: '1' } });
const sites = ['zenmemes', 'chouse', 'qdb', 'mitrapclub', 'jetlag'].map((site) => {
  const html = layout(site);
  const themeKey = html.match(/"themeStorageKey":"([^"]+)"/)?.[1];
  assert.ok(themeKey, `${site}: the layout names its theme storage key`);
  return { site, html, themeKey };
});
const registry = await readFile(`${project}/src/ForumRewrite/View/ThemeRegistry.php`, 'utf8');
const themes = [...registry.matchAll(/\['name' => '([a-z0-9]+)'/g)].map((m) => m[1]).filter((t) => t !== 'auto');
assert.ok(themes.includes('ochre') && themes.length > 10, `themes read from ThemeRegistry: ${themes.join(' ')}`);

// Every floating card the site builds, by the classes its script gives it.
const surfaces = ['card deploy-celebration', 'card pending-user-dialog', 'card file-window', 'card'];

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
let html = '';
const context = await browser.newContext({ viewport: { width: 800, height: 600 }, reducedMotion: 'reduce' });
const page = await context.newPage();
await page.route('http://app.test/**', async (route) => {
  const path = new URL(route.request().url()).pathname;
  if (path.startsWith('/assets/')) {
    const file = path.replace(/\.[0-9a-f]{12}\./, '.');
    try { return route.fulfill({ contentType: file.endsWith('.css') ? 'text/css' : 'application/javascript', body: await readFile(project + '/public' + file) }); }
    catch { return route.fulfill({ status: 404, body: '' }); }
  }
  if (path.startsWith('/api/') || path.startsWith('/tools/')) return route.fulfill({ status: 404, contentType: 'application/json', body: '{}' });
  return route.fulfill({ contentType: 'text/html', body: html });
});

const failures = [];
const checked = [];
for (const theme of themes) {
  let applied = '';
  for (const site of sites) {
    html = site.html;
    await page.evaluate(([key, chosen]) => { try { localStorage.setItem(key, chosen); } catch {} }, [site.themeKey, theme]).catch(() => {});
    await page.goto('http://app.test/');
    await page.evaluate(([key, chosen]) => { localStorage.setItem(key, chosen); }, [site.themeKey, theme]);
    await page.reload();
    await page.waitForLoadState('load');
    applied = await page.evaluate(() => document.documentElement.dataset.theme || '');
    if (applied === theme) break;
  }
  if (applied !== theme) { failures.push(`${theme}: no site profile in the test offers it`); continue; }
  checked.push(theme);
  for (const classes of surfaces) {
    const box = await page.evaluate((cls) => {
      document.querySelectorAll('[data-test-surface], [data-test-underlay]').forEach((n) => n.remove());
      const underlay = document.createElement('div');
      underlay.dataset.testUnderlay = '';
      underlay.style.cssText = 'position:fixed;inset:0;z-index:2147483646;background:#ff00ff';
      document.body.append(underlay);
      const dialog = document.createElement('dialog');
      dialog.className = cls;
      dialog.dataset.testSurface = '';
      dialog.style.minWidth = '12rem';
      dialog.style.minHeight = '8rem';
      document.body.append(dialog);
      dialog.showModal();
      const r = dialog.getBoundingClientRect();
      return { x: Math.round(r.x + r.width / 2) - 10, y: Math.round(r.y + r.height / 2) - 10 };
    }, classes);
    await page.waitForTimeout(50);
    const clip = { x: box.x, y: box.y, width: 20, height: 20 };
    const overMagenta = await page.screenshot({ clip });
    await page.evaluate(() => { document.querySelector('[data-test-underlay]').style.background = '#00ff00'; });
    await page.waitForTimeout(50);
    const overGreen = await page.screenshot({ clip });
    if (!overMagenta.equals(overGreen)) failures.push(`${theme}: dialog.${classes.replace(/ /g, '.')} shows the page through it`);
  }
}
await browser.close();

assert.deepEqual(checked, themes, 'every theme was checked');
assert.deepEqual(failures, [], `Floating surfaces must be opaque:\n${failures.join('\n')}`);
console.log(`floating_surfaces_opaque: ok (${surfaces.length} surfaces in ${checked.length} themes: ${checked.join(' ')})`);
