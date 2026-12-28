// Audio attachments end to end at iPhone size: an approved key attaches a voice memo (M4A) from
// the composer's ··· menu, posts it, and the thread shows the play bar; the served file is the
// signed bytes, answers byte ranges (which Safari needs to play and seek) and downloads.
// Run: CHROMIUM_PATH=... node tests/browser/audio_end_to_end.mjs
// Add AUDIO_TEST_SITE=mitrapclub to upload a 320 kbps, seven-minute MP3 on MIT Rap Club.
// Set AUDIO_TEST_MP3 to use an encoder-generated seven-minute MP3 in that run.
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {mkdtemp} from 'node:fs/promises';
import {readFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {runInThisContext} from 'node:vm';
import {spawn, spawnSync} from 'node:child_process';
import {createServer} from 'node:net';
import {once} from 'node:events';
import {chromium} from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const root = await mkdtemp(join(tmpdir(), 'audio-e2e-'));
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const openpgp = globalThis.openpgp;
const keys = await openpgp.generateKey({type: 'ecc', curve: 'ed25519', userIDs: [{name: 'audio-author'}], format: 'armored'});
const fingerprint = (await openpgp.readKey({armoredKey: keys.publicKey})).getFingerprint();
const env = {...process.env, IMAGE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'), FAST_SCORING_ENABLED: 'false', FORUM_APP_VERSION_NOTIFICATION: 'false'};
const fixture = spawnSync('php', [join(project, 'tests/Support/image_browser_fixture.php'), root], {cwd: project, env, encoding: 'utf8', input: JSON.stringify({publicKey: keys.publicKey})});
assert.equal(fixture.status, 0, fixture.stderr + fixture.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const rapClub = env.AUDIO_TEST_SITE === 'mitrapclub';
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-d', rapClub ? 'upload_max_filesize=18M' : 'upload_max_filesize=9M', '-d', rapClub ? 'post_max_size=25M' : 'post_max_size=10M', '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/audio_browser_router.php')], {cwd: project, env});
let log = ''; server.stderr.on('data', b => { log += b; });
const frame = Buffer.alloc(960);
frame.set([0xff, 0xfb, 0xe4, 0xc4]); // Silent MPEG-1 Layer III frame, 320 kbps and 48 kHz.
const audio = rapClub
  ? (env.AUDIO_TEST_MP3 ? readFileSync(env.AUDIO_TEST_MP3) : Buffer.concat(Array(17_501).fill(frame)))
  : readFileSync(join(project, 'tests/fixtures/audio/voice.m4a'));
const extension = rapClub ? 'mp3' : 'm4a';
const duration = rapClub ? '7:00' : '0:02';
const contentType = rapClub ? 'audio/mpeg' : 'audio/mp4';
let browser;
try {
  for (let i = 0; i < 100; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 50)); } }
  browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox']});
  const context = await browser.newContext({serviceWorkers: 'block', hasTouch: true, viewport: {width: 390, height: 844}});
  await context.addInitScript(({keys, fingerprint}) => {
    localStorage.setItem('forum_pki_public_key', keys.publicKey); localStorage.setItem('forum_pki_private_key', keys.privateKey);
    localStorage.setItem('forum_pki_fingerprint', fingerprint); localStorage.setItem('forum_pki_published_fingerprint', fingerprint);
  }, {keys, fingerprint});
  const challenge = (await (await context.request.get(base + '/api/auth_challenge')).text()).match(/challenge=(\w+)/)[1];
  const signature = await openpgp.sign({message: await openpgp.createMessage({text: challenge}), signingKeys: await openpgp.readPrivateKey({armoredKey: keys.privateKey}), detached: true});
  assert.equal((await context.request.post(base + '/api/authenticate_identity', {data: {challenge, detached_signature: signature, identity_id: 'openpgp:' + fingerprint}})).status(), 200);

  const page = await context.newPage();
  const errors = []; page.on('pageerror', e => errors.push(e.message));
  await page.goto(base + '/compose/thread');
  const form = page.locator('[data-compose-form]').first();
  await form.locator('.audio-upload-choose:not([disabled])').waitFor({state: 'attached', timeout: 10000});
  await form.locator('.compose-action-menu-toggle').click();
  const chooser = page.waitForEvent('filechooser');
  await form.locator('.audio-upload-choose').click();
  await (await chooser).setFiles({name: 'Recording.' + extension, mimeType: contentType, buffer: audio});
  await page.waitForFunction(expected => document.querySelector('[data-role="audio-upload-meta"]').textContent.startsWith(expected + ' ·'), duration);
  await form.locator('[name="body"]').fill('Friday verse, take two');
  await form.locator('[name="subject"]').fill('Voice memo test');
  const upload = page.waitForResponse(response => new URL(response.url()).pathname === '/api/create_prepared_post');
  await form.locator('.compose-form-actions > button[type="submit"]').click();
  const uploaded = await upload;
  if (!uploaded.ok()) assert.fail(await uploaded.text());
  await page.waitForURL(/\/threads\//, {timeout: 20000});

  const player = page.locator('[data-post-audio]').first();
  await player.waitFor();
  assert.equal(await player.locator('.post-audio__bar').isVisible(), true, 'the play bar shows');
  assert.equal(await page.locator('audio:visible').count(), 0, 'native controls swapped out');
  assert.equal(await player.locator('.post-audio__time').textContent(), '0:00 / ' + duration);
  const hash = createHash('sha256').update(audio).digest('hex');
  assert.equal(await player.getAttribute('data-audio-reference'), hash, 'the post names the memo by its hash');
  assert.ok(await page.getByText('Friday verse, take two').isVisible());

  const src = await player.locator('audio').getAttribute('src');
  const whole = await context.request.get(base + src);
  assert.equal(whole.status(), 200);
  assert.equal(whole.headers()['content-type'], contentType);
  assert.equal(whole.headers()['accept-ranges'], 'bytes');
  assert.equal(createHash('sha256').update(await whole.body()).digest('hex'), hash, 'served bytes are the signed bytes');
  const probe = await context.request.get(base + src, {headers: {Range: 'bytes=0-1'}});
  assert.equal(probe.status(), 206, 'Safari-style range probe');
  assert.equal(probe.headers()['content-range'], `bytes 0-1/${audio.length}`);
  const download = await context.request.get(base + (await player.locator('.post-audio__download').getAttribute('href')));
  assert.equal(download.headers()['content-disposition'], `attachment; filename="${hash}.${extension}"`, 'named by its hash, like images');

  // A reply with audio, from the thread page: it posts the ordinary way, not as a pending card.
  const reply = page.locator('[data-inline-reply-compose] form');
  await reply.locator('[name="body"]').tap();
  await reply.locator('.audio-upload-choose:not([disabled])').waitFor({state: 'attached', timeout: 10000});
  await reply.locator('.compose-action-menu-toggle').click();
  const replyChooser = page.waitForEvent('filechooser');
  await reply.locator('.audio-upload-choose').click();
  await (await replyChooser).setFiles({name: 'Recording.' + extension, mimeType: contentType, buffer: audio});
  await page.waitForFunction(expected => document.querySelector('[data-inline-reply-compose] [data-role="audio-upload-meta"]').textContent.startsWith(expected + ' ·'), duration);
  await reply.locator('[name="body"]').fill('Take three, as a reply');
  await reply.locator('.compose-form-actions > button[type="submit"]').click();
  await page.locator('.post-card', {hasText: 'Take three, as a reply'}).locator('[data-post-audio]').waitFor({timeout: 20000});

  assert.deepEqual(errors, [], 'no page errors');
  console.log('ok audio end to end');
} catch (error) {
  console.error(log.slice(-3000));
  throw error;
} finally {
  await browser?.close();
  server.kill();
}
