// A post file window that holds OpenPGP armor (a key or a signature) keeps
// every line whole: on a phone the text shrinks just enough to fit, on a wide
// screen it stays at its usual size. Other files (a post's source) wrap as
// before, and the shown text is the file exactly.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const assets = 'public/assets/';
const [site, gloss, word97, script] = await Promise.all(
  ['site.css', 'theme-gloss.css', 'theme-word97.css', 'file_windows.js'].map(file => readFile(assets + file, 'utf8')),
);
const signature = `-----BEGIN PGP SIGNATURE-----

wrsEARYKAG0FgmsbwFgJEG8CytFsM2GRRRQAAAAAABwAIHNhbHRAbm90YXRp
b25zLm9wZW5wZ3Bqcy5vcmdABkx6Abt7o8pchfaP8vACE8MUknEurk048ENk
UIfdqBYhBOPI8Iw6uXAyl27cAm8CytFsM2GRAAAi8AD/fL57n7hoQUEZJAbg
N3DETp18b1XihCrYu+LpJ0xCEfEBAO3ztugRvvNRA+1SSCzOI2k8Rv7nBtOo
Y01K6F/dkZoF
=yl/R
-----END PGP SIGNATURE-----
`;
// GnuPG writes 64-character lines; the widest file decides the fit.
const key = `-----BEGIN PGP PUBLIC KEY BLOCK-----

mDMEav5J6RYJKwYBBAHaRw8BAQdAdXtAoD9llg5WcAyc9F4vJI8iYepKQGrC84dH
TVaHs4zNBWd1ZXN0wsATBBMWCgCFBYJq/knpAwsJBwkQbwLK0WwzYZFFFAAAAAAA
=AbCd
-----END PGP PUBLIC KEY BLOCK-----
`;
const source = 'Post-ID: thread-20261211092024-50d25124\nAuthor-Identity-ID: openpgp:e3c8f08c3ab97032976edc026f02cad16c336191\n\nA post body long enough to wrap onto a second line in a narrow window.\n';
const files = { 'post.txt': source, 'post.txt.asc': signature, 'key.asc': key };

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true, args: ['--no-sandbox'],
});
try {
  for (const theme of ['gloss', 'word97']) {
    for (const width of [390, 1280]) {
      const mobile = width === 390;
      const where = `${theme} at ${width}px`;
      const page = await browser.newPage({ viewport: { width, height: 800 }, isMobile: mobile, hasTouch: mobile });
      page.setDefaultTimeout(5000);
      await page.route('http://fixture.test/**', route => {
        const { pathname } = new URL(route.request().url());
        if (pathname.startsWith('/source/')) {
          return route.fulfill({ contentType: 'text/plain', body: files[pathname.split('/').at(-1)] });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html data-theme="${theme}">
          <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
          <style>${site}\n${gloss}\n${word97}</style><body>
          <section class="card"><table class="codebase-facts post-facts" data-file-windows>
            ${[['Source', 'post.txt'], ['Signature', 'post.txt.asc'], ['Public key', 'key.asc']].map(([label, name]) =>
              `<tr><th>${label}</th><td><a aria-label="${label}" href="/source/${name}">${name}</a></td></tr>`).join('')}
          </table></section>
          <script>${script}</script>` });
      });
      await page.goto('http://fixture.test/posts/example');

      async function openWindow(label, name) {
        const link = page.getByRole('link', { name: label, exact: true });
        if (mobile) await link.tap(); else await link.press('Enter');
        const text = page.locator(`dialog.file-window[open]:has(h2:text-is("${name}")) .file-window__text`);
        await page.waitForFunction(n => [...document.querySelectorAll('dialog.file-window[open]')]
          .some(d => d.querySelector('h2').textContent === n && d.querySelector('.file-window__copy:not([hidden])')), name);
        return text;
      }
      const measure = text => text.evaluate(el => ({
        size: parseFloat(getComputedStyle(el).fontSize),
        wrap: getComputedStyle(el).whiteSpace,
        overflow: el.scrollWidth - el.clientWidth,
        text: el.textContent,
      }));

      const usual = await (await openWindow('Source', 'post.txt')).evaluate(el => parseFloat(getComputedStyle(el).fontSize));
      const plain = await measure(page.locator('dialog.file-window[open] .file-window__text').first());
      assert.equal(plain.wrap, 'pre-wrap', `source still wraps (${where})`);
      assert.equal(plain.text, source, `source text exact (${where})`);

      for (const [label, name, body] of [['Signature', 'post.txt.asc', signature], ['Public key', 'key.asc', key]]) {
        const got = await measure(await openWindow(label, name));
        assert.equal(got.wrap, 'pre', `${name} lines unwrapped (${where})`);
        assert.ok(got.overflow <= 0, `${name} widest line fits, overflow ${got.overflow}px (${where})`);
        assert.equal(got.text, body, `${name} text exact (${where})`);
        if (mobile) assert.ok(got.size < usual, `${name} shrunk on a phone: ${got.size} < ${usual} (${where})`);
        else assert.equal(got.size, usual, `${name} at usual size on a wide screen (${where})`);
      }

      // Focus (a tap, or Tab from the close button) shows the usual size,
      // scrolling sideways; leaving the text shrinks it again.
      for (const name of ['key.asc', 'post.txt']) {
        await page.locator(`dialog.file-window[open]:has(h2:text-is("${name}")) .file-window__close`).press("Enter");
      }
      const sig = page.locator('dialog.file-window[open]:has(h2:text-is("post.txt.asc")) .file-window__text');
      const fitted = (await measure(sig)).size;
      if (mobile) await sig.tap();
      else {
        await page.locator('dialog.file-window[open]:has(h2:text-is("post.txt.asc")) .file-window__close').focus();
        await page.keyboard.press('Tab');
      }
      assert.equal(await sig.evaluate(el => document.activeElement === el), true, `text takes focus (${where})`);
      const focused = await sig.evaluate(el => ({
        size: parseFloat(getComputedStyle(el).fontSize),
        scroll: getComputedStyle(el).overflowX,
        wider: el.scrollWidth > el.clientWidth,
      }));
      assert.equal(focused.size, usual, `focused text at usual size (${where})`);
      assert.equal(focused.scroll, 'auto', `focused text scrolls sideways (${where})`);
      if (mobile) assert.equal(focused.wider, true, `focused lines run past the edge on a phone (${where})`);
      // A selection of a <pre> never carries its final newline (as before).
      const selected = await sig.evaluate(el => {
        const range = document.createRange();
        range.selectNodeContents(el);
        getSelection().removeAllRanges();
        getSelection().addRange(range);
        return String(getSelection());
      });
      assert.equal(selected, signature.trimEnd(), `hand selection exact while focused (${where})`);
      const box = await sig.evaluate(el => el.closest('dialog').getBoundingClientRect().toJSON());
      assert.ok(box.right <= width && box.bottom <= 800, `window stays on screen when focused (${where})`);
      if (mobile) await page.touchscreen.tap(5, 790); else await page.mouse.click(5, 790);
      assert.equal(await sig.evaluate(el => document.activeElement === el), false, `tap outside leaves the text (${where})`);
      assert.equal((await measure(sig)).size, fitted, `text shrinks back after focus leaves (${where})`);

      if (mobile) {
        // Rotation: a wider window refits, and the lines grow but still fit.
        const text = sig;
        const before = (await measure(text)).size;
        await page.setViewportSize({ width: 700, height: 390 });
        await page.waitForFunction(() => true);
        const after = await measure(text);
        assert.ok(after.size >= before, `refit after resize grows or keeps size: ${after.size} >= ${before}`);
        assert.ok(after.overflow <= 0, `still fits after resize, overflow ${after.overflow}px`);
      }
      await page.close();
    }
  }
  console.log('file window armor: ok in gloss and word97 at 390px and 1280px');
} finally {
  await browser.close();
}
