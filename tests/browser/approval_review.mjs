import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
try {
  for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }]) {
    const context = await browser.newContext({ viewport });
    const page = await context.newPage();
    await page.route('http://approval.test/**', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Approval review fixture</title>' }));
    await page.goto('http://approval.test/');
    await page.evaluate(() => {
      const fingerprint = 'a'.repeat(40);
      for (const [key, value] of Object.entries({ fingerprint, public_key: 'public', private_key: 'private', published_fingerprint: fingerprint })) localStorage.setItem('forum_pki_' + key, value);
      window.openpgp = {
        async readKey() { return { getFingerprint: () => fingerprint }; },
        async readPrivateKey() { return { getFingerprint: () => fingerprint }; },
        async createMessage(input) { return input; },
        async sign() { window.signed++; return 'signature'; }
      };
      window.signed = 0;
      window.finalized = 0;
      window.holdCreate = false;
      window.gates = [];
      window.review = { label: 'Grant this key access as bob', consequence: 'bob already has 2 approved keys. This key will be able to act as bob.', target_identity_id: 'openpgp:' + 'b'.repeat(40) };
      window.fetch = async url => ({ headers: { get() { return ''; } }, text: async () => {
        if (url === '/api/prepare_approval') window.prepared = (window.prepared || 0) + 1;
        if (url === '/api/prepare_approval') return JSON.stringify({ status: 'ok', prepare_token: 'token', post_id: 'approval', canonical_record: 'Author-Identity-ID: openpgp:' + fingerprint + '\n', approval_review: window.review });
        if (url === '/api/create_prepared_approval') {
          if (window.holdCreate) await new Promise(release => window.gates.push(release));
          window.finalized++;
          return JSON.stringify({ status: 'ok' });
        }
        return 'status=ok\n';
      } });
    });
    await page.addScriptTag({ path: 'public/assets/browser_signing.js' });
    let dialogCount = 0;
    page.on('dialog', async dialog => {
      dialogCount++;
      assert.match(dialog.message(), /bob already has 2 approved keys/);
      assert.match(dialog.message(), /Account key: openpgp:bbbb/);
      if (dialogCount === 1) await dialog.dismiss(); else await dialog.accept();
    });
    const cancel = await page.evaluate(() => window.ForumBrowserSigning.submitSignedApproval('target'));
    assert.equal(cancel.ok, false);
    assert.equal(await page.evaluate(() => window.signed + window.finalized), 0);
    const accepted = await page.evaluate(() => window.ForumBrowserSigning.submitSignedApproval('target'));
    assert.equal(accepted.ok, true);
    assert.equal(await page.evaluate(() => window.signed), 1);
    assert.equal(await page.evaluate(() => window.finalized), 1);
    await page.evaluate(() => { window.review = null; });
    assert.equal((await page.evaluate(() => window.ForumBrowserSigning.submitSignedApproval('target'))).ok, false);
    assert.equal(await page.evaluate(() => window.signed), 1);
    // Step time limits: a step that never answers fails with its name.
    await page.evaluate(() => {
      window.review = { label: 'Approve new member bob', consequence: 'By approving this user, you vouch for their conduct and integrity. This key will be able to act as bob.', target_identity_id: 'openpgp:' + 'b'.repeat(40) };
      window.holdCreate = true;
      window.gates = [];
    });
    const timedOut = await page.evaluate(() => window.ForumBrowserSigning.submitSignedApproval('target', { confirm: false, stepLimitsMs: { 'approval: create': 50 } })
      .then(() => null, error => ({ name: error.name, step: error.step, message: error.message })));
    assert.deepEqual({ name: timedOut.name, step: timedOut.step }, { name: 'TimeoutError', step: 'approval: create' });
    assert.match(timedOut.message, /approval: create did not finish/);
    await page.evaluate(() => { window.holdCreate = false; window.gates.forEach(release => release()); window.gates = []; });

    // The pending page: real markup shape and styles, five waiting rows.
    await page.evaluate(() => {
      const names = ['bob', 'carol', 'dave', 'erin', 'frank'];
      // erin and frank are two keys of one username (differing only in case), like several guest keys.
      const usernames = { erin: 'Guest', frank: 'guest' };
      const rows = names.map(name => `<tr data-role="pending-approval-row" data-profile-slug="${name}-slug" data-username="${usernames[name] || name}"><td class="pending-approvals-user-cell" data-label="User"><a href="#">${name}</a></td><td class="pending-approvals-activity-cell" data-label="Recent activity"><div class="pending-approvals-activity"><a href="#">Hey</a></div></td><td class="pending-approvals-action-cell" data-label="Approve"><button type="button" class="pending-approvals-action-button" data-action="approve-user" data-profile-slug="${name}-slug">Approve</button></td></tr>`).join('');
      document.body.innerHTML = `<section class="card stack users-page" data-pending-approvals-root><nav class="board-filter" aria-label="Users"><a aria-current="page" href="/users/pending">Waiting (5)</a></nav><article data-role="pending-approvals-feedback" hidden></article><article data-role="pending-approvals-empty" hidden><h2>No one is waiting.</h2></article><article data-role="pending-approvals-table"><table data-role="pending-approvals-table-element"><thead><tr><th class="pending-approvals-user-cell">User</th><th class="pending-approvals-activity-cell">Recent activity</th><th class="pending-approvals-action-cell">Approve</th></tr></thead><tbody data-role="pending-approvals-body">${rows}</tbody></table></article></section>`;
    });
    await page.addStyleTag({ path: 'public/assets/site.css' });
    await page.addStyleTag({ path: 'public/assets/pending-approvals.css' });
    // The page loads failure_details.js with the identity scripts; failures are worded through it.
    await page.addScriptTag({ path: 'public/assets/failure_details.js' });
    await page.addScriptTag({ path: 'public/assets/pending_approvals.js' });
    await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
    // Row tops relative to the document, so scrolling to reach a button doesn't count as movement.
    const tops = () => page.evaluate(() => Object.fromEntries([...document.querySelectorAll('tr[data-username]')].map(row => [row.dataset.profileSlug.replace(/-slug$/, ''), Math.round((row.getBoundingClientRect().top + window.scrollY) * 10) / 10])));
    const before = await tops();
    const approveIn = name => page.locator(`tr[data-profile-slug="${name}-slug"] [data-action="approve-user"]`);
    const feedbackHidden = () => page.locator('[data-role="pending-approvals-feedback"]').isHidden();

    // A failure shows in that row with closed Details; rows at and above it stay put; Approve comes back.
    await page.evaluate(() => {
      const sign = window.openpgp.sign;
      window.openpgp.sign = async () => { window.openpgp.sign = sign; throw new Error('Signing failed. Try again.'); };
    });
    await approveIn('bob').click();
    await page.waitForSelector('tr[data-profile-slug="bob-slug"] + tr[data-pending-approval-error] [role="alert"]');
    assert.match(await page.locator('[data-pending-approval-error] [role="alert"]').textContent(), /Signing failed/);
    assert.equal(await page.locator('[data-pending-approval-error] details').getAttribute('open'), null);
    assert.match(await page.locator('[data-pending-approval-error] details pre').textContent(), /step: approval: sign\nerror: Error: Signing failed[\s\S]*target: bob-slug/);
    assert.equal(await approveIn('bob').textContent(), 'Approve');
    assert.equal(await approveIn('bob').isEnabled(), true);
    assert.equal((await tops()).bob, before.bob);
    assert.equal(await feedbackHidden(), true);

    // While signing: the button is pressed and busy, and no row moves. Hold the server step to look.
    await page.evaluate(() => { window.holdCreate = true; });
    const buttonBox = await approveIn('bob').boundingBox();
    await approveIn('bob').click();
    await page.waitForFunction(() => window.gates.length === 1);
    assert.equal(await page.locator('[data-pending-approval-error]').count(), 0);
    assert.equal(await approveIn('bob').getAttribute('aria-busy'), 'true');
    assert.equal(await approveIn('bob').isDisabled(), true);
    assert.equal(await approveIn('bob').textContent(), 'Signing…');
    assert.ok(await approveIn('bob').evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'the busy label fits its button');
    assert.deepEqual(await tops(), before);
    assert.equal(await feedbackHidden(), true);

    // Others can be approved at the same time; each row keeps its own state.
    await approveIn('carol').click();
    await approveIn('dave').click();
    await page.waitForFunction(() => window.gates.length === 3);
    assert.equal(await page.locator('[aria-busy="true"]').count(), 3);
    assert.deepEqual(await tops(), before);
    // Finish them out of order.
    await page.evaluate(() => { window.holdCreate = false; const [b, c, d] = window.gates; d(); b(); c(); window.gates = []; });
    await page.waitForFunction(() => document.querySelectorAll('tr[data-approved] .chip--approved').length === 3);
    assert.deepEqual(await tops(), before);
    const chipBox = await page.locator('tr[data-profile-slug="bob-slug"] .chip--approved').boundingBox();
    assert.ok(Math.abs(chipBox.width - buttonBox.width) < 1 && Math.abs(chipBox.height - buttonBox.height) < 1, 'Approved chip keeps the button box');
    assert.equal(await page.locator('nav.board-filter a').textContent(), 'Waiting (2)');
    assert.equal(await feedbackHidden(), true);
    assert.equal(await page.locator('[data-role="pending-approvals-empty"]').isHidden(), true);

    // Same username: the second waits for the first (each changes the name's approved-key count, which is signed).
    await page.evaluate(() => { window.holdCreate = true; window.prepared = 0; });
    await approveIn('erin').click();
    await approveIn('frank').click();
    await page.waitForFunction(() => window.gates.length === 1);
    assert.equal(await approveIn('erin').textContent(), 'Signing…');
    assert.equal(await approveIn('frank').textContent(), 'Queued…');
    assert.equal(await approveIn('frank').getAttribute('aria-busy'), 'true');
    assert.ok(await approveIn('frank').evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'the queued label fits its button');
    assert.equal(await page.evaluate(() => window.prepared), 1, 'the queued approval is not prepared yet');
    assert.deepEqual(await tops(), before);
    await page.evaluate(() => { window.gates.shift()(); });
    await page.waitForFunction(() => window.gates.length === 1);
    assert.equal(await page.locator('tr[data-profile-slug="erin-slug"] .chip--approved').count(), 1);
    assert.equal(await approveIn('frank').textContent(), 'Signing…');
    await page.evaluate(() => { window.holdCreate = false; window.gates.shift()(); });
    await page.waitForFunction(() => document.querySelectorAll('.chip--approved').length === 5);
    // With no one left, the count reads 0 but the empty-state card stays hidden until a reload,
    // so nothing above the table appears and the approved rows do not move.
    assert.equal(await page.locator('nav.board-filter a').textContent(), 'Waiting (0)');
    assert.equal(await page.locator('[data-role="pending-approvals-empty"]').isHidden(), true);
    assert.equal(await page.locator('[data-role="pending-approvals-table"]').isVisible(), true);
    assert.deepEqual(await tops(), before);
    assert.equal(dialogCount, 2);
    await context.close();
  }
  console.log('PASS approval review: desktop/mobile profile confirmation, cancel, retry, missing review, step time limit; pending page: progress, success and failure (with Details) stay in the row, no row moves, the Approved chip keeps the button box, concurrent approvals finishing out of order, same-username approvals queued one after another, waiting count, and the empty state not revealed in place');
} finally { await browser.close(); }
