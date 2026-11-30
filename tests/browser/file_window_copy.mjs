// A post file window's Copy link copies the window's text, reads Copied for
// a moment, sits before Raw, and stays hidden until the text has loaded.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const assets = 'public/assets/';
const [site, script] = await Promise.all(['site.css', 'file_windows.js'].map(file => readFile(assets + file, 'utf8')));
const body = 'Post-ID: thread-example\nBody-Format: plain\n\nfeature request: a copy button\n';

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true, args: ['--no-sandbox'],
});
try {
  for (const width of [390, 1280]) {
    const mobile = width === 390;
    const context = await browser.newContext({ viewport: { width, height: 800 }, isMobile: mobile, hasTouch: mobile });
    // The fixture is plain HTTP, where browsers give no Clipboard API. The
    // desktop run stands one in; the phone run takes the hidden-field path
    // (execCommand), the one iPhone Safari uses over HTTP.
    await context.addInitScript(useApi => {
      window.__copied = null;
      document.addEventListener('copy', () => {
        const field = document.activeElement;
        window.__copied = field && 'value' in field ? field.value : String(getSelection());
      });
      if (useApi) {
        Object.defineProperty(navigator, 'clipboard', {
          configurable: true,
          value: { writeText: text => { window.__copied = text; return Promise.resolve(); } },
        });
      }
    }, !mobile);
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    let release;
    const held = new Promise(resolve => { release = resolve; });
    await page.route('http://fixture.test/**', async route => {
      const { pathname } = new URL(route.request().url());
      if (pathname === '/source/post.txt') {
        await held;
        return route.fulfill({ contentType: 'text/plain', body });
      }
      return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>${site}</style><body>
        <section class="card"><table class="codebase-facts post-facts" data-file-windows>
          <tr><th>Source</th><td><a aria-label="Source" href="/source/post.txt">post.txt</a></td></tr>
        </table></section>
        <script>${script}</script>` });
    });
    await page.goto('http://fixture.test/posts/example');
    const link = page.getByRole('link', { name: 'Source', exact: true });
    if (mobile) await link.tap(); else await link.press('Enter');

    const window = page.locator('dialog.file-window[open]');
    const copy = window.locator('.file-window__copy');
    await window.getByText('Loading…').waitFor();
    assert.equal(await copy.isVisible(), false, `Copy hidden while loading at ${width}px`);
    release();
    await window.getByText('feature request: a copy button').waitFor();
    assert.equal(await copy.isVisible(), true, `Copy shown once loaded at ${width}px`);

    // Copy comes right before Raw, and both share the theme's link look.
    const order = await window.locator('.file-window__head a').evaluateAll(links => links.map(a => a.textContent));
    assert.deepEqual(order, ['Copy', 'Raw']);
    const color = locator => locator.evaluate(el => getComputedStyle(el).color);
    assert.equal(await color(copy), await color(window.locator('.file-window__raw')));
    assert.equal(await copy.getAttribute('role'), 'button');

    if (mobile) await copy.tap(); else await copy.press(' ');
    await page.waitForFunction(() => document.querySelector('.file-window__copy').textContent === 'Copied');
    assert.equal(await page.evaluate(() => window.__copied), body, `copied text at ${width}px`);
    assert.equal(new URL(page.url()).pathname, '/posts/example', 'Copy does not follow its link');
    await page.waitForFunction(() => document.querySelector('.file-window__copy').textContent === 'Copy', null, { timeout: 3000 });
    await context.close();
  }
  console.log('file window copy: ok at 390px (touch) and 1280px (keyboard)');
} finally {
  await browser.close();
}
