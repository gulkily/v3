// Two real instances in one browser: a source and a connected local development copy.
// In the copy, Alice writes to Bob. The message is saved there at once and sent to the source
// with the same ID; once accepted, both copies show the source's time. With the relay blocked,
// the message stays "Not sent yet" across a reload, encrypted with the copy's keys; Send now
// re-encrypts it for the source's current keys and sends it once. Bob can read both on the source.
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile } from 'node:fs/promises';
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
const root = await mkdtemp(join(tmpdir(), 'local-message-send-'));
const sourceRoot = join(root, 'source'), localRoot = join(root, 'local');
await mkdir(sourceRoot); await mkdir(localRoot);
const fixture = input => {
  const result = spawnSync('php', [join(project, 'tests/Support/private_message_history_sync_fixture.php'), sourceRoot],
    { input: JSON.stringify(input), encoding: 'utf8', env: { ...process.env, FORUM_SECRETS_PATH: join(root, 'unused.php') } });
  assert.equal(result.status, 0, result.stderr); return result.stdout;
};
const php = code => {
  const result = spawnSync('php', ['-r', 'require ' + JSON.stringify(join(project, 'autoload.php')) + ';' + code], { encoding: 'utf8' });
  assert.equal(result.status, 0, result.stderr + result.stdout); return result.stdout;
};
async function key(name) {
  const pair = await pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored' });
  const publicKey = await pgp.readKey({ armoredKey: pair.publicKey });
  return { ...pair, name, fingerprint: publicKey.getFingerprint(), public: publicKey, private: await pgp.readPrivateKey({ armoredKey: pair.privateKey }) };
}
async function freePort() {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise(done => socket.close(done)); return port;
}
const sign = (who, text) => pgp.createMessage({ text }).then(message => pgp.sign({ message, signingKeys: who.private, detached: true }));
async function json(response, status = 200) { assert.equal(response.status(), status, await response.text()); return response.json(); }

const [alice, bob] = await Promise.all(['alice', 'bob'].map(key));
fixture({ action: 'init' });
const sourcePort = await freePort(), localPort = await freePort();
const base = `http://127.0.0.1:${sourcePort}`, local = `http://127.0.0.1:${localPort}`;
const servers = [];
servers.push(spawn('php', ['-d', `session.save_path=${sourceRoot}/sessions`, '-S', `127.0.0.1:${sourcePort}`, join(project, 'tests/Support/private_message_browser_router.php')], {
  env: { ...process.env, PRIVATE_MESSAGE_TEST_ROOT: sourceRoot, FORUM_SECRETS_PATH: join(root, 'unused.php'),
    PRIVATE_MESSAGE_DATABASE_PATH: join(sourceRoot, 'state/private/messages.sqlite3'),
    PRIVATE_MESSAGE_HISTORY_SYNC_DATABASE_PATH: join(sourceRoot, 'state/private/message_history_sync.sqlite3'),
    VISITOR_STATISTICS_DATABASE_PATH: join(sourceRoot, 'visitors.sqlite3') }, stdio: ['ignore', 'ignore', 'pipe'] }));

php(`ForumRewrite\\Support\\LocalRepositoryBootstrap::initializeLocalRepository(${JSON.stringify(project)}, ${JSON.stringify(join(localRoot, 'repository'))});`);
await writeFile(join(localRoot, 'secrets.php'), '<?php return [];');
const localEnv = { ...process.env, V3_DEV_LOG: '1', FORUM_REPOSITORY_ROOT: join(localRoot, 'repository'),
    FORUM_DATABASE_PATH: join(localRoot, 'cache/index.sqlite3'), FORUM_STATIC_HTML_ROOT: join(localRoot, 'static'),
    FORUM_TASK_QUEUE_DATABASE_PATH: join(localRoot, 'private/tasks.sqlite3'),
    FORUM_SECRETS_PATH: join(localRoot, 'secrets.php'), FORUM_APPROVED_MEMBERS_ONLY: 'false', FAST_SCORING_ENABLED: 'false',
    PRIVATE_MESSAGE_DATABASE_PATH: join(localRoot, 'private/messages.sqlite3'),
    PRIVATE_MESSAGE_HISTORY_SYNC_DATABASE_PATH: join(localRoot, 'private/message_history_sync.sqlite3'),
    VISITOR_STATISTICS_DATABASE_PATH: join(localRoot, 'visitors.sqlite3') };
servers.push(spawn('php', ['-S', `127.0.0.1:${localPort}`, join(project, 'public/router.php')], {
  cwd: join(project, 'public'), env: localEnv, stdio: ['ignore', 'ignore', 'pipe'] }));
let log = ''; for (const server of servers) server.stderr.on('data', data => { log += data; });
let browser, page;
const errors = [];
async function waitFor(url) { for (let n = 0; n < 100; n++) { try { await fetch(url); return; } catch { await new Promise(done => setTimeout(done, 100)); } } throw Error('No server at ' + url); }
async function device(who, at) {
  const ctx = await browser.newContext({ viewport: { width: 1100, height: 800 }, serviceWorkers: 'block' });
  await ctx.addInitScript(({ name, publicKey, privateKey, fingerprint, origin }) => {
    if (location.origin !== origin) return;
    for (const [k, v] of Object.entries({ username: name, public_key: publicKey, private_key: privateKey, fingerprint: fingerprint.toUpperCase(), published_fingerprint: fingerprint.toUpperCase() })) localStorage.setItem('forum_pki_' + k, v);
  }, { name: who.name, publicKey: who.publicKey, privateKey: who.privateKey, fingerprint: who.fingerprint, origin: at });
  ctx.on('page', page => page.on('pageerror', error => errors.push(error.message)));
  return ctx;
}
const status = page => page.locator('[data-local-pull-status]');
const summary = page => page.locator('[data-local-pull-summary]');

try {
  await waitFor(base + '/api/version'); await waitFor(local + '/api/version');
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
  const anonymous = await browser.newContext();
  for (const who of [alice, bob]) {
    const prepared = await json(await anonymous.request.post(base + '/api/prepare_identity', { data: { public_key: who.publicKey } }));
    await json(await anonymous.request.post(base + '/api/create_identity', { data: { prepare_token: prepared.prepare_token, canonical_record: prepared.canonical_record, detached_signature: await sign(who, prepared.canonical_record) } }));
  }
  fixture({ action: 'seed-approvals', fingerprints: [alice.fingerprint, bob.fingerprint] });
  spawnSync('git', ['-C', join(sourceRoot, 'repository'), 'add', '-A'], { encoding: 'utf8' });
  spawnSync('git', ['-C', join(sourceRoot, 'repository'), '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-qm', 'Fixture approvals'], { encoding: 'utf8' });
  // One earlier message from Bob, so the conversation exists after the pull.
  const envelope = await pgp.encrypt({ message: await pgp.createMessage({ text: 'Hello from Bob' }), encryptionKeys: [alice.public, bob.public], signingKeys: bob.private, format: 'armored' });
  fixture({ action: 'messages', messages: [{ id: 'from-bob', time: '2026-11-10T12:00:00Z', sender: 'bob', recipient: 'alice', fingerprint: bob.fingerprint, envelope }] });

  // Connect: key handoff, import (with the worker), pull, trust, saved copies, connection note.
  const ctx = await device(alice, base);
  ctx.on('weberror', error => errors.push(String(error.error())));
  page = await ctx.newPage();
  await page.goto(local + '/local/?source=' + encodeURIComponent(base));
  const [popup] = await Promise.all([page.waitForEvent('popup'), page.getByRole('button', { name: /^Connect to / }).click()]);
  await popup.getByRole('button', { name: 'Use it there' }).click();
  // Run the task worker whenever Connect waits for an import, as `./v3 start` would.
  const connected = status(page).filter({ hasText: 'Connected. Open Messages' });
  for (let n = 0; n < 240 && !(await connected.isVisible()); n++) {
    if (/Importing public content/.test(await status(page).textContent())) {
      const worker = spawn('php', [join(project, 'scripts/task_queue.php'), 'run', '--limit=1'], { cwd: project, env: localEnv, stdio: ['ignore', 'pipe', 'pipe'] });
      let workerOutput = ''; worker.stdout.on('data', d => { workerOutput += d; }); worker.stderr.on('data', d => { workerOutput += d; });
      assert.equal((await once(worker, 'exit'))[0], 0, workerOutput);
    }
    await page.waitForTimeout(1000);
  }
  await connected.waitFor({ timeout: 10000 });
  const note = JSON.parse(readFileSync(join(localRoot, 'private/local_connection.json'), 'utf8'));
  assert.deepEqual([note.source, note.identity_id, note.username_token], [base, 'openpgp:' + alice.fingerprint.toLowerCase(), 'alice']);

  const sourceDb = join(sourceRoot, 'state/private/messages.sqlite3'), localDb = join(localRoot, 'private/messages.sqlite3');
  const row = (db, id) => JSON.parse(php(`$p=new PDO('sqlite:${db}');$q=$p->prepare('SELECT * FROM private_messages WHERE message_id=?');$q->execute([${JSON.stringify(id)}]);echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));`));
  const delivery = id => JSON.parse(php(`$p=new PDO('sqlite:${localDb}');$q=$p->prepare('SELECT * FROM private_message_deliveries WHERE message_id=?');$q->execute([${JSON.stringify(id)}]);echo json_encode($q->fetch(PDO::FETCH_ASSOC));`));
  const readableBy = async (who, armored) => (await pgp.decrypt({ message: await pgp.readMessage({ armoredMessage: armored }), decryptionKeys: who.private })).data;
  const transcript = page.locator('[data-role="private-message-transcript"]');
  const card = text => transcript.locator('[data-private-message-id]').filter({ hasText: text });
  const write = async text => {
    await page.locator('[data-private-message-form] [name="plaintext"]').fill(text);
    await page.locator('[data-private-message-form] button[type="submit"]').click();
  };

  // 1. Send: saved here, sent to the source with the same ID; both show the source's time.
  await page.goto(local + '/messages/conversation/bob');
  await card('Hello from Bob').waitFor({ timeout: 60000 });
  assert.equal(await page.locator('[data-local-source]').getAttribute('data-local-source'), base);
  await write('hi from the local copy');
  const sent = card('hi from the local copy');
  await sent.waitFor({ timeout: 60000 });
  await page.waitForFunction(() => { const c = [...document.querySelectorAll('[data-private-message-id]')].find(n => n.textContent.includes('hi from the local copy')); return c && !c.dataset.deliveryState && !c.querySelector('[data-role="send-status"]'); }, null, { timeout: 60000 });
  const firstId = await sent.getAttribute('data-private-message-id');
  const [onSource] = row(sourceDb, firstId), [here] = row(localDb, firstId);
  assert.ok(onSource, 'The message is on the source');
  assert.equal(here.created_at, onSource.created_at, 'Both copies show the source time');
  assert.equal(await sent.getAttribute('data-created-at'), onSource.created_at);
  assert.equal(delivery(firstId).state, 'sent');
  assert.equal(await readableBy(bob, onSource.encrypted_envelope), 'hi from the local copy');
  await page.screenshot({ path: join(root, 'sent-desktop.png'), fullPage: true });

  // 2. Relay blocked: saved with this copy's keys, Not sent yet, also after a reload.
  await page.route('**/local/remote', route => route.abort());
  await write('hi while the source is down');
  const waiting = card('hi while the source is down');
  await waiting.locator('[data-role="send-status"]').filter({ hasText: 'Not sent yet' }).waitFor({ timeout: 60000 });
  const secondId = await waiting.getAttribute('data-private-message-id');
  assert.deepEqual([delivery(secondId).state, delivery(secondId).reencrypt], ['waiting', 1]);
  assert.equal(row(sourceDb, secondId).length, 0, 'Nothing reached the source');
  assert.equal(await waiting.locator('details.local-send-details').evaluate(node => node.open), false, 'Details start closed');
  assert.match(await waiting.locator('details.local-send-details pre').textContent(), /step: local send: /);
  await page.reload();
  await page.unroute('**/local/remote');
  const reloaded = card('hi while the source is down');
  await reloaded.waitFor({ timeout: 60000 });
  assert.equal(await reloaded.getAttribute('data-delivery-state'), 'waiting', 'The mark is in the first paint');
  assert.equal(await reloaded.getAttribute('data-delivery-reencrypt'), '1');
  await page.setViewportSize({ width: 390, height: 844 });
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
  await page.screenshot({ path: join(root, 'waiting-mobile.png'), fullPage: true });
  await page.setViewportSize({ width: 1100, height: 800 });

  // 3. Send now: re-encrypted for the source's current keys, sent once, the mark gone.
  await reloaded.getByRole('button', { name: 'Send now' }).click();
  await page.waitForFunction(id => { const c = document.querySelector(`[data-private-message-id="${id}"]`); return c && !c.dataset.deliveryState && !c.querySelector('[data-role="send-status"]'); }, secondId, { timeout: 60000 });
  const [late] = row(sourceDb, secondId);
  assert.equal(row(sourceDb, secondId).length, 1);
  assert.equal(await readableBy(bob, late.encrypted_envelope), 'hi while the source is down');
  assert.equal(row(localDb, secondId)[0].encrypted_envelope, late.encrypted_envelope, 'The local copy keeps the re-encrypted envelope');
  assert.deepEqual([delivery(secondId).state, delivery(secondId).reencrypt], ['sent', 0]);
  // Send now again after a reload: nothing to do, still one copy.
  await page.reload();
  assert.equal(await card('hi while the source is down').getAttribute('data-delivery-state'), 'sent');
  assert.equal(row(sourceDb, secondId).length, 1);

  // 4. Waiting, then Bob adds a key on the source: Pull sends it first, re-encrypted, so the new key reads it.
  await page.route('**/local/remote', route => route.abort());
  await write('hi before your new key');
  const beforeKey = card('hi before your new key');
  await beforeKey.locator('[data-role="send-status"]').filter({ hasText: 'Not sent yet' }).waitFor({ timeout: 60000 });
  const thirdId = await beforeKey.getAttribute('data-private-message-id');
  await page.unroute('**/local/remote');
  const bobNew = await key('bob');
  const preparedNew = await json(await anonymous.request.post(base + '/api/prepare_identity', { data: { public_key: bobNew.publicKey } }));
  await json(await anonymous.request.post(base + '/api/create_identity', { data: { prepare_token: preparedNew.prepare_token, canonical_record: preparedNew.canonical_record, detached_signature: await sign(bobNew, preparedNew.canonical_record) } }));
  fixture({ action: 'seed-approvals', fingerprints: [alice.fingerprint, bob.fingerprint, bobNew.fingerprint] });

  // 5. Two messages written here before sending existed (no record): asked about once after the pull.
  const earlier = async (id, text, minute, encryptionKeys = [alice.public, bob.public]) => {
    const armored = await pgp.encrypt({ message: await pgp.createMessage({ text }), encryptionKeys, signingKeys: alice.private, format: 'armored' });
    php(`(new ForumRewrite\\Messaging\\PrivateMessageStore(new PDO('sqlite:${localDb}')))->storeEnvelope(${JSON.stringify(id)}, '2026-11-20T10:0${minute}:00Z', 'alice', 'bob', ${JSON.stringify('openpgp:' + alice.fingerprint.toLowerCase())}, ${JSON.stringify(armored)});`);
  };
  await earlier('earlier-send', 'written here before sending existed', 1);
  await page.goto(local + '/local/?source=' + encodeURIComponent(base));
  await status(page).filter({ hasText: 'Connected as alice' }).waitFor({ timeout: 60000 });
  await page.getByRole('button', { name: 'Pull new messages' }).click();
  await status(page).filter({ hasText: 'Connected. Open Messages' }).waitFor({ timeout: 120000 });
  assert.match(await summary(page).textContent(), /^Sent 1 waiting · Pulled: 0 new/);
  const [third] = row(sourceDb, thirdId);
  assert.equal(await readableBy(bobNew, third.encrypted_envelope), 'hi before your new key', 'A key added after the import reads it');
  const earlierBox = page.locator('[data-local-earlier]');
  // "Connected." shows just before the pass asks about earlier messages; wait for the pass to end.
  const idle = () => page.waitForFunction(() => document.querySelector('[data-local-pull-start]').getAttribute('aria-disabled') !== 'true', null, { timeout: 60000 });
  await earlierBox.getByText('1 message you wrote here isn’t on 127.0.0.1').waitFor();
  await page.locator('[data-local-pull]').screenshot({ path: join(root, 'earlier.png') });
  await earlierBox.getByRole('button', { name: 'Send it' }).click();
  await status(page).filter({ hasText: 'Sent 1 message to' }).waitFor({ timeout: 60000 });
  const [earlierOnSource] = row(sourceDb, 'earlier-send');
  assert.equal(await readableBy(bobNew, earlierOnSource.encrypted_envelope), 'written here before sending existed', 'Sent them is re-encrypted for current keys');
  assert.equal(delivery('earlier-send').state, 'sent');
  // Leave them here: kept, and not asked again.
  await idle();
  await earlier('earlier-keep', 'keep this one here', 2);
  await page.getByRole('button', { name: 'Pull new messages' }).click();
  await earlierBox.getByText('1 message you wrote here isn’t on').waitFor({ timeout: 120000 });
  await earlierBox.getByRole('button', { name: 'Leave it here' }).click();
  await page.waitForFunction(() => document.querySelector('[data-local-earlier]').hidden);
  assert.equal(delivery('earlier-keep').state, 'kept_local');
  assert.equal(row(sourceDb, 'earlier-keep').length, 0);
  await page.getByRole('button', { name: 'Pull new messages' }).click();
  await status(page).filter({ hasText: 'Connected. Open Messages' }).waitFor({ timeout: 120000 });
  assert.match(await summary(page).textContent(), /^Pulled: 0 new/);
  assert.equal(await earlierBox.isHidden(), true, 'Not asked again');

  // 6. Written here with an older key of Alice's (as before Connect replaced it), not to her current one.
  //    With that key set aside in this browser, it is re-encrypted and sent; with no key that opens
  //    it, it is kept here, the Pull still completes, and Send now works once a key is available.
  await idle();
  const oldAlice = await key('alice'), stranger = await key('alice');
  await earlier('earlier-old-key', 'written with the old local key', 3, [oldAlice.public, bob.public]);
  await earlier('earlier-no-key', 'written with a key this browser lacks', 4, [stranger.public, bob.public]);
  await page.evaluate(old => {
    localStorage.setItem('forum_pki_previous_private_key', old.privateKey);
    localStorage.setItem('forum_pki_previous_fingerprint', old.fingerprint);
  }, { privateKey: oldAlice.privateKey, fingerprint: oldAlice.fingerprint });
  await page.getByRole('button', { name: 'Pull new messages' }).click();
  await earlierBox.getByText('2 messages you wrote here aren’t on').waitFor({ timeout: 120000 });
  await earlierBox.getByRole('button', { name: 'Send them' }).click();
  await status(page).filter({ hasText: 'Sent 1 message to' }).waitFor({ timeout: 60000 });
  assert.match(await status(page).textContent(), /1 message written here was kept here only: no key in this browser can open it/);
  const keptDetails = await page.locator('[data-local-pull-details] pre').textContent();
  for (const line of ['step: local send: re-encrypt', 'message_id: earlier-no-key', 'keys_tried: ' + alice.fingerprint.toUpperCase() + ', ' + oldAlice.fingerprint.toUpperCase()]) {
    assert(keptDetails.includes(line), 'Details include ' + line + '\n' + keptDetails);
  }
  assert.doesNotMatch(keptDetails, /PRIVATE KEY/);
  assert.equal(await readableBy(bobNew, row(sourceDb, 'earlier-old-key')[0].encrypted_envelope), 'written with the old local key');
  assert.equal(delivery('earlier-no-key').state, 'kept_local');
  assert.equal(row(sourceDb, 'earlier-no-key').length, 0, 'An envelope for keys we cannot open is never sent');
  // A later Pull is not blocked or asked again.
  await idle();
  await page.getByRole('button', { name: 'Pull new messages' }).click();
  await status(page).filter({ hasText: 'Connected. Open Messages' }).waitFor({ timeout: 120000 });
  assert.match(await summary(page).textContent(), /^Pulled: 0 new/);
  assert.equal(await earlierBox.isHidden(), true);
  // The card says so; Send now works from a browser that holds the key.
  await page.goto(local + '/messages/conversation/bob');
  const keptCard = page.locator('[data-private-message-id="earlier-no-key"]');
  await keptCard.locator('[data-role="send-status"]').filter({ hasText: 'Kept here only' }).waitFor({ timeout: 60000 });
  await page.evaluate(other => {
    localStorage.setItem('forum_pki_previous_private_key', other.privateKey);
    localStorage.setItem('forum_pki_previous_fingerprint', other.fingerprint);
  }, { privateKey: stranger.privateKey, fingerprint: stranger.fingerprint });
  await keptCard.getByRole('button', { name: 'Send now' }).click();
  await page.waitForFunction(() => { const c = document.querySelector('[data-private-message-id="earlier-no-key"]'); return c && !c.dataset.deliveryState && !c.querySelector('[data-role="send-status"]'); }, null, { timeout: 60000 });
  assert.equal(await readableBy(bobNew, row(sourceDb, 'earlier-no-key')[0].encrypted_envelope), 'written with a key this browser lacks');
  assert.equal(delivery('earlier-no-key').state, 'sent');

  assert.deepEqual(errors, []);
  assert.doesNotMatch(log, /PRIVATE KEY BLOCK/);
  console.log('PASS local send: saved then sent with the same ID and time; relay blocked keeps it waiting across a reload; Send now re-encrypts and sends once; Pull sends waiting first for a key added later; earlier messages: Send it, Leave it here; Pull adds 0; an old key set aside re-encrypts, a key we lack keeps it here without blocking Pull, Send now later.  Artifacts: ' + root);
} catch (error) {
  console.error(log.split('\n').filter(line => !/Accepted|Closing|\[200\]|V3DEV\t200/.test(line)).slice(-60).join('\n'));
  if (page) console.error('PAGE:\n' + await page.locator('main').innerText().catch(() => '(no page)'));
  throw error;
} finally {
  if (browser) await browser.close();
  for (const server of servers) server.kill();
}
