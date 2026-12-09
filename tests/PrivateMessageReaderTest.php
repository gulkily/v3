<?php

declare(strict_types=1);

final class PrivateMessageReaderTest
{
    public function testFailureCategoriesStayConservative(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs'), vm = require('vm');
let phase = '';
const api = {
  async readKey() { if (phase === 'public') throw Error(); return {}; },
  async readPrivateKey() { if (phase === 'private') throw Error(); return {}; },
  async readMessage() { return {}; },
  async decrypt() { if (phase === 'decrypt') throw Error(); return { data: 'secret', signatures: [] }; }
};
global.window = { localStorage: { getItem() { return phase === 'missing' ? '' : 'key'; } },
  __forumBrowserIdentity: { async ensureOpenPgpApi() { if (phase === 'support') throw Error(); return api; } } };
global.document = { addEventListener() {} };
vm.runInThisContext(fs.readFileSync(require('path').join(require('path').dirname(process.argv[1]), 'private_message_availability.js'), 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
 const results = {};
 for (phase of ['missing', 'support', 'public', 'private', 'decrypt', 'unsigned']) {
   results[phase] = await window.ForumPrivateMessageReader.decryptEnvelope({ senderPublicKeyArmors: ['key'], encryptedEnvelope: 'cipher' });
 }
 process.stdout.write(JSON.stringify(results));
})().catch(error => { console.error(error); process.exit(1); });
NODE);
        foreach (['missing' => 'unavailable', 'support' => 'load-failed', 'public' => 'bad-signature',
            'private' => 'read-failed', 'decrypt' => 'decryption-failed', 'unsigned' => 'bad-signature'] as $phase => $kind) {
            assertSame($kind, $result[$phase]['kind']);
            assertSame(false, array_key_exists('plaintext', $result[$phase]));
        }
    }

    public function testInitialReaderFetchesTheRenderedSnapshot(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs'), vm = require('vm');
const requests = [];
global.window = { localStorage: { getItem() { return ''; } }, ForumPrivateMessages: { async recipientKeys() { return ['key']; } } };
global.document = { addEventListener() {} };
global.fetch = async url => { requests.push(url); return { ok: true, async json() { return { status: 'ok', messages: [{ message_id: 'old', sender_username_token: 'bob', encrypted_envelope: 'cipher' }] }; } }; };
vm.runInThisContext(fs.readFileSync(require('path').join(require('path').dirname(process.argv[1]), 'private_message_availability.js'), 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const roots = ['snapshot-one', 'snapshot-two'].map(cursor => {
  const nodes = new Map();
  const card = { dataset: { privateMessageId: 'old' }, querySelector(selector) { if (!nodes.has(selector)) nodes.set(selector, {}); return nodes.get(selector); } };
  return { dataset: { mailbox: 'conversation', counterpartUsernameToken: 'bob', historyPageCursor: cursor }, querySelectorAll() { return [card]; } };
});
(async () => {
  roots.forEach(window.ForumPrivateMessageReader.bindMailbox);
  await new Promise(resolve => setTimeout(resolve, 0));
  process.stdout.write(JSON.stringify({ requests, settled: roots.map(root => root.dataset.privateMessageReaderSettled) }));
})().catch(error => { console.error(error); process.exit(1); });
NODE);
        assertSame([
            '/api/private_messages/conversation?username_token=bob&cursor=snapshot-one',
            '/api/private_messages/conversation?username_token=bob&cursor=snapshot-two',
        ], $result['requests']);
        assertSame(['1', '1'], $result['settled']);
    }

    public function testViewerDiscoveryRetriesAnEarlyReadWithoutBackgroundRecoveryWork(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs=require('fs'),vm=require('vm'),listeners={};
let ready=false,lookups=0;
const api={readKey:async()=>({}),readPrivateKey:async()=>({}),readMessage:async()=>({}),decrypt:async options=>{
 if(!options.sessionKeys)throw Error('No direct access');
 return {data:'restored',signatures:[{verified:Promise.resolve(true)}]};
}};
global.window={localStorage:{getItem:()=> 'key'},__forumBrowserIdentity:{ensureOpenPgpApi:async()=>api},
 ForumPrivateMessages:{recipientKeys:async()=>['key']},ForumPrivateMessageHistorySync:{confirm(){},
 findCandidate:async(id,envelope,visit)=>{lookups++;if(!ready)return [];const candidate={keys:['session'],transfer_id:'transfer'};await visit(candidate);return [candidate];}}};
global.document={addEventListener:(type,fn)=>{listeners[type]=fn;}};
global.fetch=async()=>({ok:true,json:async()=>({status:'ok',messages:[{message_id:'old',sender_username_token:'bob',encrypted_envelope:'cipher'}]})});
vm.runInThisContext(fs.readFileSync(require('path').join(require('path').dirname(process.argv[1]),'private_message_availability.js'),'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[1],'utf8'));
const nodes=new Map(),card={dataset:{privateMessageId:'old'},querySelector(s){if(!nodes.has(s))nodes.set(s,{});return nodes.get(s);}};
const root={dataset:{mailbox:'conversation',counterpartUsernameToken:'bob'},querySelectorAll:()=>[card]};
(async()=>{
 window.ForumPrivateMessageReader.bindMailbox(root);
 await new Promise(r=>setTimeout(r,0));const before=card.dataset.readerState;
 ready=true;listeners['private-message-viewer-known']({});
 await new Promise(r=>setTimeout(r,0));
 process.stdout.write(JSON.stringify({before,after:card.dataset.readerState,lookups}));
})().catch(e=>{console.error(e);process.exit(1);});
NODE);
        assertSame('decryption-failed', $result['before']);
        assertSame('verified', $result['after']);
        assertSame(2, $result['lookups']);
    }

    public function testVerifiesOlderSha1EdDsaSignaturesThatOpenPgpJsRejects(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs'), vm = require('vm'), path = require('path');
global.crypto = require('crypto').webcrypto;
vm.runInThisContext(fs.readFileSync(process.argv[2], 'utf8'));
const fixtures = path.join(path.dirname(process.argv[1]), '../../tests/fixtures/openpgp_weak_hash_dm');
const fixture = (name) => fs.readFileSync(path.join(fixtures, name), 'utf8');
let flipLiteral = false;
const api = Object.assign({}, openpgp, { async decrypt(options) {
  const result = await openpgp.decrypt(options);
  if (flipLiteral && options.format === 'binary') { const data = new Uint8Array(result.data); data[0] ^= 1; return Object.assign({}, result, { data }); }
  return result;
} });
global.window = { crypto: global.crypto, localStorage: { getItem(key) { return key === 'forum_pki_private_key' ? fixture('secret-key.asc') : ''; } },
  __forumBrowserIdentity: { async ensureOpenPgpApi() { return api; } } };
global.document = { addEventListener() {}, querySelectorAll() { return []; } };
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  const read = (name, keys) => window.ForumPrivateMessageReader.decryptEnvelope({ encryptedEnvelope: fixture(name), senderPublicKeyArmors: keys });
  const other = await openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'other' }], format: 'armored' });
  const binary = await read('sha1-binary.asc', [fixture('public-key.asc')]);
  const text = await read('sha1-text.asc', [fixture('public-key.asc')]);
  const wrongKey = await read('sha1-binary.asc', [other.publicKey]);
  flipLiteral = true;
  const tampered = await read('sha1-binary.asc', [fixture('public-key.asc')]);
  process.stdout.write(JSON.stringify({ binary, text, wrongKey, tampered }));
})().catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE);

        foreach (['binary', 'text'] as $mode) {
            assertSame('verified', $result[$mode]['kind'], $mode);
            assertSame("Héllo from an older client.\nSecond line.\n", $result[$mode]['plaintext'], $mode);
            assertStringContains('SHA-1', $result[$mode]['note'], $mode);
        }
        assertSame('bad-signature', $result['wrongKey']['kind']);
        assertSame('unknown-key', $result['wrongKey']['reason']);
        assertSame('bad-signature', $result['tampered']['kind']);
        assertTrue(!isset($result['tampered']['plaintext']));
    }

    /** @return array<string, mixed> */
    private function runScript(string $script): array
    {
        $command = sprintf(
            'node -e %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/private_message_reader.js'),
            escapeshellarg(__DIR__ . '/../public/assets/openpgp.min.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testDecryptsBothCopiesAndRendersOnlyVerifiedPlaintext(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
global.crypto = require('crypto').webcrypto;
vm.runInThisContext(fs.readFileSync(process.argv[2], 'utf8'));
const saved = new Map();
global.window = {
  crypto: global.crypto,
  localStorage: { getItem(key) { return saved.get(key) || ''; }, setItem(key, value) { saved.set(key, value); } },
  __forumBrowserIdentity: { async ensureOpenPgpApi() { return openpgp; } }
};
global.document = { addEventListener() {}, querySelectorAll() { return []; } };
vm.runInThisContext(fs.readFileSync(require('path').join(require('path').dirname(process.argv[1]), 'private_message_availability.js'), 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  const generate = (name) => openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name }], format: 'armored' });
  const [alice, bob, mallory] = await Promise.all([generate('alice'), generate('bob'), generate('mallory')]);
  const alicePublic = await openpgp.readKey({ armoredKey: alice.publicKey });
  const bobPublic = await openpgp.readKey({ armoredKey: bob.publicKey });
  const bobPrivate = await openpgp.readPrivateKey({ armoredKey: bob.privateKey });
  const envelope = await openpgp.encrypt({
    message: await openpgp.createMessage({ text: 'verified private prose' }),
    encryptionKeys: [alicePublic, bobPublic],
    signingKeys: bobPrivate,
    format: 'armored'
  });
  const read = window.ForumPrivateMessageReader.decryptEnvelope;
  saved.set('forum_pki_private_key', alice.privateKey);
  const aliceCopy = await read({ encryptedEnvelope: envelope, senderPublicKeyArmors: [bob.publicKey] });
  saved.set('forum_pki_private_key', bob.privateKey);
  const bobCopy = await read({ encryptedEnvelope: envelope, senderPublicKeyArmors: [bob.publicKey] });
  saved.set('forum_pki_private_key', '');
  const unavailable = await read({ encryptedEnvelope: envelope, senderPublicKeyArmors: [bob.publicKey] });
  saved.set('forum_pki_private_key', mallory.privateKey);
  const undecryptable = await read({ encryptedEnvelope: envelope, senderPublicKeyArmors: [bob.publicKey] });
  saved.set('forum_pki_private_key', alice.privateKey);
  const tamperedEnvelope = envelope.replace(/\n\n([A-Za-z0-9+/])/, (_match, character) => '\n\n' + (character === 'A' ? 'B' : 'A'));
  const tampered = await read({ encryptedEnvelope: tamperedEnvelope, senderPublicKeyArmors: [bob.publicKey] });
  const badSignature = await read({ encryptedEnvelope: envelope, senderPublicKeyArmors: [mallory.publicKey] });
  const unsignedEnvelope = await openpgp.encrypt({ message: await openpgp.createMessage({ text: 'unsigned' }), encryptionKeys: [alicePublic], format: 'armored' });
  const unsigned = await read({ encryptedEnvelope: unsignedEnvelope, senderPublicKeyArmors: [bob.publicKey] });
  const bobDated = await openpgp.generateKey({ type: 'ecc', curve: 'ed25519', userIDs: [{ name: 'bob' }], date: new Date(Date.now() - 86400000), format: 'armored' });
  const futureEnvelope = await openpgp.encrypt({
    message: await openpgp.createMessage({ text: 'from tomorrow' }),
    encryptionKeys: [alicePublic],
    signingKeys: await openpgp.readPrivateKey({ armoredKey: bobDated.privateKey }),
    date: new Date(Date.now() + 3600000),
    format: 'armored'
  });
  const future = await read({ encryptedEnvelope: futureEnvelope, senderPublicKeyArmors: [bobDated.publicKey] });
  process.stdout.write(JSON.stringify({ aliceCopy, bobCopy, unavailable, undecryptable, tampered, badSignature, unsigned, future }));
})().catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        $result = $this->runScript($script);

        assertSame('verified', $result['aliceCopy']['kind']);
        assertSame('verified private prose', $result['aliceCopy']['plaintext']);
        assertSame('verified', $result['bobCopy']['kind']);
        assertSame('verified private prose', $result['bobCopy']['plaintext']);
        assertSame('unavailable', $result['unavailable']['kind']);
        assertSame('decryption-failed', $result['undecryptable']['kind']);
        assertSame('This encrypted message could not be decrypted.', $result['undecryptable']['message']);
        assertSame('decryption-failed', $result['tampered']['kind']);
        assertSame('bad-signature', $result['badSignature']['kind']);
        assertSame('bad-signature', $result['unsigned']['kind']);
        assertSame('unknown-key', $result['badSignature']['reason']);
        assertSame(true, str_contains($result['badSignature']['message'], 'not one of the sender’s approved keys'));
        assertSame('bad-signature', $result['future']['kind']);
        assertSame('clock', $result['future']['reason']);
        assertSame(true, str_contains($result['future']['message'], 'this device’s clock says it is'));
        assertSame(false, array_key_exists('plaintext', $result['future']));
        assertSame(false, array_key_exists('plaintext', $result['unavailable']));
        assertSame(false, array_key_exists('plaintext', $result['undecryptable']));
        assertSame(false, array_key_exists('plaintext', $result['tampered']));
        assertSame(false, array_key_exists('plaintext', $result['badSignature']));
    }

    public function testAutomaticallyReadsRenderedCardsWithoutPersistingPlaintext(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
let fetchCount = 0;
let storageWrites = 0;
let restored = false;
const verification = () => ({ hidden: true, textContent: '', className: '' });
const error = () => ({ hidden: true, textContent: '', className: '' });
const plaintext = () => ({ hidden: true, textContent: '', className: '' });
const cards = ['message-001', 'message-002', 'message-003'].map((id) => {
  const nodes = { verification: verification(), error: error(), plaintext: plaintext(), retry: { dataset: {}, addEventListener(name, callback) { this[name] = callback; } } };
  return {
    dataset: { privateMessageId: id },
    nodes,
    querySelector(selector) {
      if (selector.includes('verification')) return nodes.verification;
      if (selector.includes('reader-error')) return nodes.error;
      if (selector.includes('read-retry')) return nodes.retry;
      return nodes.plaintext;
    }
  };
});
const root = { dataset: { mailbox: 'inbox' }, querySelectorAll() { return cards; } };
global.fetch = async () => ({
  ok: true,
  async json() {
    fetchCount++;
    return { status: 'ok', messages: [
      { message_id: 'message-001', sender_username_token: 'bob', encrypted_envelope: 'one' },
      { message_id: 'message-002', sender_username_token: 'bob', encrypted_envelope: 'two' },
      { message_id: 'message-003', sender_username_token: 'bob', encrypted_envelope: 'three' }
    ] };
  }
});
global.window = {
  localStorage: { getItem() { return 'private key'; }, setItem() { storageWrites++; } },
  __forumBrowserIdentity: { async ensureOpenPgpApi() {
    return {
      async readKey() { return {}; },
      async readPrivateKey() { return {}; },
      async readMessage({ armoredMessage }) { return armoredMessage; },
      async decrypt({ message }) {
        return {
          data: 'plain ' + message,
          signatures: [{ verified: message === 'three' && !restored ? Promise.reject(new Error('bad signature')) : Promise.resolve() }]
        };
      }
    };
  }},
  ForumPrivateMessages: { async recipientKeys() { return ['bob public key']; } }
};
global.document = { addEventListener() {}, querySelectorAll() { return []; } };
vm.runInThisContext(fs.readFileSync(require('path').join(require('path').dirname(process.argv[1]), 'private_message_availability.js'), 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  window.ForumPrivateMessageReader.bindMailbox(root);
  await new Promise((resolve) => setTimeout(resolve, 0));
  const thirdBefore = JSON.parse(JSON.stringify(cards[2].nodes));
  restored = true;
  const retryOne = window.ForumPrivateMessageReader.readCard('inbox', cards[2], '');
  const retryTwo = window.ForumPrivateMessageReader.readCard('inbox', cards[2], '');
  const sameRequest = retryOne === retryTwo;
  await retryOne;
  await window.ForumPrivateMessageReader.readCard('inbox', cards[1], '', { message_id: 'message-002', sender_username_token: 'bob', encrypted_envelope: 'appended' });
  process.stdout.write(JSON.stringify({
    bound: root.dataset.privateMessageReaderBound,
    fetchCount,
    storageWrites,
    first: cards[0].nodes,
    second: cards[1].nodes,
    third: thirdBefore,
    recovered: cards[2].nodes,
    settled: root.dataset.privateMessageReaderSettled,
    sameRequest
  }));
})().catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        $result = $this->runScript($script);

        assertSame('1', $result['bound']);
        assertSame(1, $result['fetchCount']);
        assertSame(0, $result['storageWrites']);
        assertSame(false, $result['first']['verification']['hidden']);
        assertSame('✓', $result['first']['verification']['textContent']);
        assertSame('plain one', $result['first']['plaintext']['textContent']);
        assertSame(false, $result['second']['verification']['hidden']);
        assertSame('plain appended', $result['second']['plaintext']['textContent']);
        assertSame(true, $result['third']['verification']['hidden']);
        assertSame(true, $result['third']['plaintext']['hidden']);
        assertSame(false, $result['third']['error']['hidden']);
        assertSame('Couldn’t verify this message', $result['third']['error']['textContent']);
        assertSame('plain three', $result['recovered']['plaintext']['textContent']);
        assertSame(true, $result['recovered']['retry']['hidden']);
        assertSame(true, $result['sameRequest']);
        assertSame('1', $result['settled']);
    }
}
