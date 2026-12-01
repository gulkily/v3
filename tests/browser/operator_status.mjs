// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/operator_status.mjs [screenshot-dir]
// Operator cockpit header status (operator_status.js): with a failing test in the test history,
// Board, Recent and a thread show "1 Warning" in the header from the first check; the next page
// shows it before paint from the cached check; Mark seen leaves a dot that survives a reload;
// a second failing test changes the status and brings the pill back. Desktop and phone width, no page errors, no overflow.
import assert from 'node:assert/strict';
import { mkdtemp, mkdir } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const shots = process.argv[2] || null;
if (shots) await mkdir(shots, { recursive: true });

runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const keys = await globalThis.openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'alice' }], format: 'armored' });
const fingerprint = (await globalThis.openpgp.readKey({ armoredKey: keys.publicKey })).getFingerprint();
const root = await mkdtemp(join(tmpdir(), 'operator-status-'));
const history = join(root, 'test_run_history.sqlite');
const recordTests = (results) => {
  const run = spawnSync('php', ['-r', `require '${project}/autoload.php'; require '${project}/tests/Support/TestRunHistoryStore.php'; $s = new TestRunHistoryStore('${history}', 5); $s->ensureSchema(); $s->recordResults(json_decode('${JSON.stringify(results)}', true), gmdate('c'));`], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr);
};
recordTests({ 'ATest::testOne': false, 'BTest::testTwo': true });

const env = { ...process.env, FORUM_SITE_ID: 'zenmemes', FORUM_SECRETS_PATH: join(root, 'unused-secrets.php'), FORUM_OPERATOR_COCKPIT_ENABLED: '1', FORUM_TEST_HISTORY_DB_PATH: history };
const seeded = spawnSync('php', [join(project, 'tests/Support/private_message_browser_fixture.php'), root], {
  input: JSON.stringify({ profiles: [{ name: 'alice', fingerprint, publicKey: keys.publicKey }], incoming: 'unused', outgoing: 'unused' }), encoding: 'utf8', env,
});
assert.equal(seeded.status, 0, seeded.stderr);
const socket = createServer().listen(0, '127.0.0.1');
await once(socket, 'listening');
const port = socket.address().port;
await new Promise(done => socket.close(done));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/private_message_browser_router.php')], {
  env: { ...env, PRIVATE_MESSAGE_TEST_ROOT: root, PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'state/private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
  stdio: ['ignore', 'ignore', 'pipe'],
});
let serverLog = '';
server.stderr.on('data', data => { serverLog += data; });
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });

const header = (page) => page.evaluate(() => {
  const el = document.querySelector('[data-operator-status]');
  return el && { hidden: el.hidden, level: el.dataset.level || null, seen: 'seen' in el.dataset, text: [...el.querySelectorAll('.operator-status__pill > span')].filter(s => getComputedStyle(s).display !== 'none').map(s => s.textContent).join(' ').replace(/\s+/g, ' ').trim(), dot: getComputedStyle(el.querySelector('.operator-status__dot')).display };
});

try {
  for (const [width, height, tag] of [[1280, 800, 'desktop'], [390, 844, 'phone']]) {
    const context = await browser.newContext({ viewport: { width, height } });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(String(error)));
    for (const [index, path] of ['/', '/recent/', '/threads/root-001'].entries()) {
      for (let tries = 0; tries < 20 && !(await page.goto(base + path)).ok(); tries++) await page.waitForTimeout(150);
      if (index === 0) await page.waitForFunction(() => !document.querySelector('[data-operator-status]').hidden, null, { timeout: 8000 });
      const shown = await header(page);
      assert.equal(shown.hidden, false, `${tag} ${path}: header status hidden`);
      assert.equal(shown.level, 'warning', `${tag} ${path}`);
      assert.match(shown.text, tag === 'phone' ? /^Warning$/ : /^1 Warning$/, `${tag} ${path}: ${shown.text}`);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, `${tag} ${path}: overflow`);
    }
    if (shots) await page.screenshot({ path: join(shots, `operator-status-${tag}.png`) });

    await page.click('.operator-status__summary');
    assert.match(await page.locator('[data-operator-status-list]').textContent(), /Tests Warning 1 failing/);
    if (shots) await page.screenshot({ path: join(shots, `operator-status-${tag}-open.png`) });
    await page.click('[data-operator-status-seen]');
    await page.reload();
    const seen = await header(page);
    assert.equal(seen.seen, true, `${tag}: seen after reload`);
    assert.notEqual(seen.dot, 'none', `${tag}: dot shown`);

    recordTests({ 'ATest::testOne': false, 'BTest::testTwo': false });
    await page.evaluate(() => { const s = JSON.parse(localStorage.getItem('forum_operator_status')); s.at = 0; localStorage.setItem('forum_operator_status', JSON.stringify(s)); });
    await page.reload();
    await page.waitForFunction(() => document.querySelector('[data-operator-status-list]').textContent.includes('2 failing'), null, { timeout: 8000 });
    assert.equal((await header(page)).seen, false, `${tag}: a new failure clears seen`);
    recordTests({ 'BTest::testTwo': true });
    assert.deepEqual(errors, [], `${tag}: page errors`);
    await context.close();
  }
  console.log('operator_status: ok');
} finally {
  await browser.close();
  server.kill();
  if (/Fatal|Parse error/.test(serverLog)) console.log(serverLog.slice(-2000));
}
