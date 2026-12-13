// "Load more" in Forte Activity must add rows below without moving the list:
// the row showing at the top before the click stays there after it.
// Run: node tests/browser/forte_activity_load_more_position.mjs
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const reader = await readFile(new URL('../../public/assets/paned_activity_reader.js', import.meta.url), 'utf8');
const row = (id) => `<div class="paned-list-row" role="option" tabindex="-1" data-paned-activity-id="${id}" data-paned-activity-view-all="1"><span class="paned-list-subject">Event ${id}</span></div>`;
const rows = (from, count) => Array.from({ length: count }, (_, i) => row(from + i)).join('');
const fixture = `<!doctype html><title>Forte Activity load more</title>
  <style>
    .paned-list-row { height: 24px; }
    /* One layout scrolls the list pane, the other the whole page. */
    body.pane [data-paned-activity-list-body] { height: 300px; overflow-y: auto; }
  </style>
  <div class="paned-board-layout">
    <div data-paned-activity-filter-tree><div role="option" tabindex="0" data-paned-activity-view="all">all</div></div>
    <div data-paned-sort-head></div>
    <div data-paned-activity-list-body>${rows(1, 40)}
      <div data-paned-activity-load-more-group><button data-paned-activity-load-more data-paned-activity-view="all" data-paned-activity-has-more="1" data-paned-activity-cursor="next">Load more</button></div>
    </div>
    <div data-paned-activity-content-pane><article data-paned-activity-content-placeholder>Select an event</article></div>
  </div><span data-paned-activity-status-count></span><script>${reader}</script>`;

const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
try {
  for (const layout of ['pane', 'page']) {
    for (const width of [1280, 390]) {
      const page = await browser.newPage({ viewport: { width, height: 600 } });
      await page.route('http://activity.test/**', async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === '/api/forte_activity_page') {
          await route.fulfill({ json: { status: 'ok', html: rows(41, 100), detail_html: '', has_more: true, next_cursor: { id: 140, sort_value: 'x' } } });
        } else if (url.pathname === '/api/forte_activity_detail') {
          await route.fulfill({ json: { status: 'ok', html: '' } });
        } else {
          await route.fulfill({ contentType: 'text/html', body: fixture });
        }
      });
      await page.goto('http://activity.test/forte/activity/');
      await page.evaluate((layout) => document.body.classList.add(layout), layout);
      const more = page.locator('[data-paned-activity-load-more]');
      await more.scrollIntoViewIfNeeded();
      const topRow = () => page.evaluate(() => {
        const list = document.querySelector('[data-paned-activity-list-body]');
        const top = Math.max(list.getBoundingClientRect().top, 0);
        const first = [...list.querySelectorAll('.paned-list-row:not([hidden])')].find((r) => r.getBoundingClientRect().bottom > top + 1);
        return { id: first.dataset.panedActivityId, top: Math.round(first.getBoundingClientRect().top) };
      });
      const before = await topRow();
      await more.click();
      await page.locator('[data-paned-activity-id="140"]').waitFor({ state: 'attached' });
      assert.deepEqual(await topRow(), before, `${layout} scrolling at ${width}px: Load more kept the list where it was`);
      await page.close();
    }
  }
  console.log('forte_activity_load_more_position: ok');
} finally {
  await browser.close();
}
