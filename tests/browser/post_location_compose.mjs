// Add location (post_location_compose.js): the ··· menu item asks the device for its position and
// writes one Post-Location line at the end of the body (replacing an earlier one); a refusal says
// what to do. Run: CHROMIUM_PATH=... node tests/browser/post_location_compose.mjs
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {chromium} from 'playwright-core';

const composer = readFileSync('templates/partials/composer.php', 'utf8');
const pick = (marker, end) => { const at = composer.indexOf(marker); return composer.slice(at, composer.indexOf(end, at) + end.length); };
// The item and its (i) reason, as the menu holds them.
const item = pick('<button type="button" class="post-location-add"', '</details>');
const statusLine = pick('<p class="meta post-location-status"', '</p>');

const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox']});
try {
  const setup = async (context, origin = 'https://where.test/') => {
    const page = await context.newPage();
    await page.route(origin, route => route.fulfill({contentType: 'text/html', body: '<!doctype html><body></body>'}));
    await page.goto(origin);
    await page.evaluate(([item, statusLine]) => {
      document.body.innerHTML = `<form><textarea name="body">Passing Vernon.</textarea>${statusLine}<details class="compose-action-menu" open>${item}</details></form>`;
    }, [item, statusLine]);
    await page.addScriptTag({path: 'public/assets/post_location_compose.js'});
    return page;
  };

  // Allowed: the line lands at the end, the menu closes, a second tap replaces rather than adds.
  const allowed = await browser.newContext({viewport: {width: 390, height: 844}, permissions: ['geolocation'], geolocation: {latitude: 41.802961, longitude: -72.545949}});
  const page = await setup(allowed);
  assert.equal(await page.isEnabled('.post-location-add'), true);
  assert.equal(await page.isVisible('.post-location-why'), false, 'secure page: no reason');
  await page.click('.post-location-add');
  await page.waitForFunction(() => document.querySelector('textarea').value.includes('Post-Location'));
  assert.equal(await page.inputValue('textarea'), 'Passing Vernon.\n\nPost-Location: 41.80296 -72.54595');
  assert.equal(await page.evaluate(() => document.querySelector('details').open), false);
  assert.match(await page.textContent('.post-location-status'), /Location added/);
  await allowed.setGeolocation({latitude: 42.1, longitude: -72.3});
  await page.evaluate(() => { document.querySelector('details').open = true; });
  await page.click('.post-location-add');
  await page.waitForFunction(() => document.querySelector('textarea').value.includes('42.10000'));
  assert.equal(await page.inputValue('textarea'), 'Passing Vernon.\n\nPost-Location: 42.10000 -72.30000');

  // Refused: nothing is written and the status says how to allow it.
  const refused = await browser.newContext({viewport: {width: 390, height: 844}});
  const second = await setup(refused);
  await second.click('.post-location-add');
  await second.waitForFunction(() => !document.querySelector('.post-location-status').hidden && document.querySelector('.post-location-status').dataset.error === 'true', null, {timeout: 25000});
  assert.equal(await second.inputValue('textarea'), 'Passing Vernon.');
  assert.match(await second.textContent('.post-location-status'), /permission|location/i);

  // Plain http: browsers refuse location there, so the item stays off and its (i) says why.
  const insecure = await browser.newContext({viewport: {width: 390, height: 844}, permissions: ['geolocation']});
  const third = await setup(insecure, 'http://where.test/');
  assert.equal(await third.evaluate(() => window.isSecureContext), false);
  assert.equal(await third.isEnabled('.post-location-add'), false);
  await third.click('.post-location-why > summary');
  assert.equal(await third.textContent('[data-role="post-location-why"]'), 'Adding a location needs the https:// address of this site.');
  assert.equal(await third.isVisible('[data-role="post-location-why"]'), true);
  console.log('post_location_compose: ok');
} finally {
  await browser.close();
}
