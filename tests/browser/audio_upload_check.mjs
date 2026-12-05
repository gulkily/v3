// Attach audio (audio_upload.js): the ··· menu item is offered only to keys allowed to attach audio,
// with the reason under (i) otherwise; a picked file is checked on the device before anything is
// signed, and a wrong type or an over-length file gets the export message.
// Run: CHROMIUM_PATH=... node tests/browser/audio_upload_check.mjs
import assert from 'node:assert/strict';
import {readFileSync, writeFileSync, mkdtempSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {chromium} from 'playwright-core';

const strip = text => text.replace(/<\?(?:php|=)[\s\S]*?\?>/g, '');
const fields = strip(readFileSync('templates/partials/audio_compose_fields.php', 'utf8'));
const composer = readFileSync('templates/partials/composer.php', 'utf8');
const start = composer.indexOf('<button type="button" class="audio-upload-choose"');
const menuItem = composer.slice(start, composer.indexOf('</details>', start) + '</details>'.length);
const mine = 'openpgp:' + 'a'.repeat(40);
const dir = mkdtempSync(join(tmpdir(), 'audio-check-'));
// An M4A whose movie header says four minutes.
const m4a = readFileSync('tests/fixtures/audio/voice.m4a');
const at = m4a.indexOf('mvhd');
const scale = m4a.readUInt32BE(at + 4 + 12);
for (const seconds of [240, 420, 421]) {
  const track = Buffer.from(m4a);
  track.writeUInt32BE(scale * seconds, at + 4 + 16);
  writeFileSync(join(dir, seconds + '.m4a'), track);
}
for (const size of [18 * 1024 * 1024, 18 * 1024 * 1024 + 1]) {
  const track = Buffer.alloc(size);
  m4a.copy(track);
  track.writeUInt32BE(size - m4a.length, m4a.length);
  track.write('free', m4a.length + 4);
  writeFileSync(join(dir, size + '.m4a'), track);
}
writeFileSync(join(dir, 'notes.mp3'), 'not audio at all\n'.repeat(20));

const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox']});
try {
  const page = await browser.newPage({viewport: {width: 390, height: 844}});
  let answer = id => `Identity-ID: ${id}\nApproved: yes\nAudio-Upload-Allowed: yes\n`;
  await page.route('https://audio.test/', route => route.fulfill({contentType: 'text/html', body: '<!doctype html><body data-audio-content-state="1"></body>'}));
  await page.route('https://audio.test/api/get_profile**', route => {
    const id = new URL(route.request().url()).searchParams.get('profile_slug').replace('-', ':');
    return route.fulfill({contentType: 'text/plain', body: answer(id)});
  });
  await page.goto('https://audio.test/');
  for (const file of ['site.css', 'theme-gloss.css', 'theme-mitrapclub.css', 'compose.css']) {
    await page.addStyleTag({path: 'public/assets/' + file});
  }
  await page.locator('html').evaluate(html => { html.dataset.theme = 'glossdark'; });
  await page.addScriptTag({path: 'public/assets/audio_upload.js'});
  const open = async id => {
    await page.evaluate(([fields, item, id]) => {
      document.body.innerHTML = `<form><textarea name="body"></textarea>${fields}<div class="menu">${item}</div></form>`;
      ForumAudioUpload.bind(document.querySelector('form'), async () => id);
    }, [fields, menuItem, id]);
    await page.waitForTimeout(150);
    return page.evaluate(() => ({
      enabled: !document.querySelector('.audio-upload-choose').disabled,
      why: document.querySelector('.audio-upload-why').hidden ? '' : document.querySelector('[data-role="audio-upload-why"]').textContent,
    }));
  };

  assert.deepEqual(await open(mine), {enabled: true, why: ''}, 'an allowed key gets Attach audio');
  assert.match((await open('')).why, /needs a named key/, 'a guest sees why');
  answer = id => `Identity-ID: ${id}\nApproved: yes\nAudio-Upload-Allowed: no\n`;
  assert.match((await open(mine)).why, /isn’t allowed to attach audio/, 'a key without permission sees why');
  answer = id => `Identity-ID: ${id}\nApproved: yes\nAudio-Upload-Allowed: yes\n`;
  await open(mine);

  const pick = async path => {
    await page.setInputFiles('[name="audio"]', path);
    await page.waitForFunction(() => {
      const status = document.querySelector('.audio-upload-status').textContent;
      return status !== 'Checking the file…';
    }, null, {timeout: 5000});
    return page.evaluate(() => ({
      shown: !document.querySelector('.audio-compose-fields').hidden,
      name: document.querySelector('[data-role="audio-upload-name"]').textContent,
      meta: document.querySelector('[data-role="audio-upload-meta"]').textContent,
      status: document.querySelector('.audio-upload-status').textContent,
      label: document.querySelector('.audio-upload-choose').textContent,
    }));
  };

  const draft = page.locator('textarea[name="body"]');
  await draft.fill('Keep this draft when I remove the audio.');
  const row = page.locator('.audio-upload-file');
  const remove = page.getByRole('button', {name: 'Remove audio', exact: true});
  assert.equal(await row.isVisible(), false, 'no attachment row before choosing a file');

  const assertAttachmentFits = async () => {
    const rowBox = await row.boundingBox();
    const removeBox = await remove.boundingBox();
    const detailsBox = await row.locator('.audio-upload-details').boundingBox();
    assert.ok(removeBox.width >= 44 && removeBox.height >= 44, 'Remove has a touch target');
    assert.ok(removeBox.x >= detailsBox.x + detailsBox.width, 'Remove sits beside the file details');
    assert.ok(removeBox.x + removeBox.width <= rowBox.x + rowBox.width, 'Remove stays inside the row');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'the page fits the viewport');
  };

  const voice = await pick('tests/fixtures/audio/voice.m4a');
  assert.equal(voice.shown, true);
  assert.equal(voice.name, 'voice.m4a');
  assert.match(voice.meta, /^0:02 · \d+ KiB$/, 'shows length and size: ' + voice.meta);
  assert.equal(voice.status, '');
  assert.equal(voice.label, 'Replace audio');
  assert.equal(await remove.textContent(), 'Remove');
  await assertAttachmentFits();
  assert.ok((await row.boundingBox()).height < 80, 'ordinary attachment stays compact');

  await page.setViewportSize({width: 320, height: 844});
  const longName = 'UnbrokenAudioFilename'.repeat(4) + '.m4a';
  assert.equal((await pick({name: longName, mimeType: 'audio/mp4', buffer: m4a})).name, longName);
  await assertAttachmentFits();

  await page.setViewportSize({width: 1280, height: 844});
  await page.locator('html').evaluate(html => { html.dataset.theme = 'mitrapclub'; });
  const mp3 = await pick('tests/fixtures/audio/cbr.mp3');
  assert.match(mp3.meta, /^0:02 · /, 'mp3 length: ' + mp3.meta);
  await assertAttachmentFits();

  for (const path of ['tests/fixtures/audio/tone.wav', join(dir, 'notes.mp3'), join(dir, '240.m4a'), join(dir, '18874368.m4a')]) {
    const refused = await pick(path);
    assert.equal(refused.status, 'Export as MP3 or M4A, at most 3 minutes and 8 MiB.', path);
  }

  await page.locator('.audio-compose-fields').evaluate(fields => {
    fields.dataset.maxMinutes = '7';
    fields.dataset.maxBytes = String(18 * 1024 * 1024);
    fields.dataset.uploadRefusal = 'Export as MP3 or M4A, at most 7 minutes and 18 MiB.';
  });
  assert.match((await pick(join(dir, '420.m4a'))).meta, /^7:00 · /);
  assert.equal((await pick(join(dir, '421.m4a'))).status, 'Export as MP3 or M4A, at most 7 minutes and 18 MiB.');
  assert.match((await pick(join(dir, '18874368.m4a'))).meta, /18432 KiB$/);
  assert.equal((await pick(join(dir, '18874369.m4a'))).status, 'Export as MP3 or M4A, at most 7 minutes and 18 MiB.');

  await remove.focus();
  await page.keyboard.press('Enter');
  assert.equal(await page.evaluate(() => document.querySelector('.audio-compose-fields').hidden), true, 'remove clears it');
  assert.equal(await draft.inputValue(), 'Keep this draft when I remove the audio.');
  console.log('ok audio upload check');
} finally {
  await browser.close();
}
