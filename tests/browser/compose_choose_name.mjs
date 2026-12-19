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
const keys = await pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'browser-inviter' }], format: 'armored', date: new Date(Date.now() - 60000) });
const fingerprint = (await pgp.readKey({ armoredKey: keys.publicKey })).getFingerprint();
const root = await mkdtemp(join(tmpdir(), 'compose-choose-name-'));
const fixture = spawnSync('php', [join(project, 'tests/Support/invite_browser_fixture.php'), root], { input: JSON.stringify(keys), encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
let server, logs = '', lastPage;
const contexts = [];
async function start(privateSite, usernameChanges = true, extraEnv = {}) {
  if (server) { const stopped = once(server, 'exit'); server.kill(); await stopped; }
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise(resolve => socket.close(resolve));
  server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/invite_browser_router.php')], {
    env: { ...process.env, INVITE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_APPROVED_MEMBERS_ONLY: String(privateSite), FORUM_USERNAME_CHANGES_ENABLED: String(usernameChanges),
      PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3'), ...extraEnv }, stdio: ['ignore', 'ignore', 'pipe'] });
  server.stderr.on('data', data => { logs += data; });
  const base = `http://127.0.0.1:${port}`;
  for (let n = 0; n < 60; n++) { try { await fetch(base + '/api/version'); return base; } catch { await new Promise(resolve => setTimeout(resolve, 100)); } }
  throw Error('Server did not start');
}
async function contextWithIdentity(base, identity) {
  const context = await browser.newContext({ serviceWorkers: 'block' }); contexts.push(context);
  if (identity) await context.addInitScript(({ keys, fingerprint }) => {
    if (!localStorage.getItem('forum_pki_private_key')) {
      localStorage.setItem('forum_pki_username', 'browser-inviter');
      localStorage.setItem('forum_pki_public_key', keys.publicKey);
      localStorage.setItem('forum_pki_private_key', keys.privateKey);
      localStorage.setItem('forum_pki_fingerprint', fingerprint);
      localStorage.setItem('forum_pki_published_fingerprint', fingerprint.toUpperCase());
    }
  }, identity);
  const page = await context.newPage(); lastPage = page; page.setDefaultTimeout(20000);
  return { context, page };
}
// "Choose a name" in the composer opens a Name field in place (choose_name_inline): empty Save and
// Escape go back to guest without a request, a failed save shows a short line and closed Details,
// a saved name shows on the line, the draft survives and the post goes out under the name; flag off drops the link.
const shots = process.env.COMPOSE_CHOOSE_NAME_SHOTS || '';
try {
  let base = await start(false, false);
  const guest = await contextWithIdentity(base);
  const page = guest.page;
  await page.setViewportSize({ width: 375, height: 667 });
  const nameRequests = [];
  page.on('request', request => { if (/\/api\/(prepare|finalize)_profile_name/.test(request.url())) nameRequests.push(request.url()); });
  await page.goto(base + '/compose/thread');
  const form = page.locator('[data-compose-kind="thread"]');
  const note = form.locator('.compose-guest-note, .compose-named-note');
  const box = form.locator('[data-compose-choose-name]');
  const input = box.locator('input');
  const draft = 'Testing with brave browser ios';
  await form.locator('textarea[name="body"]').fill(draft);
  const url = page.url();

  // Tap opens the field where the line was; focus moves into it; nothing navigates.
  await note.getByRole('link', { name: 'Choose a name' }).click();
  await box.waitFor({ state: 'visible' });
  assert.equal(await note.isVisible(), false, 'line hidden while the field is open');
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.closest('[data-compose-choose-name]') !== null), true, 'focus in the field');
  assert.equal(await box.getByRole('button', { name: 'Cancel' }).count(), 0, 'no Cancel button');
  assert.equal(page.url(), url, 'still on the page');
  if (shots) await page.screenshot({ path: join(shots, 'open.png') });

  // Empty Save: back to guest, nothing sent.
  await box.getByRole('button', { name: 'Save' }).click();
  await box.waitFor({ state: 'detached' });
  assert.match(await note.innerText(), /Posting as guest · Choose a name/);
  // Escape: the same.
  await note.getByRole('link', { name: 'Choose a name' }).click();
  await input.fill('half-typed');
  await input.press('Escape');
  await box.waitFor({ state: 'detached' });
  assert.equal(await note.isVisible(), true, 'Escape returns the line');
  assert.deepEqual(nameRequests, [], 'empty Save and Escape send nothing');

  // A name the rules refuse: short line, field stays.
  await note.getByRole('link', { name: 'Choose a name' }).click();
  await input.fill('!!!');
  await input.press('Enter');
  const status = box.locator('[data-role="choose-name-status"]');
  await status.waitFor({ state: 'visible' });
  assert.equal((await status.innerText()).trim(), 'Name not allowed.');
  assert.equal(page.url(), url, 'Enter did not submit the post');

  // No connection on finalize: short line plus closed Details; the typed name stays; Save retries.
  await page.route('**/api/finalize_profile_name', route => route.abort('failed'));
  await input.fill('ilya');
  await box.getByRole('button', { name: 'Save' }).click();
  await page.waitForFunction(() => document.querySelector('[data-role="choose-name-status"]')?.textContent === 'Not saved. Try again.');
  const details = box.locator('details[data-failure-details]');
  assert.equal(await details.count(), 1, 'Details shown');
  assert.equal(await details.evaluate(node => node.open), false, 'Details closed');
  assert.match(await details.locator('pre').textContent(), /compose choose name \(saveRegisteredName\)/);
  assert.equal(await input.inputValue(), 'ilya', 'name kept for the retry');
  if (shots) await page.screenshot({ path: join(shots, 'failed.png') });
  await page.unroute('**/api/finalize_profile_name');
  await box.getByRole('button', { name: 'Save' }).click();
  await box.waitFor({ state: 'detached' });
  assert.equal(await note.isVisible(), true, 'confirmed line stays visible');
  assert.equal((await note.innerText()).trim(), 'Posting as ilya');
  assert.equal(await form.locator('textarea[name="body"]').evaluate(node => document.activeElement === node), true, 'body focused after saving (New post)');
  assert.equal(await page.evaluate(() => localStorage.getItem('forum_pki_username')), 'ilya');
  assert.equal(await page.evaluate(() => document.documentElement.hasAttribute('data-viewer-named')), true);
  assert.equal(await form.locator('textarea[name="body"]').inputValue(), draft, 'draft untouched');
  assert.equal(page.url(), url, 'never left the page');
  if (shots) await page.screenshot({ path: join(shots, 'saved.png') });

  // Post goes out under the name.
  await form.locator('input[name="subject"]').fill('Choose name inline check');
  await form.getByRole('button', { name: 'Post', exact: true }).click();
  await page.waitForURL(/\/threads\//, { timeout: 30000 });
  await page.getByText('Choose name inline check').first().waitFor();
  assert.match(await page.locator('main').innerText(), /ilya/, 'post shows the new name');

  // Other composers on later pages hide the guest line for the named browser.
  await page.goto(base + '/compose/thread');
  assert.equal(await note.isVisible(), false, 'named browser does not see the line on the next page');

  // The image note in the ··· menu opens the same field in its composer and closes the menu.
  base = await start(false, false, { FORUM_IMAGE_CONTENT_ENABLED: 'true', FORUM_AUDIO_CONTENT_ENABLED: 'true' });
  const imaging = await contextWithIdentity(base);
  await imaging.page.goto(base + '/compose/thread');
  const imageForm = imaging.page.locator('[data-compose-kind="thread"]');
  await imageForm.locator('[data-role="compose-action-menu"] > summary').click();
  await imageForm.locator('.image-upload-why > summary').click();
  const imageLink = imageForm.locator('[data-role="image-upload-why"] a');
  await imageLink.waitFor({ state: 'visible' });
  await imageLink.click();
  await imageForm.locator('[data-compose-choose-name]').waitFor({ state: 'visible' });
  assert.equal(await imageForm.locator('[data-role="compose-action-menu"]').evaluate(node => node.open), false, 'menu closed');
  assert.equal(imaging.page.url(), base + '/compose/thread', 'still on the page');
  // The audio note does the same.
  await imaging.page.reload();
  await imageForm.locator('[data-role="compose-action-menu"] > summary').click();
  await imageForm.locator('.audio-upload-why > summary').click();
  const audioLink = imageForm.locator('[data-role="audio-upload-why"] a');
  await audioLink.waitFor({ state: 'visible' });
  await audioLink.click();
  await imageForm.locator('[data-compose-choose-name]').waitFor({ state: 'visible' });

  // Without script the link still goes to Account.
  const noScript = await browser.newContext({ javaScriptEnabled: false }); contexts.push(noScript);
  const plain = await noScript.newPage(); lastPage = plain;
  await plain.goto(base + '/compose/thread');
  await plain.locator('[data-compose-kind="thread"] .compose-guest-note a').click();
  await plain.waitForURL(base + '/account/key/#choose-name');

  // Flag off: the plain fact, no link.
  base = await start(false, false, { FORUM_COMPOSE_CHOOSE_NAME_ENABLED: 'false' });
  const off = await contextWithIdentity(base);
  await off.page.goto(base + '/compose/thread');
  const offNote = off.page.locator('[data-compose-kind="thread"] .compose-guest-note');
  assert.equal((await offNote.innerText()).trim(), 'Posting as guest');
  assert.equal(await offNote.locator('a').count(), 0, 'no link with the flag off');
  // Replay of the report (Brave on iOS, Gloss Dark, the board's compact composer): iPhone SE size, touch,
  // an iOS Brave user agent. Chromium, not WebKit: the real device check is the maintainer's after deploy.
  base = await start(false, false, { FORUM_SITE_ID: 'zenmemes' });
  const phone = await browser.newContext({ viewport: { width: 375, height: 667 }, isMobile: true, hasTouch: true, serviceWorkers: 'block',
    userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1 Brave/1.73' });
  contexts.push(phone);
  const ios = await phone.newPage(); lastPage = ios; ios.setDefaultTimeout(20000);
  await ios.goto(base + '/threads/');
  await ios.evaluate(t => localStorage.setItem(window.forumBrowserRuntime.themeStorageKey, t), 'glossdark');
  await ios.reload();
  const board = ios.locator('form[data-compose-kind="thread"]').first();
  await board.locator('textarea[name="body"]').tap();
  await board.locator('textarea[name="body"]').fill(draft);
  const boardUrl = ios.url();
  await board.locator('.compose-guest-note a').tap();
  const boardBox = board.locator('[data-compose-choose-name]');
  await boardBox.locator('input').fill('brave-ios');
  await boardBox.getByRole('button', { name: 'Save' }).tap();
  await boardBox.waitFor({ state: 'detached' });
  assert.equal((await board.locator('.compose-named-note').innerText()).trim(), 'Posting as brave-ios', 'board composer confirms the name');
  assert.equal(await board.locator('textarea[name="body"]').inputValue(), draft, 'board draft kept');
  assert.equal(ios.url(), boardUrl, 'board never left');
  if (shots) await ios.screenshot({ path: join(shots, 'replay-board-saved.png') });
  await board.getByRole('button', { name: 'Post', exact: true }).tap();
  // The post opens under the new name.
  await ios.waitForFunction(() => document.body.innerText.includes('brave-ios · '), null, { timeout: 30000 });
  assert.match(await ios.locator('main').innerText(), /Testing with brave browser ios/, 'the post is shown');
  if (shots) await ios.screenshot({ path: join(shots, 'replay-board-posted.png') });

  // choose_name_keep_focus: the board's quick composer with an empty body stays open around the field.
  const keep = await contextWithIdentity(base);
  const k = keep.page;
  await k.setViewportSize({ width: 375, height: 667 });
  await k.goto(base + '/threads/');
  const quick = k.locator('[data-inline-thread-compose]').first();
  const qform = quick.locator('form[data-compose-kind="thread"]');
  const qbody = qform.locator('textarea[name="body"]');
  const qnote = qform.locator('.compose-guest-note, .compose-named-note');
  const qbox = qform.locator('[data-compose-choose-name]');
  const expanded = () => quick.getAttribute('data-inline-thread-expanded');
  const bodyFocused = () => qbody.evaluate(node => document.activeElement === node);
  // Escape and an empty Save put focus back in the body; the composer stays open.
  for (const how of ['Escape', 'empty Save']) {
    await qbody.click();
    await qnote.getByRole('link', { name: 'Choose a name' }).click();
    await qbox.waitFor();
    if (how === 'Escape') await qbox.locator('input').press('Escape');
    else await qbox.getByRole('button', { name: 'Save' }).click();
    await qbox.waitFor({ state: 'detached' });
    assert.equal(await bodyFocused(), true, how + ': body focused');
    assert.equal(await expanded(), '1', how + ': composer still open');
  }
  // The field open with a name typed, then focus leaves (the keyboard going away): still open, name kept.
  await qnote.getByRole('link', { name: 'Choose a name' }).click();
  await qbox.locator('input').fill('kept-name');
  await k.evaluate(() => document.activeElement.blur());
  await k.waitForTimeout(150);
  assert.equal(await expanded(), '1', 'an open field keeps the composer open');
  assert.equal(await qbox.locator('input').isVisible(), true, 'field still shown');
  assert.equal(await qbox.locator('input').inputValue(), 'kept-name', 'typed name kept');
  // The iOS Save tap: a tap doesn't focus the button, so focus leaves on the press. Save must stay
  // put until the release, and the release must save.
  const save = qbox.getByRole('button', { name: 'Save' });
  await save.evaluate(button => button.addEventListener('mousedown', event => {
    event.preventDefault();
    if (document.activeElement) document.activeElement.blur();
  }, { once: true }));
  await qbox.locator('input').focus();
  const before = await save.boundingBox();
  await k.mouse.move(before.x + before.width / 2, before.y + before.height / 2);
  await k.mouse.down();
  await k.waitForTimeout(150);
  assert.equal(await save.isVisible(), true, 'Save still shown during the press (the composer did not fold)');
  const during = await save.boundingBox();
  assert.ok(during && during.x === before.x && during.y === before.y, 'Save did not move during the press');
  await k.mouse.up();
  await qbox.waitFor({ state: 'detached' });
  assert.equal((await qnote.innerText()).trim(), 'Posting as kept-name', 'the release saved');
  assert.equal(await bodyFocused(), true, 'body focused after saving');
  assert.equal(await expanded(), '1', 'open after saving');
  // Focus leaves the empty body: the composer folds and the confirmed line folds with it.
  await k.evaluate(() => document.activeElement.blur());
  await k.waitForFunction(() => document.querySelector('[data-inline-thread-compose]').dataset.inlineThreadExpanded === '0');
  assert.equal(await qnote.isVisible(), false, 'confirmed line folds with the composer');
  await qbody.click();
  assert.equal(await qnote.isVisible(), true, 'line back when the composer opens');
  // A thread's inline reply box: Escape puts focus back and it stays open.
  const replyCtx = await contextWithIdentity(base);
  const r = replyCtx.page;
  await r.goto(base + '/threads/root-001');
  const reply = r.locator('[data-inline-reply-compose]').first();
  const rbody = reply.locator('textarea[name="body"]');
  await rbody.click();
  await reply.locator('.compose-guest-note a').click();
  await reply.locator('[data-compose-choose-name] input').press('Escape');
  await reply.locator('[data-compose-choose-name]').waitFor({ state: 'detached' });
  assert.equal(await rbody.evaluate(node => document.activeElement === node), true, 'reply body focused');
  assert.equal(await reply.getAttribute('data-inline-reply-expanded'), '1', 'reply box still open');

  // Theme review (only with COMPOSE_CHOOSE_NAME_SHOTS): open, failed and saved states in one theme per family.
  if (shots) {
    base = await start(false, false, { FORUM_SITE_ID: 'zenmemes' });
    for (const theme of ['gloss', 'glossdark', 'word97', 'bubblegum']) {
      const themed = await contextWithIdentity(base);
      const p = themed.page;
      await p.setViewportSize({ width: 375, height: 667 });
      await p.goto(base + '/compose/thread');
      await p.evaluate(t => localStorage.setItem(window.forumBrowserRuntime.themeStorageKey, t), theme);
      await p.reload();
      const f = p.locator('[data-compose-kind="thread"]');
      await f.locator('textarea[name="body"]').fill(draft);
      await f.locator('.compose-guest-note a').click();
      const b = f.locator('[data-compose-choose-name]');
      await p.route('**/api/finalize_profile_name', route => route.abort('failed'));
      await b.locator('input').fill('ilya');
      await b.getByRole('button', { name: 'Save' }).click();
      await b.locator('[data-role="choose-name-status"]').waitFor({ state: 'visible' });
      await p.screenshot({ path: join(shots, `${theme}-failed.png`) });
      await p.unroute('**/api/finalize_profile_name');
      await b.locator('input').fill('');
      await b.locator('input').press('Escape');
      await f.locator('.compose-guest-note a').click();
      await p.screenshot({ path: join(shots, `${theme}-open.png`) });
      await b.locator('input').fill('ilya');
      await b.getByRole('button', { name: 'Save' }).click();
      await b.waitFor({ state: 'detached' });
      await p.screenshot({ path: join(shots, `${theme}-saved.png`) });
    }
  }
  console.log('PASS compose choose name: opens in place, empty Save and Escape, refused name, failed save with Details and retry, saved name and draft, post under the name, image and audio notes, no script, board replay at phone size, quick composer keeps focus and the Save tap, reply box, flag off');
} catch (error) {
  console.error('Root:', root, 'Page:', lastPage?.url());
  if (lastPage) console.error((await lastPage.locator('body').innerText()).slice(0, 2400));
  await writeFile(join(root, 'server.log'), logs);
  throw error;
} finally {
  await browser.close();
  if (server) { const stopped = once(server, 'exit'); server.kill(); await stopped; }
  if (process.env.KEEP_INVITE_FIXTURE !== '1') await rm(root, { recursive: true, force: true });
}
