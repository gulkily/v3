// Clicking away from Messages while a background check is in flight shows no error (navigation_abort_errors).
//
// Firefox fails every in-flight fetch as soon as a link click starts loading the next page, while
// the old page is still on screen. Chromium doesn't, so this check does it by hand: it holds the
// unread checks, clicks a link, aborts the held requests at the click, and reads the old page while
// the next page's response is still held. A control run aborts twice with no click and expects
// today's errors.
//
//   node tests/browser/private_message_leaving.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const asset = name => readFileSync(join(project, 'public/assets', name), 'utf8');
const origin = 'http://leaving.test';
const scripts = ['failure_details.js', 'background_request.js', 'private_message_availability.js', 'private_message_unread.js', 'inbox_unread.js'];
const page = `<!doctype html><html data-viewer-key="1"><head><meta charset="utf-8"><title>Messages</title></head><body>
<nav><a data-inbox-unread href="/unread">Unread</a><span id="inbox-unread-status"></span>
<a data-private-message-unread data-viewer="alice" href="/messages">Messages<span id="private-message-unread-status"></span></a></nav>
<main><p data-role="unread-retry" hidden>Couldn’t check for new messages. <button type="button">Retry</button></p>
<ul><li data-conversation-row data-counterpart="bob"><a id="open" href="/messages/conversation/bob">bob</a><span data-role="unread-indicator"></span></li></ul>
<a id="new-tab" href="/messages/conversation/bob" target="_blank">bob in a new tab</a></main>
${scripts.map(name => `<script src="/assets/${name}"></script>`).join('\n')}
</body></html>`;

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
try {
  const context = await browser.newContext({ serviceWorkers: 'block' });
  await context.addInitScript(() => { localStorage.setItem('forum_pki_public_key', 'k'); localStorage.setItem('forum_pki_username', 'alice'); });

  // The next page answers 204 No Content, so the browser abandons the load and the old page stays
  // readable: the same moment as Firefox's wait for the next page, plus the cancelled-load recovery.
  async function open(api) {
    const tab = await context.newPage();
    await tab.route(origin + '/**', async route => {
      const path = new URL(route.request().url()).pathname;
      if (path === '/messages') return route.fulfill({ contentType: 'text/html', body: page });
      if (path.startsWith('/assets/')) return route.fulfill({ contentType: 'text/javascript', body: asset(path.slice(8)) });
      if (path.startsWith('/api/')) return api(route, path);
      await new Promise(resolve => setTimeout(resolve, 300));
      return route.fulfill({ status: 204, body: '' });
    });
    return { tab };
  }
  const errorsShown = tab => tab.evaluate(() => ({
    retry: !document.querySelector('[data-role="unread-retry"]').hidden,
    messages: document.querySelector('[data-private-message-unread]').dataset.unreadState || '',
    unread: document.getElementById('inbox-unread-status').textContent,
  }));

  // 1. Leaving: the checks are cut off by the click, as Firefox does. No error while the next page loads.
  {
    const held = [];
    let calls = 0, answer = false;
    const { tab } = await open((route, path) => {
      calls++;
      if (!answer) { held.push(route); return; }
      return route.fulfill({ json: path === '/api/inbox/unread'
        ? { status: 'ok', unread_count: 0 }
        : { status: 'ok', viewer: 'alice', unread_count: 0, revision: 'r1', conversations: { bob: false } } });
    });
    await tab.goto(origin + '/messages');
    await tab.waitForFunction(() => document.readyState === 'complete');
    await tab.waitForTimeout(100);
    assert.equal(held.length, 2, 'Both unread checks are in flight');
    await tab.click('#open', { noWaitAfter: true });
    await Promise.all(held.splice(0).map(route => route.abort('aborted')));
    await tab.waitForTimeout(1000);
    assert.equal(new URL(tab.url()).pathname, '/messages', 'The abandoned load leaves the old page');
    assert.deepEqual(await errorsShown(tab), { retry: false, messages: '', unread: '' }, 'No error for a request the click cut off');
    assert.equal(calls, 2, 'Nothing is retried while leaving');
    // The page stayed: after the leaving mark expires, the next check runs normally.
    answer = true;
    await tab.waitForTimeout(2500);
    await tab.evaluate(() => window.dispatchEvent(new Event('focus')));
    await tab.waitForFunction(() => document.querySelector('[data-private-message-unread]').dataset.unreadState === 'ready');
    await tab.waitForFunction(() => document.getElementById('inbox-unread-status').textContent === 'Nothing new');
    await tab.close();
  }

  // 2. A click that opens a new tab doesn't count as leaving: a real failure still shows, after one quiet retry.
  {
    let calls = 0;
    const { tab } = await open(route => { calls++; return route.abort('failed'); });
    await tab.goto(origin + '/messages');
    await tab.waitForFunction(() => !document.querySelector('[data-role="unread-retry"]').hidden);
    await tab.waitForFunction(() => document.getElementById('inbox-unread-status').textContent === 'Unread status unavailable');
    assert.equal(calls, 4, 'Each unread check is tried twice before it fails');
    const popup = context.waitForEvent('page');
    await tab.click('#new-tab');
    await (await popup).close();
    assert.equal(await tab.evaluate(() => window.ForumRequest.leaving()), false, 'A new-tab click is not leaving');
    await tab.close();
  }

  // 3. One lost answer is retried quietly and the page shows the count.
  {
    const seen = {};
    const { tab } = await open((route, path) => {
      seen[path] = (seen[path] || 0) + 1;
      if (seen[path] === 1) return route.abort('failed');
      return route.fulfill({ json: path === '/api/inbox/unread'
        ? { status: 'ok', unread_count: 1 }
        : { status: 'ok', viewer: 'alice', unread_count: 1, revision: 'r1', conversations: { bob: true } } });
    });
    await tab.goto(origin + '/messages');
    await tab.waitForFunction(() => document.querySelector('[data-private-message-unread]').dataset.unreadState === 'ready');
    await tab.waitForFunction(() => document.getElementById('inbox-unread-status').textContent === '1 unread');
    assert.deepEqual(await errorsShown(tab), { retry: false, messages: 'ready', unread: '1 unread' });
    await tab.close();
  }
  console.log('Leaving Messages mid-request shows no error; real failures still show after one quiet retry.');
} finally {
  await browser.close();
}
