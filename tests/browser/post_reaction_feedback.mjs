import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const styles = await Promise.all([
  'site.css', 'content-interactions.css', 'theme-gloss.css', 'theme-ochre.css', 'theme-zalgo.css',
].map(file => readFile(`public/assets/${file}`, 'utf8')));
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true,
  args: ['--no-sandbox'],
});
try {
  for (const width of [320, 390, 1280]) {
    const page = await browser.newPage({ viewport: { width, height: 800 }, reducedMotion: 'reduce' });
    for (const theme of ['gloss', 'ochre', 'zalgo']) {
      await page.setContent(`
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>${styles.join('\n')}</style>
        <article class="card post-card" style="margin:12px">
          <div class="button-row button-row-natural post-card-actions">
            <a href="#composer">Reply</a>
            <button class="thread-reaction-button">Like</button>
            <button class="thread-reaction-button">Flag</button>
            <p class="meta thread-reaction-feedback" data-role="post-reaction-feedback" hidden></p>
          </div>
        </article>`);
      await page.evaluate(theme => { document.documentElement.dataset.theme = theme; }, theme);
      const feedback = page.locator('[data-role="post-reaction-feedback"]');
      assert.equal(await feedback.isVisible(), false);
      for (const message of [
        'Could not save your like. The connection closed before the site replied. Please try again.',
        'Request failed. Reference: ' + 'a'.repeat(180),
      ]) {
        const geometry = await feedback.evaluate((el, message) => {
          el.textContent = message;
          el.dataset.kind = 'error';
          el.hidden = false;
          const box = el.getBoundingClientRect();
          const row = el.parentElement.getBoundingClientRect();
          return { right: box.right, rowRight: row.right, scrollWidth: el.scrollWidth, clientWidth: el.clientWidth };
        }, message);
        assert.ok(geometry.right <= geometry.rowRight + 1, `${theme} at ${width}px: feedback fits the action row`);
        assert.ok(geometry.scrollWidth <= geometry.clientWidth + 1, `${theme} at ${width}px: feedback text wraps`);
      }
      const inline = await feedback.evaluate(el => {
        el.textContent = 'Liked';
        el.dataset.kind = 'ok';
        const button = el.parentElement.querySelector('button');
        return Math.abs(el.getBoundingClientRect().top - button.getBoundingClientRect().top) < 5;
      });
      assert.ok(inline, `${theme} at ${width}px: short feedback stays inline when there is room`);
    }
    await page.close();
  }
  console.log('PASS post action feedback stays readable at phone and desktop widths');
} finally {
  await browser.close();
}
