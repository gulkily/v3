// The play bar for attached audio (post_audio_player.js): replaces the native controls, plays,
// seeks, and lets only one recording play at a time; without the script the native controls stay.
// Run: CHROMIUM_PATH=... node tests/browser/post_audio_player.mjs
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {chromium} from 'playwright-core';

const players = execFileSync('php', ['tests/Support/audio_player_markup.php'], {encoding: 'utf8'});
const mp3 = readFileSync('tests/fixtures/audio/cbr.mp3');
const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox', '--autoplay-policy=no-user-gesture-required']});
try {
  for (const javaScriptEnabled of [false, true]) {
    const page = await (await browser.newContext({javaScriptEnabled, viewport: {width: 390, height: 844}})).newPage();
    await page.route('https://player.test/', route => route.fulfill({contentType: 'text/html', body: `<!doctype html><body>${players}</body>`}));
    await page.route('https://player.test/audio/**', route => route.fulfill({contentType: 'audio/mpeg', body: mp3, headers: {'Accept-Ranges': 'bytes'}}));
    await page.goto('https://player.test/');
    if (!javaScriptEnabled) {
      assert.equal(await page.locator('audio[controls]').count(), 2, 'native controls without scripts');
      assert.equal(await page.locator('.post-audio__bar:visible').count(), 0);
      assert.equal(await page.getByRole('link', {name: 'Download'}).count(), 2);
      console.log('ok without scripts');
      continue;
    }
    await page.addStyleTag({path: 'public/assets/site.css'});
    await page.addScriptTag({path: 'public/assets/post_audio_player.js'});
    assert.equal(await page.locator('audio:visible').count(), 0, 'native controls swapped out');
    const [first, second] = [page.locator('[data-post-audio]').nth(0), page.locator('[data-post-audio]').nth(1)];
    const box = await first.locator('.post-audio__play').boundingBox();
    assert.ok(box.width >= 44 && box.height >= 44, 'play button is a 44px target');

    await first.locator('.post-audio__play').click();
    await page.waitForFunction(() => !document.querySelectorAll('[data-post-audio] audio')[0].paused);
    await page.waitForTimeout(100);
    assert.equal(await first.getAttribute('class'), 'post-audio is-playing');
    assert.equal(await first.locator('.post-audio__play').getAttribute('aria-label'), 'Pause First');

    await second.locator('.post-audio__play').click();
    await page.waitForFunction(() => !document.querySelectorAll('[data-post-audio] audio')[1].paused);
    await page.waitForTimeout(100);
    assert.equal(await page.evaluate(() => document.querySelectorAll('[data-post-audio] audio')[0].paused), true, 'starting one pauses the other');

    // Seek: move the line to one second.
    await second.locator('.post-audio__seek').evaluate(el => { el.value = '1000'; el.dispatchEvent(new Event('input')); el.dispatchEvent(new Event('change')); });
    const at = await page.evaluate(() => document.querySelectorAll('[data-post-audio] audio')[1].currentTime);
    assert.ok(at >= 0.9 && at <= 1.5, 'seeked to about one second, got ' + at);
    await second.locator('.post-audio__play').click();
    assert.equal(await page.evaluate(() => document.querySelectorAll('[data-post-audio] audio')[1].paused), true, 'second click pauses');
    console.log('ok with scripts');
  }
} finally {
  await browser.close();
}
