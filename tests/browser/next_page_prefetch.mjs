// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/next_page_prefetch.mjs
// Next page ahead (FORUM_NEXT_PAGE_PREFETCH_ENABLED) on qdb: with the worker in control, a
// list page fetches the page its Next> link opens, and the click is answered from that copy
// (it works with the server gone). Without a worker, a prefetch hint is added instead.
// Off: no script, nothing fetched.
import assert from 'node:assert/strict';
import { cpSync, mkdtempSync, mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { createConnection, createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';

const project = resolve(new URL('../..', import.meta.url).pathname);

async function freePort() {
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise((done) => socket.close(done));
  return port;
}

// A qdb site with 30 quotes: two pages on Latest (25 a page).
async function site(enabled) {
  const root = mkdtempSync(join(tmpdir(), 'next-page-prefetch-'));
  const repository = join(root, 'repository');
  mkdirSync(join(root, 'static'));
  cpSync(join(project, 'public/assets'), join(root, 'artifacts/assets'), { recursive: true });
  cpSync(join(project, 'tests/fixtures/parity_minimal_v1'), repository, { recursive: true });
  for (let number = 1; number <= 30; number++) {
    const id = `thread-20260401120000-qdb-${number}`;
    const second = String(number).padStart(2, '0');
    writeFileSync(join(repository, 'records/posts', `${id}.txt`),
      `Post-ID: ${id}\nCreated-At: 2026-04-01T12:00:${second}Z\nBoard-Tags: general\n\n<a> quote number ${number}\n<b> lol\n`);
  }
  for (const args of [['init'], ['add', '.'], ['commit', '-m', 'Initialize']]) {
    const result = spawnSync('git', ['-C', repository, '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', ...args], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
  }
  const port = await freePort();
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(project, 'public'), join(project, 'public/router.php')], {
    cwd: project,
    env: { ...process.env, FORUM_SITE_ID: 'qdb', FORUM_REPOSITORY_ROOT: repository, FORUM_DATABASE_PATH: join(root, 'read.sqlite3'),
      FORUM_STATIC_HTML_ROOT: join(root, 'static'), FORUM_PUBLIC_ARTIFACT_ROOT: join(root, 'artifacts'),
      FORUM_APPROVED_MEMBERS_ONLY: 'false', FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED: 'false', FAST_SCORING_ENABLED: 'false',
      FORUM_NEXT_PAGE_PREFETCH_ENABLED: enabled ? 'true' : 'false',
      FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') },
    stdio: 'ignore',
  });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 100; i++) {
    const ready = await new Promise((done) => { const probe = createConnection(port, '127.0.0.1'); probe.once('connect', () => { probe.destroy(); done(true); }); probe.once('error', () => done(false)); });
    if (ready) break;
    await new Promise((done) => setTimeout(done, 100));
  }
  return { base, server };
}

const until = async (check, label, ms = 30000) => {
  for (const started = Date.now(); Date.now() - started < ms;) {
    if (await check()) return;
    await new Promise((done) => setTimeout(done, 200));
  }
  assert.fail(`timed out: ${label}`);
};

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
const servers = [];
// Pages the worker keeps for a Next click.
const kept = (page) => page.evaluate(async () => {
  const names = (await caches.keys()).filter((name) => name.endsWith('-prefetch'));
  if (names.length === 0) return [];
  return (await (await caches.open(names[0])).keys()).map((request) => new URL(request.url).pathname);
});
const quotes = (page) => page.locator('text=/quote number \\d+/').count();

try {
  // Off: no script, nothing kept.
  {
    const off = await site(false); servers.push(off.server);
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(off.base + '/latest');
    assert.equal(await page.locator('script[src*="next_page_prefetch"]').count(), 0, 'flag off loads no script');
    await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
    await page.reload();
    await page.waitForTimeout(2500);
    assert.deepEqual(await kept(page), [], 'flag off: nothing kept');
    await context.close();
  }

  const on = await site(true); servers.push(on.server);
  const context = await browser.newContext();
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));

  // First visit, before the worker controls the page: a prefetch hint for page 2.
  await page.goto(on.base + '/latest');
  assert.equal(await quotes(page), 25);
  await until(async () => (await page.locator('link[rel="prefetch"][href$="/latest/2"]').count()) === 1, 'prefetch hint added');

  // With the worker in control, the worker keeps page 2.
  await until(() => page.evaluate(() => !!(navigator.serviceWorker && navigator.serviceWorker.controller)).catch(() => false), 'worker in control', 45000);
  await page.reload();
  await until(async () => (await kept(page)).includes('/latest/2'), 'page 2 kept');
  assert.equal(await page.locator('link[rel="prefetch"]').count(), 0, 'no hint when the worker fetches');

  // Next> is answered from the kept copy: it works with the server gone.
  on.server.kill('SIGKILL');
  await once(on.server, 'exit');
  await page.locator('a[rel="next"][data-prefetch-next]').first().click();
  await page.waitForURL(on.base + '/latest/2');
  assert.equal(await quotes(page), 5, 'page 2 itself was served');
  assert.equal(await page.locator('[data-offline-reader]').count(), 0, 'not the offline reader');
  assert.deepEqual(await kept(page), [], 'the kept copy was taken');
  assert.deepEqual(errors, []);
  await context.close();
  console.log('next_page_prefetch: ok');
} finally {
  await browser.close();
  for (const server of servers) server.kill('SIGKILL');
}
