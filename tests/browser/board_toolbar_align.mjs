import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, readdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

// The board toolbar's buttons (All, Liked, Tags ▾, Newest ▾) share one top edge
// in every theme, at desktop and phone widths. Tags and Newest are <summary>
// elements inside <details>; as inline-blocks they sat on the <details> text
// baseline and dropped a pixel or two wherever a theme shrinks .nav-link text
// (PF-20261202-B01, Ochre). Buttons that wrap onto another row are compared
// only with buttons on their own row. Each menu button must also sit at the top
// of its <details>, whatever the fonts, and its menu opens just under it. Zalgo is left out: it tilts and nudges
// .nav-link on purpose (theme-zalgo.css). The reported case used Verdana on an
// iPhone; a second pass stands in for it with a local "Verdana" that has
// Verdana's vertical metrics (ascent 2059, descent 430, line gap 0 per 2048
// units) on DejaVu Sans, the open font Verdana's shapes are closest to.
// Usage: node tests/browser/board_toolbar_align.mjs
const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'board-toolbar-align-'));
const repo = join(root, 'repo');
const db = join(root, 'cache', 'read-model.sqlite3');
await cp(join(project, 'tests/fixtures/parity_minimal_v1'), repo, { recursive: true });
await mkdir(join(root, 'cache'));
for (const args of [['init', '-q'], ['config', 'user.name', 'Forum Rewrite'], ['config', 'user.email', 'forum-rewrite@example.invalid'], ['add', '.'], ['-c', 'commit.gpgsign=false', 'commit', '-qm', 'init']]) {
  assert.equal(spawnSync('git', args, { cwd: repo }).status, 0);
}
const env = { ...process.env, FORUM_REPOSITORY_ROOT: repo, FORUM_DATABASE_PATH: db,
  FORUM_APP_VERSION_NOTIFICATION: 'false', FORUM_SECRETS_PATH: join(root, 'unused.php') };
const rebuild = spawnSync(join(project, 'v3'), ['rebuild', repo, db], { cwd: project, env, encoding: 'utf8' });
assert.equal(rebuild.status, 0, rebuild.stderr + rebuild.stdout);

const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
const port = socket.address().port; await new Promise(r => socket.close(r));
const server = spawn(join(project, 'v3'), ['start', `127.0.0.1:${port}`, '--quiet', '--no-worker'], { cwd: project, env, detached: true });
const base = `http://127.0.0.1:${port}`;
for (let i = 0; i < 200; i++) { try { await (await fetch(base + '/')).text(); break; } catch { await new Promise(r => setTimeout(r, 50)); } }

const themes = (await readdir(join(project, 'public/assets')))
  .map(name => name.match(/^theme-([a-z0-9]+)\.css$/)?.[1])
  .filter(name => name && name !== 'nav' && name !== 'zalgo')
  .sort();
assert.ok(themes.includes('ochre'), 'theme list must include ochre');

let browser;
const failures = [];
try {
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const verdanaMetrics = ['normal', 'bold'].map(weight => `@font-face { font-family: Verdana; font-weight: ${weight};
    src: local("DejaVu Sans${weight === 'bold' ? ' Bold' : ''}"), local("DejaVuSans${weight === 'bold' ? '-Bold' : ''}");
    ascent-override: 100.54%; descent-override: 21%; line-gap-override: 0%; }`).join('\n');
  for (const [viewport, fonts] of [[{ width: 1280, height: 900 }, 'installed'], [{ width: 390, height: 844 }, 'installed'],
    [{ width: 1280, height: 900 }, 'verdana-metrics'], [{ width: 390, height: 844 }, 'verdana-metrics']]) {
    const page = await browser.newPage({ viewport });
    await page.goto(base + '/threads/', { waitUntil: 'networkidle' });
    if (fonts === 'verdana-metrics') {
      await page.addStyleTag({ content: verdanaMetrics });
      await page.evaluate(() => document.fonts.ready);
    }
    assert.ok(await page.locator('.board-toolbar .board-sort > summary').count() >= 1, 'board toolbar has a sort menu');
    for (const theme of themes) {
      await page.evaluate(async name => {
        const link = document.getElementById('theme-stylesheet');
        const loaded = new Promise((ok, fail) => { link.onload = ok; link.onerror = () => fail(new Error('theme sheet failed: ' + name)); });
        link.href = `/assets/theme-${name}.css`;
        document.documentElement.setAttribute('data-theme', name);
        await loaded;
      }, theme);
      const rects = await page.evaluate(() => [...document.querySelectorAll(
        '.board-toolbar > .board-filter > .nav-link, .board-toolbar .board-sort > summary, .board-toolbar > .nav-link'
      )].filter(el => el.offsetParent !== null).map(el => {
        const r = el.getBoundingClientRect();
        return { label: el.textContent.trim().replace(/\s+/g, ' '), top: r.top, height: r.height };
      }));
      for (const drop of await page.evaluate(() => [...document.querySelectorAll('.board-toolbar .board-sort')]
        .map(details => details.querySelector(':scope > summary').getBoundingClientRect().top - details.getBoundingClientRect().top))) {
        if (drop > 0.5) failures.push(`${theme} @${viewport.width}px/${fonts}: a menu button sits ${drop.toFixed(2)}px below the top of its <details>`);
      }
      for (const gap of await page.evaluate(() => [...document.querySelectorAll('.board-toolbar .board-sort')].map(details => {
        details.open = true;
        const button = details.querySelector(':scope > summary').getBoundingClientRect();
        const menu = details.querySelector('.board-sort__menu').getBoundingClientRect();
        details.open = false;
        return menu.height > 0 ? menu.top - button.bottom : -1;
      }))) {
        if (gap < 0 || gap > 12) failures.push(`${theme} @${viewport.width}px/${fonts}: an open menu is ${gap.toFixed(2)}px from its button`);
      }
      assert.ok(rects.length >= 3, `${theme}: expected the toolbar buttons, got ${rects.length}`);
      for (let i = 0; i < rects.length; i++) {
        for (let j = i + 1; j < rects.length; j++) {
          const [a, b] = [rects[i], rects[j]];
          const sameRow = Math.abs(a.top - b.top) < Math.min(a.height, b.height) / 2;
          if (sameRow && Math.abs(a.top - b.top) > 0.5) {
            failures.push(`${theme} @${viewport.width}px/${fonts}: "${a.label}" top ${a.top.toFixed(2)} vs "${b.label}" top ${b.top.toFixed(2)}`);
          }
        }
      }
    }
    await page.close();
  }
} finally {
  await browser?.close();
  try { process.kill(-server.pid); } catch {}
}
assert.deepEqual(failures, [], 'board toolbar buttons must share a top edge:\n' + failures.join('\n'));
console.log(`PASS board toolbar buttons share a top edge in ${themes.length} themes at 1280px and 390px, with installed fonts and Verdana metrics`);
