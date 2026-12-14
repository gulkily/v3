import assert from 'node:assert/strict';
import { checkMessagingFeatureFlag, checkMessagingBackgroundGate } from './private_message_feature_flag.mjs';
import { mkdtemp, writeFile } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';
import { checkChatLayout } from './private_message_chat_layout.mjs';
import { checkCachedConversation } from './private_message_cached_conversation.mjs';
import { checkConversationTabBar } from './private_message_conversation_tabbar.mjs';
import { checkChatRecovery } from './private_message_chat_recovery.mjs';
import { checkHistory } from './private_message_history.mjs';
import { checkHistoryRecovery } from './private_message_history_recovery.mjs';
import { checkUnreadApi } from './private_message_unread_api.mjs';
import { checkUnreadIndicators } from './private_message_unread_ui.mjs';
import { checkSeenWindows } from './private_message_seen_windows.mjs';
import { checkSeenRecovery } from './private_message_seen_recovery.mjs';
import { checkUnavailable, checkUnavailableRecovery, checkUnavailableBoundaries } from './private_message_unavailable.mjs';
import { checkUnavailableSeen } from './private_message_unavailable_seen.mjs';

const project = resolve(new URL('../..', import.meta.url).pathname);
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const openpgp = globalThis.openpgp;
const root = await mkdtemp(join(tmpdir(), 'private-message-browser-'));
const profiles = [];
async function identity(name) {
  const keys = await openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored' });
  const publicKey = await openpgp.readKey({ armoredKey: keys.publicKey });
  const result = { ...keys, name, fingerprint: publicKey.getFingerprint(), public: publicKey,
    private: await openpgp.readPrivateKey({ armoredKey: keys.privateKey }) };
  profiles.push({ name, fingerprint: result.fingerprint, publicKey: keys.publicKey });
  return result;
}
const alice = await identity('alice'), bob = await identity('bob'), outsider = await identity('outsider');
for (let i = 1; i <= 60; i++) profiles.push({ name: 'user-' + String(i).padStart(2, '0'), fingerprint: bob.fingerprint, publicKey: bob.publicKey });
profiles.push({ name: 'pending', fingerprint: bob.fingerprint, publicKey: bob.publicKey });
profiles.push({ name: 'keyless', fingerprint: bob.fingerprint, publicKey: '' });
const encrypt = (signer, text) => openpgp.createMessage({ text }).then(message => openpgp.encrypt({
  message, encryptionKeys: [alice.public, bob.public], signingKeys: signer.private, format: 'armored',
}));
const incoming = await encrypt(bob, 'Incoming fixture preview'), outgoing = await encrypt(alice, 'Outgoing fixture preview');
function seed(data) {
  const result = spawnSync('php', [join(project, 'tests/Support/private_message_browser_fixture.php'), root], {
    input: JSON.stringify(data), encoding: 'utf8', env: { ...process.env, FORUM_SECRETS_PATH: join(root, 'unused-secrets.php') },
  });
  assert.equal(result.status, 0, result.stderr);
}
seed({ profiles, incoming, outgoing });
const socket = createServer().listen(0, '127.0.0.1');
await once(socket, 'listening');
const port = socket.address().port;
await new Promise(resolve => socket.close(resolve));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/private_message_browser_router.php')], {
  env: { ...process.env, PRIVATE_MESSAGE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused-secrets.php'),
    PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'state/private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
  stdio: ['ignore', 'ignore', 'pipe'],
});
let serverLog = '';
server.stderr.on('data', data => { serverLog += data; });
let browser;
try {
  for (let attempt = 0; attempt < 50; attempt++) {
    try { await fetch(base + '/api/version'); break; } catch { await new Promise(resolve => setTimeout(resolve, 100)); }
  }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const context = await browser.newContext({ viewport: { width: 1100, height: 800 }, timezoneId: 'America/New_York', serviceWorkers: 'block' });
  const unauthenticated = await context.request.get(base + '/api/private_messages/conversations');
  assert.equal(unauthenticated.status(), 401);
  assert.match(unauthenticated.headers()['cache-control'], /no-store/);
  const deniedHistory = await context.request.get(base + '/api/private_messages/conversation?username_token=bob');
  assert.equal(deniedHistory.status(), 401);
  assert.match(deniedHistory.headers()['cache-control'], /no-store/);
  for (const method of ['unread', 'read']) {
    const denied = await context.request[method === 'read' ? 'post' : 'get'](base + '/api/private_messages/' + method);
    assert.equal(denied.status(), 401);
    assert.match(denied.headers()['cache-control'], /no-store/);
  }
  async function authenticate(ctx, who) {
    const challenge = (await (await ctx.request.get(base + '/api/auth_challenge')).text()).match(/challenge=(\w+)/)[1];
    const signature = await openpgp.sign({ message: await openpgp.createMessage({ text: challenge }), signingKeys: who.private, detached: true });
    const response = await ctx.request.post(base + '/api/authenticate_identity', { data: {
      challenge, detached_signature: signature, identity_id: 'openpgp:' + who.fingerprint,
    } });
    assert.equal(response.status(), 200, await response.text());
  }
  await authenticate(context, alice);
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.addInitScript(({ publicKey, privateKey, fingerprint }) => {
    if (!localStorage.getItem('forum_pki_private_key')) {
      for (const [key, value] of Object.entries({ username: 'alice', public_key: publicKey, private_key: privateKey,
        fingerprint: fingerprint.toUpperCase(), published_fingerprint: fingerprint.toUpperCase() })) {
        localStorage.setItem('forum_pki_' + key, value);
      }
    }
  }, { publicKey: alice.publicKey, privateKey: alice.privateKey, fingerprint: alice.fingerprint });
  await page.goto(base + '/');
  await page.getByRole('link', { name: 'Messages', exact: true }).click();
  await page.waitForFunction(() => document.querySelector('[data-role="list-status"]').textContent === '25 conversations loaded.');
  const list = page.locator('[data-role="rows"] [data-conversation-row]');
  assert.equal(await list.count(), 25);
  assert.match(await list.first().innerText(), /Outgoing fixture preview/);
  seed({ action: 'arrive', envelope: incoming });
  let failLoad = true;
  await page.route('**/api/private_messages/conversations?*', route => failLoad ? route.abort() : route.continue());
  await page.getByRole('button', { name: 'Load more', exact: true }).click();
  await page.getByRole('button', { name: 'Retry loading' }).waitFor({ state: 'visible' });
  failLoad = false;
  await page.getByRole('button', { name: 'Retry loading' }).click();
  await page.waitForFunction(() => document.querySelector('[data-role="list-status"]').textContent === '50 conversations loaded.');
  await page.getByRole('button', { name: 'Load more', exact: true }).click();
  await page.getByText('All conversations loaded.', { exact: true }).waitFor();
  assert.equal(await list.count(), 60);
  assert.equal(new Set(await list.evaluateAll(rows => rows.map(row => row.dataset.counterpart))).size, 60);
  assert.equal(await list.last().getAttribute('data-message-id'), 'fixture-01');
  await page.reload();
  await page.waitForFunction(() => document.querySelector('[data-role="list-status"]').textContent === '25 conversations loaded.');
  assert.equal(await list.first().getAttribute('data-message-id'), 'arrival');
  async function assertNoNewMessage(target) {
    assert.equal(await target.locator('[data-role="new-message"], [data-role="recipient-form"], [data-action="new-message"]').count(), 0,
      'Recipient controls must be absent, including from keyboard navigation');
  }
  await assertNoNewMessage(page);
  await page.goto(base + '/messages/');
  await page.locator('[data-conversation-list]').waitFor();
  await assertNoNewMessage(page);
  await page.getByRole('link', { name: 'Users', exact: true }).click();
  // Users rows and the person page's Message button (cycle 7) lead to the conversation.
  await page.locator('.thread-row__title a[href="/user/bob"]').click();
  await page.getByRole('button', { name: 'Message', exact: true }).click();
  await page.waitForURL(/\/messages\/conversation\/bob\??$/);
  await page.locator('[data-private-message-composer] textarea').fill('Started from user page');
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.locator('[data-private-message-id] [data-role="private-message-plaintext"]').filter({ hasText: 'Started from user page' }).waitFor();
  await page.getByRole('link', { name: 'Messages', exact: true }).click();
  await list.filter({ has: page.locator('[data-role="counterpart"]', { hasText: 'bob' }) }).locator('a').click();
  await page.waitForURL('**/messages/conversation/bob');
  assert.equal(await page.evaluate(() => document.activeElement === document.querySelector('textarea')), false, 'Opening chat must not autofocus');
  await page.evaluate(() => {
    window.chatDocumentMarker = 'same-document';
    document.addEventListener('private-message-sent', event => { window.lastChatConfirmation = event.detail; });
  });
  await page.locator('textarea[name="plaintext"]').fill('Browser first message');
  let failSend = true;
  await page.route('**/api/private_messages', route => failSend ? route.fulfill({ status: 503, json: { status: 'error', error: 'Test delivery failure' } }) : route.continue());
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.getByText(/Test delivery failure/).waitFor();
  assert.equal(await page.locator('textarea').inputValue(), 'Browser first message');
  failSend = false;
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.locator('[data-private-message-id] [data-role="private-message-plaintext"]').filter({ hasText: 'Browser first message' }).waitFor();
  await page.locator('textarea').fill('Browser follow-up');
  await page.getByRole('button', { name: 'Send', exact: true }).click();
  await page.locator('[data-private-message-id] [data-role="private-message-plaintext"]').filter({ hasText: 'Browser follow-up' }).waitFor();
  assert.equal(await page.evaluate(() => window.chatDocumentMarker), 'same-document', 'Successful sends must not reload');
  await page.evaluate(() => document.querySelector('[data-private-message-composer]').dispatchEvent(new CustomEvent('private-message-sent', { bubbles: true, cancelable: true, detail: window.lastChatConfirmation })));
  assert.equal(await page.locator('[data-private-message-id]').count(), 3, 'Repeated confirmation must not append twice');
  if (process.env.PRIVATE_MESSAGE_DENSITY_BASELINE === '1') {
    const density = await page.locator('[data-private-message-id]').evaluateAll(cards => {
      for (const card of cards) card.querySelector('[data-role="private-message-plaintext"]').textContent = 'A representative short message.';
      return { viewport: innerHeight, cardHeights: cards.map(card => card.getBoundingClientRect().height) };
    });
    await writeFile(join(root, 'chat-density-baseline.json'), JSON.stringify(density));
    await page.screenshot({ path: join(root, 'chat-before.png'), fullPage: true });
    console.log('Chat baseline:', JSON.stringify(density));
  }
  assert.equal(await page.locator('[data-private-message-history-status]').count(), 0);
  assert.equal(await page.getByRole('button', { name: 'Retry history', exact: true }).count(), 0);
  await page.route('**/api/private_messages/history_sync/**', route => route.fulfill({ status: 503, json: { status: 'error' } }));
  // The sends above can leave the server's history rate limit (429) in force, and the client then defers its next run.
  // Reloading under the failing route starts the client without that deferral, so the refresh below really runs.
  // The pacing record is shared through localStorage and survives a reload, so clear it too.
  await page.evaluate(() => Object.keys(localStorage).filter(key => key.startsWith('forum_history_pacing:')).forEach(key => localStorage.removeItem(key)));
  await page.reload();
  await page.locator('[data-private-message-composer] textarea').waitFor();
  await page.locator('textarea').fill('Draft survives background history retry');
  await page.locator('textarea').focus();
  await page.evaluate(() => window.ForumPrivateMessageHistorySync.refresh());
  assert.equal(await page.evaluate(() => window.ForumPrivateMessageHistorySync.state().state), 'error');
  assert.equal(await page.locator('textarea').inputValue(), 'Draft survives background history retry');
  assert.equal(await page.evaluate(() => document.activeElement === document.querySelector('textarea')), true);
  await page.setViewportSize({ width: 375, height: 800 });
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
  await page.screenshot({ path: join(root, 'history-sync-silent-mobile.png'), fullPage: true });
  await page.unroute('**/api/private_messages/history_sync/**');
  await page.locator('textarea').fill('');
  await page.setViewportSize({ width: 1100, height: 800 });
  console.log('Checking checkChatLayout');
  await checkChatLayout(page, root);
  console.log('Checking checkCachedConversation');
  await checkCachedConversation(page, base);
  console.log('Checking checkConversationTabBar');
  await page.goto(base + '/messages/conversation/bob');
  await checkConversationTabBar(page, base);
  console.log('Checking checkChatRecovery');
  await checkChatRecovery(page, context, base, root, seed, {
    valid: incoming,
    long: await encrypt(bob, 'Long incoming line\n' + 'longword'.repeat(100)),
    invalid: await encrypt(outsider, 'Unverified chat secret'),
    unsigned: await openpgp.encrypt({ message: await openpgp.createMessage({ text: 'Unsigned chat secret' }), encryptionKeys: [alice.public, bob.public], format: 'armored' }),
  });
  await page.getByRole('link', { name: 'Back to Messages' }).click();
  await page.waitForURL('**/messages');
  await page.waitForFunction(() => document.querySelector('[data-role="list-status"]').textContent === '25 conversations loaded.');
  assert.equal(await list.first().getAttribute('data-counterpart'), 'bob');
  assert.match(await list.first().innerText(), /Browser follow-up/);
  await page.screenshot({ path: join(root, 'messages-desktop.png') });
  await page.setViewportSize({ width: 375, height: 812 });
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'List must fit mobile width');
  await list.first().locator('a').focus();
  assert.equal(await list.first().locator('a').evaluate(node => node === document.activeElement), true);
  await page.screenshot({ path: join(root, 'messages-mobile.png') });
  seed({ action: 'revoke' });
  const ineligibleHistory = await context.request.get(base + '/api/private_messages/conversation?username_token=user-60');
  assert.equal(ineligibleHistory.status(), 400);
  assert.match((await ineligibleHistory.json()).error, /no approved profile keys/);
  assert.match(ineligibleHistory.headers()['cache-control'], /no-store/);
  await page.goto(base + '/messages/conversation/user-60');
  await page.getByRole('heading', { name: 'Conversation Unavailable' }).waitFor();
  await page.getByRole('link', { name: 'Back to Messages' }).click();
  await page.waitForURL('**/messages');
  const unavailableRow = page.locator('[data-role="rows"] [data-counterpart="user-60"]');
  await unavailableRow.waitFor({ state: 'visible' });
  // A revoked recipient's old outgoing message can still verify against Alice's key.
  let failKey = true;
  await page.route('**/api/private_messages/recipient_keys?username_token=user-57&*', route => failKey ? route.abort() : route.continue());
  await page.reload();
  const retryRow = page.locator('[data-role="rows"] [data-counterpart="user-57"]');
  await retryRow.getByRole('button', { name: 'Retry preview' }).waitFor();
  failKey = false;
  await retryRow.getByRole('button', { name: 'Retry preview' }).click();
  // Verified rows show no check mark; the reader's state and the preview text show the recovery.
  await retryRow.locator('[data-role="verification"]:not([hidden])').waitFor({ state: 'attached' });
  assert.doesNotMatch(await retryRow.locator('[data-role="preview"]').innerText(), /Couldn’t/);
  seed({ action: 'bad-signature', envelope: await encrypt(outsider, 'Unverified secret') });
  await page.reload();
  await page.waitForFunction(() => document.querySelector('[data-role="list-status"]').textContent === '25 conversations loaded.');
  const bad = page.locator('[data-role="rows"] [data-counterpart="user-59"]');
  assert.match(await bad.innerText(), /Couldn’t verify preview/);
  assert.match(await bad.locator('[data-role="preview"]').getAttribute('title'), /signature.*not.*verified|not one of the sender’s approved keys/i);
  assert.doesNotMatch(await bad.innerText(), /Unverified secret/);
  for (const legacy of ['inbox', 'sent']) {
    const response = await context.request.get(base + '/messages/' + legacy, { maxRedirects: 0 });
    assert.equal(response.status(), 302);
    assert.equal(response.headers().location, '/messages');
  }
  const api = await context.request.get(base + '/api/private_messages/conversations');
  assert.match(api.headers()['cache-control'], /no-store/);
  assert.doesNotMatch(await api.text(), /Browser follow-up/);
  const invalidCursor = await context.request.get(base + '/api/private_messages/conversations?cursor[]=bad');
  assert.equal(invalidCursor.status(), 400);
  assert.equal((await invalidCursor.json()).restart, true);
  assert.equal((await context.request.post(base + '/api/private_messages/conversations')).status(), 405);
  const outsiderContext = await browser.newContext();
  await authenticate(outsiderContext, outsider);
  assert.equal((await (await outsiderContext.request.get(base + '/api/private_messages/conversations')).json()).conversations.length, 0);
  const emptyPage = await outsiderContext.newPage();
  emptyPage.on('pageerror', error => errors.push(error.message));
  for (const path of ['/messages', '/messages/']) {
    await emptyPage.goto(base + path);
    await emptyPage.getByText('No messages yet', { exact: true }).waitFor();
    await assertNoNewMessage(emptyPage);
  }
  await emptyPage.screenshot({ path: join(root, 'messages-empty.png') });
  await emptyPage.close();
  console.log('Checking checkHistory');
  await checkHistory(page, context, base, root, seed, incoming, {
    long: await encrypt(bob, 'Older long message\n' + 'A long history line.\n'.repeat(30)),
    invalid: await encrypt(outsider, 'Unverified older secret'),
  });
  console.log('Checking checkHistoryRecovery');
  await checkHistoryRecovery(page);
  // /user/bob offers a Message button (cycle 7); the key profile page keeps its own composer.
  for (const path of ['/profiles/openpgp-' + bob.fingerprint]) {
    await page.goto(base + path);
    await page.locator('[data-private-message-composer] textarea').fill('Shared composer compatibility');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await page.getByText('Private message sent.', { exact: true }).waitFor();
    assert.equal(new URL(page.url()).pathname, path);
    assert.equal(await page.locator('[data-private-message-composer] textarea').inputValue(), '');
  }
  console.log('Checking checkUnreadApi');
  await checkUnreadApi(context, outsiderContext, base, seed, incoming);
  console.log('Checking checkUnreadIndicators');
  await checkUnreadIndicators(page, context, base, root);
  console.log('Checking checkSeenWindows');
  await checkSeenWindows(page, context, base, seed, incoming, await encrypt(outsider, 'Unverified seen secret'));
  const deviceContext = await browser.newContext({ viewport: { width: 1100, height: 800 }, serviceWorkers: 'block' });
  await authenticate(deviceContext, alice);
  await deviceContext.addInitScript(({ publicKey, privateKey, fingerprint }) => {
    for (const [key, value] of Object.entries({ username: 'alice', public_key: publicKey, private_key: privateKey,
      fingerprint: fingerprint.toUpperCase(), published_fingerprint: fingerprint.toUpperCase() })) localStorage.setItem('forum_pki_' + key, value);
  }, { publicKey: alice.publicKey, privateKey: alice.privateKey, fingerprint: alice.fingerprint });
  console.log('Checking checkSeenRecovery');
  await checkSeenRecovery(page, context, deviceContext, base, seed, incoming);
  await deviceContext.close();
  const unavailable = await openpgp.encrypt({ message: await openpgp.createMessage({ text: 'Unavailable fixture secret' }), encryptionKeys: [outsider.public], signingKeys: bob.private, format: 'armored' });
  const unavailableLayout = await checkUnavailable(page, context, base, root, seed, unavailable, await encrypt(outsider, 'Unverified group secret'));
  console.log('Checking checkUnavailableRecovery');
  await checkUnavailableRecovery(page, base, outsider.privateKey);
  console.log('Checking checkUnavailableSeen');
  await checkUnavailableSeen(context, base, seed, unavailable);
  await page.bringToFront();
  console.log('Checking checkUnavailableBoundaries');
  await checkUnavailableBoundaries(page, base, seed, unavailable, incoming);
  console.log('Checking messaging feature flag recovery');
  await checkMessagingFeatureFlag(page, context, base, seed);
  await checkMessagingBackgroundGate(page, context, base, seed);
  assert.deepEqual(errors, []);
  await writeFile(join(root, 'report.json'), JSON.stringify({ passed: true, checks: 'hidden recipient controls in empty/populated Messages and aliases, user-directory entry and first send, normal entry, inline encrypted replies, lost send acknowledgment/newer draft, isolated read recovery, invalid/missing signatures, delayed decryption/navigation, keyboard/zoom/scroll, shared composers, list/history snapshots, exact history coverage and anchoring within 5px, history restart/concurrent send, unread counts beyond 25 rows, signed read receipts, visible-window acknowledgment, unread 2-to-1 transition, hidden tabs/early navigation, backdated arrivals, lost read acknowledgment with pending send/newer draft, two-device convergence, reversed refreshes, identity changes, back navigation, authorization/no-store; compact unavailable groups, twenty-to-one collapse, sixty-message history joins, details/retry, real decryption recovery and split/merge/focus, grouped seen boundaries and recovery', unavailableLayout, screenshots: ['messages-empty.png', 'messages-desktop.png', 'messages-mobile.png', 'chat-desktop.png', 'chat-mobile.png', 'chat-recovery-mobile.png', 'history-loaded.png', 'history-mobile.png', 'unread-mobile.png', 'unavailable-mobile.png', 'unavailable-details-mobile.png'] }, null, 2));
  console.log(`Browser checks passed. Artifacts: ${root}`);
} catch (error) {
  console.error(`Browser artifacts: ${root}`);
  console.error(error);
  process.exitCode = 1;
} finally {
  if (browser) await browser.close();
  server.kill();
  await writeFile(join(root, 'server.log'), serverLog);
}
