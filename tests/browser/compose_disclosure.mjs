// Self-contained: exercises public/assets/compose_disclosure.js against a fixture form.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';
const script = readFileSync(new URL('../../public/assets/compose_disclosure.js', import.meta.url), 'utf8');
const browser = await chromium.launch({headless:true, executablePath:process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args:['--no-sandbox']});
try {
  const page = await browser.newPage();
  await page.setContent(`<form data-compose-form>
    <input name="subject" value="">
    <details data-compose-disclosure="tags"><summary>Tags <span data-role="compose-disclosure-summary">#general</span></summary>
      <input name="board_tags" value="general">
      <p data-role="compose-field-normalization-status" hidden>warn</p></details>
    <details data-compose-disclosure="event"><summary>Event <span data-role="compose-disclosure-summary"></span></summary>
      <input name="event_date" value=""><input name="event_time" value=""><input name="event_location" value=""></details>
    <details class="compose-action-menu"><summary aria-label="More actions">...</summary><div class="compose-action-menu-list">
      <button type="button" data-action="clear-compose-fields" onclick="document.querySelector('[name=board_tags]').value='general'">Clear</button></div></details>
    <button type="button" id="outside">Outside</button>
  </form>`);
  await page.addScriptTag({content: script});
  const open = name => page.$eval(`[data-compose-disclosure="${name}"]`, el => el.open);
  const summary = name => page.$eval(`[data-compose-disclosure="${name}"] [data-role="compose-disclosure-summary"]`, el => el.textContent);
  assert.equal(await open('tags'), false);
  // Clicking Tags opens it with the cursor in its box; clicking again closes it.
  await page.click('[data-compose-disclosure="tags"] > summary');
  assert.equal(await open('tags'), true);
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.name), 'board_tags');
  await page.click('[data-compose-disclosure="tags"] > summary');
  assert.equal(await open('tags'), false);
  // Enter on the focused summary does the same.
  await page.focus('[data-compose-disclosure="tags"] > summary');
  await page.keyboard.press('Enter');
  assert.equal(await open('tags'), true);
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.name), 'board_tags');
  await page.evaluate(() => { document.querySelector('[data-compose-disclosure="tags"]').open = false; });
  // Opening Event is unchanged: no focus move.
  await page.click('[data-compose-disclosure="event"] > summary');
  assert.equal(await open('event'), true);
  assert.notEqual(await page.evaluate(() => document.activeElement && document.activeElement.name), 'event_date');
  await page.evaluate(() => { document.querySelector('[data-compose-disclosure="event"]').open = false; });
  await page.focus('[name=subject]');
  await page.evaluate(() => { const i = document.querySelector('[name=board_tags]'); i.value = 'feature'; i.dispatchEvent(new Event('input', {bubbles:true})); });
  assert.equal(await summary('tags'), '#feature');
  await page.evaluate(() => { document.querySelector('[data-role="compose-field-normalization-status"]').hidden = false; });
  await page.waitForFunction(() => document.querySelector('[data-compose-disclosure="tags"]').open);
  assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.name), 'subject', 'a warning opens Tags without moving focus');
  assert.equal(await open('event'), false);
  await page.click('.compose-action-menu > summary');
  assert.equal(await page.$eval('.compose-action-menu', el => el.open), true);
  await page.keyboard.press('Escape');
  assert.equal(await page.$eval('.compose-action-menu', el => el.open), false);
  await page.click('.compose-action-menu > summary');
  await page.click('#outside');
  assert.equal(await page.$eval('.compose-action-menu', el => el.open), false);
  await page.click('.compose-action-menu > summary');
  await page.click('[data-action="clear-compose-fields"]');
  await page.waitForFunction(() => !document.querySelector('.compose-action-menu').open);
  await page.waitForFunction(() => document.querySelector('[data-compose-disclosure="tags"] [data-role="compose-disclosure-summary"]').textContent === '#general');

  // A menu too tall to fit above or below its toggle on a phone becomes a sheet
  // above the fixed tab bar: it stays on screen, and opening a reason inside it
  // doesn't make the page taller (which made iOS jump the scroll).
  const phone = await browser.newPage({viewport: {width: 320, height: 568}});
  const css = readFileSync(new URL('../../public/assets/compose.css', import.meta.url), 'utf8');
  await phone.setContent(`<style>${css} body{margin:0} .site-header-actions{position:fixed;left:0;right:0;bottom:0;height:56px}</style>
    <h1 style="height:250px;margin:0">New post</h1>
    <form><div class="compose-form-actions"><button type="submit">Post</button>
      <details class="compose-action-menu"><summary class="compose-action-menu-toggle">...</summary><div class="compose-action-menu-list">
        <button type="button" class="audio-upload-choose" disabled>Attach audio</button>
        <details class="audio-upload-why"><summary><span class="compose-options-help">i</span></summary><div class="meta">Attaching audio needs the https:// address of this site.</div></details>
        ${'<button type="button">Item</button>'.repeat(5)}</div></details></div></form>
    <div style="height:40px"></div><nav class="site-header-actions">Tabs</nav>`);
  await phone.addScriptTag({content: script});
  const placed = () => phone.evaluate(() => {
    const list = document.querySelector('.compose-action-menu-list').getBoundingClientRect();
    return {sheet: document.querySelector('.compose-action-menu').classList.contains('compose-action-menu--sheet'),
      top: list.top, bottom: list.bottom, barTop: innerHeight - 56, page: document.documentElement.scrollHeight};
  });
  const closedHeight = await phone.evaluate(() => document.documentElement.scrollHeight);
  await phone.click('.compose-action-menu > summary');
  // The toggle event that places the menu fires after the click returns.
  await phone.waitForFunction(() => document.querySelector('.compose-action-menu').classList.contains('compose-action-menu--sheet'), null, {timeout: 2000}).catch(() => {});
  let at = await placed();
  assert.equal(at.sheet, true, 'too tall either way: sheet');
  assert.ok(at.top >= 0 && at.bottom <= at.barTop, `sheet on screen above the tab bar: ${JSON.stringify(at)}`);
  assert.equal(at.page, closedHeight, 'opening the menu leaves the page height alone');
  await phone.click('.audio-upload-choose', {force: true, position: {x: 20, y: 20}});
  assert.equal(await phone.$eval('.audio-upload-why', el => el.open), true, 'a tap on the disabled item opens its reason');
  at = await placed();
  assert.ok(at.sheet && at.top >= 0 && at.bottom <= at.barTop, `reason open: still on screen: ${JSON.stringify(at)}`);
  assert.equal(at.page, closedHeight, 'opening the reason leaves the page height alone');
  await phone.keyboard.press('Escape');
  await phone.waitForFunction(() => !document.querySelector('.compose-action-menu').classList.contains('compose-action-menu--sheet'));
  console.log('compose_disclosure: ok');
} finally {
  await browser.close();
}
