// Run: node tests/browser/invite_signing_readiness.mjs; --baseline verifies the original defect.
import assert from 'node:assert/strict';
import { mkdtemp, readFile, writeFile, rm, mkdir, readdir } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium } from 'playwright-core';
const project = resolve(new URL('../..', import.meta.url).pathname);
const baseline = process.argv.includes('--baseline');
runInThisContext(await readFile(join(project, 'public/assets/openpgp.min.js'), 'utf8'));
const pgp = globalThis.openpgp;
const keys = await pgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'browser-inviter' }], format: 'armored', date: new Date(Date.now() - 60000) });
const fingerprint = (await pgp.readKey({ armoredKey: keys.publicKey })).getFingerprint();
 const keysB=await pgp.generateKey({type:'ecc',curve:'ed25519',userIDs:[{name:'second-inviter'}],format:'armored',date:new Date(Date.now()-60000)});
 const fpB=(await pgp.readKey({armoredKey:keysB.publicKey})).getFingerprint();
const keysC=await pgp.generateKey({type:'ecc',curve:'ed25519',userIDs:[{name:'unapproved'}],format:'armored',date:new Date(Date.now()-60000)});
const fpC=(await pgp.readKey({armoredKey:keysC.publicKey})).getFingerprint();
const root = await mkdtemp(join(tmpdir(), 'invite-browser-'));
const fixture = spawnSync('php', [join(project, 'tests/Support/invite_browser_fixture.php'), root], { input: JSON.stringify({...keys, additionalPublicKeys:[keysB.publicKey], unapprovedPublicKeys:[keysC.publicKey]}), encoding: 'utf8' });
assert.equal(fixture.status, 0, fixture.stderr);
const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || '/opt/google/chrome/chrome', args: ['--no-sandbox'] });
let server, logs = '', lastPage;
const contexts = [];
async function start(privateSite, usernameChanges = true) {
  if (server) { const stopped = once(server, 'exit'); server.kill(); await stopped; }
  const socket = createServer().listen(0, '127.0.0.1'); await once(socket, 'listening');
  const port = socket.address().port; await new Promise(resolve => socket.close(resolve));
  server = spawn('php', ['-d', `session.save_path=${root}/sessions`, '-S', `127.0.0.1:${port}`, join(project, 'tests/Support/invite_browser_router.php')], {
    env: { ...process.env, INVITE_TEST_ROOT: root, FORUM_SECRETS_PATH: join(root, 'unused.php'), FORUM_APPROVED_MEMBERS_ONLY: String(privateSite), FORUM_USERNAME_CHANGES_ENABLED: String(usernameChanges),
      PRIVATE_MESSAGE_DATABASE_PATH: join(root, 'private/messages.sqlite3'), VISITOR_STATISTICS_DATABASE_PATH: join(root, 'visitors.sqlite3') }, stdio: ['ignore', 'ignore', 'pipe'] });
  server.stderr.on('data', data => { logs += data; });
  const base = `http://127.0.0.1:${port}`;
  for (let n = 0; n < 60; n++) { try { await fetch(base + '/api/version'); return base; } catch { await new Promise(resolve => setTimeout(resolve, 100)); } }
  throw Error('Server did not start');
}
async function contextWithIdentity(base, identity) {
  const context = await browser.newContext({ serviceWorkers: 'block' }); contexts.push(context);
  if (identity) await context.addInitScript(({ keys, fingerprint }) => {
    if (!localStorage.getItem('forum_pki_private_key')) {
      localStorage.setItem('forum_pki_username', 'browser-inviter');
      localStorage.setItem('forum_pki_public_key', keys.publicKey);
      localStorage.setItem('forum_pki_private_key', keys.privateKey);
      localStorage.setItem('forum_pki_fingerprint', fingerprint);
      localStorage.setItem('forum_pki_published_fingerprint', fingerprint.toUpperCase());
    }
  }, identity);
  const page = await context.newPage(); lastPage = page; page.setDefaultTimeout(20000);
  return { context, page };
}
try {
 for(const privateSite of [false,true]) {
  const base=await start(privateSite);
  for (const staleFingerprint of baseline ? [true] : [true, false]) {
  const {context,page}=await contextWithIdentity(base,{keys:keysB,fingerprint: staleFingerprint ? fingerprint : fpB});
  await context.addInitScript(fp=>{localStorage.setItem('forum_pki_published_fingerprint',fp.toUpperCase());},fpB);
  // Establish a real session for A through authentication APIs, without visiting Account.
  const challenge=(await (await context.request.get(base+'/api/auth_challenge')).text()).match(/^challenge=([a-f0-9]+)$/m)[1];
  const signature=await pgp.sign({message:await pgp.createMessage({text:challenge}),signingKeys:await pgp.readPrivateKey({armoredKey:keys.privateKey}),detached:true,format:'armored'});
  const auth=await context.request.post(base+'/api/authenticate_identity',{form:{identity_id:'openpgp:'+fingerprint,challenge,detached_signature:signature}});assert.equal(auth.status(),200,await auth.text());
  await page.goto(base+'/invites/');
  const screenshots = process.env.INVITE_SIGNING_SCREENSHOTS;
  async function checkUi(label) {
    if (!screenshots || staleFingerprint || baseline) return;
    await mkdir(screenshots, {recursive:true});
    for (const width of [320,1280]) {
      await page.setViewportSize({width,height:900});
      for (const theme of ['light','dark','lcd','word97','chicago','midnight']) {
        const accountMenu = page.locator('[data-role=account-menu]');
        if (await accountMenu.count() && !(await accountMenu.evaluate(node => node.open))) await accountMenu.locator('summary').first().click();
        // The menu stays open after a choice; open it only when it is closed.
        const toggle = page.locator('[data-action=theme-toggle]');
        if (await toggle.getAttribute('aria-expanded') !== 'true') await toggle.click();
        await page.locator(`[data-theme-option="${theme}"]`).click();
        await page.waitForFunction(theme => document.documentElement.dataset.resolvedTheme === theme, theme);
        if (await accountMenu.count() && await accountMenu.evaluate(node => node.open)) await accountMenu.locator('summary').first().click();
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, label);
        assert.equal(await page.locator('[data-invitation-issue-form] button[type=submit]').isVisible(), true);
        await page.screenshot({path:join(screenshots, `${privateSite?'private':'public'}-${label}-${theme}-${width}.png`),fullPage:true});
      }
    }
  }
  await checkUi('initial');
  const requests=[];
  page.on('request',r=>{if(r.url().endsWith('/api/authenticate_identity'))requests.push('authenticate');});
  async function issue(){
   const preparedPromise=page.waitForResponse(r=>r.url().endsWith('/api/prepare_invitation'));
   const finalPromise=page.waitForResponse(r=>r.url().endsWith('/api/create_prepared_invitation'));
   await page.locator('[data-invitation-issue-form] button[type=submit]').click();
   const prepared=await(await preparedPromise).json(); const final=await(await finalPromise).json();
   return {...final,author:prepared.canonical_record.match(/^Author-Identity-ID: (.+)$/m)[1],error:final.error||''};
  }
  const before=await page.evaluate(()=>[localStorage.getItem('forum_pki_public_key'),localStorage.getItem('forum_pki_private_key')]);
  let releaseAuthentication;
  const authenticationGate = new Promise(resolve => { releaseAuthentication = resolve; });
  let preparedRequests = 0, finalRequests = 0;
  const submittedAuthors = [];
  page.on('request', request => {
    if (request.url().endsWith('/api/prepare_invitation')) preparedRequests++;
    if (request.url().endsWith('/api/create_prepared_invitation')) {
      finalRequests++;
      submittedAuthors.push(new URLSearchParams(request.postData()).get('author_identity_id'));
    }
  });
  if (!baseline) await page.route('**/api/authenticate_identity', async route => { await authenticationGate; await route.continue(); });
  const firstPending = issue();
  if (!baseline) {
    await page.waitForRequest(request => request.url().endsWith('/api/authenticate_identity'));
    assert.equal(preparedRequests, 0, 'preparation must wait for authentication');
    assert.equal(await page.locator('[data-invitation-issue-form] button[type=submit]').isDisabled(), true);
    await checkUi('pending');
    releaseAuthentication();
  }
  const first=await firstPending;
  if (baseline) {
    const second=await issue();
    assert.equal(first.author,'openpgp:'+fingerprint);
    assert.equal(first.error,'Detached signature verification failed: signature_verification_failed');
    assert.equal(second.error,first.error);
    assert.equal(requests.length,0);
    await page.goto(base+'/account/key/');
    await page.waitForFunction(fp=>document.querySelector('[data-private-site-auth-state]').dataset.authenticatedIdentityId==='openpgp:'+fp,fpB);
    await page.goto(base+'/invites/');
    assert.equal((await issue()).status,'ok');
  } else {
    assert.equal(first.status,'ok',first.error);
    assert.equal(first.author,'openpgp:'+fpB);
    assert.equal(preparedRequests, 1); assert.equal(finalRequests, 1);
    const token = (await page.locator('[data-role=invitation-link]').inputValue()).split('#invite=')[1];
    const hash = 'sha256:' + createHash('sha256').update(token).digest('hex');
    const posts = join(root, 'repository/records/posts');
    const records = await Promise.all((await readdir(posts,{recursive:true})).filter(path => path.endsWith('.txt')).map(path => readFile(join(posts,path),'utf8')));
    assert.equal(records.filter(text => text.includes('Invitation-Action: issue\n') && text.includes('Verification-Hash: '+hash+'\n')).length, 1);
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').hidden);
    assert.equal(await page.locator('[data-role=invitation-feedback]').textContent(), '');
    await checkUi('success');
  }
  assert.deepEqual(await page.evaluate(()=>[localStorage.getItem('forum_pki_public_key'),localStorage.getItem('forum_pki_private_key')]),before);
  assert.equal(await page.locator('[data-role=invitation-qr]').isVisible(),true);
  console.log(`PASS ${privateSite?'members-only':'public'}/${staleFingerprint?'stale':'current'} fingerprint: ${baseline?'baseline exact failure and Account recovery':'first-attempt recovery without Account; delayed authentication awaited'}, keys unchanged`);
  if (!baseline && !staleFingerprint) {
    const tab = await context.newPage(); await tab.goto(base + '/api/version');
    async function setKeys(selected, fp) {
      await tab.evaluate(({selected, fp}) => {
        localStorage.setItem('forum_pki_public_key', selected.publicKey);
        localStorage.setItem('forum_pki_private_key', selected.privateKey);
        localStorage.setItem('forum_pki_fingerprint', fp);
        localStorage.setItem('forum_pki_published_fingerprint', fp.toUpperCase());
      }, {selected, fp});
    }
    await page.locator('[name=include_destination]').check();
    await page.locator('[name=destination]').fill('/threads/root-001?identity=recovered');
    const beforePrepare = preparedRequests, beforeFinal = finalRequests;
    let switched = false;
    await page.route('**/api/prepare_invitation', async route => {
      const response = await route.fetch();
      if (!switched) { switched = true; await setKeys(keys, fingerprint); }
      await route.fulfill({response});
    });
    assert.equal((await issue()).status, 'ok');
    assert.equal(preparedRequests - beforePrepare, 2);
    assert.equal(finalRequests - beforeFinal, 1);
    assert.equal(submittedAuthors.at(-1), 'openpgp:' + fingerprint);
    assert.equal(await page.locator('[name=destination]').inputValue(), '/threads/root-001?identity=recovered');
    await page.unroute('**/api/prepare_invitation');
    const driftStart = preparedRequests, finalStart = finalRequests;
    let nextB = true;
    await page.route('**/api/prepare_invitation', async route => {
      const response = await route.fetch();
      await setKeys(nextB ? keysB : keys, nextB ? fpB : fingerprint); nextB = !nextB;
      await route.fulfill({response});
    });
    await page.locator('[data-invitation-issue-form] button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent.includes('finished changing'));
    assert.equal(preparedRequests - driftStart, 2); assert.equal(finalRequests, finalStart);
    assert.equal(await page.locator('[data-role=invitation-result]').isVisible(), false);
    await page.unroute('**/api/prepare_invitation');
    // Let the real server commit, then lose only the response. Recovery must inspect, not reissue.
    await page.route('**/api/create_prepared_invitation', async route => {
      const response = await route.fetch(); assert.equal((await response.json()).status, 'ok'); await route.abort();
    });
    await page.locator('[data-invitation-issue-form] button[type=submit]').click();
    await page.getByRole('button', {name:'Check invitation', exact:true}).waitFor();
    await checkUi('uncertain');
    assert.equal(finalRequests, finalStart + 1);
    await page.unroute('**/api/create_prepared_invitation');
    await page.getByRole('button', {name:'Check invitation', exact:true}).click();
    await page.locator('[data-role=invitation-qr]').waitFor({state:'visible'});
    assert.equal(finalRequests, finalStart + 1);
    assert.equal(await page.locator('[data-role=invitation-feedback]').isVisible(), false);
    await checkUi('recovered');
    const recovered = await page.locator('[data-role=invitation-link]').inputValue();
    const recipient = await contextWithIdentity(base);
    await recipient.page.goto(recovered);
    await recipient.page.waitForURL(base + '/threads/root-001?identity=recovered');
    const invalidStart = finalRequests;
    await page.route('**/api/create_prepared_invitation', async route => {
      const body = new URLSearchParams(route.request().postData());
      body.set('detached_signature', await pgp.sign({message:await pgp.createMessage({text:body.get('canonical_record')}), signingKeys:await pgp.readPrivateKey({armoredKey:keysB.privateKey}), detached:true,format:'armored'}));
      await route.continue({postData:body.toString()});
    });
    assert.equal((await issue()).status, 'error');
    assert.equal(finalRequests, invalidStart + 1);
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent.includes('signature could not be verified'));
    await checkUi('invalid-signature');
    assert.equal(await page.locator('[data-role=invitation-qr]').isVisible(), false);
    await page.unroute('**/api/create_prepared_invitation');
    // QR failure retains the usable link and fallback; the next creation clears it.
    await page.evaluate(() => { window.savedQrEncoder = window.qrcode; window.qrcode = () => { throw Error('QR unavailable'); }; });
    assert.equal((await issue()).status, 'ok');
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent.includes('QR code unavailable'));
    assert.equal(await page.locator('[data-role=invitation-link]').isVisible(), true);
    await checkUi('qr-fallback');
    await page.evaluate(() => { window.qrcode = window.savedQrEncoder; delete window.savedQrEncoder; });
    const revocable = await issue();
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').hidden);
    const token = (await page.locator('[data-role=invitation-link]').inputValue()).split('#invite=')[1];
    await page.locator('summary').filter({hasText:'Revoke invite'}).click();
    await page.locator('[name=invitation_id]').fill(revocable.invitation_id);
    await page.locator('[name=verification_hash]').fill(revocable.verification_hash);
    await page.locator('[data-invitation-revoke-form] button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent === 'Invitation revoked.');
    const revoked = await (await context.request.post(base+'/api/inspect_invitation',{form:{invite_token:token}})).json();
    assert.equal(revoked.status, 'error'); assert.match(revoked.error, /revoked/);
    const blockedStart = preparedRequests;
    await setKeys(keysC, fpC);
    await page.locator('[data-invitation-issue-form] button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent.includes('not approved'));
    assert.equal(preparedRequests, blockedStart);
    assert.equal(await page.evaluate(() => localStorage.getItem('forum_pki_private_key')), keysC.privateKey);
    await checkUi('unapproved');
    await setKeys(keys, fingerprint);
    assert.equal((await issue()).status, 'ok');
    await tab.evaluate(() => localStorage.removeItem('forum_pki_private_key'));
    await page.locator('[data-invitation-issue-form] button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('[data-role=invitation-feedback]').textContent.includes('saved key is unavailable'));
    assert.equal(await page.evaluate(() => localStorage.getItem('forum_pki_private_key')), null);
    assert.equal(preparedRequests, blockedStart + 1);
    await checkUi('missing-key');
    await setKeys(keys, fingerprint);
    assert.equal((await issue()).status, 'ok');
    await checkUi('restored');
    console.log(`PASS ${privateSite?'members-only':'public'}: cross-tab preparation race, bounded repeat drift, lost-response check without reissuance and recipient redemption`);
    console.log(`PASS ${privateSite?'members-only':'public'}: wrong-key signature rejected without retry; retry and actual revocation UI`);
    console.log(`PASS ${privateSite?'members-only':'public'}: unapproved/missing key blocked without replacement; restore and retry`);
  }
  await context.close();
  }

 }
} finally {await browser.close();if(server)server.kill();await rm(root,{recursive:true,force:true});}
