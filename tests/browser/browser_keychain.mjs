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
  // Stage 5: Remove takes one key and only its saved copies; Undo survives a reload for five minutes.
  const copyIds = () => page.evaluate(() => new Promise((resolve, reject) => {
    const open = indexedDB.open('forum-private-message-cache-v1');
    open.onsuccess = () => { const all = open.result.transaction('messages').objectStore('messages').getAllKeys(); all.onsuccess = () => { open.result.close(); resolve(all.result.sort()); }; all.onerror = () => reject(all.error); };
    open.onerror = () => reject(open.error);
  }));
  // Account doesn't save copies itself; clearOwner opens (and creates) the store, then two entries go in directly.
  assert.equal(await page.evaluate(() => window.ForumPrivateMessageCache.clearOwner('0'.repeat(40))), true);
  await page.evaluate(ids => new Promise((resolve, reject) => {
    const open = indexedDB.open('forum-private-message-cache-v1');
    open.onsuccess = () => { const tx = open.result.transaction('messages', 'readwrite'); ids.forEach(id => tx.objectStore('messages').put({ iv: new Uint8Array(12), data: new ArrayBuffer(1) }, id)); tx.oncomplete = () => { open.result.close(); resolve(); }; tx.onerror = () => reject(tx.error); };
  }), [alice.fingerprint.toLowerCase() + ':m1', bob.fingerprint.toLowerCase() + ':m2']);
  assert.deepEqual(await copyIds(), [alice.fingerprint.toLowerCase() + ':m1', bob.fingerprint.toLowerCase() + ':m2'].sort());
  const undo = page.locator('[data-action="undo-remove"]');

  await page.locator('[data-keychain-fingerprint="' + bob.fingerprint.toLowerCase() + '"] [data-action="remove-keychain-key"]').click();
  assert.equal(await page.locator('[data-role="remove-consequence"]').textContent(), 'Posts stay under bob.');
  await page.locator('[data-action="clear-browser-identity"]').click();
  await page.locator('#simple-status').filter({ hasText: 'Removed bob key from this browser.' }).waitFor();
  assert.deepEqual((await keychain(page)).map(e => [e.username, e.active]), [['alice', true], ['carol', false]]);
  assert.deepEqual(await copyIds(), [alice.fingerprint.toLowerCase() + ':m1'], 'Only bob’s saved copies go');
  assert.equal(await sessionIdentity(page), 'openpgp:' + alice.fingerprint.toLowerCase(), 'Removing another key leaves the session alone');
  await page.reload();
  await undo.waitFor();
  await undo.click();
  await page.waitForFunction(() => window.__forumBrowserIdentity.keychain().length === 3);
  assert.deepEqual((await keychain(page)).map(e => [e.username, e.active]), [['alice', true], ['carol', false], ['bob', false]]);
  await undo.waitFor({ state: 'hidden' });

  await page.locator('[data-action="remove-key"]').click();
  await page.locator('[data-action="clear-browser-identity"]').click();
  await page.waitForFunction(() => localStorage.getItem('forum_pki_private_key') === null);
  assert.deepEqual((await keychain(page)).map(e => e.username), ['carol', 'bob']);
  assert.deepEqual(await copyIds(), [], 'The removed key’s copies go with it');
  await page.reload();
  await undo.waitFor();
  // Move the removal six minutes into the past: the Undo window has ended.
  await page.evaluate(() => { const r = JSON.parse(localStorage.getItem('forum_pki_removed')); r.removedAt -= 6 * 60 * 1000; localStorage.setItem('forum_pki_removed', JSON.stringify(r)); });
  await page.reload();
  await page.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  await page.waitForTimeout(500);
  assert.equal(await undo.isVisible(), false);
  assert.equal(await page.evaluate(() => localStorage.getItem('forum_pki_removed')), null, 'The expired record is purged');
  assert.deepEqual(await page.evaluate(key => Object.keys(localStorage).filter(k => (localStorage.getItem(k) || '').includes(key)), alice.privateKey.split('\n')[3]), [], 'No value holds the removed key');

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

  // The Step 2 user flow through Account's own controls, in a fresh browser: key X (alice) restores a
  // backup of key Y (bob); both are listed; Use this key goes back to X; Y is removed; a reload still
  // offers Undo; five minutes later Y is gone.
  const flow = await browser.newContext({ serviceWorkers: 'block' });
  const member = await flow.newPage(); member.setDefaultTimeout(30000);
  const flowErrors = []; member.on('pageerror', e => flowErrors.push(e.message));
  await member.goto(base + '/account/key/');
  await install(member, alice);
  await member.reload();
  await member.waitForFunction(() => Boolean(window.ForumKeyBackup && window.__forumBrowserIdentity));
  const passphrase = 'a long unique keychain passphrase';
  const backupText = await member.evaluate(({ key, passphrase }) => window.ForumKeyBackup.createBackup(key, passphrase).then(b => b.text), { key: bob.privateKey, passphrase });
  await member.getByRole('link', { name: 'Use a key from another device' }).click();
  await member.locator('[data-backup-file]').setInputFiles({ name: 'bob.txt', mimeType: 'text/plain', buffer: Buffer.from(backupText) });
  await member.locator('[data-restore-password]').fill(passphrase);
  await member.locator('[data-backup-restore]').click();
  await member.locator('[data-backup-status]').filter({ hasText: 'Backup restored' }).waitFor({ timeout: 60000 });
  await member.getByRole('button', { name: 'Close' }).click();
  assert.deepEqual(await rows(member), [['alice', false, true], ['bob', true, false]]);
  assert.equal(await sessionIdentity(member), 'openpgp:' + bob.fingerprint.toLowerCase());
  await member.locator('[data-keychain-fingerprint="' + alice.fingerprint.toLowerCase() + '"] [data-action="use-keychain-key"]').click();
  await member.locator('#simple-status').filter({ hasText: 'Now using alice’s key.' }).waitFor();
  assert.equal(await sessionIdentity(member), 'openpgp:' + alice.fingerprint.toLowerCase());
  await member.locator('[data-keychain-fingerprint="' + bob.fingerprint.toLowerCase() + '"] [data-action="remove-keychain-key"]').click();
  await member.locator('[data-action="clear-browser-identity"]').click();
  await member.locator('#simple-status').filter({ hasText: 'Removed bob key from this browser.' }).waitFor();
  assert.equal(await member.locator('[data-role="keychain"]').isVisible(), false, 'One key left: no list');
  await member.reload();
  await member.locator('[data-action="undo-remove"]').waitFor();
  await member.evaluate(() => { const r = JSON.parse(localStorage.getItem('forum_pki_removed')); r.removedAt -= 6 * 60 * 1000; localStorage.setItem('forum_pki_removed', JSON.stringify(r)); });
  await member.reload();
  await member.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  await member.waitForTimeout(500);
  assert.equal(await member.locator('[data-action="undo-remove"]').isVisible(), false);
  assert.deepEqual((await keychain(member)).map(e => [e.username, e.active]), [['alice', true]]);
  assert.deepEqual(await member.evaluate(line => Object.keys(localStorage).filter(k => (localStorage.getItem(k) || '').includes(line)), bob.privateKey.split('\n')[3]), []);
  assert.deepEqual(flowErrors, []);
  await flow.close();

  // PF-20261211-B02: the removal notice is over once a different key is in use, such as the key a
  // first post makes in the background. Taking that key away again brings the notice back.
  const later = await browser.newContext({ serviceWorkers: 'block' });
  const writer = await later.newPage(); writer.setDefaultTimeout(15000);
  const laterErrors = []; writer.on('pageerror', e => laterErrors.push(e.message));
  const dave = await makeKey('dave');
  await writer.goto(base + '/account/key/');
  await install(writer, alice);
  await writer.reload();
  await writer.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  await writer.locator('[data-action="remove-key"]').click();
  await writer.locator('[data-action="clear-browser-identity"]').click();
  await writer.waitForFunction(() => localStorage.getItem('forum_pki_private_key') === null);
  await writer.reload();
  await writer.locator('#simple-status').filter({ hasText: 'Removed this key from this browser.' }).waitFor();
  await writer.locator('[data-action="undo-remove"]').waitFor();
  await install(writer, dave);
  await writer.reload();
  await writer.waitForFunction(() => Boolean(window.__forumBrowserIdentity));
  await writer.waitForTimeout(500);
  assert.equal(await writer.locator('#simple-status').filter({ hasText: 'Removed this key' }).count(), 0, 'No removal message once a new key is in use');
  assert.equal(await writer.locator('[data-action="undo-remove"]').isVisible(), false, 'No Undo once a new key is in use');
  await writer.evaluate(() => ['username', 'private_key', 'public_key', 'fingerprint', 'published_fingerprint'].forEach(n => localStorage.removeItem('forum_pki_' + n)));
  await writer.reload();
  await writer.locator('[data-action="undo-remove"]').waitFor();
  assert.deepEqual(laterErrors, []);
  await later.close();
  console.log('browser_keychain: ok');
} finally {
  await browser?.close();
  server.kill();
}
