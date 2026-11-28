// Browser keychain: every key this browser holds for the site is kept beside the active key.
// Run: node tests/browser/browser_keychain.mjs
import assert from 'node:assert/strict';
import { mkdtemp } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const pgp = globalThis.openpgp;
const root = await mkdtemp(join(tmpdir(), 'browser-keychain-'));

async function makeKey(name) {
  const keys = await pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored' });
  const fingerprint = (await pgp.readKey({ armoredKey: keys.publicKey })).getFingerprint().toUpperCase();
  return { name, fingerprint, publicKey: keys.publicKey, privateKey: keys.privateKey };
}

const alice = await makeKey('alice');
const bob = await makeKey('bob');
const envelope = await pgp.encrypt({ message: await pgp.createMessage({ text: 'hello' }), encryptionKeys: await pgp.readKey({ armoredKey: alice.publicKey }), format: 'armored' });
const profiles = [alice, bob].map(k => ({ name: k.name, fingerprint: k.fingerprint.toLowerCase(), publicKey: k.publicKey }));
const seeded = spawnSync('php', [join(project, 'tests/Support/private_message_browser_fixture.php'), root], { input: JSON.stringify({ profiles, incoming: envelope, outgoing: envelope, canonical_identity: profiles[0] }), encoding: 'utf8' });
assert.equal(seeded.status, 0, seeded.stderr);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/private_message_browser_router.php')], { env: { ...process.env, PRIVATE_MESSAGE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused-secrets.php'), PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'state/private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3'), FORUM_APPROVED_MEMBERS_ONLY: 'false' }, stdio: ['ignore', 'ignore', 'pipe'] });
let serverLog = ''; server.stderr.on('data', d => { serverLog += d; });

// The server's own view of the session: Account's HTML names the signed-in key.
const sessionIdentity = page => page.evaluate(() => fetch('/account/key/', { credentials: 'same-origin' }).then(r => r.text()))
  .then(html => (/data-authenticated-identity-id="([^"]*)"/.exec(html) || [])[1] || '');
const keychain = page => page.evaluate(() => window.__forumBrowserIdentity.keychain());
const install = (page, key) => page.evaluate(k => {
  for (const [name, value] of Object.entries({ username: k.name, private_key: k.privateKey, public_key: k.publicKey, fingerprint: k.fingerprint, published_fingerprint: k.fingerprint })) localStorage.setItem('forum_pki_' + name, value);
}, key);
const importKey = (page, key) => page.evaluate(text => window.__forumBrowserIdentity.importPrivateKey(text, '', {}).then(() => 'ok', e => 'error: ' + e.message), key.privateKey);

let browser;
try {
  for (let i = 0; i < 80; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
  const context = await browser.newContext({ serviceWorkers: 'block' });
  const page = await context.newPage(); page.setDefaultTimeout(15000);
  const errors = []; page.on('pageerror', e => errors.push(e.message));

  // Stage 1: a key that was active before the keychain existed joins it on the first load.
  await page.goto(base + '/account/key/');
  await install(page, alice);
  await page.reload();
  await page.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  assert.deepEqual((await keychain(page)).map(e => [e.username, e.fingerprint, e.active]), [['alice', alice.fingerprint, true]]);

  // Replacing the active key keeps the old one; the new one is marked active.
  assert.equal(await importKey(page, bob), 'ok', serverLog.slice(-2000));
  assert.deepEqual((await keychain(page)).map(e => [e.username, e.active]), [['alice', false], ['bob', true]]);

  // The same key again adds no second entry.
  assert.equal(await importKey(page, bob), 'ok');
  assert.equal((await keychain(page)).length, 2);

  // Stage 2: a key set aside by Connect before the keychain (forum_pki_previous_*) moves into it on load.
  const carol = await makeKey('carol');
  await page.evaluate(k => {
    for (const [name, value] of Object.entries({ username: k.name, private_key: k.privateKey, public_key: k.publicKey, fingerprint: k.fingerprint, published_fingerprint: k.fingerprint })) localStorage.setItem('forum_pki_previous_' + name, value);
  }, carol);
  await page.reload();
  await page.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  assert.deepEqual((await keychain(page)).map(e => [e.username, e.active]), [['alice', false], ['bob', true], ['carol', false]]);
  assert.deepEqual(await page.evaluate(() => Object.keys(localStorage).filter(k => k.startsWith('forum_pki_previous_'))), []);
  assert.equal(await page.evaluate(fp => JSON.parse(localStorage.getItem('forum_pki_keychain')).find(e => e.fingerprint === fp).privateKey, carol.fingerprint), carol.privateKey);

  // Stage 4: Account lists the keychain with the active key marked; Use this key switches, here and in other tabs.
  const rows = p => p.locator('[data-role="keychain"] .account-row').evaluateAll(list => list.map(row => [
    row.querySelector('[data-role="keychain-name"]').textContent,
    row.getAttribute('aria-current') === 'true',
    !row.querySelector('[data-action="use-keychain-key"]').hidden,
  ]));
  assert.equal(await page.locator('[data-role="keychain"]').isVisible(), true);
  assert.deepEqual(await rows(page), [['alice', false, true], ['bob', true, false], ['carol', false, true]]);
  const other = await context.newPage(); other.setDefaultTimeout(15000);
  await other.goto(base + '/account/key/');
  await page.locator('[data-keychain-fingerprint="' + alice.fingerprint.toLowerCase() + '"] [data-action="use-keychain-key"]').click();
  await page.waitForFunction(fp => localStorage.getItem('forum_pki_fingerprint') === fp, alice.fingerprint);
  await page.locator('#simple-status').filter({ hasText: 'Now using alice’s key.' }).waitFor();
  assert.deepEqual(await rows(page), [['alice', true, false], ['bob', false, true], ['carol', false, true]]);
  assert.equal(await sessionIdentity(page), 'openpgp:' + alice.fingerprint.toLowerCase());
  if (await page.locator('[data-paned-identity-label]').count()) {
    assert.equal(await page.locator('[data-paned-identity-label]').first().textContent(), 'alice');
  }
  await other.waitForFunction(fp => document.querySelector('[data-keychain-fingerprint="' + fp + '"]')?.getAttribute('aria-current') === 'true', alice.fingerprint.toLowerCase());
  await other.close();
  // SCREENSHOTS=<dir> saves the keychain rows in the themes Stage 4 checks by eye.
  if (process.env.SCREENSHOTS) {
    for (const theme of ['word97', 'gloss', 'ochre']) {
      // The theme key is forum-<namespace>-theme (BrowserRuntimeProfile.php).
      await page.evaluate(theme => {
        const keys = Object.keys(localStorage).filter(k => /^forum-.*-theme$/.test(k));
        (keys.length ? keys : ['forum-zenmemes-theme']).forEach(k => localStorage.setItem(k, theme));
      }, theme);
      await page.reload();
      await page.waitForFunction(t => document.documentElement.dataset.theme === t, theme);
      await page.locator('[data-role="keychain"]').screenshot({ path: join(process.env.SCREENSHOTS, 'keychain-' + theme + '.png') });
    }
  }
  assert.deepEqual(errors, []);
  console.log('browser_keychain: ok');
} finally {
  await browser?.close();
  server.kill();
}
