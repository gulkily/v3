// Run with: node tests/browser/toy_update.mjs   (CHROMIUM_PATH sets another Chromium)
// An operator sees Update on /toys/ only when a toy's repository has a newer version, and updates
// the toy with it. A failed update says why and leaves the toy alone (docs/concepts/toy_pack.md). SHOTS=<folder> keeps screenshots.
// TOY_REPO=<clone> TOY_FROM=<commit> uses a real pack, going from that commit to its HEAD.
import assert from 'node:assert/strict';
import { cpSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { runInThisContext } from 'node:vm';
import { createServer } from 'node:net';
import { once } from 'node:events';

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT || 'playwright-core');
const project = resolve(new URL('../..', import.meta.url).pathname);
const root = mkdtempSync(join(tmpdir(), 'toy-update-'));
const run = (command, args) => {
  const done = spawnSync(command, args, { encoding: 'utf8' });
  assert.equal(done.status, 0, done.stderr);
  return done.stdout.trim();
};
const source = join(root, 'pack');
const git = (...args) => run('git', ['-C', source, '-c', 'user.name=T', '-c', 'user.email=t@example.invalid', ...args]);
const install = join(root, 'state/toys');
mkdirSync(install, { recursive: true });
let newest;
if (process.env.TOY_REPO) {
  run('git', ['clone', '-q', resolve(process.env.TOY_REPO), source]);
  newest = git('rev-parse', 'HEAD');
  git('reset', '-q', '--hard', process.env.TOY_FROM);
} else {
  cpSync(join(project, 'tests/fixtures/toy_pack'), source, { recursive: true });
  git('init', '-q'); git('add', '.'); git('commit', '-qm', 'one');
}
run('git', ['clone', '-q', '--depth', '1', `file://${source}`, join(install, 'pack')]);
const installed = () => run('git', ['-C', join(install, 'pack'), 'rev-parse', 'HEAD']);

runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const pgp = globalThis.openpgp;
const keys = await pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'toy-operator' }], format: 'armored' });
const fingerprint = (await pgp.readKey({ armoredKey: keys.publicKey })).getFingerprint();
const env = { ...process.env, PRIVATE_MESSAGE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_SITE_ID: 'zenmemes',
  FORUM_IMAGE_ROOT: join(root, 'images'), FORUM_APPROVED_MEMBERS_ONLY: 'false', FAST_SCORING_ENABLED: 'false', FORUM_TOYS_ENABLED: 'true', FORUM_TOY_DATA_ENABLED: 'true',
  FORUM_TOY_INSTALL_ROOT: install, FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'),
  VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const fixture = spawnSync('php', [join(project, 'tests/Support/image_browser_fixture.php'), root], { input: JSON.stringify({ publicKey: keys.publicKey }), encoding: 'utf8', env });
assert.equal(fixture.status, 0, fixture.stderr + fixture.stdout);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
const port = socket.address().port; await new Promise((done) => socket.close(done));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-S', `127.0.0.1:${port}`, join(project, 'tests/Support/private_message_browser_router.php')], { env: { ...env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true });
let browser;
try {
  for (let n = 0; n < 100; n++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise((done) => setTimeout(done, 50)); } }
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
  const shot = (page, name) => (process.env.SHOTS ? page.screenshot({ path: join(process.env.SHOTS, name + '.png') }) : null);

  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto(base + '/toys/');
  assert.equal(await visitor.locator('[data-toy-update]').first().isVisible(), false, 'a visitor sees no Update');
  assert.equal((await visitor.request.post(base + '/tools/deploy/', { data: { action: 'toys' }, headers: { 'X-Requested-With': 'ForumDeploy', Origin: base } })).status(), 403);

  const context = await browser.newContext({ viewport: { width: 375, height: 667 } });
  const challenge = (await (await context.request.get(base + '/api/auth_challenge')).text()).match(/challenge=(\w+)/)[1];
  const signature = await pgp.sign({ message: await pgp.createMessage({ text: challenge }), signingKeys: await pgp.readPrivateKey({ armoredKey: keys.privateKey }), detached: true });
  assert.equal((await context.request.post(base + '/api/authenticate_identity', { data: { challenge, identity_id: 'openpgp:' + fingerprint, detached_signature: signature } })).status(), 200);
  await context.addInitScript(({ keys, fingerprint }) => {
    if (window.origin === 'null') return; // a toy's frame has no storage
    for (const [name, value] of Object.entries({ public_key: keys.publicKey, private_key: keys.privateKey, fingerprint, published_fingerprint: fingerprint,
      approved_fingerprint: fingerprint, operator_fingerprint: fingerprint })) localStorage.setItem('forum_pki_' + name, value);
  }, { keys, fingerprint });
  const page = await context.newPage();
  const errors = []; page.on('pageerror', (error) => errors.push(error.message));
  await page.goto(base + '/toys/');
  const row = page.locator('[data-toy]').first();
  const button = row.locator('[data-toy-update]');
  const status = row.locator('[data-toy-update-status]');
  const before = await row.getAttribute('data-toy-document');
  await row.locator('[data-toy-mark="saved"]').waitFor({ timeout: 60000 });
  await shot(page, 'before');
  // The server's answer to the check the page made on opening is used for an hour, and this device asks
  // at most once an hour. forget() makes both old, so the next opening asks the repository again.
  const versions = install + '.versions.txt';
  const MEMORY = 'forum_toys_update_status';
  const memory = () => page.evaluate((key) => JSON.parse(localStorage.getItem(key) || 'null'), MEMORY);
  const forget = async () => {
    writeFileSync(versions, readFileSync(versions, 'utf8').replace(/^Checked-At: .*/m, 'Checked-At: 2026-01-01T00:00:00Z'));
    await page.evaluate((key) => localStorage.removeItem(key), MEMORY);
  };
  const checked = async (go) => {
    const answer = page.waitForResponse((response) => response.url().endsWith('/tools/deploy/') && response.request().postData()?.includes('toys_check'));
    await go();
    const response = await answer; await response.finished(); await page.waitForTimeout(100);
    return response;
  };
  const places = () => row.evaluate((node) => ['.tool-launcher-button', '.toy-discuss a', '[data-toy-keep]'].map((selector) => { const box = node.querySelector(selector).getBoundingClientRect(); return [box.left, box.top].map(Math.round).join(); }));

  // Nobody has asked the repository yet, so Update shows, and answers.
  await button.click();
  await page.waitForFunction((node) => /^Up to date$/.test(node.textContent), await status.elementHandle());

  if (newest) git('reset', '-q', '--hard', newest);
  else { writeFileSync(join(source, 'note.html'), '<p>two</p>'); const entry = readFileSync(join(source, 'pack.txt'), 'utf8').match(/^Toy: [^|]+\| [^|]+\| (\S+)/m)[1];
    writeFileSync(join(source, entry), readFileSync(join(source, entry), 'utf8') + '<!-- two -->'); git('add', '.'); git('commit', '-qm', 'two'); newest = git('rev-parse', 'HEAD'); }
  // Current when the page opens, then the check finds the new version: Update appears and nothing else moves.
  await page.route('**/tools/deploy/', async (route) => { await new Promise((done) => setTimeout(done, 1500)); await route.continue(); });
  for (const width of [1280, 375]) {
    await forget(); writeFileSync(versions, readFileSync(versions, 'utf8').replace(/^Newest-Commit: .*/m, 'Newest-Commit: ' + installed()));
    await page.setViewportSize({ width, height: 667 });
    let was;
    assert.equal((await checked(async () => {
      await page.goto(base + '/toys/');
      await row.locator('[data-toy-mark="saved"]').waitFor();
      assert.equal(await button.isVisible(), false, 'no newer version known');
      was = await places();
      await shot(page, `current-${width}`);
    })).status(), 200);
    assert.equal(await button.isVisible(), true, 'found while the page is open');
    assert.deepEqual(await places(), was, `nothing moved at ${width}`);
  }
  await page.unroute('**/tools/deploy/');

  // Opened again within the hour: the server is not asked, and Update is there from the start.
  const slugs = await page.locator('[data-toy]').evaluateAll((rows) => rows.map((node) => node.getAttribute('data-toy')));
  const asks = []; page.on('request', (request) => { if (request.postData()?.includes('toys_check')) asks.push(request.postData()); });
  const open = async () => { await page.goto(base + '/toys/'); await row.locator('[data-toy-mark="saved"]').waitFor(); await page.waitForTimeout(400); };
  assert.ok((await memory()).waiting.includes(slugs[0]), 'the device remembers what the check found');
  await open();
  assert.deepEqual(asks, [], 'no check within the hour');
  assert.equal(await button.isVisible(), true, 'known when the page opens');
  // What the device remembers is newer than the page (as with a saved copy of the page): the rows follow the memory.
  const recall = (waiting) => page.evaluate(([key, value]) => localStorage.setItem(key, JSON.stringify(value)), [MEMORY, { at: '2099-01-01T00:00:00Z', known: slugs, waiting, asked: Date.now() }]);
  await recall([]); await open();
  assert.equal(await button.isVisible(), false, 'the memory says current');
  await recall([slugs[0]]); await open();
  assert.equal(await button.isVisible(), true, 'the memory says a version waits');
  assert.deepEqual(asks, []);
  // A page newer than the memory replaces it.
  await page.evaluate(([key]) => localStorage.setItem(key, JSON.stringify({ at: '2026-01-02T00:00:00Z', known: [], waiting: [], asked: Date.now() })), [MEMORY]);
  await open();
  assert.equal((await memory()).at, await page.locator('.toys-page').getAttribute('data-toys-checked'));
  assert.ok((await memory()).waiting.includes(slugs[0])); assert.deepEqual(asks, []);
  // A reload asks at once, and says so.
  await checked(() => page.reload());
  assert.match(asks.pop(), /"fresh":"1"/); assert.deepEqual(asks, []);
  assert.equal(await button.isVisible(), true);
  await button.click();
  await page.waitForFunction((node) => node.textContent === 'Updated', await status.elementHandle());
  assert.equal(installed(), newest);
  await shot(page, 'updated');
  // This device keeps the new version without waiting for its next check.
  const slug = await row.getAttribute('data-toy');
  await page.waitForFunction(async ([slug, before]) => {
    const cache = await caches.open(window.forumBrowserRuntime.offlineCachePrefix + 'toys');
    const documents = (await cache.keys()).map((request) => new URL(request.url).pathname).filter((path) => path.startsWith('/assets/toys/' + slug + '-') && path.endsWith('/toy.txt'));
    return documents.length === 1 && documents[0] !== before;
  }, [slug, before], { timeout: 60000 });
  // The device knows the toy was updated, so an older copy of the page can't bring Update back; the next opening asks again.
  assert.equal((await memory()).waiting.includes(slug), false); assert.equal((await memory()).asked, 0);
  await page.reload();
  assert.notEqual(await row.getAttribute('data-toy-document'), before);
  assert.equal(await button.isVisible(), false, 'the newest version is installed');
  await page.goto(`${base}/toys/${slug}/`);
  await page.locator('[data-toy-playing]').waitFor({ timeout: 20000 });

  // The address stops answering: the toy stays, and Details says what happened.
  renameSync(source, source + '-gone');
  await page.goto(base + '/toys/'); await forget();
  await checked(() => page.goto(base + '/toys/'));
  assert.equal(await button.isVisible(), true, 'a check that fails shows Update');
  await button.click();
  await page.waitForFunction((node) => node.textContent === "Couldn't update it. Try again.", await status.elementHandle(), { timeout: 60000 });
  await row.locator('.toy-answer details summary').click();
  assert.match(await row.locator('.toy-answer details pre').textContent(), /step: toy update[\s\S]*Could not fetch/);
  assert.equal(installed(), newest);
  assert.deepEqual(readdirSync(install), ['pack']);
  await shot(page, 'failed');
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'no sideways scrolling');
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.reload();
  await shot(page, 'desktop');

  // In every theme Update is a small link with no box, Open is easy to press, and nothing overflows.
  const { themes, key } = await page.evaluate(() => ({ themes: Object.keys(window.forumThemeStylesheetPaths), key: window.forumBrowserRuntime.themeStorageKey }));
  assert.ok(themes.length > 10);
  const wrong = [];
  for (const theme of themes) {
    await page.evaluate(([name, value]) => localStorage.setItem(name, value), [key, theme]);
    for (const width of [375, 1280]) {
      await page.setViewportSize({ width, height: 720 });
      await page.goto(base + '/toys/');
      // Every row: the fixture's spinner reads a thread, so its row also has "Start its content thread" (toy_data).
      assert.equal(await page.locator('[data-toy="spinner"] .toy-start').count(), 2);
      for (const slug of await page.locator('[data-toy]').evaluateAll((rows) => rows.map((row) => row.dataset.toy))) {
      const seen = await page.evaluate((slug) => {
        const row = document.querySelector(`[data-toy="${slug}"]`);
        const update = row.querySelector('[data-toy-update]');
        const style = getComputedStyle(update);
        const open = row.querySelector('.tool-launcher-button').getBoundingClientRect();
        return {
          link: style.borderTopWidth === '0px' && style.backgroundImage === 'none' && style.backgroundColor === 'rgba(0, 0, 0, 0)' && style.boxShadow === 'none' && style.outlineStyle === 'none' && style.textDecorationLine === 'underline',
          small: parseFloat(style.fontSize) < parseFloat(getComputedStyle(row.querySelector('h2')).fontSize) && update.getBoundingClientRect().width < open.width,
          // Two links share a line with Update; a third may take a second line on a phone, whole.
          pair: (() => { const links = Array.from(row.querySelectorAll('.toy-links a')); const box = row.querySelector('.toy-links').getBoundingClientRect();
            return links.every((link) => getComputedStyle(link).color === style.color && link.getBoundingClientRect().right <= box.right + 1 && link.getBoundingClientRect().height < 60)
              && (row.querySelector('.toy-links').children.length > 2 || links.every((link) => Math.abs(link.getBoundingClientRect().top - update.getBoundingClientRect().top) < 2)); })(),
          open: open.height >= 44 && open.width >= 80,
          // The name is a link that looks like its heading (toy_row_plain).
          name: (() => { const name = getComputedStyle(row.querySelector('h2 a')); return name.color === getComputedStyle(row.querySelector('h2')).color && name.textDecorationLine === 'none' && row.querySelector('h2 a').tabIndex === -1; })(),
          // One column: the small line starts where the name starts, or at the row's edge on a phone.
          column: (() => { const foot = row.querySelector('.toy-foot').getBoundingClientRect().left; return Math.abs(foot - row.querySelector('h2').getBoundingClientRect().left) < 2 || Math.abs(foot - row.querySelector('img').getBoundingClientRect().left) < 2; })(),
          fits: document.documentElement.scrollWidth <= innerWidth && row.scrollWidth <= row.clientWidth,
        };
      }, slug);
      if (!Object.values(seen).every(Boolean)) wrong.push(`${theme} ${width} ${slug}: ${JSON.stringify(seen)}`);
      }
      await shot(page, `theme-${theme}-${width}`);
    }
  }
  assert.deepEqual(wrong, []);
  assert.deepEqual(errors, []);
  console.log('all passed');
} finally {
  if (browser) await browser.close();
  process.kill(-server.pid);
  rmSync(root, { recursive: true, force: true });
}
