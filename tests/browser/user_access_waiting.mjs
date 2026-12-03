// Users › Waiting as the one access page: the Tools launcher and old User Access
// addresses lead there, approving in place works, and Access history renders
// in three themes at phone and desktop widths. Run: node tests/browser/user_access_waiting.mjs
import assert from 'node:assert/strict';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';
const project = resolve(new URL('../..', import.meta.url).pathname);
runInThisContext(await readFile(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const pgp = globalThis.openpgp;
async function keys(name) { return pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored', date: new Date(Date.now() - 60000) }); }
const operator = await keys('browser-inviter');
const fingerprint = (await pgp.readKey({ armoredKey: operator.publicKey })).getFingerprint();
const root = await mkdtemp(join(tmpdir(), 'approval-browser-'));
let server, browser, logs = '', pageErrors = [];
try {
  const fixture = spawnSync('php', [join(project, 'tests/Support/invite_browser_fixture.php'), root], { input: JSON.stringify(operator), encoding: 'utf8' });
  assert.equal(fixture.status, 0, fixture.stderr);
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise(resolve => socket.close(resolve));
  const base = `http://127.0.0.1:${port}`;
  server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/invite_browser_router.php')], {
    env: { ...process.env, INVITE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_APPROVED_MEMBERS_ONLY: 'false',
      FORUM_ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL: 'false', PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') }, stdio: ['ignore', 'ignore', 'pipe'] });
  server.stderr.on('data', data => { logs += data; });
  for (let i = 0; i < 60; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(resolve => setTimeout(resolve, 100)); } }
  browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
  await context.addInitScript(({ operator, fingerprint }) => {
    for (const [key, value] of Object.entries({ username: 'browser-inviter', public_key: operator.publicKey, private_key: operator.privateKey, fingerprint, published_fingerprint: fingerprint.toUpperCase() })) localStorage.setItem('forum_pki_' + key, value);
  }, { operator, fingerprint });
  const page = await context.newPage(); page.setDefaultTimeout(30000);
  page.on('pageerror', error => pageErrors.push(error.message));
  await page.goto(base + '/account/key/');
  await page.waitForFunction(() => document.querySelector('[data-private-site-auth-state]').dataset.authenticatedIdentityId !== '');

  async function target(name) {
    const generated = await keys(name);
    const response = await context.request.post(base + '/api/link_identity', { form: { public_key: generated.publicKey } });
    const values = Object.fromEntries((await response.text()).trim().split('\n').map(line => { const i = line.indexOf('='); return [line.slice(0, i), line.slice(i + 1)]; }));
    assert.ok(values.profile_slug, JSON.stringify(values));
    return values;
  }
  const t = await target('walk-member');
  for (const old of ['/tools/user-access/', '/tools/user-access/pending/']) {
    const r = await context.request.get(base + old, { maxRedirects: 0 });
    assert.equal(r.status(), 301); assert.equal(r.headers()['location'], '/users/pending');
  }
  await page.goto(base + '/tools/');
  await page.locator('.tool-launcher a[href="/users/pending"]').click();
  await page.waitForURL(u => new URL(u).pathname === '/users/pending');
  const row = page.locator(`[data-role="pending-approval-row"][data-profile-slug="${t.profile_slug}"]`);
  await row.waitFor();
  await row.locator('[data-action="approve-user"]').click();
  await page.waitForFunction(slug => (document.querySelector(`[data-profile-slug="${slug}"]`)?.textContent || '').includes('Approved'), t.profile_slug);
  await page.reload();
  await page.locator('#access-history').waitFor();
  const hist = await page.locator('#access-history').innerText();
  assert.match(hist, /walk-member/);
  for (const width of [390, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const theme of ['gloss', 'word97', 'bubblegum']) {
      await page.evaluate(n => { document.documentElement.dataset.theme = n; }, theme);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, theme + width);
      await page.screenshot({ path: `/tmp/user-access-waiting-waiting-${theme}-${width}.png`, fullPage: true });
    }
  }
  await page.goto(base + '/activity/?view=security');
  await page.getByRole('link', { name: 'User Access', exact: true }).click();
  await page.waitForURL(/\/users\/pending#access-history$/);
  await page.goto(base + '/tools/');
  await page.screenshot({ path: '/tmp/user-access-waiting-tools-launcher.png', fullPage: true });
  assert.deepEqual(pageErrors, []);
  console.log('PASS user access waiting');
} finally {
  await browser?.close(); server?.kill(); await rm(root, { recursive: true, force: true });
  if (process.exitCode) console.log(logs.slice(-2000));
}
