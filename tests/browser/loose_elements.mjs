// Every visible piece of a page sits inside a module (a card or other framed panel), never on
// the page background, where textured and dark themes make it look unfinished (loose_elements cycle).
//
// Run against a local instance of this checkout, started with the flags the pages need:
//   FORUM_SITE_ID=zenmemes FORUM_IMAGE_CONTENT_ENABLED=true FORUM_IMAGE_GALLERY_ENABLED=true \
//     FORUM_LAYERED_INTERFACE_ENABLED=true FORUM_BACKLOG_ENABLED=true ./v3 start 8123
//   LOOSE_URL=http://127.0.0.1:8123 LOOSE_SEED=1 node tests/browser/loose_elements.mjs
//
// LOOSE_SEED=1 posts through public/quill.py with a throwaway GPG key (threads, a reply, an event,
// an image, a pinned thread, enough threads for a second board page) and makes that key root with
// `./v3 approval seed`, so it only works on this checkout's own local instance. Seed once per state.
// Options: LOOSE_THEMES (default "glossdark vaporgeist"), LOOSE_WIDTHS ("1280 390"),
// LOOSE_ROUTES (space-separated), LOOSE_SHOTS=dir to save screenshots.
//
// A piece is loose when it shows text or is a control and no ancestor inside <main> has a
// background, a border on three sides, a shadow, or a card/dialog/panel class. Every <details>
// and every π is opened first, so hidden layers are checked too. Exits 1 when anything is loose.
import { chromium } from 'playwright-core';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, readFileSync, existsSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const project = resolve(new URL('../..', import.meta.url).pathname);
const base = (process.env.LOOSE_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const themes = (process.env.LOOSE_THEMES || 'glossdark vaporgeist').split(/\s+/).filter(Boolean);
const widths = (process.env.LOOSE_WIDTHS || '1280 390').split(/\s+/).filter(Boolean).map(Number);
const shots = process.env.LOOSE_SHOTS || '';
const stateDir = join(tmpdir(), 'v3-loose-elements');
mkdirSync(stateDir, { recursive: true });
const gpgHome = join(stateDir, 'gnupg');

// Intended exceptions: chain suffix (as printed) and the reason it may sit outside a module.
const allowed = [
  // The front page's Zen meme strip is images, not text; whether it gets a frame is a design call (zen_hero).
  ['section.zen-strip > a.zen-strip__row > img.zen-strip__thumb', 'Zen strip thumbnails'],
];

function sh(cmd, args, input) {
  return execFileSync(cmd, args, { cwd: project, encoding: 'utf8', input, env: { ...process.env, GNUPGHOME: gpgHome }, stdio: ['pipe', 'pipe', 'pipe'] });
}

function operatorKey() {
  if (!existsSync(gpgHome)) {
    mkdirSync(gpgHome, { recursive: true, mode: 0o700 });
    sh('gpg', ['--batch', '--passphrase', '', '--quick-gen-key', 'loose-audit', 'ed25519', 'sign', 'never']);
  }
  const fpr = sh('gpg', ['--list-keys', '--with-colons', 'loose-audit']).split('\n').find((l) => l.startsWith('fpr'))?.split(':')[9];
  if (!fpr) throw new Error('operator key: gpg made no key in ' + gpgHome);
  return {
    fpr: fpr.toLowerCase(),
    pub: sh('gpg', ['--armor', '--export', 'loose-audit']),
    priv: sh('gpg', ['--batch', '--pinentry-mode', 'loopback', '--passphrase', '', '--armor', '--export-secret-keys', 'loose-audit']),
  };
}

function post(args, body) {
  const file = join(mkdtempSync(join(stateDir, 'body-')), 'body.txt');
  writeFileSync(file, body);
  return sh('python3', ['public/quill.py', '--site', base, '--state-dir', join(stateDir, 'quill'), ...args, '--body-file', file,
    '--signing-key', key.fpr.toUpperCase(), '--gpg-home', gpgHome, '--no-report']);
}

const key = operatorKey();
if (process.env.LOOSE_SEED === '1') {
  const first = post(['thread', '--subject', 'Layout audit seed thread', '--tags', 'meta', '--name', 'loose-audit'], 'Seeded thread for the layout check.\n\nA second paragraph and a #meta tag.');
  sh('./v3', ['approval', 'seed', 'openpgp:' + key.fpr, 'loose_elements guard']);
  const threadId = first.match(/Post-ID: (\S+)/)?.[1];
  post(['reply', '--thread', threadId, '--parent', threadId], 'A reply with some words.');
  post(['thread', '--subject', 'Picnic', '--tags', 'general', '--event-date', '2026-12-28', '--event-time', '14:00', '--event-location', 'Cambridge'], 'Picnic by the river');
  post(['thread', '--subject', 'Pinned notice', '--tags', 'meta'], 'Read this first.\n\n#pinned');
  const png = join(stateDir, 'seed.png');
  // A 2x2 PNG, enough for the image pipeline.
  writeFileSync(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGNYcGfDDwYGBgYmBhgAAAD//wMAMIQEsxcLkAEAAAAASUVORK5CYII=', 'base64'));
  try { post(['thread', '--subject', 'Calm', '--tags', 'general', '--image', png, '--image-description', 'blue'], 'A zen picture #zen #meme'); } catch (e) { console.warn('image seed skipped:', String(e.stderr || e).split('\n')[0]); }
  for (let i = 1; i <= 52; i++) post(['thread', '--subject', `Filler ${i}`, '--tags', 'general'], `Filler thread ${i} so the board has a second page.`);
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });

async function discover() {
  const page = await browser.newPage();
  await page.goto(base + '/threads/?view=all');
  const hrefs = await page.$$eval('a[href^="/threads/thread-"]', (as) => as.map((a) => a.getAttribute('href')));
  const themeKey = await page.content().then((html) => html.match(/"themeStorageKey":"([^"]+)"/)?.[1] || 'forum-theme');
  await page.close();
  const thread = hrefs.find((h) => !h.includes('?')) || '';
  return { thread, themeKey };
}
const { thread, themeKey } = await discover();
const routes = (process.env.LOOSE_ROUTES || [
  '/', '/threads/', '/threads/?view=all', '/threads/?view=all&page=2', '/threads/?tag=nothingtagged', '/recent/', '/calendar', '/gallery/',
  '/agent/', '/agent/start/', '/users/', '/users/pending', '/user/loose-audit', '/search', '/search?q=layout',
  '/account/key/', '/tags/', '/tags/meta', '/themes/', '/backlog', '/backlog/plans', '/backlog/start?items=PF-20261104-B08',
  thread, thread.replace('/threads/', '/posts/'),
].join(' ')).split(/\s+/).filter(Boolean);

const found = [];
for (const theme of themes) for (const width of widths) for (const role of ['guest', 'operator']) {
  const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce', serviceWorkers: 'block' });
  await context.addInitScript(({ themeKey, theme, role, key }) => {
    try {
      localStorage.setItem(themeKey, theme);
      if (role === 'operator') for (const [k, v] of Object.entries({ username: 'loose-audit', private_key: key.priv, public_key: key.pub, fingerprint: key.fpr, published_fingerprint: key.fpr })) localStorage.setItem('forum_pki_' + k, v);
    } catch {}
  }, { themeKey, theme, role, key });
  const page = await context.newPage();
  for (const route of routes) for (const pi of [false, true]) {
    try { await page.goto(base + route, { waitUntil: 'load', timeout: 20000 }); } catch (e) { found.push(`${route} | ${role} ${theme} ${width} | load failed: ${String(e).split('\n')[0]}`); continue; }
    await page.waitForTimeout(role === 'operator' ? 800 : 200);
    const piBoxes = await page.$$eval('input[data-dialog-pi]', (boxes) => boxes.length);
    if (pi && piBoxes === 0) continue;
    await page.evaluate((pi) => {
      if (pi) document.querySelectorAll('input[data-dialog-pi]').forEach((b) => { b.checked = true; b.dispatchEvent(new Event('change', { bubbles: true })); });
      document.querySelectorAll('main details:not([open])').forEach((d) => { d.open = true; });
    }, pi);
    await page.waitForTimeout(100);
    if (shots) { mkdirSync(shots, { recursive: true }); await page.screenshot({ path: join(shots, `${theme}-${width}-${role}${pi ? '-pi' : ''}${route.replace(/[^a-z0-9]+/gi, '_')}.png`), fullPage: true }); }
    const loose = await page.evaluate(() => {
      const root = document.querySelector('main') || document.body;
      const visible = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && parseFloat(s.opacity) > 0; };
      const framed = (el) => {
        if (el.tagName === 'DIALOG') return true;
        const s = getComputedStyle(el);
        const bg = s.backgroundColor.match(/[\d.]+/g);
        if (bg && (bg.length === 4 ? +bg[3] : 1) > 0.08) return true;
        if (s.backgroundImage !== 'none') return true;
        if (['Top', 'Right', 'Bottom', 'Left'].filter((d) => parseFloat(s[`border${d}Width`]) > 0 && s[`border${d}Style`] !== 'none').length >= 3) return true;
        if (s.boxShadow !== 'none') return true;
        return typeof el.className === 'string' && /\b(card|dialog|panel|module|sheet)\b/.test(el.className);
      };
      const name = (el) => {
        let d = el.tagName.toLowerCase();
        if (el.id) d += '#' + el.id;
        const cls = (typeof el.className === 'string' ? el.className : '').trim().split(/\s+/).filter(Boolean).slice(0, 3);
        return cls.length ? d + '.' + cls.join('.') : d;
      };
      const inline = (el) => getComputedStyle(el).display.startsWith('inline');
      const out = new Map();
      for (const el of root.querySelectorAll('*')) {
        if (el.closest('script,style,template,noscript,svg,[hidden],.visually-hidden')) continue;
        const text = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
        const control = el.matches('input:not([type=hidden]):not([data-dialog-pi]),select,textarea,button,img,meter,video,audio,canvas,iframe');
        if ((!text && !control) || !visible(el)) continue;
        const own = framed(el) && !/^(P|LI|SPAN|LABEL|H[1-6]|SMALL|STRONG|EM|TIME)$/.test(el.tagName);
        let n = own ? el.parentElement : el, inside = false;
        while (n && n !== root) { if (framed(n)) { inside = true; break; } n = n.parentElement; }
        if (inside) continue;
        let block = el; while (block.parentElement && block.parentElement !== root && inline(block)) block = block.parentElement;
        const chain = []; for (let c = block; c && c !== root; c = c.parentElement) chain.unshift(name(c));
        const key = chain.slice(-3).join(' > ');
        if (!out.has(key)) out.set(key, (el.innerText || el.value || el.getAttribute('aria-label') || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 50));
      }
      return [...out.entries()];
    });
    for (const [chain, sample] of loose) {
      if (allowed.some(([suffix]) => chain.endsWith(suffix))) continue;
      found.push(`${route} | ${role} ${theme} ${width}${pi ? ' π' : ''} | ${chain} | ${sample}`);
    }
  }
  await context.close();
}
await browser.close();

// Collapse identical findings across themes, widths and roles.
const grouped = new Map();
for (const line of found) {
  const [route, where, chain, sample] = line.split(' | ');
  const k = `${route} | ${chain ?? where}`;
  if (!grouped.has(k)) grouped.set(k, { sample: sample ?? '', where: new Set() });
  grouped.get(k).where.add(where);
}
for (const [k, v] of grouped) console.log(`${k} | ${v.sample} | ${[...v.where].length} of ${themes.length * widths.length * 2 * 2} views`);
console.log(`${grouped.size} loose element(s) on ${routes.length} routes; themes ${themes.join(', ')}; widths ${widths.join(', ')}`);
process.exit(grouped.size ? 1 : 0);
