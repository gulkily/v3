// The welcome's "Become the operator" step, end to end, on a seed-only copy served the way
// `./v3 start` serves it (loopback, V3_DEV_LOG=1). Run: node tests/browser/first_operator.mjs
import assert from 'node:assert/strict';
import { readFile, rm } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);
const fixture = spawnSync('php', [join(project, 'tests/Support/first_operator_browser_fixture.php')], { encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const { BASE: root, ...environment } = JSON.parse(fixture.stdout);

const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
const port = socket.address().port; await new Promise(done => socket.close(done));
const server = spawn('php', ['-S', `127.0.0.1:${port}`, join(project, 'public/router.php')],
  { cwd: project, env: { ...process.env, ...environment }, stdio: ['ignore', 'ignore', 'pipe'] });
let logs = '';
server.stderr.on('data', data => { logs += data; });
const base = `http://127.0.0.1:${port}`;
for (let n = 0; n < 100; n++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(done => setTimeout(done, 100)); } }

const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
const done = 'a:has-text("You are the operator")';
try {
  const first = await (await browser.newContext({ serviceWorkers: 'block' })).newPage();
  first.setDefaultTimeout(30000);
  first.on('dialog', dialog => { throw new Error('Unexpected dialog: ' + dialog.message()); });
  await first.goto(base + '/');
  assert.ok(await first.isVisible('[data-getting-started]'), 'A seed-only copy opens on the welcome.');
  assert.equal(await first.textContent('[data-getting-started] ol li:first-child button'), 'Become the operator');

  await first.click('[data-first-operator-claim]');
  await first.waitForSelector(done);
  const rootUrl = await first.getAttribute(done, 'href');
  const fingerprint = await first.evaluate(() => localStorage.getItem('forum_pki_fingerprint'));
  assert.equal(rootUrl, `/approvals/root/openpgp-${fingerprint.toLowerCase()}/`);
  assert.ok((await readFile(join(environment.FORUM_REPOSITORY_ROOT, `records/approval-seeds/openpgp-${fingerprint.toLowerCase()}.txt`), 'utf8'))
    .includes('Seed-Reason: First operator, from the welcome on this machine'), 'The click wrote the seed.');

  await first.reload();
  assert.ok(await first.isVisible(done), 'After a reload this browser still sees that it is the operator.');
  assert.ok(!(await first.isVisible('[data-first-operator-claim]')), 'The button is gone.');
  const rootPage = await first.goto(base + rootUrl);
  assert.equal(rootPage.status(), 200, 'The root approval page lists the new operator.');

  const other = await (await browser.newContext({ serviceWorkers: 'block' })).newPage();
  await other.goto(base + '/');
  assert.ok(await other.isVisible('[data-getting-started]'), 'The copy is still fresh.');
  assert.ok(!(await other.isVisible(done)) && !(await other.isVisible('[data-first-operator-claim]')), 'Another browser sees no step.');
  const token = (await readFile(join(environment.FORUM_REPOSITORY_ROOT, '.git/local-development-import-token'), 'utf8')).trim();
  const taken = await other.evaluate(async ({ token }) => {
    const response = await fetch('/local/', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'ForumImport' },
      body: new URLSearchParams({ action: 'become_operator', token, identity_id: 'openpgp:' + 'ab'.repeat(20) }) });
    return response.status;
  }, { token });
  assert.equal(taken, 409, 'A second claim is refused.');
  console.log('first_operator: passed');
} catch (error) {
  console.error(logs.split('\n').slice(-30).join('\n'));
  throw error;
} finally {
  await browser.close();
  server.kill();
  await rm(root, { recursive: true, force: true });
}
