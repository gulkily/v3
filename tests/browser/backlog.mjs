// Run with: CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/backlog.mjs [screenshot-dir]
// Tools → Backlog (backlog_view): tick two items, Start, copy the prompt, with JavaScript and
// without it; the list and the start page fit a 375 px phone and a desktop in every permitted theme.
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile } from 'node:fs/promises';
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
const php = code => JSON.parse(spawnSync('php', ['-r', `require '${project}/autoload.php'; echo json_encode(${code});`], { encoding: 'utf8' }).stdout);
const themes = php(`ForumRewrite\\SiteProfileRegistry::all()['zenmemes']['permittedThemes']`).filter(theme => theme !== 'auto');
runInThisContext(readFileSync(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const keys = await globalThis.openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'seed' }], format: 'armored' });
const root = await mkdtemp(join(tmpdir(), 'backlog-'));
// The backlog reads the checkout's own items; the test site gets a small set of its own.
const item = (id, title, kind, workflow, extra = '') =>
  `ID: ${id}\nTitle: ${title}\nKind: ${kind}\nWorkflow: ${workflow}\nCreated: 2026-11-0${id.slice(-1)}\n${extra}\nRequest:\nPlease.\n\nSources:\n- Session: browser check\n`;
const items = {
  'PF-20261101-F01': item('PF-20261101-F01', 'A feature with a long title that has to wrap on a small phone without pushing the page sideways', 'feature', 'ready', 'Estimate: 0.15\nImpact: 0.6\n'),
  'PF-20261101-B02': item('PF-20261101-B02', 'A bug', 'bug', 'untriaged'),
  'PF-20261101-F03': item('PF-20261101-F03', 'Averyveryverylongunbrokenwordthatcannotwrapunlessthepageletsitbreakanywhere', 'feature', 'untriaged'),
  'PF-20261101-F04': item('PF-20261101-F04', 'Waiting on review', 'feature', 'blocked'),
  'PF-20261101-F05': item('PF-20261101-F05', 'Finished', 'feature', 'done', 'Evidence: deployed\n')
    + '\nDone when:\nThe item page shows this.\n\nNotes:\n2026-11-29: Follows PF-20261101-F01; see docs/feedback/README.md and `src/ForumRewrite/Feedback/BacklogItemText.php`.\nAnunbrokenwordlongenoughtopushaphonepagesidewaysunlessitwrapsanywhereatall.\n',
};
await mkdir(join(root, 'docs/feedback/items'), { recursive: true });
for (const [id, text] of Object.entries(items)) await writeFile(join(root, 'docs/feedback/items', id + '.txt'), text);
// A document the notes of PF-20261101-F05 name, so the item page links it to Platform Docs.
await writeFile(join(root, 'docs/feedback/README.md'), '# Feedback\n');
// One cycle waiting on approval and one parked, for the board.
for (const [cycle, status] of [['averyveryverylongcyclenamethatcannotwrapunlessitbreaksanywhere', 'Step 1 written 2026-11-02; awaiting approval'], ['shelved_cycle', 'parked: later']]) {
  await mkdir(join(root, 'docs/plans', cycle), { recursive: true });
  await writeFile(join(root, 'docs/plans', cycle, `${cycle}_step1_solution_assessment.md`), `# Plan\n\nStatus: ${status}\n`);
}
const env = { ...process.env, FORUM_SITE_ID: 'zenmemes', SIGNED_REACTION_TEST_ROOT: root, FORUM_BACKLOG_ENABLED: 'true',
  // Permitted themes that sit behind a flag, so the theme matrix can apply them.
  FORUM_ZALGO_THEME_ENABLED: '1', FORUM_VAPORGEIST_THEME_ENABLED: '1',
  FORUM_SECRETS_PATH: join(root, 'absent-secrets.php'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') };
const seeded = spawnSync('php', [join(project, 'tests/Support/signed_reaction_browser_fixture.php'), root], { input: JSON.stringify(keys), encoding: 'utf8', env });
assert.equal(seeded.status, 0, seeded.stderr);
const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening'); const port = socket.address().port; await new Promise(r => socket.close(r));
const base = `http://127.0.0.1:${port}`;
const server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/signed_reaction_browser_router.php')], { env });
let serverLog = ''; server.stderr.on('data', d => { serverLog += d; });
// A second server over the same site whose profile names a claims thread (the fixture's root-001).
// The first server names none, so everything above the claims section runs as it did before claims.
const claimsSocket = createServer().listen(0, '127.0.0.1'); await once(claimsSocket, 'listening'); const claimsPort = claimsSocket.address().port; await new Promise(r => claimsSocket.close(r));
const claimsBase = `http://127.0.0.1:${claimsPort}`;
const claimsServer = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${claimsPort}`, join(project, 'tests/Support/backlog_claims_browser_router.php')], { env });
claimsServer.stderr.on('data', d => { serverLog += d; });
const seedIdentity = JSON.parse(seeded.stdout).identity;
// Runs PHP against the test site: write a post, approve a key.
const site = (code, ...args) => {
  const done = spawnSync('php', ['-r', `require '${project}/autoload.php'; $root = '${root}';
    $repository = new \\ForumRewrite\\Canonical\\CanonicalRecordRepository($root . '/repository');
    $writer = new \\ForumRewrite\\Write\\LocalWriteService($root . '/repository', $root . '/read.sqlite3', $root . '/static', $repository);
    $db = new PDO('sqlite:' . $root . '/read.sqlite3'); ${code}`, ...args], { encoding: 'utf8', env });
  assert.equal(done.status, 0, done.stderr + done.stdout);
  return done.stdout;
};
const approve = identity => site(`file_put_contents($root . '/repository/records/approval-seeds/' . str_replace(':', '-', $argv[1]) . '.txt',
  "Approved-Identity-ID: {$argv[1]}\nSeed-Reason: browser check approves this key\n\nApproved so its claims count.\n");
  $db->prepare('UPDATE profiles SET is_approved = 1 WHERE identity_id = ?')->execute([$argv[1]]);`, identity);
const post = (body, author = '', parent = 'root-001') => site(`$input = ['thread_id' => 'root-001', 'parent_id' => $argv[2], 'body' => $argv[1]];
  if ($argv[3] !== '') $input['author_identity_id'] = $argv[3];
  echo $writer->createReply($input)['post_id'];`, body, parent, author);
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox'] });
const open = async (javaScriptEnabled, width = 375, theme = null) => {
  const context = await browser.newContext({ serviceWorkers: 'block', javaScriptEnabled, viewport: { width, height: 720 }, permissions: ['clipboard-read', 'clipboard-write'] });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  if (theme) await page.addInitScript(theme => { localStorage.setItem('zenmemes-theme', theme); }, theme);
  return { context, page, errors };
};
// Presses a control after centring it: the pinned Start bar covers one scrolled only to the edge.
const press = async locator => { await locator.evaluate(node => node.scrollIntoView({ block: 'center' })); await locator.click(); };
const fitsWidth = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const tidy = '/backlog/start?items=PF-20261101-F01,PF-20261101-B02';
// The Start bar is pinned to the bottom of the view, so bring a row to the middle before ticking it.
const tick = async (page, label, options = {}) => {
  const box = page.getByLabel(label, options);
  await box.evaluate(node => node.scrollIntoView({ block: 'center' }));
  await box.check();
};
try {
  for (let i = 0; i < 60; i++) { try { await fetch(base + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }

  // With JavaScript: Tools → Backlog, tick two, Start, Copy.
  const writer = await open(true);
  await writer.page.goto(base + '/tools/');
  await writer.page.locator('.tool-launcher-button[href="/backlog"]').click();
  await writer.page.waitForURL(base + '/backlog');
  assert.equal(await writer.page.locator('.backlog-row').count(), 3, 'ready and untriaged items; blocked and done stay out');
  assert.equal(await writer.page.locator('.backlog-row').first().getAttribute('data-workflow'), 'ready', 'the item with the best impact for its effort leads');
  assert.equal(await writer.page.locator('[data-backlog-count]').isVisible(), false, 'no count until something is ticked');
  await tick(writer.page, 'A feature with a long title');
  await tick(writer.page, 'A bug', { exact: true });
  assert.equal(await writer.page.locator('[data-backlog-count]').textContent(), '2 selected');
  await writer.page.getByRole('button', { name: 'Start' }).click();
  await writer.page.waitForURL(base + tidy);
  const prompt = await writer.page.locator('[data-copy-prompt-source]').textContent();
  assert.match(prompt, /^Please work on these 2 v3 backlog items together as one Railspike cycle, one-shot or staged as AGENTS\.md says\./);
  assert.equal(await writer.page.locator('[aria-current="true"]', { hasText: 'Agent decides' }).count(), 1, 'the agent decides by default');
  assert.match(prompt, /- docs\/agents\/backlog_to_pr\.md\n- docs\/feedback\/items\/PF-20261101-F01\.txt\n- docs\/feedback\/items\/PF-20261101-B02\.txt\n/);
  assert.match(prompt, /\n\nWork in a clone of the repository and open the pull request yourself\. Please don't give me patch files or pasted code\. If you can't clone or push, stop before writing code and tell me what to connect\.\n\nRead first:\n/);
  assert.match(prompt, /\nBegin now\. If the items don't belong in one pull request, say so before you build\. /);
  await writer.page.getByRole('button', { name: 'Copy prompt' }).click();
  await writer.page.getByRole('button', { name: 'Copied' }).waitFor();
  assert.equal(await writer.page.evaluate(() => navigator.clipboard.readText()), prompt, 'the clipboard holds the prompt');
  // One-shot and Staged are links to the same items in the other modes.
  await writer.page.getByRole('link', { name: 'One-shot' }).click();
  await writer.page.waitForURL(base + tidy + '&mode=one-shot');
  assert.match(await writer.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on these 2 v3 backlog items together as one Railspike one-shot cycle\./);
  await writer.page.getByRole('link', { name: 'Staged cycle' }).click();
  await writer.page.waitForURL(base + tidy + '&mode=staged');
  assert.match(await writer.page.locator('[data-copy-prompt-source]').textContent(), /as one staged Railspike cycle\./);
  // Sorting is a link with readable words; the active sort flips its order.
  await writer.page.goto(base + '/backlog');
  await writer.page.getByRole('link', { name: 'Entered' }).click();
  await writer.page.waitForURL(base + '/backlog?sort=entered');
  assert.equal(await writer.page.locator('.backlog-row__id').first().textContent(), 'PF-20261101-F03');
  await writer.page.getByRole('link', { name: /^Entered/ }).click();
  await writer.page.waitForURL(base + '/backlog?sort=entered&order=oldest');
  assert.equal(await writer.page.locator('.backlog-row__id').first().textContent(), 'PF-20261101-F01');
  await writer.page.getByRole('link', { name: 'Waiting on you' }).click();
  await writer.page.waitForURL(base + '/backlog?sort=entered&order=oldest&show=waiting');
  assert.deepEqual(await writer.page.locator('.backlog-row__id').allTextContents(), ['PF-20261101-F04']);
  assert.deepEqual(writer.errors, []);
  await writer.context.close();

  // Without JavaScript: the plain form lands on the same tidy address, and the prompt is selectable text.
  const plain = await open(false);
  await plain.page.goto(base + '/backlog');
  await tick(plain.page, 'A feature with a long title');
  await tick(plain.page, 'A bug', { exact: true });
  await plain.page.getByRole('button', { name: 'Start' }).click();
  await plain.page.waitForURL(base + tidy);
  assert.match(await plain.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on these 2 v3 backlog items together/);
  assert.equal(await plain.page.locator('[data-copy-prompt-button]').isVisible(), false, 'no script: no Copy button; the text is there to select');
  // Start with nothing ticked returns to the list.
  await plain.page.goto(base + '/backlog');
  await plain.page.getByRole('button', { name: 'Start' }).click();
  await plain.page.waitForURL(base + '/backlog');
  // A closed item and an unknown one are named and left out.
  await plain.page.goto(base + '/backlog/start?items=PF-20261101-B02,PF-20261101-F05,PF-20261101-F99');
  assert.match(await plain.page.locator('main').textContent(), /Left out, no such item: PF-20261101-F99/);
  assert.match(await plain.page.locator('main').textContent(), /Left out, already closed: PF-20261101-F05/);
  assert.match(await plain.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on this v3 backlog item as one/);
  await plain.context.close();

  // Search: typing a word and pressing Enter keeps the matching rows and the other words, with scripts and without.
  for (const scripts of [true, false]) {
    const finder = await open(scripts);
    await finder.page.goto(base + '/backlog?sort=entered');
    await finder.page.getByRole('searchbox', { name: 'Search the backlog' }).fill('BUG');
    await finder.page.getByRole('searchbox', { name: 'Search the backlog' }).press('Enter');
    await finder.page.waitForURL(base + '/backlog?sort=entered&q=BUG');
    assert.deepEqual(await finder.page.locator('.backlog-row__id').allTextContents(), ['PF-20261101-B02'], `search, scripts ${scripts}`);
    assert.equal(await finder.page.getByRole('searchbox', { name: 'Search the backlog' }).inputValue(), 'BUG');
    await finder.page.getByRole('link', { name: 'All open', exact: true }).click();
    await finder.page.waitForURL(base + '/backlog?sort=entered&show=open&q=BUG');
    await finder.page.getByRole('searchbox', { name: 'Search the backlog' }).fill('');
    await finder.page.getByRole('button', { name: 'Search' }).click();
    await finder.page.waitForURL(base + '/backlog?sort=entered&show=open&q=');
    assert.equal(await finder.page.locator('.backlog-row').count(), 4, 'an empty search shows every open item');
    assert.deepEqual(finder.errors, []);
    await finder.context.close();
  }
  assert.match(await (await fetch(base + '/backlog.txt?q=bug')).text(), /^Sort: salient\nOrder: newest\nShow: can-start\nKind: all\nSearch: bug\nCount: 1\n/);

  // Agents: the same list and prompt as plain text.
  const list = await fetch(base + '/backlog.txt?sort=entered&order=oldest');
  assert.equal(list.status, 200);
  assert.match(list.headers.get('content-type'), /^text\/plain/);
  const listText = await list.text();
  assert.match(listText, /^Sort: entered\nOrder: oldest\nShow: can-start\nKind: all\nCount: 3\n/);
  assert.deepEqual([...listText.matchAll(/^ID: (\S+)$/gm)].map(m => m[1]), ['PF-20261101-F01', 'PF-20261101-B02', 'PF-20261101-F03']);
  assert.match(listText, /ID: PF-20261101-F01\n[^]*?Estimate: 0\.15\nImpact: 0\.6\nFile: docs\/feedback\/items\/PF-20261101-F01\.txt\n/);
  const started = await fetch(base + '/backlog/start.txt?items=PF-20261101-F01,PF-20261101-F05,PF-20261101-F99');
  assert.equal(started.status, 200);
  assert.equal(started.headers.get('x-left-out'), 'PF-20261101-F99,PF-20261101-F05');
  assert.match(await started.text(), /^Please work on this v3 backlog item as one Railspike cycle, one-shot or staged as AGENTS\.md says\.\n[^]*- docs\/feedback\/items\/PF-20261101-F01\.txt\n/);
  assert.equal((await fetch(base + '/backlog/start.txt?items=PF-20261101-F05')).status, 404);
  assert.equal((await fetch(base + '/backlog/start.txt')).status, 400);

  // The item page: the ID on a row opens it; Start there starts that item; a closed item has a page and no Start.
  for (const scripts of [true, false]) {
    const reader = await open(scripts);
    await reader.page.goto(base + '/backlog');
    await press(reader.page.getByRole('link', { name: 'PF-20261101-F01' }));
    await reader.page.waitForURL(base + '/backlog/PF-20261101-F01');
    assert.equal(await reader.page.locator('h1').textContent(), items['PF-20261101-F01'].match(/^Title: (.*)$/m)[1]);
    assert.match(await reader.page.locator('.record-fields').textContent(), /Effort\s*0\.15\s*Impact\s*0\.6/);
    assert.equal((await reader.page.locator('.backlog-item__sources').textContent()).trim(), 'Session: browser check');
    assert.equal(await fitsWidth(reader.page), true, `item page fits 375 px, scripts ${scripts}`);
    await press(reader.page.getByRole('button', { name: 'Start' }));
    await reader.page.waitForURL(base + '/backlog/start?items=PF-20261101-F01');
    assert.match(await reader.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on this v3 backlog item/);
    await reader.page.goto(base + '/backlog/PF-20261101-F05');
    assert.equal(await reader.page.getByRole('button', { name: 'Start' }).count(), 0, 'no Start for a closed item');
    await reader.page.getByRole('link', { name: 'PF-20261101-F01' }).click();
    await reader.page.waitForURL(base + '/backlog/PF-20261101-F01'); // an ID in the notes opens that item
    await reader.page.goBack();
    assert.equal(await reader.page.getByRole('link', { name: 'docs/feedback/README.md' }).getAttribute('href'), '/docs/feedback/README.md');
    assert.equal(await fitsWidth(reader.page), true, `a long word in the notes wraps, scripts ${scripts}`);
    if (shots) await reader.page.screenshot({ path: join(shots, `backlog-item-375-scripts-${scripts}.png`), fullPage: true });
    assert.deepEqual(reader.errors, []);
    await reader.context.close();
  }
  const itemText = await fetch(base + '/backlog/PF-20261101-F05.txt');
  assert.equal(itemText.status, 200);
  assert.match(itemText.headers.get('content-type'), /^text\/plain/);
  assert.equal(await itemText.text(), items['PF-20261101-F05'], 'the text address gives the file');
  // Read each body: an unread one leaves the connection to PHP's server half-used for the next fetch.
  for (const missing of ['/backlog/PF-20261101-F99', '/backlog/PF-20261101-F99.txt']) {
    const answer = await fetch(base + missing);
    await answer.text();
    assert.equal(answer.status, 404, missing);
  }

  // Claims. The first server names no claims thread: nothing about claims anywhere.
  assert.doesNotMatch(listText, /^Claim/m);
  const before = await open(false);
  await before.page.goto(base + '/backlog');
  assert.equal(await before.page.getByRole('link', { name: 'Hide claimed' }).count(), 0);
  assert.equal(await before.page.locator('[data-role="backlog-claim"]').count(), 0);
  await before.context.close();
  // The second server reads claims from root-001: one counted claim on two items, a guest claim on a third.
  for (let i = 0; i < 60; i++) { try { await fetch(claimsBase + '/api/version'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  approve(seedIdentity);
  const seedClaim = post('claim: PF-20261101-F01, PF-20261101-F03\n\nBranch fix/a-long-branch-name-for-the-wrapping-check.', seedIdentity);
  post('claim: PF-20261101-B02');
  const holders = await open(false);
  await holders.page.goto(claimsBase + '/backlog');
  const claimOf = id => holders.page.locator('.backlog-row', { has: holders.page.locator(`input[value="${id}"]`) }).locator('[data-role="backlog-claim"]');
  assert.match(await claimOf('PF-20261101-F01').textContent(), /^Claimed by \S+$/);
  assert.equal(await claimOf('PF-20261101-B02').textContent(), 'Claimed by a guest · not counted');
  await holders.page.getByRole('link', { name: 'Hide claimed' }).click();
  await holders.page.waitForURL(claimsBase + '/backlog?claimed=hide');
  assert.deepEqual(await holders.page.locator('.backlog-row__id').allTextContents(), ['PF-20261101-B02'], 'counted claims hide their rows; a guest claim does not');
  await holders.page.getByRole('link', { name: 'Hide claimed' }).click();
  await holders.page.waitForURL(claimsBase + '/backlog');
  assert.equal(await holders.page.locator('.backlog-row').count(), 3);
  await holders.context.close();
  const claimedText = await (await fetch(claimsBase + '/backlog.txt')).text();
  assert.match(claimedText, /ID: PF-20261101-F01\n[^]*?File: docs\/feedback\/items\/PF-20261101-F01\.txt\nClaim-State: held\nClaimed-By: \S+\nClaimed-Since: \S+\nClaim-Post: \S+\n/);
  assert.match(claimedText, /ID: PF-20261101-B02\n[^]*?Claim-State: none\nGuest-Claims: 1\n/);
  // The claims address, the X-Claimed header, and no stored copies of answers that change with every claim.
  const claimsAnswer = await fetch(claimsBase + '/backlog/claims.txt?items=PF-20261101-F01,PF-20261101-B02,PF-20261101-F05');
  assert.equal(claimsAnswer.status, 200);
  assert.equal(claimsAnswer.headers.get('cache-control'), 'no-cache');
  assert.equal(claimsAnswer.headers.get('x-left-out'), 'PF-20261101-F05');
  assert.match(await claimsAnswer.text(), /^Claims-Thread: root-001\n[^]*\n\nID: PF-20261101-F01\nClaim-State: held\nClaimed-By: seed\n[^]*\n\nID: PF-20261101-B02\nClaim-State: none\nGuest-Claims: 1\n$/);
  const heldStart = await fetch(claimsBase + '/backlog/start.txt?items=PF-20261101-F01,PF-20261101-B02');
  assert.equal(heldStart.status, 200, 'a held item does not stop the prompt');
  assert.match(heldStart.headers.get('x-claimed'), /^PF-20261101-F01 by seed since \S+$/);
  assert.equal(heldStart.headers.get('cache-control'), 'no-cache');
  assert.match(await heldStart.text(), new RegExp(`\\nRepository: [^\\n]+\\nClaims: ${claimsBase}/backlog/claims\\.txt\\?items=PF-20261101-F01,PF-20261101-B02\\n\\nWork in a clone`));
  assert.equal((await fetch(claimsBase + '/backlog.txt')).headers.get('cache-control'), 'no-cache');
  assert.equal((await fetch(base + '/backlog/claims.txt?items=PF-20261101-F01')).status, 404, 'a site with no claims thread keeps no claims');
  assert.equal(started.headers.get('x-claimed'), null);

  // Start claims. A member first: posting once gives this browser a key the server recognises; then it is approved.
  const claimPosts = () => Number(site(`echo $db->query("SELECT COUNT(*) FROM posts WHERE body LIKE 'claim:%' AND retracted_at IS NULL")->fetchColumn();`));
  const member = await open(true);
  await member.page.goto(claimsBase + '/compose/thread');
  const compose = member.page.locator('[data-compose-kind="thread"]');
  await compose.getByRole('textbox', { name: 'Title' }).fill('Hello from the member');
  await compose.getByRole('textbox', { name: 'Body' }).fill('A first post, so this browser has a key.');
  await compose.getByRole('button', { name: 'Post', exact: true }).click();
  await member.page.waitForURL(/\/threads\//, { timeout: 30000 });
  approve(site(`$find = $db->prepare('SELECT author_identity_id FROM posts WHERE body LIKE ? ORDER BY created_at DESC LIMIT 1');
    $find->execute(['A first post, so this browser%']); echo $find->fetchColumn();`).trim());
  // Tick the free item and one the seed key holds, press Start: the prompt is there at once, and the claim follows.
  let posts = claimPosts();
  await member.page.goto(claimsBase + '/backlog');
  await tick(member.page, 'A bug', { exact: true });
  await tick(member.page, 'A feature with a long title');
  await member.page.getByRole('button', { name: 'Start' }).click();
  await member.page.waitForURL(claimsBase + '/backlog/start?items=PF-20261101-F01,PF-20261101-B02');
  assert.match(await member.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on these 2 v3 backlog items together/, 'the prompt does not wait for the claim');
  const startClaim = id => member.page.locator(`[data-role="backlog-claim"][data-claim-id="${id}"]`);
  await member.page.locator('[data-claim-id="PF-20261101-B02"]', { hasText: /^Claimed by \S+ since \w+ \d+ · / }).waitFor({ timeout: 60000 });
  assert.match(await startClaim('PF-20261101-B02').textContent(), /^Claimed by \S+ since \w+ \d+ · Claimed by a guest · not counted$/, 'the member holds it; the guest claim is still listed');
  assert.match(await startClaim('PF-20261101-F01').textContent(), /^Claimed by seed since \w+ \d+ · Also claimed by \S+$/, 'held by someone else: Start says who and still claims');
  assert.equal(await member.page.locator('[data-role="backlog-claim-form"]').count(), 0, 'nothing left to claim');
  assert.equal(claimPosts(), posts + 1, 'one claim post for both items');
  assert.match(await member.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on these 2 v3 backlog items together/, 'the prompt is still on the page');
  // A reload claims nothing more, and neither does opening a start address without pressing Start.
  await member.page.reload();
  await member.page.goto(claimsBase + '/backlog/start?items=PF-20261101-F03');
  await member.page.waitForTimeout(1500);
  assert.equal(claimPosts(), posts + 1, 'a reload or a pasted address posts no claim');
  assert.match(await startClaim('PF-20261101-F03').textContent(), /^Claimed by seed since/);
  // There the member has no claim yet, so Claim is offered. A failed post says so and keeps the button; a second press claims.
  const claim = member.page.locator('[data-role="backlog-claim-form"]');
  assert.equal(await claim.getByRole('button', { name: 'Claim' }).isVisible(), true);
  await member.page.route('**/api/prepare_reply', route => route.abort(), { times: 1 });
  await claim.getByRole('button', { name: 'Claim' }).click();
  await claim.locator('[data-role="backlog-claim-feedback"]', { hasText: /^Not claimed\./ }).waitFor({ timeout: 30000 });
  assert.equal(await claim.getByRole('button', { name: 'Claim' }).isEnabled(), true);
  assert.equal(claimPosts(), posts + 1);
  await claim.getByRole('button', { name: 'Claim' }).click();
  await member.page.locator('[data-claim-id="PF-20261101-F03"]', { hasText: /Also claimed by/ }).waitFor({ timeout: 60000 });
  assert.equal(claimPosts(), posts + 2);
  assert.deepEqual(member.errors, []);
  // Release from the row: the member frees the bug, keeps the feature, and ticks made before survive.
  await member.page.goto(claimsBase + '/backlog');
  const rowOf = id => member.page.locator(`[data-backlog-row="${id}"]`);
  await tick(member.page, 'A feature with a long title');
  assert.match(await rowOf('PF-20261101-B02').locator('[data-role="backlog-claim"]').textContent(), /^Claimed by \S+ · Claimed by a guest/);
  await member.page.route('**/api/prepare_reply', route => route.abort(), { times: 1 });
  await press(rowOf('PF-20261101-B02').getByRole('button', { name: 'Release' }));
  await rowOf('PF-20261101-B02').locator('[data-role="backlog-claim-feedback"]', { hasText: /^Not released\./ }).waitFor({ timeout: 30000 });
  await press(rowOf('PF-20261101-B02').getByRole('button', { name: 'Release' }));
  await rowOf('PF-20261101-B02').locator('[data-role="backlog-claim"]', { hasText: /^Claimed by a guest · not counted$/ }).waitFor({ timeout: 60000 });
  // The check approves keys with an approval seed, which also makes them operators, so this member may still clear the guest claim.
  assert.equal(await rowOf('PF-20261101-B02').getByRole('button', { name: 'Release' }).count(), 1, 'an operator can release a guest claim');
  assert.match(await rowOf('PF-20261101-F01').locator('[data-role="backlog-claim"]').textContent(), /Also claimed by/, 'the other item of the same claim is kept');
  assert.equal(await rowOf('PF-20261101-F01').getByRole('button', { name: 'Release' }).count(), 1);
  assert.equal(await member.page.getByLabel('A feature with a long title').isChecked(), true, 'a release does not untick other rows');
  assert.equal(await fitsWidth(member.page), true, 'a row with Release fits 375 px');
  if (shots) await member.page.screenshot({ path: join(shots, 'backlog-release-375.png') });
  assert.deepEqual(member.errors, []);
  // Close, on the page of an item waiting on the operator: a failed post says so and keeps the button; a second press closes.
  await member.page.goto(claimsBase + '/backlog/PF-20261101-F04');
  const closeForm = member.page.locator('[data-role="backlog-close-form"]');
  await member.page.route('**/api/prepare_reply', route => route.abort(), { times: 1 });
  await press(closeForm.getByRole('button', { name: 'Close' }));
  await closeForm.locator('[data-role="backlog-claim-feedback"]', { hasText: /^Not closed\./ }).waitFor({ timeout: 30000 });
  assert.equal(await fitsWidth(member.page), true, 'an item with Close fits 375 px');
  if (shots) await member.page.screenshot({ path: join(shots, 'backlog-close-375.png'), fullPage: true });
  await press(closeForm.getByRole('button', { name: 'Close' }));
  await member.page.locator('.backlog-item .backlog-chip', { hasText: /^done$/ }).waitFor({ timeout: 60000 });
  assert.equal(await closeForm.count(), 0, 'nothing left to close');
  if (shots) await member.page.screenshot({ path: join(shots, 'backlog-closed-375.png'), fullPage: true });
  assert.deepEqual(member.errors, []);
  // Retracted, the item waits again; the checks below count it there.
  site(`$db->exec("UPDATE posts SET retracted_at = '2026-11-23T00:00:00Z' WHERE body LIKE 'close: PF-20261101-F04%'");`);
  await member.page.reload();
  assert.equal(await member.page.locator('.backlog-item .backlog-chip').textContent(), 'blocked');
  // Start pressed while the post cannot be sent: the prompt is there, the page says Not claimed, and Claim is left to press.
  site(`$db->exec("UPDATE posts SET retracted_at = '2026-11-23T00:00:00Z' WHERE body LIKE 'claim: PF-20261101-F03%' AND author_label != 'seed'");`);
  posts = claimPosts();
  await member.page.goto(claimsBase + '/backlog');
  // The browser restores the tick made before the release when the same address is opened again.
  await member.page.getByLabel('A feature with a long title').evaluate(node => { node.checked = false; });
  await tick(member.page, 'Averyveryverylong');
  await member.page.route('**/api/prepare_reply', route => route.abort(), { times: 1 });
  await member.page.getByRole('button', { name: 'Start' }).click();
  await member.page.waitForURL(claimsBase + '/backlog/start?items=PF-20261101-F03');
  assert.match(await member.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on this v3 backlog item/);
  await member.page.locator('[data-role="backlog-claim-feedback"]', { hasText: /^Not claimed\./ }).waitFor({ timeout: 30000 });
  assert.equal(claimPosts(), posts);
  const memberCookies = await member.context.cookies();
  await member.context.close();
  // No key: a visitor who never posted gets the prompt, "Not claimed", and no button; nothing is posted.
  const visitor = await open(true);
  await visitor.page.goto(claimsBase + '/backlog?show=open');
  await tick(visitor.page, 'A bug', { exact: true });
  await visitor.page.getByRole('button', { name: 'Start' }).click();
  await visitor.page.waitForURL(claimsBase + '/backlog/start?items=PF-20261101-B02');
  assert.match(await visitor.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on this v3 backlog item/);
  assert.equal(await visitor.page.locator('[data-role="backlog-claim-form"]').count(), 0);
  await visitor.page.waitForTimeout(1500);
  assert.equal(claimPosts(), posts, 'a visitor leaves no claim by pressing Start');
  assert.deepEqual(visitor.errors, []);
  await visitor.context.close();
  // Scripts off, even for the recognised member: the prompt, who holds what, and no Claim button to press.
  // This needs a browser started with scripting off: the test browser's per-page switch stops scripts
  // but still reports scripting as on to CSS, and the form is hidden by a (scripting: none) rule.
  const noScriptBrowser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', headless: true, args: ['--no-sandbox', '--blink-settings=scriptEnabled=false'] });
  const scriptless = { context: await noScriptBrowser.newContext({ serviceWorkers: 'block', viewport: { width: 375, height: 720 } }) };
  scriptless.page = await scriptless.context.newPage();
  await scriptless.context.addCookies(memberCookies);
  await scriptless.page.goto(claimsBase + '/backlog/start?items=PF-20261101-F03');
  assert.match(await scriptless.page.locator('[data-copy-prompt-source]').textContent(), /^Please work on this v3 backlog item/);
  assert.match(await scriptless.page.locator('[data-claim-id="PF-20261101-F03"]').textContent(), /^Claimed by seed since/);
  assert.equal(await scriptless.page.locator('[data-role="backlog-claim-form"]').count(), 1, 'the server drew the form for the member');
  assert.equal(await scriptless.page.locator('[data-role="backlog-claim-form"]').isVisible(), false, 'without scripts it is not shown, so no unsigned claim is posted');
  await noScriptBrowser.close();

  // Every permitted theme, phone and desktop, scripts on and off: nothing pushes the page sideways.
  // The matrix runs on the claims server, so every list has holder lines.
  let cases = 0;
  for (const theme of themes) for (const width of [375, 1280]) for (const scripts of [true, false]) {
    const viewer = await open(scripts, width, scripts ? theme : null);
    for (const path of ['/backlog?show=open', '/backlog/board', tidy, '/backlog/PF-20261101-F01', '/backlog/PF-20261101-F05']) {
      await viewer.page.goto(claimsBase + path);
      if (path.startsWith('/backlog?')) assert.equal(await viewer.page.locator('[data-role="backlog-claim"]').count(), 3, 'holder lines are on the list');
      if (path === '/backlog/board') assert.equal(await viewer.page.locator('[data-column="blocked"] [data-cycle]').count(), 1, 'the waiting cycle is on the board, the parked one is not');
      if (scripts) assert.equal(await viewer.page.locator('html').getAttribute('data-theme'), theme, `${theme}: theme applied`);
      assert.equal(await fitsWidth(viewer.page), true, `${theme} ${width}px scripts ${scripts} ${path}: fits`);
      if (path !== tidy && path !== '/backlog/board' && path !== '/backlog/PF-20261101-F05') {
        // The pinned Start bar covers rows, so it needs a solid background even where --panel is see-through.
        const color = await viewer.page.locator('.backlog-start-bar').evaluate(node => getComputedStyle(node).backgroundColor);
        assert.match(color, /^rgb\(/, `${theme} ${width}px scripts ${scripts}: Start bar is opaque (${color})`);
      }
      if (shots && scripts && ['gloss', 'word97', 'bubblegum', 'midnight', 'arena', 'vapor'].includes(theme)) {
        await viewer.page.screenshot({ path: join(shots, `backlog-${theme}-${width}-${path.includes('start') ? 'start' : path.includes('board') ? 'board' : path.includes('PF-') ? path.slice(-3) : 'list'}.png`), fullPage: path.includes('PF-') });
      }
      cases++;
    }
    assert.deepEqual(viewer.errors, [], `${theme} ${width}px: no page errors`);
    await viewer.context.close();
  }
  // Two sessions, no browser: agents with their own keys, the real ./v3 feedback commands and the real Quill
  // client against this site. PF-20261101-B02 has only a guest claim at this point.
  // Quill keeps a GPG keyring under its state directory, and GPG's agent socket needs a path this short (see QuillClientTest::stateDir).
  const quillState = { one: await mkdtemp('/tmp/q'), two: await mkdtemp('/tmp/q') };
  const agent = (name, ...args) => spawnSync(join(project, 'v3'), ['feedback', ...args], { encoding: 'utf8',
    env: { ...process.env, NO_PROXY: '127.0.0.1', no_proxy: '127.0.0.1', http_proxy: '', HTTP_PROXY: '',
      V3_QUILL: `python3 ${join(project, 'public/quill.py')} --state-dir ${quillState[name]}` } });
  const authorOf = start => site(`$find = $db->prepare("SELECT author_identity_id FROM posts WHERE body LIKE ? AND COALESCE(author_identity_id, '') != '' ORDER BY sequence_number DESC LIMIT 1");
    $find->execute([$argv[1] . '%']); echo $find->fetchColumn();`, start).trim();
  // Session one meets a guest claim: it is told, and since a guest claim holds nothing, its own claim is posted.
  const first = agent('one', 'claim', `--site=${claimsBase}`, 'PF-20261101-B02', '--note=two-session check, session one');
  assert.equal(first.status, 0, first.stdout + first.stderr);
  assert.match(first.stdout, /ID: PF-20261101-B02\nClaim-State: none\nGuest-Claims: 1\n/, 'a guest claim is reported, not obeyed');
  // A key nobody has approved yet: the claim waits and holds nothing.
  assert.match(await (await fetch(claimsBase + '/backlog/claims.txt?items=PF-20261101-B02')).text(), /Claim-State: none\nClaims-Waiting-For-Approval: \S+\nGuest-Claims: 1\n/);
  approve(authorOf('claim: PF-20261101-B02\n\ntwo-session check, session one'));
  assert.match(await (await fetch(claimsBase + '/backlog/claims.txt?items=PF-20261101-B02')).text(), /Claim-State: held\nClaimed-By: \S+\nClaimed-Since: \S+\nClaim-Post: \S+\nGuest-Claims: 1\n/, 'approved, the same post counts');
  // Session two, another key, the same item: told who holds it, nothing posted, a failing exit.
  const postsBefore = claimPosts();
  const second = agent('two', 'claim', `--site=${claimsBase}`, 'PF-20261101-B02');
  assert.equal(second.status, 1, second.stdout + second.stderr);
  assert.match(second.stderr, /^Held: PF-20261101-B02 by \S+ since \S+\nNothing was posted\./m);
  assert.equal(claimPosts(), postsBefore);
  // Session two cannot release session one's claim: the reply is posted and changes nothing.
  assert.equal(agent('two', 'release', `--site=${claimsBase}`, 'PF-20261101-B02').status, 0);
  assert.match(await (await fetch(claimsBase + '/backlog/claims.txt?items=PF-20261101-B02')).text(), /Claim-State: held\n/, 'a stranger\'s release has no effect');
  // Session one stops short of a pull request and releases; session two can then claim.
  const released = agent('one', 'release', `--site=${claimsBase}`, 'PF-20261101-B02');
  assert.equal(released.status, 0, released.stdout + released.stderr);
  assert.match(await (await fetch(claimsBase + '/backlog/claims.txt?items=PF-20261101-B02')).text(), /Claim-State: none\n/);
  const third = agent('two', 'claim', `--site=${claimsBase}`, 'PF-20261101-B02');
  assert.equal(third.status, 0, third.stdout + third.stderr);
  assert.equal(claimPosts(), postsBefore + 1);

  console.log(`PASS backlog: tick two, Start, Copy, One-shot and Staged with JavaScript (Agent decides by default); plain form to the tidy address without; sort, order and filter links; closed and unknown items left out; /backlog.txt and /backlog/start.txt; holder lines, Hide claimed and claim lines in the text list on a site with a claims thread, none on a site without; Start claims in the background with the prompt already shown, once, never on a reload or a pasted address; a failed claim says so and Claim retries; no claim without a key or without scripts; Release frees one item of a claim from its row; the item page from a row's ID with and without scripts, Start from it, no Start on a closed item, linked IDs and docs paths, and its text address; two agent sessions with their own keys and the real Quill client: the second is told who holds the item and posts nothing, and can claim after the first releases; ${cases} theme/width/script cases of the list, the start page and two item pages without sideways overflow`);
} catch (error) {
  console.error(serverLog.split('\n').filter(line => /error|warning|fatal/i.test(line)).slice(-10).join('\n'));
  throw error;
} finally {
  await browser.close();
  server.kill();
  claimsServer.kill();
}
