// Run with: node tests/browser/shared_post_controls.mjs (CHROMIUM_PATH optional)
// Owner controls (Format, Retract) are in every viewer's HTML (shared_post_controls).
// layout.php's head script must hide them before paint unless the saved key wrote
// the post or is a remembered operator.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';

// playwright-core as in the other browser tests; else a playwright found on NODE_PATH.
let chromium;
try { ({ chromium } = await import('playwright-core')); } catch { ({ chromium } = createRequire(import.meta.url)('playwright')); }

const layout = await readFile('templates/layout.php', 'utf8');
const start = layout.indexOf('// Post owner controls');
const ownerScript = layout.slice(start, layout.indexOf('})();', start) + 5);
assert.ok(start > 0 && ownerScript.includes('data-post-controls'), 'owner-control head script found in layout.php');
const css = await readFile('public/assets/content-interactions.css', 'utf8');

const mine = '0123456789abcdef0123456789abcdef01234567';
const other = 'fedcba9876543210fedcba9876543210fedcba98';
const controls = author => {
  const a = ` data-post-controls data-author-identity="openpgp:${author}"`;
  return `<span class="post-menu-divider" role="separator"${a}></span>`
    + `<div class="post-format-choice"${a} role="group"><span class="post-menu-heading">Format</span>`
    + `<button type="button" data-action="switch-post-format" data-post-id="p-${author}" data-body-format="markdown">Formatted text</button></div>`
    + `<span class="post-menu-divider" role="separator"${a}></span>`
    + `<button type="button" class="post-retract-option" data-action="retract-post" data-post-id="p-${author}"${a}>Retract post</button>`;
};
// A thread card ("…" menu) and a compact card whose only control row is the owner row.
const card = author => `<article data-post-id="p-${author}"><div class="post-retraction-control" data-role="retraction-control">`
  + `<details class="post-more-actions" open><summary>…</summary><div class="post-more-actions-panel">`
  + `<button type="button">Reply</button>${controls(author)}</div></details></div></article>`;
const compact = author => `<article data-post-id="c-${author}"><div class="post-retraction-control" data-role="retraction-control"`
  + ` data-post-controls data-author-identity="openpgp:${author}">${controls(author)}</div></article>`;

function page({ storage = {}, operator = false, script = true }) {
  const head = script
    ? `<script>document.documentElement.setAttribute('data-script','');${operator ? "document.documentElement.setAttribute('data-operator','');" : ''}${ownerScript}</script>`
    : '';
  return { storage, html: `<!doctype html><html><head>${head}<style>${css}</style></head><body>${card(mine)}${card(other)}${compact(mine)}${compact(other)}</body></html>` };
}
const key = { forum_pki_fingerprint: mine.toUpperCase(), forum_pki_private_key: 'private' };
const cases = [
  ['author sees only own posts', page({ storage: key }), { mine: true, other: false }],
  ['operator sees every post', page({ storage: key, operator: true }), { mine: true, other: true }],
  ['no saved key sees none', page({}), { mine: false, other: false }],
  ['without scripts none show', page({ storage: key, script: false }), { mine: false, other: false }],
];

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined, headless: true, args: ['--no-sandbox'] });
try {
  for (const [name, { storage, html }, expected] of cases) {
    const context = await browser.newContext();
    await context.route('https://forum.test/', route => route.fulfill({ contentType: 'text/html', body: html }));
    await context.addInitScript(values => { for (const [k, v] of Object.entries(values)) localStorage.setItem(k, v); }, storage);
    const tab = await context.newPage();
    await tab.goto('https://forum.test/');
    for (const [who, fingerprint] of [['mine', mine], ['other', other]]) {
      for (const scope of [`article[data-post-id="p-${fingerprint}"]`, `article[data-post-id="c-${fingerprint}"]`]) {
        const visible = await tab.locator(`${scope} [data-action="retract-post"]`).isVisible();
        assert.equal(visible, expected[who], `${name}: Retract on ${who} post (${scope})`);
        assert.equal(await tab.locator(`${scope} [data-action="switch-post-format"]`).isVisible(), expected[who], `${name}: Format on ${who} post`);
      }
      // A thread card keeps Reply for everyone.
      assert.equal(await tab.locator(`article[data-post-id="p-${fingerprint}"] button`, { hasText: 'Reply' }).isVisible(), true);
    }
    // Losing operator status mid-visit hides other people's controls in place.
    if (name.startsWith('operator')) {
      await tab.evaluate(() => document.documentElement.removeAttribute('data-operator'));
      assert.equal(await tab.locator(`article[data-post-id="p-${other}"] [data-action="retract-post"]`).isVisible(), false);
      assert.equal(await tab.locator(`article[data-post-id="p-${mine}"] [data-action="retract-post"]`).isVisible(), true);
    }
    await context.close();
  }
  // A refusal for authority forgets the stale operator status and shows the message.
  {
    const { storage, html } = page({ storage: key, operator: true });
    const context = await browser.newContext();
    await context.route('https://forum.test/', route => route.fulfill({ contentType: 'text/html', body: html }));
    await context.addInitScript(values => { for (const [k, v] of Object.entries(values)) localStorage.setItem(k, v); }, storage);
    const tab = await context.newPage();
    await tab.goto('https://forum.test/');
    await tab.evaluate(() => {
      window.forgotten = 0;
      window.ForumMemberApproval = { forgetOperator() { window.forgotten++; document.documentElement.removeAttribute('data-operator'); } };
      window.ForumBrowserSigning = { async submitSignedPostFormat() { return { ok: false, error: 'Only the post author or an approved operator can change its format.' }; } };
    });
    await tab.addScriptTag({ content: await readFile('public/assets/post_retraction.js', 'utf8') });
    await tab.locator(`article[data-post-id="p-${other}"] [data-action="switch-post-format"]`).click();
    await tab.waitForFunction(() => window.forgotten === 1);
    // The click closed the menus, so compare the controls' own display, not visibility.
    const shown = id => tab.locator(`article[data-post-id="${id}"] [data-action="retract-post"]`).evaluate(el => getComputedStyle(el).display !== 'none');
    assert.equal(await shown(`p-${other}`), false);
    assert.equal(await shown(`p-${mine}`), true);
    // Any other failure keeps the status.
    await tab.evaluate(() => {
      document.documentElement.setAttribute('data-operator', '');
      window.ForumBrowserSigning = { async submitSignedPostFormat() { return { ok: false, error: 'Network error' }; } };
    });
    await tab.locator(`article[data-post-id="p-${other}"] [data-action="switch-post-format"]`).evaluate(el => el.click());
    await tab.waitForTimeout(100);
    assert.equal(await tab.evaluate(() => window.forgotten), 1);
    await context.close();
  }
  console.log('shared post controls: ok');
} finally {
  await browser.close();
}
