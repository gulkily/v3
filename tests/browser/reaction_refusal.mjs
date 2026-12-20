// A refused like at phone width: one plain red sentence, the heart goes back, and a closed
// Details (the shared ForumFailureDetails disclosure, with Copy) holds the step, the stable
// error code and the server's original words. Tapping again clears the old Details.
// Real page scripts; only the API is faked. Optional: REACTION_REFUSAL_SHOTS=/some/dir.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const origin = 'http://v3.test';
const scripts = ['failure_details.js', 'outbox_store.js', 'outbox_storage.js', 'outbox_sender.js', 'thread_reactions.js'];
const styles = ['site.css', 'content-interactions.css', 'theme-gloss.css'];
const shots = process.env.REACTION_REFUSAL_SHOTS || '';
const plain = "Only an operator can approve or reject quotes, and this browser's key isn't an operator's.";
const original = 'Only an operator signing in this browser can approve or reject quotes.';

const html = `<!doctype html>
<html data-theme="gloss"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${styles.map(file => `<link rel="stylesheet" href="/assets/${file}">`).join('\n')}
</head><body>
<article class="card post-card" data-post-id="post-1" style="margin:12px">
  <p>A post someone might like.</p>
  <div class="button-row button-row-natural post-card-actions">
    <button type="button" class="thread-reaction-button reaction-like" data-action="apply-post-tag" data-post-id="post-1"
      data-tag="like" data-applied-label="Liked" aria-pressed="false"><span class="reaction-like-icon" aria-hidden="true"></span><span
      class="visually-hidden" data-reaction-label>Like</span><span class="reaction-count" data-reaction-count hidden>0</span></button>
    <p class="meta thread-reaction-feedback" data-role="post-reaction-feedback" hidden></p>
  </div>
</article>
${scripts.map(file => `<script src="/assets/${file}"></script>`).join('\n')}
</body></html>`;

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true,
  args: ['--no-sandbox'],
});
try {
  const context = await browser.newContext({ viewport: { width: 390, height: 700 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.addInitScript(() => { window.__forumBrowserIdentity = { async ensureActionIdentity() {} }; });
  let answer = 'refuse';
  await page.route(`${origin}/**`, async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
    if (url.pathname.startsWith('/assets/')) {
      const file = url.pathname.slice('/assets/'.length);
      return route.fulfill({ contentType: file.endsWith('.css') ? 'text/css' : 'text/javascript', body: await readFile(`public/assets/${file}`, 'utf8') });
    }
    if (url.pathname === '/api/apply_post_tag') {
      return answer === 'refuse'
        ? route.fulfill({ status: 400, contentType: 'text/plain', body: `error=${plain}\nerror_code=operator_only\nerror_detail=${original}\n` })
        : route.fulfill({ contentType: 'text/plain', body: 'status=ok\nwrote_record=yes\n' });
    }
    return route.fulfill({ status: 404, body: '' });
  });
  await page.goto(`${origin}/`);

  await page.locator('button[data-action="apply-post-tag"]').click();
  const feedback = page.locator('[data-role="post-reaction-feedback"]');
  await page.waitForFunction(() => document.querySelector('[data-role="post-reaction-feedback"]').dataset.kind === 'error');
  assert.equal((await feedback.textContent()).trim(), plain);
  assert.equal(await page.locator('[data-reaction-label]').textContent(), 'Like');

  const details = page.locator('details[data-failure-details]');
  assert.equal(await details.count(), 1);
  assert.equal(await details.evaluate((el) => el.open), false, 'Details starts closed');
  if (shots) await page.screenshot({ path: `${shots}/1-refused.png` });
  await details.locator('summary').click();
  const body = await details.locator('pre').textContent();
  for (const line of ['step: apply post tag', 'error_code: operator_only', `server_error: ${original}`]) {
    assert.ok(body.includes(line), `Details has "${line}"`);
  }
  assert.equal(await details.locator('button').textContent(), 'Copy');
  const fits = await page.evaluate(() => document.querySelector('details[data-failure-details]').getBoundingClientRect().right <= window.innerWidth);
  assert.ok(fits, 'Details fits the phone width');
  if (shots) await page.screenshot({ path: `${shots}/2-details-open.png` });

  answer = 'ok';
  await page.locator('button[data-action="apply-post-tag"]').click();
  await page.waitForFunction(() => document.querySelector('[data-role="post-reaction-feedback"]').textContent.trim() === 'Liked.');
  assert.equal(await details.count(), 0, 'old Details goes away once the line changes');
  if (shots) await page.screenshot({ path: `${shots}/3-liked.png` });

  await context.close();
  console.log('PASS refused like shows a plain sentence with closed Details (code, original words, Copy)');
} finally {
  await browser.close();
}
