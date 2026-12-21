// A like the server is slow to record: at phone width the heart fills at once, a muted
// "Sending…" appears within about three seconds (never the red "took too long" error), and
// once the server answers 25 seconds later the like is recorded once and the note clears.
// A refusal still shows red. Real page scripts and Outbox storage; only the API is faked.
// Optional: SLOW_REACTION_SHOTS=/some/dir saves screenshots of each moment.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const origin = 'http://v3.test';
const scripts = ['failure_details.js', 'outbox_store.js', 'outbox_storage.js', 'outbox_sender.js', 'thread_reactions.js'];
const styles = ['site.css', 'content-interactions.css', 'theme-gloss.css'];
const shots = process.env.SLOW_REACTION_SHOTS || '';

const page_html = `<!doctype html>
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

async function openPage(browser, answer) {
  const context = await browser.newContext({ viewport: { width: 390, height: 700 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  const calls = [];
  await page.addInitScript(() => { window.__forumBrowserIdentity = { async ensureActionIdentity() {} }; });
  await page.route(`${origin}/**`, async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: page_html });
    if (url.pathname.startsWith('/assets/')) {
      const file = url.pathname.slice('/assets/'.length);
      return route.fulfill({
        contentType: file.endsWith('.css') ? 'text/css' : 'text/javascript',
        body: await readFile(`public/assets/${file}`, 'utf8'),
      });
    }
    if (url.pathname === '/api/apply_post_tag') {
      calls.push(Date.now());
      return answer(route);
    }
    return route.fulfill({ status: 404, body: '' });
  });
  await page.goto(`${origin}/`);
  return { context, page, calls };
}

const feedbackState = (page) => page.locator('[data-role="post-reaction-feedback"]').evaluate((el) => ({
  text: el.textContent.trim(), kind: el.dataset.kind || '', hidden: el.hidden,
  color: getComputedStyle(el).color,
  error: getComputedStyle(document.documentElement).getPropertyValue('--status-error').trim(),
}));
const shot = async (page, name) => { if (shots) await page.screenshot({ path: `${shots}/${name}.png` }); };
const outboxItems = (page) => page.evaluate(() => window.forumOutboxStorage.list());

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true,
  args: ['--no-sandbox'],
});
try {
  // Slow server: answers after 25 seconds.
  {
    const { context, page, calls } = await openPage(browser, async (route) => {
      await new Promise((done) => setTimeout(done, 25000));
      await route.fulfill({ contentType: 'text/plain', body: 'status=ok\nwrote_record=yes\n' });
    });
    const tappedAt = Date.now();
    await page.locator('button[data-action="apply-post-tag"]').click();
    await page.waitForFunction(() => document.querySelector('[data-reaction-label]').textContent === 'Liked', null, { timeout: 1000 });
    await shot(page, '1-tapped');

    await page.waitForFunction(() => document.querySelector('[data-role="post-reaction-feedback"]').dataset.kind === 'pending', null, { timeout: 3000 });
    const quietAfter = Date.now() - tappedAt;
    const quiet = await feedbackState(page);
    await shot(page, '2-sending');
    assert.equal(quiet.text, 'Sending…');
    assert.ok(quietAfter <= 3000, `"Sending…" after ${quietAfter} ms`);
    assert.notEqual(quiet.color, (await page.evaluate(() => {
      const probe = document.createElement('span');
      probe.style.color = 'var(--status-error)';
      document.body.append(probe);
      const color = getComputedStyle(probe).color;
      probe.remove();
      return color;
    })), 'pending note is not in the error colour');

    // Still quiet at 20 s, where the old code gave up and showed the red message.
    await page.waitForTimeout(Math.max(0, 21000 - (Date.now() - tappedAt)));
    const at21 = await feedbackState(page);
    assert.equal(at21.text, 'Sending…');
    assert.equal(at21.kind, 'pending');
    assert.equal((await outboxItems(page))[0]?.state, 'sending');

    await page.waitForFunction(() => document.querySelector('[data-role="post-reaction-feedback"]').dataset.kind === 'ok', null, { timeout: 10000 });
    const done = await feedbackState(page);
    await shot(page, '3-recorded');
    assert.equal(done.text, 'Liked.');
    assert.equal(calls.length, 1, 'the like was sent once');
    assert.deepEqual(await outboxItems(page), [], 'nothing left in the Outbox');
    await context.close();
  }

  // Refusal: still red.
  {
    const { context, page, calls } = await openPage(browser, (route) =>
      route.fulfill({ contentType: 'text/plain', body: 'status=error\nerror=Post is closed.\n' }));
    await page.locator('button[data-action="apply-post-tag"]').click();
    await page.waitForFunction(() => document.querySelector('[data-role="post-reaction-feedback"]').dataset.kind === 'error', null, { timeout: 3000 });
    const refused = await feedbackState(page);
    await shot(page, '4-refused');
    assert.equal(refused.text, 'Post is closed.');
    assert.equal(await page.locator('[data-reaction-label]').textContent(), 'Like');
    assert.equal(calls.length, 1);
    await context.close();
  }
  console.log('PASS slow like stays quiet at phone width, is recorded once, and a refusal stays red');
} finally {
  await browser.close();
}
