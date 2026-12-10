// Clicking elsewhere after focusing an empty inline reply box must land where the pointer was
// pressed: the box collapses only after the click, and the clicked control stays put on screen.
// Reported in https://zenmemes.com/threads/thread-20261210032359-cc30178d (PF-20261210-B01).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { chromium } from 'playwright-core';

const html = execFileSync('php', ['-r', `
require 'autoload.php';
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$partial = function($name, $vars = []) {
  extract($vars); ob_start(); include 'templates/'.$name; return ob_get_clean();
};
echo '<div style="height:1800px">Thread</div>';
echo '<details class="card thread-activity" id="activity"><summary>Activity</summary><ul><li>tagged #meta</li><li>Liked by someone</li></ul></details>';
echo '<article data-compose-root><div data-inline-reply-compose data-inline-reply-expanded="0">';
$themeFlags = new \\ForumRewrite\\Support\\FeatureFlags\\FeatureFlagEvaluator();
$body = ''; $threadId = 'test'; $parentId = 'test'; $boardTags = 'general';
include 'templates/partials/reply_form.php';
echo '</div></article>';
`], { encoding: 'utf8' });
const css = readFileSync('public/assets/compose.css', 'utf8');
const script = readFileSync('public/assets/inline_reply_form.js', 'utf8');
const server = createServer((request, response) => {
  response.setHeader('Content-Type', 'text/html');
  response.end(`<!doctype html><style>${css}</style>${html}<script>${script}</script>`);
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;
const browser = await chromium.launch({
  headless: true,
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  args: ['--no-sandbox']
});
try {
  const page = await browser.newPage();
  for (const width of [390, 1280]) {
    await page.setViewportSize({ width, height: 800 });
    await page.goto(origin + '/thread');
    const composer = page.locator('[data-inline-reply-compose]');
    const summary = page.locator('#activity > summary');
    const collapsedHeight = await composer.evaluate(node => node.getBoundingClientRect().height);

    await page.locator('textarea[name="body"]').click();
    await page.waitForFunction(() => document.querySelector('[data-inline-reply-compose]').dataset.inlineReplyExpanded === '1');
    const expandedHeight = await composer.evaluate(node => node.getBoundingClientRect().height);
    assert.ok(expandedHeight - collapsedHeight > 40, `composer grows when focused (${collapsedHeight} -> ${expandedHeight})`);
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));

    const before = await summary.boundingBox();
    const x = before.x + 20;
    const y = before.y + before.height / 2;
    await page.mouse.move(x, y);
    await page.mouse.down();
    // A real press lasts longer than one task; the collapse used to happen here.
    await page.waitForTimeout(120);
    const held = await summary.boundingBox();
    assert.ok(Math.abs(held.y - before.y) <= 1, `drawer stays under the pressed pointer (${before.y} -> ${held.y})`);
    await page.mouse.up();
    await page.waitForTimeout(50);

    assert.equal(await page.locator('#activity').evaluate(node => node.open), true, `drawer opens on the first click at ${width}px`);
    assert.equal(await composer.getAttribute('data-inline-reply-expanded'), '0', 'empty composer collapses after the click');
    const after = await summary.boundingBox();
    assert.ok(Math.abs(after.y - before.y) <= 2, `clicked control stays in place after the collapse (${before.y} -> ${after.y})`);
    // The end-of-page spacer sits after the composer's card, not inside its border.
    const spacerPlace = await page.evaluate(() => {
      const root = document.querySelector('[data-compose-root]');
      const next = root.nextElementSibling;
      return { inside: root.querySelectorAll('[aria-hidden="true"][style*="height"]').length, after: !!(next && next.getAttribute('aria-hidden') === 'true') };
    });
    assert.equal(spacerPlace.inside, 0, 'no spacer inside the composer card');
    assert.equal(spacerPlace.after, true, 'spacer follows the composer card');

    // Keyboard focus changes still collapse right away.
    await page.locator('textarea[name="body"]').focus();
    await page.waitForFunction(() => document.querySelector('[data-inline-reply-compose]').dataset.inlineReplyExpanded === '1');
    await summary.focus();
    await page.waitForFunction(() => document.querySelector('[data-inline-reply-compose]').dataset.inlineReplyExpanded === '0');

    // A draft keeps the box open after clicking away.
    await page.locator('textarea[name="body"]').fill('Keep my draft');
    await page.mouse.click(x, 5);
    await page.waitForTimeout(50);
    assert.equal(await composer.getAttribute('data-inline-reply-expanded'), '1', 'composer with a draft stays open');
  }
  console.log('PASS empty reply box collapses after the click, drawer opens first time, no jump, at phone/desktop sizes');
} finally {
  await browser.close();
  await new Promise(resolve => server.close(resolve));
}
