import assert from 'node:assert/strict';
import { mkdtemp, readFile } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { runInThisContext } from 'node:vm';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { chromium, firefox } from 'playwright-core';
const project=resolve(new URL('../..',import.meta.url).pathname);
runInThisContext(readFileSync(join(project,'public/assets/openpgp.min.js'),'utf8'));
const pgp=globalThis.openpgp;
const root=await mkdtemp(join(tmpdir(),'key-backup-browser-'));
const keys=await pgp.generateKey({type:'ecc',curve:'ed25519',userIDs:[{name:'alice'}],format:'armored'});
keys.privateKey=keys.privateKey.replace(/\r?\n/g,'\r\n');
const fingerprint=(await pgp.readKey({armoredKey:keys.publicKey})).getFingerprint();
const envelope=await pgp.encrypt({message:await pgp.createMessage({text:'Original private conversation'}),encryptionKeys:await pgp.readKey({armoredKey:keys.publicKey}),signingKeys:await pgp.readPrivateKey({armoredKey:keys.privateKey}),format:'armored'});
const profiles=[{name:'alice',fingerprint,publicKey:keys.publicKey},...Array.from({length:60},(_,i)=>({name:'user-'+String(i+1).padStart(2,'0'),fingerprint,publicKey:keys.publicKey}))];
const seeded=spawnSync('php',[join(project,'tests/Support/private_message_browser_fixture.php'),root],{input:JSON.stringify({profiles,incoming:envelope,outgoing:envelope,canonical_identity:profiles[0]}),encoding:'utf8'});
assert.equal(seeded.status,0,seeded.stderr);
const socket=createServer().listen(0,'127.0.0.1'); await once(socket,'listening'); const port=socket.address().port; await new Promise(r=>socket.close(r));
const base=`http://127.0.0.1:${port}`;
const server=spawn('php',['-d',`session.save_path=${root}/sessions`,'-S',`127.0.0.1:${port}`,join(project,'tests/Support/private_message_browser_router.php')],{env:{...process.env,PRIVATE_MESSAGE_TEST_ROOT:root,FORUM_SECRETS_PATH:join(root,'unused-secrets.php'),PRIVATE_MESSAGE_DATABASE_PATH:join(root,'state/private/messages.sqlite3'),VISITOR_STATISTICS_DATABASE_PATH:join(root,'visitors.sqlite3'),FORUM_APPROVED_MEMBERS_ONLY:process.env.MEMBERS_ONLY||'false'},stdio:['ignore','ignore','pipe']});
let serverLog=''; server.stderr.on('data',d=>{serverLog+=d;});
let browser, lastPage;
try {
  for(let i=0;i<80;i++){try{await fetch(base+'/api/version');break;}catch{await new Promise(r=>setTimeout(r,100));}}
  const engine=process.env.BROWSER||'chromium';
  browser=await (engine==='firefox'?firefox:chromium).launch({headless:true,...(engine==='firefox'?{}:{executablePath:process.env.CHROMIUM_PATH||'/opt/google/chrome/chrome',args:['--no-sandbox']})});
  const context=await browser.newContext({serviceWorkers:'block',acceptDownloads:true});
  if(process.env.BUNDLE==='v5')await context.addInitScript(()=>Object.defineProperty(window,'isSecureContext',{value:false}));
  const page=await context.newPage(); lastPage=page; page.setDefaultTimeout(15000); const errors=[]; page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base+'/account/key/');
  await page.evaluate(({keys,fingerprint})=>{
    for(const [name,value] of Object.entries({username:'alice',private_key:keys.privateKey,public_key:keys.publicKey,fingerprint:fingerprint.toUpperCase(),published_fingerprint:fingerprint.toUpperCase()}))localStorage.setItem('forum_pki_'+name,value);
  },{keys,fingerprint});
  await page.reload();
  await page.waitForFunction(()=>Boolean(document.querySelector('[data-account-key-root]').dataset.authenticatedIdentityId));
  await page.goto(base+'/account/key/#key-backup');
  const status=()=>page.locator('[data-backup-status]').textContent();
  const idle=()=>page.waitForFunction(()=>document.querySelector('[data-backup-status]').textContent!=='Working locally…');
  // One empty press, and slow presses, still ask for a passphrase.
  const press=async(selector,times,gap=0)=>{for(let i=0;i<times;i++){await page.locator(selector).click();await idle();if(gap)await page.waitForTimeout(gap);}};
  await press('[data-backup-download]',1);
  assert.equal(await status(),'Enter a backup passphrase.');
  await press('[data-backup-download]',3,1700);
  assert.equal(await status(),'Enter a backup passphrase.');
  // Nine quick presses are not enough; the tenth goes through with no passphrase.
  await press('[data-backup-download]',9);
  assert.equal(await status(),'Enter a backup passphrase.');
  const pending=page.waitForEvent('download'); pending.catch(()=>{});
  await press('[data-backup-download]',1);
  assert.match(await status(),/download started, with no passphrase/,JSON.stringify(errors));
  const backup=await readFile(await (await pending).path());
  assert(!backup.includes(Buffer.from('PRIVATE KEY')));
  // The count starts over after a bypass.
  await press('[data-backup-download]',1);
  assert.equal(await status(),'Enter a backup passphrase.');
  // Use this key: the same mash restores the unprotected copy in a fresh browser.
  const fresh=await browser.newContext({serviceWorkers:'block'});
  const restored=await fresh.newPage(); lastPage=restored; restored.setDefaultTimeout(15000);
  restored.on('pageerror',e=>errors.push(e.message));
  await restored.goto(base+'/account/key/');
  await restored.getByRole('link',{name:'Use a key from another device'}).click();
  await restored.locator('[data-backup-file]').setInputFiles({name:'backup.txt',mimeType:'text/plain',buffer:backup});
  for(let i=0;i<9;i++){await restored.locator('[data-backup-restore]').click();await restored.waitForFunction(()=>document.querySelector('[data-backup-status]').textContent!=='Working locally…');}
  assert.equal(await restored.locator('[data-backup-status]').textContent(),'Enter a backup passphrase.');
  assert.equal(await restored.evaluate(()=>localStorage.getItem('forum_pki_private_key')),null);
  await restored.locator('[data-backup-restore]').click();
  await restored.waitForFunction(()=>Boolean(document.querySelector('[data-account-key-root]')?.dataset.authenticatedIdentityId),null,{timeout:60000});
  assert.equal(await restored.evaluate(()=>localStorage.getItem('forum_pki_private_key')),keys.privateKey);
  assert.deepEqual(errors,[]);
  console.log(engine+': ten quick empty presses download and restore without a passphrase; fewer or slow presses still ask for one');
} catch(error) { console.error('Fixture:',root); if(lastPage)console.error('Page:',lastPage.url(),'Status:',await lastPage.locator('[data-backup-status]').textContent({timeout:1000}).catch(()=>'')); console.error(serverLog.slice(-2000)); throw error; }
finally { if(browser)await browser.close(); server.kill(); }
