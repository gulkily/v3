// Deploy celebration: a header Deploy now that changes the code reloads into a page
// with a Deployed dialog, once: old and new commit, the commits that shipped, a link
// to the change and to Tools → Deploy, confetti inside it. The dialog stays until OK,
// Escape or a tap outside. Up to date gets none; reduced motion keeps the dialog
// without confetti. Set DEPLOY_CELEBRATE_SHOTS=<dir> for screenshots.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { readFile, mkdir } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

const project = resolve(new URL('../..', import.meta.url).pathname);
const layout = (deploy) => execFileSync('php', [`${project}/tests/Support/app_layout_fixture.php`, 'board', '1', '1', '0', deploy], { encoding: 'utf8' });
const htmlOn = layout('1');
const htmlOff = layout('0');
assert.ok(/src="[^"]*deploy_celebrate[^"]*"/.test(htmlOn), 'flag on loads the celebration script');
assert.equal(/src="[^"]*deploy_celebrate/.test(htmlOff), false, 'flag off loads no celebration script');
const themeKey = htmlOn.match(/"themeStorageKey":"([^"]+)"/)?.[1];
const shots = process.env.DEPLOY_CELEBRATE_SHOTS || '';
if (shots) await mkdir(shots, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });

const OLD = '0f0e0d0c0b0a09080706050403020100ffeeddcc';
const NEW = '1a2b3c4d5e6f708192a3b4c5d6e7f8091a2b3c4d';
const hex = (i) => String(i).repeat(40).slice(0, 40);
const GH = 'https://github.com/example/app';
const SUBJECTS = ['Deployed dialog says what shipped', 'Fix <b>escaping</b> & things', 'A rather long commit subject that has to wrap on a small phone screen without pushing the dialog wider than the viewport', 'c4', 'c5', 'c6'];
const SHIPPED = {
  old_commit: OLD,
  new_commit: NEW,
  commits: SUBJECTS.map((subject, i) => ({ commit: hex(i + 1), subject, url: `${GH}/commit/${hex(i + 1)}` })),
  more: 2,
  compare_url: `${GH}/compare/${OLD}...${NEW}`,
  notes: 'Kept local changes to public/.htaccess.',
};

async function open({ outcome, width = 375, reducedMotion = 'no-preference', theme = null, shipped = SHIPPED }) {
  const context = await browser.newContext({ viewport: { width, height: 760 }, reducedMotion });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await page.addInitScript(([themeStorageKey, chosen]) => {
    localStorage.setItem('forum_deploy_prompt', '1');
    if (chosen && themeStorageKey) localStorage.setItem(themeStorageKey, chosen);
  }, [themeKey, theme]);
  await page.route('http://app.test/**', async (route) => {
    const path = new URL(route.request().url()).pathname;
    if (path === '/tools/deploy/') {
      const body = JSON.parse(route.request().postData() || '{}');
      const payload = body.action === 'check'
        ? { status: 'ok', action: 'check', result: { outcome: 'checked' }, state: { behind: 2 } }
        : { status: 'ok', action: 'now', result: { outcome, message: 'Updated to 1a2b3c4d5e6f.' }, state: { behind: 0 }, ...(outcome === 'deployed' && shipped ? { shipped } : {}) };
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(payload) });
    }
    if (path.startsWith('/assets/')) {
      const file = path.replace(/\.[0-9a-f]{12}\./, '.');
      try { return route.fulfill({ contentType: file.endsWith('.css') ? 'text/css' : 'application/javascript', body: await readFile(project + '/public' + file) }); }
      catch { return route.fulfill({ status: 404, body: '' }); }
    }
    if (path.startsWith('/api/')) return route.fulfill({ status: 404, contentType: 'application/json', body: '{}' });
    return route.fulfill({ contentType: 'text/html', body: htmlOn });
  });
  await page.goto('http://app.test/');
  await page.waitForSelector('[data-deploy-prompt]:not([hidden])', { timeout: 6000 });
  await page.click('[data-deploy-prompt-button]');
  await page.waitForFunction(() => performance.getEntriesByType('navigation')[0]?.type === 'reload' && document.readyState === 'complete', null, { timeout: 6000 });
  await page.waitForTimeout(400);
  return { page, context, errors };
}

const state = (page) => page.evaluate(() => {
  const dialog = document.querySelector('dialog.deploy-celebration[open]');
  return {
    text: dialog ? dialog.innerText.replace(/\s+/g, ' ').trim() : null,
    modal: dialog ? dialog.matches(':modal') : false,
    links: dialog ? [...dialog.querySelectorAll('.deploy-celebration__actions a')].map((a) => [a.textContent, a.getAttribute('href')]) : [],
    commitLinks: dialog ? [...dialog.querySelectorAll('.deploy-celebration__commits a')].map((a) => a.getAttribute('href')) : [],
    bold: dialog ? dialog.querySelectorAll('b').length : 0,
    overflow: dialog ? dialog.scrollWidth > dialog.clientWidth : false,
    focused: document.activeElement?.textContent || null,
    confetti: document.querySelectorAll('.deploy-celebration .deploy-confetti i').length,
    stored: sessionStorage.getItem('forum_deploy_celebrate'),
  };
});

for (const [width, theme] of [[375, null], [1200, null], [375, 'word97'], [1200, 'midnight'], [375, 'gloss']]) {
  const { page, context, errors } = await open({ outcome: 'deployed', width, theme });
  const after = await state(page);
  assert.equal(after.text, 'Deployed! 0f0e0d0c → 1a2b3c4d · 8 commits 11111111 Deployed dialog says what shipped 22222222 Fix <b>escaping</b> & things '
    + `33333333 ${SUBJECTS[2]} 44444444 c4 55555555 c5 and 3 more Kept local changes to public/.htaccess. See what changed Deploy history OK`, `${width}/${theme}: dialog`);
  assert.ok(after.modal, `${width}/${theme}: modal`);
  assert.deepEqual(after.links, [['See what changed', SHIPPED.compare_url], ['Deploy history', '/tools/deploy/']], 'links');
  assert.equal(after.commitLinks.length, 5, 'each shown commit links to its page');
  assert.equal(after.bold, 0, 'subjects are text, not markup');
  assert.equal(after.overflow, false, `${width}/${theme}: nothing sticks out sideways`);
  assert.equal(after.focused, 'OK', 'OK has focus');
  assert.ok(after.confetti > 50, `${width}/${theme}: confetti`);
  assert.equal(after.stored, null, 'the note is consumed');
  const box = await page.locator('.deploy-celebration').boundingBox();
  assert.ok(box && box.x >= 0 && box.x + box.width <= width + 1 && box.y >= 0 && box.y + box.height <= 760, `${width}/${theme}: dialog fits the screen`);
  const margins = await page.evaluate(() => { const c = getComputedStyle(document.querySelector('.deploy-celebration')); return [c.marginLeft, c.marginRight]; });
  assert.equal(margins[0], margins[1], `${width}/${theme}: dialog centred`);
  if (shots) {
    await page.waitForTimeout(700);
    await page.screenshot({ path: `${shots}/deployed-${width}-${theme || 'default'}.png` });
  }
  // Plays once: a further reload is quiet.
  await page.reload();
  await page.waitForTimeout(300);
  const again = await state(page);
  assert.equal(again.text, null, 'no dialog after another reload');
  assert.equal(again.confetti, 0, 'no confetti after another reload');
  assert.deepEqual(errors, []);
  await context.close();
}

{
  // A host other than GitHub: no compare or commit links; the Deploy page still is.
  const shipped = { ...SHIPPED, commits: SHIPPED.commits.slice(0, 1).map((c) => ({ ...c, url: null })), more: 0, compare_url: null, notes: '' };
  const { page, context } = await open({ outcome: 'deployed', shipped });
  const after = await state(page);
  assert.equal(after.text, 'Deployed! 0f0e0d0c → 1a2b3c4d · 1 commit 11111111 Deployed dialog says what shipped Deploy history OK');
  assert.deepEqual(after.links, [['Deploy history', '/tools/deploy/']]);
  assert.deepEqual(after.commitLinks, []);
  await context.close();
}

{
  // The deploy reply has no `shipped` (older server code ran the deploy): the message alone.
  const { page, context } = await open({ outcome: 'deployed', shipped: null });
  const after = await state(page);
  assert.equal(after.text, 'Deployed! Updated to 1a2b3c4d5e6f. Deploy history OK');
  await context.close();
}

{
  // Older client code left a bare message in sessionStorage.
  const context = await browser.newContext({ viewport: { width: 375, height: 760 } });
  const page = await context.newPage();
  await page.addInitScript(() => { if (!window.name) { window.name = 'seeded'; sessionStorage.setItem('forum_deploy_celebrate', 'Updated to 1a2b3c4d5e6f.'); } });
  await page.route('http://app.test/**', async (route) => {
    const path = new URL(route.request().url()).pathname;
    if (path.startsWith('/assets/')) {
      const file = path.replace(/\.[0-9a-f]{12}\./, '.');
      try { return route.fulfill({ contentType: file.endsWith('.css') ? 'text/css' : 'application/javascript', body: await readFile(project + '/public' + file) }); }
      catch { return route.fulfill({ status: 404, body: '' }); }
    }
    if (path.startsWith('/api/')) return route.fulfill({ status: 404, contentType: 'application/json', body: '{}' });
    return route.fulfill({ contentType: 'text/html', body: htmlOn });
  });
  await page.goto('http://app.test/');
  await page.waitForTimeout(400);
  assert.equal((await state(page)).text, 'Deployed! Updated to 1a2b3c4d5e6f. Deploy history OK', 'bare message still shows');
  await context.close();
}

{
  const { page, context } = await open({ outcome: 'up_to_date' });
  const after = await state(page);
  assert.equal(after.text, null, 'up to date: no dialog');
  assert.equal(after.confetti, 0, 'up to date: no confetti');
  await context.close();
}

{
  const { page, context } = await open({ outcome: 'deployed', reducedMotion: 'reduce' });
  const after = await state(page);
  assert.ok(after.text, 'reduced motion: dialog');
  assert.equal(after.confetti, 0, 'reduced motion: no confetti');
  await page.click('.deploy-celebration button');
  assert.equal(await page.locator('.deploy-celebration').count(), 0, 'OK closes the dialog');
  await context.close();
}

{
  // No countdown: the dialog stays; the confetti leaves on its own. Escape closes it.
  const { page, context } = await open({ outcome: 'deployed' });
  await page.waitForTimeout(6000);
  const later = await state(page);
  assert.ok(later.text, 'dialog still open after a few seconds');
  assert.equal(later.confetti, 0, 'confetti gone after a few seconds');
  await page.keyboard.press('Escape');
  assert.equal(await page.locator('.deploy-celebration').count(), 0, 'Escape closes the dialog');
  await context.close();
}

{
  const { page, context } = await open({ outcome: 'deployed', width: 1200 });
  await page.mouse.click(20, 700);
  assert.equal(await page.locator('.deploy-celebration').count(), 0, 'a tap outside closes the dialog');
  await context.close();
}

await browser.close();
console.log('deploy_celebrate: ok');
