// The two toggle switches — the composer's "Formatted text" checkbox and the
// feature-flag/operations button — show which position is on in every theme:
// off is an outlined pill, on is a pale wash of the theme's ok colour whose
// knob carries a check mark. The wash and the mark use only colours the theme
// keeps readable together; theme button and input rules cannot remove them
// (they did in Bubblegum, Spearmint, Sticker, Word 97 and Midnight).
//
// Usage: node tests/browser/toggle_switches.mjs [screenshot directory]
// Needs the repository's playwright-core dependency and Chromium at
// CHROMIUM_PATH (default /opt/google/chrome/chrome).
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium } from 'playwright-core';

const shots = process.argv[2] || '';
const registry = JSON.parse(execFileSync('php', ['-r', `
require 'autoload.php';
echo json_encode([
  'themes' => array_column(\\ForumRewrite\\View\\ThemeRegistry::all(), 'name'),
  'palettes' => \\ForumRewrite\\View\\ThemeRegistry::palettes(),
]);
`], { encoding: 'utf8' }));

// Every theme and every palette of a palette theme is its own case.
const cases = [];
for (const theme of registry.themes) {
  if (theme === 'auto') continue;
  const palettes = registry.palettes[theme]?.palettes ?? null;
  if (palettes) for (const palette of Object.keys(palettes)) cases.push({ theme, palette });
  else cases.push({ theme, palette: null });
}

const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Toggle switches</title>
<link rel="stylesheet" href="/assets/site.css">
<link rel="stylesheet" href="/assets/compose.css">
<link rel="stylesheet" href="/assets/tool-details.css">
</head><body><div id="page-probe" style="position:fixed;inset:0;z-index:-1;background:var(--page-bg)"></div><main class="shell">
<details class="compose-disclosure compose-options" open><summary>Options</summary>
<div class="compose-options-list">
<label class="compose-options-row"><span class="compose-options-name">Formatted text</span><input type="checkbox" class="compose-switch" role="switch" id="compose-off" aria-label="Formatted text off"></label>
<label class="compose-options-row"><span class="compose-options-name">Formatted text</span><input type="checkbox" class="compose-switch" role="switch" id="compose-on" aria-label="Formatted text on" checked></label>
</div></details>
<div class="feature-flag-control">
<form class="feature-flag-control"><button type="submit" role="switch" aria-checked="false" aria-label="Off flag" class="switch" id="switch-off"></button></form>
<form class="feature-flag-control"><button type="submit" role="switch" aria-checked="true" aria-label="On flag" class="switch" id="switch-on"></button></form>
</div>
</main></body></html>`;

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome',
  headless: true,
  args: ['--no-sandbox'],
});
const context = await browser.newContext({ viewport: { width: 640, height: 480 } });
await context.route('http://switches.test/**', async route => {
  const path = new URL(route.request().url()).pathname;
  if (path.startsWith('/assets/')) {
    return route.fulfill({ body: await readFile('public' + path), contentType: path.endsWith('.css') ? 'text/css' : 'text/javascript' });
  }
  return route.fulfill({ body: html, contentType: 'text/html' });
});
const page = await context.newPage();
await page.goto('http://switches.test/');
// The colour transition would otherwise report a half-finished theme change.
await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; }' });
// Load every theme's stylesheet; each is scoped to its own data-theme value.
for (const theme of registry.themes) {
  if (theme === 'auto') continue;
  const stylesheet = theme === 'glossdark' || theme === 'engagify' ? 'gloss'
    : theme === 'undergrounddark' || theme === 'mitrapclub' ? 'underground'
    : theme === 'jetlagnight' ? 'jetlag' : theme;
  await page.addStyleTag({ url: `/assets/theme-${stylesheet}.css` });
}

// Reads the visible colours of a control and its knob, plus the mark on the knob.
const read = async selector => page.locator(selector).evaluate(node => {
  const style = getComputedStyle(node);
  const knob = getComputedStyle(node, '::after');
  const fill = getComputedStyle(node, '::before');
  return {
    background: style.backgroundColor,
    border: style.borderColor,
    knobBackground: knob.backgroundColor,
    knobTransform: knob.transform,
    knobContent: knob.content,
    knobColor: knob.color,
    fillBackground: fill.backgroundColor,
    fillContent: fill.content,
  };
});

const parse = value => {
  // color-mix resolves to color(srgb r g b / a) with 0–1 channels; older
  // declarations resolve to rgb()/rgba() with 0–255 channels.
  const rgb = /rgba?\(([^)]+)\)/.exec(value);
  if (rgb) {
    const [r, g, b, a = '1'] = rgb[1].split(/[\s,\/]+/).filter(Boolean).map(Number);
    return { r, g, b, a };
  }
  const srgb = /color\(srgb ([^)]+)\)/.exec(value);
  if (srgb) {
    const [r, g, b, a = '1'] = srgb[1].split(/[\s,\/]+/).filter(Boolean).map(Number);
    return { r: r * 255, g: g * 255, b: b * 255, a };
  }
  throw new Error(`Not a colour: ${value}`);
};
const over = (top, bottom) => ({
  r: top.r * top.a + bottom.r * (1 - top.a),
  g: top.g * top.a + bottom.g * (1 - top.a),
  b: top.b * top.a + bottom.b * (1 - top.a),
  a: 1,
});
const luminance = ({ r, g, b }) => {
  const channel = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
};
const contrast = (a, b) => {
  const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (light + 0.05) / (dark + 0.05);
};
const sameColour = (a, b) => Math.abs(a.r - b.r) < 1 && Math.abs(a.g - b.g) < 1 && Math.abs(a.b - b.b) < 1 && Math.abs(a.a - b.a) < 0.02;

const screenshots = [];
for (const { theme, palette } of cases) {
  const label = palette ? `${theme}/${palette}` : theme;
  await page.evaluate(({ theme, palette }) => {
    document.documentElement.dataset.theme = theme;
    for (const key of ['lcd', 'console', 'gloss']) document.documentElement.removeAttribute(`data-${key}-palette`);
    if (palette) document.documentElement.setAttribute(`data-${theme}-palette`, palette);
  }, { theme, palette });
  // The theme's own page colour, resolved through its variables.
  const behind = parse(await page.evaluate(() => getComputedStyle(document.querySelector('#page-probe')).backgroundColor));

  const composeOff = await read('#compose-off');
  const composeOn = await read('#compose-on');
  const switchOff = await read('#switch-off');
  const switchOn = await read('#switch-on');

  for (const [name, off, on] of [['compose', composeOff, composeOn], ['switch', switchOff, switchOn]]) {
    const offFill = over(parse(off.background), behind);
    const onFill = name === 'switch' ? over(parse(on.fillBackground), behind) : over(parse(on.background), behind);
    const onKnob = over(parse(on.knobBackground), onFill);
    const onMark = over(parse(on.knobColor), onKnob);

    assert.equal(sameColour(offFill, onFill), false, `${label}: ${name} on and off are filled differently`);
    assert.equal(sameColour(onFill, behind), false, `${label}: ${name} on wash is not the page colour`);
    assert.match(on.knobContent, /\u2713/, `${label}: ${name} on shows a check mark`);
    assert.ok(contrast(onMark, onKnob) >= 3, `${label}: ${name} check mark is readable on its knob (${contrast(onMark, onKnob).toFixed(2)}:1)`);
    assert.ok(contrast(onKnob, onFill) >= 3, `${label}: ${name} knob is visible on the fill (${contrast(onKnob, onFill).toFixed(2)}:1)`);
    assert.ok(off.knobContent === 'none' || off.knobContent === 'normal' || off.knobContent === '""', `${label}: ${name} off shows no mark (${off.knobContent})`);
    assert.equal(on.knobTransform !== off.knobTransform, true, `${label}: ${name} knob moves between states`);
    if (name === 'switch') {
      assert.equal(parse(on.fillBackground).a > 0.9, true, `${label}: switch on fill is opaque`);
    }
  }

  if (shots) {
    for (const [name, state] of [['compose', 'off'], ['compose', 'on'], ['switch', 'off'], ['switch', 'on']]) {
      const id = name === 'compose' ? `#compose-${state}` : `#switch-${state}`;
      const box = await page.locator(id).boundingBox();
      const pad = 16;
      const image = await page.screenshot({
        clip: { x: Math.max(0, box.x - pad), y: Math.max(0, box.y - pad), width: box.width + pad * 2, height: box.height + pad * 2 },
      });
      screenshots.push([`${label.replace('/', '-')}-${name}-${state}`, image]);
    }
  }
}
await browser.close();

if (shots) {
  await mkdir(shots, { recursive: true });
  for (const [name, image] of screenshots) await writeFile(join(shots, `${name}.png`), image);
}
console.log(`toggle switches: ${cases.length} theme cases pass`);
