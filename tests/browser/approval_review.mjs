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
      window.review = { label: 'Grant this key access as bob', consequence: 'bob already has 2 approved keys. This key will be able to act as bob.', target_identity_id: 'openpgp:' + 'b'.repeat(40) };
      window.fetch = async url => ({ headers: { get() { return ''; } }, text: async () => {
        if (url === '/api/prepare_approval') return JSON.stringify({ status: 'ok', prepare_token: 'token', post_id: 'approval', canonical_record: 'Author-Identity-ID: openpgp:' + fingerprint + '\n', approval_review: window.review });
        if (url === '/api/create_prepared_approval') { window.finalized++; return JSON.stringify({ status: 'ok' }); }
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
    await page.evaluate(() => {
      window.review = { label: 'Approve new member bob', consequence: 'By approving this user, you vouch for their conduct and integrity. This key will be able to act as bob.', target_identity_id: 'openpgp:' + 'b'.repeat(40) };
      document.body.innerHTML = '<nav class="board-filter" aria-label="Users"><a aria-current="page" href="/users/pending">Waiting (2)</a></nav><section data-pending-approvals-root><p data-role="pending-approvals-feedback" hidden></p><article data-role="pending-approvals-empty" hidden>No one is waiting.</article><table><tbody data-role="pending-approvals-body"><tr data-username="bob"><td><button data-action="approve-user" data-profile-slug="target">Approve</button></td></tr><tr data-username="carol"><td><button data-action="approve-user" data-profile-slug="target2">Approve</button></td></tr></tbody></table></section>';
    });
    await page.addScriptTag({ path: 'public/assets/pending_approvals.js' });
    await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
    await page.evaluate(() => {
      const sign = window.openpgp.sign;
      window.openpgp.sign = async () => { window.openpgp.sign = sign; throw new Error('Signing failed. Try again.'); };
    });
    const bobApprove = page.locator('tr[data-username="bob"] [data-action="approve-user"]');
    await bobApprove.click();
    await page.waitForFunction(() => document.querySelector('[data-role="pending-approvals-feedback"]').textContent.includes('Signing failed'));
    assert.equal(await page.locator('[data-action="approve-user"]:enabled').count(), 2);
    assert.equal(await page.evaluate(() => window.finalized), 1);
    await bobApprove.click();
    // The approved row stays in place, marked Approved; only waiting rows are counted.
    await page.waitForSelector('tr[data-username="bob"][data-approved] .chip--approved');
    assert.equal(await page.locator('tr[data-username="bob"] [data-action="approve-user"]').count(), 0);
    assert.equal(await page.locator('[data-role="pending-approvals-body"] tr').count(), 2);
    assert.equal(await page.locator('nav.board-filter a').textContent(), 'Waiting (1)');
    assert.equal(await page.locator('[data-role="pending-approvals-feedback"]').isHidden(), true);
    assert.equal(await page.locator('[data-role="pending-approvals-empty"]').isHidden(), true);
    await page.locator('tr[data-username="carol"] [data-action="approve-user"]').click();
    await page.waitForSelector('tr[data-username="carol"][data-approved] .chip--approved');
    assert.equal(await page.locator('.chip--approved').count(), 2);
    assert.equal(await page.locator('nav.board-filter a').textContent(), 'Waiting (0)');
    assert.equal(await page.locator('[data-role="pending-approvals-empty"]').isVisible(), true);
    assert.equal(dialogCount, 2);
    assert.equal(await page.evaluate(() => window.signed), 3);
    assert.equal(await page.evaluate(() => window.finalized), 3);
    await context.close();
  }
  console.log('PASS approval review: desktop/mobile profile confirmation, cancel, retry, missing review; pending one-click approval without confirmation, signing failure and retry, approved rows stay marked Approved with the waiting count and empty state updated');
} finally { await browser.close(); }
