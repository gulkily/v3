// Attach image eligibility (image_upload.js): a key confirmed allowed before is offered Attach image
// from the browser's note, with no request to the server, also before an upload; the server's
// refusal of an upload ends the note. In the composer's ··· menu the item stays listed while
// unavailable, disabled, with its reason under (i).
// Run: node tests/browser/image_upload_eligibility.mjs
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {chromium} from 'playwright-core';

const partial = readFileSync('templates/partials/image_compose_fields.php', 'utf8').replace(/<\?php[\s\S]*?\?>/g, '');
const composer = readFileSync('templates/partials/composer.php', 'utf8');
const menuItem = composer.slice(composer.indexOf('<button type="button" class="image-upload-choose"'), composer.indexOf('</details>', composer.indexOf('class="image-upload-why"')) + '</details>'.length);
const mine = 'openpgp:' + 'a'.repeat(40), other = 'openpgp:' + 'b'.repeat(40);
const browser = await chromium.launch({executablePath:process.env.BROWSER_PATH || '/usr/bin/google-chrome', headless:true, args:['--no-sandbox']});
try {
  const page = await browser.newPage({viewport:{width:390, height:844}});
  let approved = 'yes', release, asked = 0;
  await page.route('https://eligibility.test/', route => route.fulfill({contentType:'text/html', body:'<!doctype html><body data-image-content-state="1"></body>'}));
  await page.route('https://eligibility.test/api/get_profile**', async route => {
    const id = new URL(route.request().url()).searchParams.get('profile_slug').replace('-', ':');
    if (id === other) asked++; // earlier composers, bound to the first key, still listen on this page
    await new Promise(resolve => { release = resolve; });
    await route.fulfill({contentType:'text/plain', body:`Identity-ID: ${id}\nApproved: ${approved}\nImage-Upload-Allowed: ${approved}\n`});
  });
  await page.goto('https://eligibility.test/');
  await page.addScriptTag({path:'public/assets/image_prepare.js'});
  await page.addScriptTag({path:'public/assets/image_upload.js'});

  // Binds a fresh composer as identity `id`, then reports whether Attach image is offered
  // while the profile request is still waiting, and again after it answers.
  const open = async id => {
    await page.evaluate(([html, id]) => {
      document.body.innerHTML = `<form>${html}</form>`;
      ForumImageUpload.bind(document.querySelector('form'), async () => id);
    }, [partial, id]);
    await new Promise(resolve => { const wait = () => release ? resolve() : setTimeout(wait, 10); wait(); });
    const before = await page.evaluate(() => !document.querySelector('.image-upload-choose').hidden);
    const done = release; release = null; done();
    await page.waitForTimeout(100);
    const after = await page.evaluate(() => !document.querySelector('.image-upload-choose').hidden);
    const stored = await page.evaluate(() => localStorage.getItem('forum_image_eligible_identity'));
    return {before, after, stored};
  };

  assert.deepEqual(await open(mine), {before:false, after:true, stored:mine}, 'first visit waits for the check');
  assert.deepEqual(await open(other), {before:false, after:true, stored:other}, 'another key is asked about');

  // With the note, the server is not asked: not when a composer opens, not on return to the page,
  // not before an upload, and not when the server would now say no.
  approved = 'no'; asked = 0;
  const noted = () => page.evaluate(async id => {
    document.body.innerHTML = `<form>${window.partialHtml}</form>`;
    const form = document.querySelector('form');
    ForumImageUpload.bind(form, async () => id);
    await new Promise(resolve => setTimeout(resolve, 50));
    const offered = !form.querySelector('.image-upload-choose').hidden;
    window.dispatchEvent(new Event('focus')); window.dispatchEvent(new Event('forum:identity-changed'));
    // An upload's own check, with another check started in the same moment: still yes.
    const sure = ForumImageUpload.assertEligible(form).then(() => true, error => error.message);
    window.dispatchEvent(new Event('forum:identity-changed'));
    return {offered, sure: await sure, shown: form.__imageEligible, stored: localStorage.getItem('forum_image_eligible_identity')};
  }, other);
  await page.evaluate(html => { window.partialHtml = html; }, partial);
  assert.deepEqual(await noted(), {offered:true, sure:true, shown:true, stored:other}, 'the note answers');
  assert.equal(asked, 0, 'no request while the note stands');

  // The server refuses an upload: the note ends, and the next look asks the server.
  const refusing = page.evaluate(() => ForumImageUpload.refused(document.querySelector('form')));
  await new Promise(resolve => { const wait = () => release ? resolve() : setTimeout(wait, 10); wait(); });
  { const done = release; release = null; done(); }
  assert.equal(await refusing, false);
  assert.equal(asked, 1);
  assert.equal(await page.evaluate(() => localStorage.getItem('forum_image_eligible_identity')), null, 'a refusal forgets the key');
  approved = 'yes';
  assert.deepEqual(await open(other), {before:false, after:true, stored:other}, 'after a refusal, the next visit waits again');

  // Menu placement: each reason the check gives, shown under (i) on the disabled item.
  let profile = id => `Identity-ID: ${id}\nApproved: yes\nImage-Upload-Allowed: yes\n`, status = 200;
  await page.unroute('https://eligibility.test/api/get_profile**');
  await page.route('https://eligibility.test/api/get_profile**', route => {
    const id = new URL(route.request().url()).searchParams.get('profile_slug').replace('-', ':');
    return route.fulfill({status, contentType:'text/plain', body:profile(id)});
  });
  const menu = async id => {
    await page.evaluate(([html, item, id]) => {
      localStorage.clear();
      document.body.innerHTML = `<form>${html}<div class="compose-action-menu-list">${item}</div></form>`;
      ForumImageUpload.bind(document.querySelector('form'), async () => id);
    }, [partial, menuItem, id]);
    await page.waitForFunction(() => document.querySelector('form').__imageReason !== 'checking' && typeof document.querySelector('form').__imageEligible === 'boolean');
    return page.evaluate(() => {
      const choose = document.querySelector('.image-upload-choose'), why = document.querySelector('.image-upload-why');
      return {listed:!choose.hidden, enabled:!choose.disabled, why:why.hidden ? null : why.querySelector('[data-role="image-upload-why"]').textContent, details:Boolean(why.querySelector('pre'))};
    });
  };
  assert.deepEqual(await menu(mine), {listed:true, enabled:true, why:null, details:false}, 'allowed: enabled, no reason');
  assert.deepEqual(await menu('guest'), {listed:true, enabled:false, why:'Attaching an image needs a named key. Choose a name', details:false}, 'guest');
  // The link opens the Name field in this composer (compose_choose_name.js), with Account as its no-script href.
  assert.deepEqual(await page.evaluate(() => { const a = document.querySelector('[data-role="image-upload-why"] a'); return [a.dataset.action, a.getAttribute('href')]; }),
    ['compose-choose-name', '/account/key/#choose-name'], 'guest link opens the field in place');
  // "Choose a name in the composer" off: the reason stays, the link goes.
  await page.evaluate(() => document.body.setAttribute('data-compose-choose-name-state', '0'));
  assert.deepEqual(await menu('guest'), {listed:true, enabled:false, why:'Attaching an image needs a named key.', details:false}, 'guest with the flag off');
  await page.evaluate(() => document.body.removeAttribute('data-compose-choose-name-state'));
  profile = id => `Identity-ID: ${id}\nApproved: no\nImage-Upload-Allowed: no\n`;
  assert.deepEqual(await menu(mine), {listed:true, enabled:false, why:'This browser’s key is waiting for approval.', details:false}, 'pending key');
  profile = id => `Identity-ID: ${id}\nApproved: yes\nImage-Upload-Allowed: no\n`;
  assert.deepEqual(await menu(mine), {listed:true, enabled:false, why:'This key isn’t allowed to attach images.', details:false}, 'not allowed');
  status = 500; profile = () => 'Error: busy\n';
  const failed = await menu(mine);
  assert.equal(failed.enabled, false); assert.equal(failed.details, true, 'a failed check carries Details');
  assert.match(failed.why, /^Couldn’t check whether this key can attach images\..*Detailsstep: image eligibility check \(GET \/api\/get_profile\)\nerror: HTTP 500 busy/s, 'error reason and details');
  status = 200; profile = id => `Identity-ID: ${id}\nApproved: yes\nImage-Upload-Allowed: yes\n`;
  await page.context().setOffline(true);
  assert.deepEqual(await menu(mine), {listed:true, enabled:false, why:'You’re offline. Attaching an image needs a connection.', details:false}, 'offline');
  await page.context().setOffline(false);
  await page.evaluate(() => { document.body.dataset.imageContentState = '0'; });
  assert.equal((await menu(mine)).listed, false, 'images off: not listed');
  console.log('image_upload_eligibility: ok');
} finally {
  await browser.close();
}
