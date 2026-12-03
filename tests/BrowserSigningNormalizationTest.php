<?php

declare(strict_types=1);

final class BrowserSigningNormalizationTest
{
    public function testComposeNormalizationPreservesSelection(): void
    {
        $result = $this->runScript(<<<'NODE'
global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = { addEventListener(){}, querySelector(){ return null; } };
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(process.argv[1], 'utf8');
vm.runInThisContext(source);
const normalizeComposeText = window.__forumComposeNormalization.normalizeComposeText;
const unicodeAuthoredTextEnabled = false;
const emojiAuthoredTextEnabled = false;
const start = source.indexOf('    function normalizeComposeField(');
const end = source.indexOf('    function fieldLabel(', start);
eval(source.slice(start, end));
function check(text, start, end, expected, expectedStart, expectedEnd, options) {
  let value = text;
  const field = {
    name: 'body', selectionStart: start, selectionEnd: end, selectionDirection: 'backward',
    get value(){ return value; },
    set value(text){ value = text; this.selectionStart = this.selectionEnd = text.length; },
    setSelectionRange(start, end, direction){
      this.selectionStart = start; this.selectionEnd = end; this.selectionDirection = direction;
    }
  };
  normalizeComposeField(field, options);
  assert.equal(field.value, expected);
  assert.equal(field.selectionStart, expectedStart);
  assert.equal(field.selectionEnd, expectedEnd);
  assert.equal(field.selectionDirection, 'backward');
}
check('hello “world', 7, 7, 'hello "world', 7, 7);
check('a…selected—tail', 2, 10, 'a...selected-tail', 4, 12);
check('a☃selected tail', 2, 10, 'aselected tail', 1, 9, { removeUnsupported: true });
check('plain draft', 3, 6, 'plain draft', 3, 6);
process.stdout.write(JSON.stringify({ ok: true }));
NODE);
        assertSame(true, $result['ok']);
    }

    public function testNameRetryPersistsSignedRequestAndProtectsIdentity(): void
    {
        $result = $this->runScript(<<<'NODE'
const fs = require('fs'), assert = require('node:assert/strict');
const source = fs.readFileSync(process.argv[1], 'utf8');
const data = new Map();
global.localStorage = { getItem: k => data.get(k) || null, setItem: (k,v) => data.set(k,v), removeItem: k => data.delete(k) };
global.window = { dispatchEvent(){} };
let identity = 'key-a', prepares = 0, finalizes = 0, lost = true, switchKey = false;
const storageKeys = { username: 'username' };
async function ensureActionIdentity() {}
function currentAuthorIdentityId() { return identity; }
async function signCanonicalRecord() { return 'signature'; }
global.fetch = async (url, options) => {
  const values = new URLSearchParams(options.body);
  if (url.includes('prepare_profile_name')) {
    prepares++;
    return { ok: true, json: async () => ({ status:'ok', prepare_token:'token', record_path:'record', canonical_record:'signed bytes' }) };
  }
  finalizes++;
  assert.equal(values.get('canonical_record'), 'signed bytes');
  assert.ok(data.get('forum_pending_profile_name:key-a'));
  if (lost) { lost = false; throw Error('lost response'); }
  if (switchKey) identity = 'key-b';
  return { ok:true, json:async () => ({ status:'ok', username:'saved-name' }) };
};
eval(source.slice(source.indexOf('  function normalizeUsername('), source.indexOf('  function currentAuthorIdentityId(')));
eval(source.slice(source.indexOf('  function normalizeProfileName('), source.indexOf('  // A failed key creation')));
(async () => {
  assert.equal(normalizeProfileName(' Alice Smith '), 'alice-smith');
  await assert.rejects(saveRegisteredName(''), /Enter a username/);
  await assert.rejects(saveRegisteredName('!!!'), /Enter a username/);
  await assert.rejects(saveRegisteredName('saved-name'), /lost response/);
  assert.equal(await saveRegisteredName('changed-draft'), 'saved-name');
  assert.equal(prepares, 1); assert.equal(finalizes, 2);
  assert.equal(data.get('username'), 'saved-name');
  assert.equal(data.has('forum_pending_profile_name:key-a'), false);
  switchKey = true;
  await assert.rejects(saveRegisteredName('other'), /identity changed/);
  assert.equal(data.get('username'), 'saved-name');
  assert.ok(data.get('forum_pending_profile_name:key-a'));
  process.stdout.write(JSON.stringify({ ok:true }));
})().catch(e => { console.error(e); process.exit(1); });
NODE);
        assertSame(true, $result['ok']);
    }

    /**
     * @return array<string, mixed>
     */
    private function runScript(string $script): array
    {
        return $this->runNodeScript($script, __DIR__ . '/../public/assets/browser_signing.js');
    }

    /**
     * @return array<string, mixed>
     */
    private function runHelper(string $text, bool $removeUnsupported = false): array
    {
        $script = <<<'NODE'
global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const helper = window.__forumComposeNormalization.normalizeComposeAscii;
process.stdout.write(JSON.stringify(helper(process.argv[2], { removeUnsupported: process.argv[3] === '1' })));
NODE;

        $command = sprintf(
            'node -e %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/browser_signing.js'),
            escapeshellarg($text),
            escapeshellarg($removeUnsupported ? '1' : '0'),
        );

        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper execution failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function runTextHelper(
        string $text,
        bool $allowUnicodeAuthoredText,
        bool $removeUnsupported = false,
        bool $allowEmojiAuthoredText = false,
    ): array
    {
        $script = <<<'NODE'
global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const helper = window.__forumComposeNormalization.normalizeComposeText;
process.stdout.write(JSON.stringify(helper(process.argv[2], {
  allowUnicodeAuthoredText: process.argv[3] === '1',
  removeUnsupported: process.argv[4] === '1',
  allowEmojiAuthoredText: process.argv[5] === '1'
})));
NODE;

        $command = sprintf(
            'node -e %s %s %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/browser_signing.js'),
            escapeshellarg($text),
            escapeshellarg($allowUnicodeAuthoredText ? '1' : '0'),
            escapeshellarg($removeUnsupported ? '1' : '0'),
            escapeshellarg($allowEmojiAuthoredText ? '1' : '0'),
        );

        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper execution failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function runThreadReactionScript(string $script): array
    {
        return $this->runNodeScript($script, __DIR__ . '/../public/assets/thread_reactions.js');
    }

    /**
     * @return array<string, mixed>
     */
    private function runNodeScript(string $script, string $assetPath): array
    {
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg($assetPath),
        );

        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper execution failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    private function runCleanQuote(string $text): array
    {
        $script = <<<'NODE'
global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
process.stdout.write(JSON.stringify(window.__forumComposeNormalization.cleanQuoteText(process.argv[2])));
NODE;

        $command = sprintf(
            'node -e %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/browser_signing.js'),
            escapeshellarg($text),
        );
        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Node helper execution failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testCleanQuoteTextStripsIrssiTimestampsAndTidiesNicks(): void
    {
        $input = "02:20:51 < DigDug> I just had a funny realization...\n"
            . "02:20:58 < DigDug> I'm working on a prompting system\n"
            . "02:21:07 < DigDug> But my installation instructions were written for a human audience lol\n";
        $result = $this->runCleanQuote($input);

        assertSame(
            "<DigDug> I just had a funny realization...\n<DigDug> I'm working on a prompting system\n<DigDug> But my installation instructions were written for a human audience lol",
            $result['text']
        );
        assertSame(true, $result['changed']);
    }

    public function testCleanQuoteTextHandlesBracketedTimestampsActionsAndOpPrefixes(): void
    {
        $input = "[12:01:02] <@alice> hi\r\n(12:01) <bob> yo  \n  12:02:00  * carol waves\n[1:05 PM] <dave> late";
        $result = $this->runCleanQuote($input);

        assertSame("<@alice> hi\n<bob> yo\n* carol waves\n<dave> late", $result['text']);
    }

    public function testCleanQuoteTextLeavesProseTimesAndCleanQuotesAlone(): void
    {
        $prose = "<alice> let's meet\n12:30 is when the bus leaves";
        $result = $this->runCleanQuote($prose);

        assertSame($prose, $result['text']);
        assertSame(false, $result['changed']);
    }

    public function testNormalizeComposeAsciiRewritesCommonPunctuation(): void
    {
        $result = $this->runHelper('“hello”… — test');

        assertSame('"hello"... - test', $result['text']);
        assertSame(true, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testApprovalSigningPreparesSignsAndFinalizesCanonicalApproval(): void
    {
        $script = <<<'NODE'
const state = {
  store: {
    forum_pki_fingerprint: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_published_fingerprint: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
  },
  fetches: []
};
global.window = {
  confirm(){ return true; },
  openpgp: {
    async readKey(){ return { getFingerprint(){ return 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'; } }; },
    async readPrivateKey(){ return { getFingerprint(){ return 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'; } }; },
    async createMessage(input){ return input; },
    async sign(){ return 'approval-signature'; }
  }
};
global.localStorage = {
  getItem(key){ return state.store[key] || ''; },
  setItem(key, value){ state.store[key] = String(value); },
  removeItem(key){ delete state.store[key]; }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetches.push({ url, body: options.body });
  const payload = url === '/api/prepare_approval'
    ? {
      status: 'ok',
      approval_review: { label: 'Grant this key access as Bob', consequence: 'Bob already has 2 approved keys. This key will be able to act as Bob.', target_identity_id: 'openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb' },
      prepare_token: 'approval-token',
      post_id: 'reply-approval',
      thread_id: 'thread-target',
      record_path: 'records/posts/2026/01/01/reply-approval.txt',
      canonical_record: 'Post-ID: reply-approval\nAuthor-Identity-ID: openpgp:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\n\nApprove-Identity-ID: openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb\n'
    }
    : { status: 'ok', post_id: 'reply-approval', signature_path: 'records/posts/2026/01/01/reply-approval.txt.asc' };
  return { text: async () => JSON.stringify(payload), headers: { get(){ return ''; } } };
};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
window.ForumBrowserSigning.submitSignedApproval('openpgp-target').then((result) => {
  process.stdout.write(JSON.stringify({ result, fetches: state.fetches }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['result']['ok']);
        assertStringContains('/api/set_identity_hint?', $result['fetches'][0]['url']);
        assertSame('/api/prepare_approval', $result['fetches'][1]['url']);
        assertStringContains('profile_slug=openpgp-target', $result['fetches'][1]['body']);
        assertSame('/api/create_prepared_approval', $result['fetches'][2]['url']);
        assertStringContains('author_identity_id=openpgp%3Aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $result['fetches'][2]['body']);
        assertStringContains('detached_signature=approval-signature', $result['fetches'][2]['body']);
    }

    public function testPrivateAccessConfirmPreparesSignsSubmitsAndRetriesTheSameRequest(): void
    {
        $script = <<<'NODE'
const state = {
  store: {
    forum_pki_fingerprint: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private'
  },
  fetches: [],
  confirmReplies: [{ status: 'error', error: 'Repository is busy.' }, { status: 'ok', has_access: true, reason: 'confirmed' }]
};
global.window = {
  openpgp: {
    async readKey(){ return { getFingerprint(){ return 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'; } }; },
    async readPrivateKey(){ return { getFingerprint(){ return 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'; } }; },
    async createMessage(input){ return input; },
    async sign(){ return 'confirm-signature'; }
  }
};
global.localStorage = {
  getItem(key){ return state.store[key] || ''; },
  setItem(key, value){ state.store[key] = String(value); },
  removeItem(key){ delete state.store[key]; }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetches.push({ url, body: options.body });
  const payload = url === '/api/prepare_private_access_confirmation'
    ? { status: 'ok', prepare_token: 'confirm-token', canonical_record: 'Version: 1\nTarget-Identity-ID: openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb\n\n' }
    : state.confirmReplies.shift();
  return { text: async () => JSON.stringify(payload), headers: { get(name){ return name === 'Server-Timing' ? 'commit;dur=12.5' : ''; } } };
};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  const signing = window.ForumBrowserSigning;
  const failed = await signing.submitSignedPrivateAccessConfirmation('openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');
  const retried = await signing.submitSignedPrivateAccessConfirmation('openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', { signed: failed.signed });
  process.stdout.write(JSON.stringify({ failed, retried, fetches: state.fetches }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/prepare_private_access_confirmation', $result['fetches'][0]['url']);
        assertStringContains('actor_identity_id=openpgp%3Aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $result['fetches'][0]['body']);
        assertStringContains('target_identity_id=openpgp%3Abbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', $result['fetches'][0]['body']);
        assertSame('/api/confirm_private_access', $result['fetches'][1]['url']);
        assertStringContains('prepare_token=confirm-token', $result['fetches'][1]['body']);
        assertStringContains('detached_signature=confirm-signature', $result['fetches'][1]['body']);
        assertSame(false, $result['failed']['ok']);
        assertSame('Repository is busy.', $result['failed']['error']);
        // Retry repeats the same signed request without preparing again.
        assertSame(3, count($result['fetches']));
        assertSame('/api/confirm_private_access', $result['fetches'][2]['url']);
        assertSame($result['fetches'][1]['body'], $result['fetches'][2]['body']);
        assertSame(true, $result['retried']['ok']);
        assertSame(true, $result['retried']['hasAccess']);
        assertSame(12.5, $result['retried']['serverTiming']['commit'] ?? null);
    }

    public function testNormalizeComposeAsciiTransliteratesApprovedLatinDiacritics(): void
    {
        $result = $this->runHelper('Café déjà vu. François ate smörgåsbord.');

        assertSame('Cafe deja vu. Francois ate smorgasbord.', $result['text']);
        assertSame(true, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeAsciiTransliteratesUppercaseAndLigatures(): void
    {
        $result = $this->runHelper('Æsir and Œuvre in STRAẞE ŁÓDŹ');

        assertSame('AEsir and OEuvre in STRASSE LODZ', $result['text']);
        assertSame(true, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeAsciiKeepsUnsupportedNonLatinCharactersVisible(): void
    {
        $result = $this->runHelper('Café Привет');

        assertSame('Cafe Привет', $result['text']);
        assertSame(true, $result['hadCorrections']);
        assertSame(6, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeTextPreservesReadableUnicodeWhenEnabled(): void
    {
        $result = $this->runTextHelper('Café Привет', true);

        assertSame('Café Привет', $result['text']);
        assertSame(false, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeTextTurnsPastedTabsAndTypographicSpacesIntoSpaces(): void
    {
        foreach ([true, false] as $unicode) {
            $result = $this->runTextHelper("Feature\tPriority\nRead\u{2009}it\u{202F}now\u{3000}ok", $unicode);

            assertSame("Feature    Priority\nRead it now ok", $result['text']);
            assertSame(true, $result['hadCorrections']);
            assertSame(0, $result['unsupportedCount']);
        }
    }

    public function testNormalizeComposeTextStillRejectsUnsafeUnicodeWhenEnabled(): void
    {
        $result = $this->runTextHelper("Привет 🙂\u{200B}\u{202E}\u{E000}", true, true);

        assertSame('Привет ', $result['text']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(4, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeTextPreservesEmojiWhenEnabled(): void
    {
        $result = $this->runTextHelper('Привет 🙂', true, false, true);

        assertSame('Привет 🙂', $result['text']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeTextStillRejectsStandaloneEmojiJoinersWhenEmojiIsEnabled(): void
    {
        $result = $this->runTextHelper("hello\u{200D}world 🙂", true, true, true);

        assertSame('helloworld 🙂', $result['text']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(1, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeTextRequiresUnicodeForEmoji(): void
    {
        $result = $this->runTextHelper('Привет 🙂', false, true, true);

        assertSame(' ', $result['text']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(7, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeAsciiReportsUnsupportedCharacters(): void
    {
        $result = $this->runHelper('emoji 🙂 test');

        assertSame('emoji 🙂 test', $result['text']);
        assertSame(false, $result['hadCorrections']);
        assertSame(1, $result['unsupportedCount']);
        assertSame(0, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeAsciiCanRemoveUnsupportedCharacters(): void
    {
        $result = $this->runHelper('emoji 🙂 test', true);

        assertSame('emoji  test', $result['text']);
        assertSame(false, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(1, $result['removedUnsupportedCount']);
    }

    public function testNormalizeComposeAsciiCanCombinePunctuationTransliterationAndRemoval(): void
    {
        $result = $this->runHelper('“Café”… Привет', true);

        assertSame('"Cafe"... ', $result['text']);
        assertSame(true, $result['hadCorrections']);
        assertSame(0, $result['unsupportedCount']);
        assertSame(6, $result['removedUnsupportedCount']);
    }

    public function testIdentityBootstrapFailureClassificationPreservesTechnicalDetailsBehindFriendlyMessage(): void
    {
        $script = <<<'NODE'
global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const helper = window.__forumBrowserIdentity.classifyIdentityBootstrapFailure;
process.stdout.write(JSON.stringify(helper('Unable to commit canonical write: fatal: not a git repository')));
NODE;

        $result = $this->runScript($script);

        assertSame(
            'This forum could not save your browser identity automatically. Open /account/key/ to finish manually.',
            $result['friendlyMessage']
        );
        assertSame(
            'Unable to commit canonical write: fatal: not a git repository',
            $result['technicalDetails']
        );
    }

    public function testInsecureOpenPgpLoaderFailureReportsAnonymousAndHttpsOptions(): void
    {
        $script = <<<'NODE'
let promptCount = 0;
global.window = {
  isSecureContext: false,
  prompt() { promptCount += 1; return 'guest'; },
  confirm() { return true; }
};
const rejectedLoader = Promise.reject(new Error('legacy bundle unavailable'));
rejectedLoader.catch(() => {});
global.window.__forumOpenPgpLoader = {
  selectedVersion: 'v5',
  selectedPath: '/assets/openpgp.v5.11.3.min.js',
  ready: rejectedLoader
};
global.localStorage = {
  getItem(){ return ''; },
  setItem(){},
  removeItem(){}
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const root = { querySelector(){ return null; } };
const statusNode = { dataset: {}, textContent: '', querySelector(){ return null; } };

window.__forumBrowserIdentity.ensureReadyIdentity(root, statusNode).then(() => {
  process.stderr.write('expected failure');
  process.exit(1);
}).catch((error) => {
  const status = window.__forumBrowserIdentity.statusFromError(error, 'fallback');
  process.stdout.write(JSON.stringify({ ...status, promptCount }));
});
NODE;

        $result = $this->runScript($script);

        assertSame(
            'Browser OpenPGP is unavailable on this HTTP page. You can post anonymously or switch to HTTPS for browser identity.',
            $result['message']
        );
        assertStringContains('/assets/openpgp.v5.11.3.min.js', $result['technicalDetails']);
        assertStringContains('legacy bundle unavailable', $result['technicalDetails']);
        assertSame(0, $result['promptCount']);
    }

    public function testConcurrentIdentityPreparationGeneratesOnceWithoutPrompting(): void
    {
        $script = <<<'NODE'
const storage = {};
let promptCount = 0;
let keyGenerationCount = 0;
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
global.window = {
  prompt() { promptCount += 1; return 'guest'; },
  confirm() { return true; },
  openpgp: {
    async generateKey() {
      keyGenerationCount += 1;
      return { publicKey: 'public-key', privateKey: 'private-key' };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  }
};
global.window.__forumOpenPgpLoader = { load: async () => global.window.openpgp };
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.fetch = async () => ({ ok: true, text: async () => '' });
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const root = { querySelector(){ return null; } };
Promise.all([
  window.__forumBrowserIdentity.ensureReadyIdentity(root, null, { verifyPublishedIdentity: false }),
  window.__forumBrowserIdentity.ensureReadyIdentity(root, null, { verifyPublishedIdentity: false })
]).then(() => {
  process.stdout.write(JSON.stringify({ promptCount, keyGenerationCount, username: storage.forum_pki_username }));
}).catch((error) => {
  process.stderr.write(error && error.stack ? error.stack : String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(0, $result['promptCount']);
        assertSame(1, $result['keyGenerationCount']);
        assertSame('guest', $result['username']);
    }

    public function testTemporaryInvitationIdentityNeedsNoUsernamePrompt(): void
    {
        $script = <<<'NODE'
const storage = {};
let promptCount = 0;
let keyGenerationCount = 0;
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
global.window = {
  prompt() { promptCount += 1; return 'guest'; },
  confirm() { return true; },
  openpgp: {
    async generateKey() {
      keyGenerationCount += 1;
      return { publicKey: 'public-key', privateKey: 'private-key' };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  }
};
global.window.__forumOpenPgpLoader = { load: async () => global.window.openpgp };
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.fetch = async () => ({ ok: true, text: async () => '' });
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
const fs = require('fs');
const vm = require('vm');
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const root = { querySelector(){ return null; } };
Promise.all([
  window.__forumBrowserIdentity.ensureReadyIdentity(root, null, { verifyPublishedIdentity: false, temporaryName: "invited-reader" }),
  window.__forumBrowserIdentity.ensureReadyIdentity(root, null, { verifyPublishedIdentity: false, temporaryName: "invited-reader" })
]).then(() => {
  process.stdout.write(JSON.stringify({ promptCount, keyGenerationCount, username: storage.forum_pki_username }));
}).catch((error) => {
  process.stderr.write(error && error.stack ? error.stack : String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(0, $result['promptCount']);
        assertSame(1, $result['keyGenerationCount']);
        assertSame('invited-reader', $result['username']);
    }

    public function testAccountClearIdentityButtonClearsSavedBrowserIdentity(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'forum-user',
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture\n-----END PGP PRIVATE KEY BLOCK-----',
    forum_pki_fingerprint: '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954',
    forum_pki_published_fingerprint: '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954',
    forum_pki_compose_prompt_cancelled: '1'
  },
  removeCalls: [],
  fetches: [],
  domContentLoaded: null,
  clearIdentityClickHandler: null
};

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    href: '',
    hidden: false,
    dataset: {},
    style: {},
    setAttribute() {},
    addEventListener() {},
    appendChild() {},
    remove() {},
    querySelector() { return null; }
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = Object.assign(makeElement('Ready.'), {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
});
const usernameField = makeElement('');
const publicKeyField = makeElement('');
const publicKeyViewer = makeElement('');
const privateKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const undoLink = makeElement('');
const clearIdentityButton = {
  addEventListener(type, handler) {
    if (type === 'click') {
      state.clearIdentityClickHandler = handler;
    }
  }
};

const root = {
  dataset: { profileLinkAuthorized: '0' },
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return null;
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return clearIdentityButton;
    if (selector === '[data-action="undo-clear-browser-key"]') return undoLink;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) { state.localStore[key] = String(value); },
    removeItem(key) {
      state.removeCalls.push(key);
      delete state.localStore[key];
    }
  }
};
global.localStorage = global.window.localStorage;
global.document = {
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.fetch = async function (url, options) {
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET' });
  return { ok: true, status: 200, text: async () => 'identity_hint=guest\n' };
};

vm.runInThisContext(source);
state.domContentLoaded();
const profileLinkHiddenBeforeClear = profileLinkWrap.hidden;

Promise.resolve(state.clearIdentityClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    removeCalls: state.removeCalls,
    remainingKeys: Object.keys(state.localStore).sort(),
    fetches: state.fetches,
    username: usernameField.textContent,
    identityId: identityIdField.textContent,
    publicKeyViewer: publicKeyViewer.textContent,
    privateKeyViewer: privateKeyViewer.textContent,
    publicKeyField: publicKeyField.value,
    profileLinkHiddenBeforeClear,
    status: statusMessage.textContent
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        // The key leaves the keychain (empty, so deleted) and the active slot. The only thing left is
        // the five-minute Undo record (forum_pki_removed).
        assertSame([
            'forum_pki_keychain',
            'forum_pki_username',
            'forum_pki_public_key',
            'forum_pki_private_key',
            'forum_pki_fingerprint',
            'forum_pki_published_fingerprint',
            'forum_pki_compose_prompt_cancelled',
        ], $result['removeCalls']);
        assertSame(['forum_pki_removed'], $result['remainingKeys']);
        assertSame('/api/clear_identity', $result['fetches'][1]['url']);
        assertSame('POST', $result['fetches'][1]['method']);
        assertSame('guest', $result['username']);
        assertSame('none', $result['identityId']);
        assertSame('No browser public key saved yet.', $result['publicKeyViewer']);
        assertSame('No browser private key saved yet.', $result['privateKeyViewer']);
        assertSame('', $result['publicKeyField']);
        assertSame(true, $result['profileLinkHiddenBeforeClear']);
        assertSame('Cleared the saved browser keypair from local storage.', $result['status']);
    }

    public function testReadyIdentityRepublishesWhenStoredPublishedFingerprintIsUnknownToServer(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'forum-user',
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture\n-----END PGP PRIVATE KEY BLOCK-----',
    forum_pki_fingerprint: '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954',
    forum_pki_published_fingerprint: '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954'
  },
  fetches: [],
  localSetCalls: []
};

global.window = {
  openpgp: {
    async readKey() {
      return { getFingerprint() { return '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954'; } };
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) {
    state.localSetCalls.push([key, String(value)]);
    state.localStore[key] = String(value);
  },
  removeItem(key) { delete state.localStore[key]; }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
global.fetch = async function (url, options) {
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET' });
  if (String(url).indexOf('/api/get_profile?') === 0) {
    return { ok: false, status: 404, text: async () => 'profile not found\n' };
  }
  if (String(url) === '/api/link_identity') {
    return { ok: true, status: 200, text: async () => 'status=ok\nidentity_id=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
const root = { querySelector(){ return null; } };
const statusNode = { dataset: {}, textContent: '', querySelector(){ return null; } };

window.__forumBrowserIdentity.ensureReadyIdentity(root, statusNode).then(() => {
  process.stdout.write(JSON.stringify({
    fetches: state.fetches,
    localSetCalls: state.localSetCalls,
    status: statusNode.textContent
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['fetches'][0]['url']);
        assertSame('/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['fetches'][1]['url']);
        assertSame('/api/prepare_identity', $result['fetches'][2]['url']);
        assertSame('/api/link_identity', $result['fetches'][3]['url']);
        assertStringContains('/api/set_identity_hint?identity_hint=openpgp%3A0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['fetches'][4]['url']);
        // The keychain (forum_pki_keychain) also records the key on load; the first identity write is the published fingerprint.
        $identityWrites = array_values(array_filter($result['localSetCalls'], static fn (array $call): bool => $call[0] !== 'forum_pki_keychain'));
        assertSame(['forum_pki_published_fingerprint', '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954'], $identityWrites[0]);
        assertSame('Finishing browser identity setup...', $result['status']);
    }

    public function testAccountSetupPublishesGeneratedKeyOnPublicSites(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const generatedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----';
const generatedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture-key\n-----END PGP PRIVATE KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_published_fingerprint: 'OLDPUBLISHED'
  },
  localSetCalls: [],
  localRemoveCalls: [],
  fetches: [],
  domContentLoaded: null,
  generateClickHandler: null,
  generatedUsername: '',
  generatedKeyDate: null
};

Date.now = () => 200000;

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const generateButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.generateClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return generateButton;
    if (selector === '[data-role="account-name-input"]') return Object.assign(makeElement(''), { value: 'forum-user' });
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return null;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async generateKey(options) {
      state.generatedUsername = options.userIDs[0].name;
      state.generatedKeyDate = options.date.getTime();
      return { publicKey: generatedPublicKey, privateKey: generatedPrivateKey };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) {
      state.localSetCalls.push([key, String(value)]);
      state.localStore[key] = String(value);
    },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url) === '/api/link_identity') {
    return { ok: true, status: 200, text: async () => 'status=ok\nidentity_id=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.generateClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    generatedUsername: state.generatedUsername,
    generatedKeyDate: state.generatedKeyDate,
    fetches: state.fetches,
    localSetCalls: state.localSetCalls,
    localRemoveCalls: state.localRemoveCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    publicKeyField: publicKeyField.value,
    status: statusMessage.textContent,
    buttonDisabled: generateButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('forum-user', $result['generatedUsername']);
        assertSame(140000, $result['generatedKeyDate']);
        // Continue is deliberate setup: the key registers at once, not on the first post.
        assertSame(['/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', '/api/prepare_identity', '/api/link_identity', '/api/set_identity_hint?identity_hint=openpgp%3A0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'], array_column($result['fetches'], 'url'));
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----", $result['publicKeyField']);
        assertSame('Browser keypair ready for forum-user. Public key linked.', $result['status']);
        assertSame(false, $result['buttonDisabled']);
    }

    public function testAccountSetupRidesOutLostFirstResponseWithoutShowingAnError(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const generatedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----';
const generatedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture-key\n-----END PGP PRIVATE KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_published_fingerprint: 'OLDPUBLISHED'
  },
  localSetCalls: [],
  localRemoveCalls: [],
  fetches: [],
  domContentLoaded: null,
  generateClickHandler: null,
  generatedUsername: '',
  generatedKeyDate: null,
  prepareCalls: 0,
  statuses: [],
  waits: []
};

Date.now = () => 200000;

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const generateButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.generateClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return generateButton;
    if (selector === '[data-role="account-name-input"]') return Object.assign(makeElement(''), { value: 'forum-user' });
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return null;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async generateKey(options) {
      state.generatedUsername = options.userIDs[0].name;
      state.generatedKeyDate = options.date.getTime();
      return { publicKey: generatedPublicKey, privateKey: generatedPrivateKey };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    },
    async readPrivateKey() { return { getFingerprint() { return fingerprint; } }; },
    async createMessage(input) { return input; },
    async sign() { return 'detached-signature'; }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) {
      state.localSetCalls.push([key, String(value)]);
      state.localStore[key] = String(value);
    },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.setTimeout = (callback, milliseconds) => { state.waits.push(milliseconds); Promise.resolve().then(callback); return 0; };
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  state.statuses.push(statusMessage.textContent);
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url).indexOf('/api/get_profile?') === 0) {
    // The read model has not caught up, so only prepare's file check knows the key.
    return { ok: false, status: 404, text: async () => '' };
  }
  if (String(url) === '/api/prepare_identity') {
    state.prepareCalls += 1;
    if (state.prepareCalls === 2) {
      // The busy server holds the write lock a little longer.
      return { ok: false, status: 400, text: async () => JSON.stringify({ status: 'error', error: 'Timed out waiting for execution lock: /state/forum.lock' }) };
    }
    if (state.prepareCalls >= 3) {
      return { ok: false, status: 400, text: async () => JSON.stringify({ status: 'error', error: 'Identity already exists for this fingerprint.' }) };
    }
    return { ok: true, status: 200, text: async () => JSON.stringify({ status: 'ok', prepare_token: 'token', canonical_record: 'record' }) };
  }
  if (String(url) === '/api/create_identity') {
    // The write committed, but the response was lost to a gateway timeout.
    return { ok: false, status: 504, text: async () => '<html><body>Gateway Timeout</body></html>' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.generateClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    generatedUsername: state.generatedUsername,
    generatedKeyDate: state.generatedKeyDate,
    fetches: state.fetches,
    localSetCalls: state.localSetCalls,
    localRemoveCalls: state.localRemoveCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    prepareCalls: state.prepareCalls,
    statuses: state.statuses,
    waits: state.waits,
    publicKeyField: publicKeyField.value,
    status: statusMessage.textContent,
    buttonDisabled: generateButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        // Attempt 1 commits but loses its response; attempt 2 waits on a busy lock;
        // attempt 3 finds the committed key. The person never sees an error.
        assertSame(3, $result['prepareCalls']);
        assertSame([1000, 2000], $result['waits']);
        assertSame(1, count(array_filter($result['fetches'], static fn (array $fetch): bool => $fetch['url'] === '/api/create_identity')));
        foreach ($result['statuses'] as $status) {
            assertSame(false, str_contains($status, "Couldn't publish"));
        }
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
        assertSame('Browser keypair ready for forum-user. Public key linked.', $result['status']);
        assertSame(false, $result['buttonDisabled']);
    }

    public function testAccountSetupReportsFinalRefusalWithoutRetrying(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const generatedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----';
const generatedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture-key\n-----END PGP PRIVATE KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_published_fingerprint: 'OLDPUBLISHED'
  },
  localSetCalls: [],
  localRemoveCalls: [],
  fetches: [],
  domContentLoaded: null,
  generateClickHandler: null,
  generatedUsername: '',
  generatedKeyDate: null,
  waits: []
};

Date.now = () => 200000;

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const generateButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.generateClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return generateButton;
    if (selector === '[data-role="account-name-input"]') return Object.assign(makeElement(''), { value: 'forum-user' });
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return null;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async generateKey(options) {
      state.generatedUsername = options.userIDs[0].name;
      state.generatedKeyDate = options.date.getTime();
      return { publicKey: generatedPublicKey, privateKey: generatedPrivateKey };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) {
      state.localSetCalls.push([key, String(value)]);
      state.localStore[key] = String(value);
    },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.setTimeout = (callback, milliseconds) => { state.waits.push(milliseconds); Promise.resolve().then(callback); return 0; };
global.fetch = async function (url, options) {
  state.fetches.push({ url: String(url) });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url).indexOf('/api/get_profile?') === 0) {
    return { ok: false, status: 404, text: async () => '' };
  }
  if (String(url) === '/api/prepare_identity') {
    return { ok: false, status: 400, text: async () => JSON.stringify({ status: 'error', error: 'This key is retired. Use another approved key or ask an operator to approve a replacement.' }) };
  }
  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.generateClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    generatedUsername: state.generatedUsername,
    generatedKeyDate: state.generatedKeyDate,
    fetches: state.fetches,
    localSetCalls: state.localSetCalls,
    localRemoveCalls: state.localRemoveCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    waits: state.waits,
    publicKeyField: publicKeyField.value,
    status: statusMessage.textContent,
    buttonDisabled: generateButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame([], $result['waits']);
        assertSame(1, count(array_filter($result['fetches'], static fn (array $fetch): bool => $fetch['url'] === '/api/prepare_identity')));
        assertSame('', $result['publishedFingerprint']);
        assertSame("Couldn't publish your key.", $result['status']);
    }

    public function testAccountSetupPublishesGeneratedKeyOnMembersOnlySites(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const generatedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----';
const generatedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture-key\n-----END PGP PRIVATE KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_published_fingerprint: 'OLDPUBLISHED'
  },
  localSetCalls: [],
  localRemoveCalls: [],
  fetches: [],
  domContentLoaded: null,
  generateClickHandler: null,
  generatedUsername: '',
  generatedKeyDate: null
};

Date.now = () => 200000;

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const generateButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.generateClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return generateButton;
    if (selector === '[data-role="account-name-input"]') return Object.assign(makeElement(''), { value: 'forum-user' });
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return null;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async generateKey(options) {
      state.generatedUsername = options.userIDs[0].name;
      state.generatedKeyDate = options.date.getTime();
      return { publicKey: generatedPublicKey, privateKey: generatedPrivateKey };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) {
      state.localSetCalls.push([key, String(value)]);
      state.localStore[key] = String(value);
    },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url) === '/api/link_identity') {
    return { ok: true, status: 200, text: async () => 'status=ok\nidentity_id=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.generateClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    generatedUsername: state.generatedUsername,
    generatedKeyDate: state.generatedKeyDate,
    fetches: state.fetches,
    localSetCalls: state.localSetCalls,
    localRemoveCalls: state.localRemoveCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    publicKeyField: publicKeyField.value,
    status: statusMessage.textContent,
    buttonDisabled: generateButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('forum-user', $result['generatedUsername']);
        assertSame(['/api/prepare_identity', '/api/link_identity', '/api/set_identity_hint?identity_hint=openpgp%3A0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'], array_column($result['fetches'], 'url'));
        assertStringContains('public_key=', $result['fetches'][1]['body']);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
        assertSame('Browser keypair ready for forum-user. Public key linked.', $result['status']);
        assertSame(false, $result['buttonDisabled']);
    }

    public function testPrivateKeyImportHelpersDeriveAndSaveIdentityLocally(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const privateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate fixture\n-----END PGP PRIVATE KEY BLOCK-----';
const publicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----';
const state = {
  localStore: {
    forum_pki_published_fingerprint: 'OLDPUBLISHED',
    forum_pki_compose_prompt_cancelled: '1'
  },
  setCalls: [],
  removeCalls: [],
  readPrivateKeyInput: ''
};

global.window = {
  openpgp: {
    async readPrivateKey(options) {
      state.readPrivateKeyInput = options.armoredKey;
      return {
        getFingerprint() { return '0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'; },
        getUserIDs() { return ['forum-user <forum@example.test>']; },
        isDecrypted() { return true; },
        toPublic() {
          return {
            async armor() { return publicKey; }
          };
        }
      };
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) {
    state.setCalls.push([key, String(value)]);
    state.localStore[key] = String(value);
  },
  removeItem(key) {
    state.removeCalls.push(key);
    delete state.localStore[key];
  }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);

window.__forumBrowserIdentity.deriveIdentityFromPrivateKey(privateKey).then((identity) => {
  window.__forumBrowserIdentity.saveImportedBrowserIdentity(identity);
  process.stdout.write(JSON.stringify({
    identity,
    localStore: state.localStore,
    setCalls: state.setCalls,
    removeCalls: state.removeCalls,
    readPrivateKeyInput: state.readPrivateKeyInput
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame("-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate fixture\n-----END PGP PRIVATE KEY BLOCK-----\n", $result['readPrivateKeyInput']);
        assertSame('forum-user', $result['identity']['username']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['identity']['publicKey']);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['identity']['fingerprint']);
        assertSame('forum-user', $result['localStore']['forum_pki_username']);
        assertSame("-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate fixture\n-----END PGP PRIVATE KEY BLOCK-----\n", $result['localStore']['forum_pki_private_key']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['localStore']['forum_pki_public_key']);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['localStore']['forum_pki_fingerprint']);
        assertSame(false, array_key_exists('forum_pki_published_fingerprint', $result['localStore']));
        assertSame(false, array_key_exists('forum_pki_compose_prompt_cancelled', $result['localStore']));
        assertSame([
            'forum_pki_published_fingerprint',
            'forum_pki_compose_prompt_cancelled',
        ], $result['removeCalls']);
    }

    public function testPrivateKeyImportRejectsNonPrivateKeyArmorWithoutStorageChanges(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  readPrivateKeyCalled: false,
  setCalls: [],
  removeCalls: []
};

global.window = {
  openpgp: {
    async readPrivateKey() {
      state.readPrivateKeyCalled = true;
      throw new Error('readPrivateKey should not be called');
    }
  }
};
global.localStorage = {
  getItem(){ return null; },
  setItem(key, value) { state.setCalls.push([key, String(value)]); },
  removeItem(key) { state.removeCalls.push(key); }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);

window.__forumBrowserIdentity.deriveIdentityFromPrivateKey('not a private key').then(() => {
  process.stderr.write('unexpected success');
  process.exit(1);
}).catch((error) => {
  process.stdout.write(JSON.stringify({
    message: error.message,
    readPrivateKeyCalled: state.readPrivateKeyCalled,
    setCalls: state.setCalls,
    removeCalls: state.removeCalls
  }));
});
NODE;

        $result = $this->runScript($script);

        assertSame('Paste an armored OpenPGP private key block.', $result['message']);
        assertSame(false, $result['readPrivateKeyCalled']);
        assertSame([], $result['setCalls']);
        assertSame([], $result['removeCalls']);
    }

    public function testPrivateKeyImportRejectsUnreadablePrivateKeyWithoutStorageChanges(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const privateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nbad fixture\n-----END PGP PRIVATE KEY BLOCK-----';
const state = {
  setCalls: [],
  removeCalls: []
};

global.window = {
  openpgp: {
    async readPrivateKey() {
      throw new Error('packet parse failed');
    }
  }
};
global.localStorage = {
  getItem(){ return null; },
  setItem(key, value) { state.setCalls.push([key, String(value)]); },
  removeItem(key) { state.removeCalls.push(key); }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);

window.__forumBrowserIdentity.deriveIdentityFromPrivateKey(privateKey).then(() => {
  process.stderr.write('unexpected success');
  process.exit(1);
}).catch((error) => {
  process.stdout.write(JSON.stringify({
    message: error.message,
    technicalDetails: error.technicalDetails || '',
    setCalls: state.setCalls,
    removeCalls: state.removeCalls
  }));
});
NODE;

        $result = $this->runScript($script);

        assertSame('Could not read that private key. Paste an armored OpenPGP private key block.', $result['message']);
        assertSame('packet parse failed', $result['technicalDetails']);
        assertSame([], $result['setCalls']);
        assertSame([], $result['removeCalls']);
    }

    public function testPrivateKeyImportRejectsEncryptedKeyWithoutStorageChanges(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const privateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nencrypted fixture\n-----END PGP PRIVATE KEY BLOCK-----';
const state = {
  setCalls: [],
  removeCalls: [],
  toPublicCalled: false
};

global.window = {
  openpgp: {
    async readPrivateKey() {
      return {
        getFingerprint() { return '0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'; },
        getUserIDs() { return ['forum-user']; },
        isDecrypted() { return false; },
        toPublic() {
          state.toPublicCalled = true;
          return { async armor() { return 'public'; } };
        }
      };
    }
  }
};
global.localStorage = {
  getItem(){ return null; },
  setItem(key, value) { state.setCalls.push([key, String(value)]); },
  removeItem(key) { state.removeCalls.push(key); }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);

window.__forumBrowserIdentity.deriveIdentityFromPrivateKey(privateKey).then(() => {
  process.stderr.write('unexpected success');
  process.exit(1);
}).catch((error) => {
  process.stdout.write(JSON.stringify({
    message: error.message,
    toPublicCalled: state.toPublicCalled,
    setCalls: state.setCalls,
    removeCalls: state.removeCalls
  }));
});
NODE;

        $result = $this->runScript($script);

        assertSame('That private key is passphrase protected. Import an unencrypted browser private key.', $result['message']);
        assertSame(false, $result['toPublicCalled']);
        assertSame([], $result['setCalls']);
        assertSame([], $result['removeCalls']);
    }

    public function testAccountRestorePrivateKeyPublishesDerivedPublicKeyOnly(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const privateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate fixture\n-----END PGP PRIVATE KEY BLOCK-----';
const publicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {},
  fetches: [],
  domContentLoaded: null,
  restoreClickHandler: null
};

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLinks = [makeElement('View profile'), makeElement('Open profile')];
profileLinks[0].href = '/profiles/openpgp-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
profileLinks[1].href = '/profiles/openpgp-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const profileLinkWraps = [makeElement(''), makeElement('')];
const undoLink = makeElement('');
const restoreButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.restoreClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return null;
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return undoLink;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-action="restore-private-key"]') return restoreButton;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLinks[0];
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWraps[0];
    return null;
  },
  querySelectorAll(selector) {
    if (selector === '[data-role="profile-link"]') return profileLinks;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWraps;
    return [];
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async readPrivateKey() {
      return {
        getFingerprint() { return fingerprint; },
        getUserIDs() { return ['forum-user <forum@example.test>']; },
        isDecrypted() { return true; },
        toPublic() {
          return {
            async armor() { return publicKey; }
          };
        }
      };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) { state.localStore[key] = String(value); },
    removeItem(key) { delete state.localStore[key]; }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
Object.defineProperty(global, 'navigator', {
  configurable: true,
  value: {
    clipboard: {
      async readText() { return privateKey; }
    }
  }
});
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url) === '/api/link_identity') {
    return { ok: true, status: 200, text: async () => 'status=ok\nidentity_id=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.restoreClickHandler()).then(() => {
  const linkFetch = state.fetches.find((fetch) => fetch.url === '/api/link_identity') || { body: '' };
  process.stdout.write(JSON.stringify({
    fetches: state.fetches,
    linkBody: linkFetch.body,
    linkBodyContainsPrivateKey: linkFetch.body.indexOf('private') !== -1 || linkFetch.body.indexOf('PRIVATE%20KEY') !== -1,
    username: usernameField.textContent,
    identityId: identityIdField.textContent,
    publicKeyField: publicKeyField.value,
    publicKeyViewer: publicKeyViewer.textContent,
    privateKeyViewer: privateKeyViewer.textContent,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    profileHrefs: profileLinks.map((link) => link.href),
    profileTexts: profileLinks.map((link) => link.textContent),
    profileHidden: profileLinkWraps.map((wrap) => wrap.hidden),
    status: statusMessage.textContent,
    statusKind: statusNode.dataset.kind || '',
    buttonDisabled: restoreButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/get_profile?profile_slug=openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['fetches'][0]['url']);
        assertSame('/api/prepare_identity', $result['fetches'][1]['url']);
        assertSame('/api/link_identity', $result['fetches'][2]['url']);
        assertSame('/api/set_identity_hint?identity_hint=openpgp%3A0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['fetches'][3]['url']);
        assertStringContains('public_key=', $result['linkBody']);
        assertSame(false, $result['linkBodyContainsPrivateKey']);
        assertSame('forum-user', $result['username']);
        assertSame('openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954', $result['identityId']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['publicKeyField']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic fixture\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['publicKeyViewer']);
        assertSame("-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate fixture\n-----END PGP PRIVATE KEY BLOCK-----\n", $result['privateKeyViewer']);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
        assertSame([
            '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
            '/profiles/openpgp-0168ff20eb09c3ea6193bd3c92a73aa7d20a0954',
        ], $result['profileHrefs']);
        assertSame(['View profile', 'View profile'], $result['profileTexts']);
        assertSame([false, false], $result['profileHidden']);
        assertSame('Restored browser keypair for forum-user. Public key linked.', $result['status']);
        assertSame('ok', $result['statusKind']);
        assertSame(false, $result['buttonDisabled']);
    }

    public function testAccountRestorePrivateKeyRollsBackWhenPublishFails(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const importedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nimported private\n-----END PGP PRIVATE KEY BLOCK-----';
const importedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nimported public\n-----END PGP PUBLIC KEY BLOCK-----';
const state = {
  localStore: {
    forum_pki_username: 'old-user',
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nold public\n-----END PGP PUBLIC KEY BLOCK-----\n',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nold private\n-----END PGP PRIVATE KEY BLOCK-----\n',
    forum_pki_fingerprint: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    forum_pki_published_fingerprint: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
  },
  fetches: [],
  domContentLoaded: null,
  restoreClickHandler: null
};

function makeElement(text) {
  return {
    textContent: text || '',
    value: '',
    dataset: {},
    hidden: false,
    disabled: false,
    href: '',
    addEventListener() {},
    setAttribute() {},
    removeAttribute() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild(child) { return child; },
    select() {}
  };
}

const statusMessage = makeElement('Ready.');
const statusNode = {
  textContent: '',
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status-message"]') {
      return statusMessage;
    }
    return null;
  }
};
const publicKeyField = makeElement('');
const usernameField = makeElement('');
const privateKeyViewer = makeElement('');
const publicKeyViewer = makeElement('');
const identityIdField = makeElement('');
const profileLink = makeElement('');
const profileLinkWrap = makeElement('');
const undoLink = makeElement('');
const restoreButton = {
  disabled: false,
  addEventListener(type, handler) {
    if (type === 'click') {
      state.restoreClickHandler = handler;
    }
  }
};

const root = {
  querySelector(selector) {
    if (selector === '[data-role="browser-key-status"]') return statusNode;
    if (selector === '[data-role="public-key-field"]') return publicKeyField;
    if (selector === '[data-action="generate-browser-key"]') return null;
    if (selector === '[data-action="load-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-key"]') return null;
    if (selector === '[data-action="clear-browser-identity"]') return null;
    if (selector === '[data-action="undo-clear-browser-key"]') return undoLink;
    if (selector === '[data-action="copy-public-key"]') return null;
    if (selector === '[data-action="copy-private-key"]') return null;
    if (selector === '[data-action="restore-private-key"]') return restoreButton;
    if (selector === '[data-role="username-field"]') return usernameField;
    if (selector === '[data-role="private-key-viewer"]') return privateKeyViewer;
    if (selector === '[data-role="public-key-viewer"]') return publicKeyViewer;
    if (selector === '[data-role="identity-id-field"]') return identityIdField;
    if (selector === '[data-role="profile-link"]') return profileLink;
    if (selector === '[data-role="profile-link-wrap"]') return profileLinkWrap;
    return null;
  }
};

global.window = {
  addEventListener() {},
  openpgp: {
    async readPrivateKey() {
      return {
        getFingerprint() { return 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB'; },
        getUserIDs() { return ['new-user']; },
        isDecrypted() { return true; },
        toPublic() {
          return {
            async armor() { return importedPublicKey; }
          };
        }
      };
    },
    async readKey() {
      return { getFingerprint() { return 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB'; } };
    }
  },
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) { state.localStore[key] = String(value); },
    removeItem(key) { delete state.localStore[key]; }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = global.window.localStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return root;
    }
    return null;
  },
  createElement() { return makeElement(''); },
  createTextNode(text) { return makeElement(text); },
  body: { appendChild() {}, removeChild() {} }
};
Object.defineProperty(global, 'navigator', {
  configurable: true,
  value: {
    clipboard: {
      async readText() { return importedPrivateKey; }
    }
  }
});
global.setTimeout = (callback) => { Promise.resolve().then(callback); return 0; };
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb\n' };
  }
  if (String(url) === '/api/link_identity') {
    return { ok: false, status: 500, text: async () => 'error=Unable to inspect OpenPGP public key.\n' };
  }
  // A different key replaces the active one, so the session signs out of the old key first.
  if (String(url) === '/api/clear_identity') {
    return { ok: true, status: 200, text: async () => 'status=ok\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
state.domContentLoaded();

Promise.resolve(state.restoreClickHandler()).then(() => {
  process.stdout.write(JSON.stringify({
    fetches: state.fetches,
    localStore: state.localStore,
    username: usernameField.textContent,
    identityId: identityIdField.textContent,
    publicKeyField: publicKeyField.value,
    publicKeyViewer: publicKeyViewer.textContent,
    privateKeyViewer: privateKeyViewer.textContent,
    status: statusMessage.textContent,
    statusKind: statusNode.dataset.kind || '',
    buttonDisabled: restoreButton.disabled
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertStringContains('/api/set_identity_hint?', $result['fetches'][0]['url']);
        assertSame('/api/clear_identity', $result['fetches'][1]['url']);
        assertSame('/api/get_profile?profile_slug=openpgp-bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', $result['fetches'][2]['url']);
        assertSame('/api/prepare_identity', $result['fetches'][3]['url']);
        assertSame('/api/link_identity', $result['fetches'][4]['url']);
        assertSame('old-user', $result['localStore']['forum_pki_username']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\nold public\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['localStore']['forum_pki_public_key']);
        assertSame("-----BEGIN PGP PRIVATE KEY BLOCK-----\nold private\n-----END PGP PRIVATE KEY BLOCK-----\n", $result['localStore']['forum_pki_private_key']);
        assertSame('AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA', $result['localStore']['forum_pki_fingerprint']);
        assertSame('AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA', $result['localStore']['forum_pki_published_fingerprint']);
        assertSame('old-user', $result['username']);
        assertSame('openpgp:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $result['identityId']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\nold public\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['publicKeyField']);
        assertSame("-----BEGIN PGP PUBLIC KEY BLOCK-----\nold public\n-----END PGP PUBLIC KEY BLOCK-----\n", $result['publicKeyViewer']);
        assertSame("-----BEGIN PGP PRIVATE KEY BLOCK-----\nold private\n-----END PGP PRIVATE KEY BLOCK-----\n", $result['privateKeyViewer']);
        assertSame('Could not verify the new browser key automatically. Open /account/key/ to finish manually.', $result['status']);
        assertSame('error', $result['statusKind']);
        assertSame(false, $result['buttonDisabled']);
    }

    public function testReadyIdentityRetriesTransientPublicKeyInspectionFailure(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: { forum_pki_username: 'forum-user' },
  fetches: [],
  localSetCalls: [],
  linkIdentityCalls: 0
};

const generatedPublicKey = '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture-key\n-----END PGP PUBLIC KEY BLOCK-----';
const generatedPrivateKey = '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture-key\n-----END PGP PRIVATE KEY BLOCK-----';
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';

global.window = {
  openpgp: {
    async generateKey(options) {
      state.generatedUsername = options.userIDs[0].name;
      return { publicKey: generatedPublicKey, privateKey: generatedPrivateKey };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  }
};
global.openpgp = global.window.openpgp;
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) {
    state.localSetCalls.push([key, String(value)]);
    state.localStore[key] = String(value);
  },
  removeItem(key) { delete state.localStore[key]; }
};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
global.fetch = async function (url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetches.push({ url: String(url), method: options && options.method ? options.method : 'GET', body });
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, status: 200, text: async () => 'identity_hint=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }
  if (String(url) === '/api/link_identity') {
    state.linkIdentityCalls += 1;
    if (state.linkIdentityCalls === 1) {
      return { ok: false, status: 400, text: async () => 'error=Unable to inspect OpenPGP public key.\n' };
    }
    return { ok: true, status: 200, text: async () => 'status=ok\nidentity_id=openpgp:0168ff20eb09c3ea6193bd3c92a73aa7d20a0954\n' };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
const root = { querySelector(){ return null; } };
const statusNode = { dataset: {}, textContent: '', querySelector(){ return null; } };

window.__forumBrowserIdentity.ensureReadyIdentity(root, statusNode).then(() => {
  process.stdout.write(JSON.stringify({
    generatedUsername: state.generatedUsername,
    fetches: state.fetches,
    linkIdentityCalls: state.linkIdentityCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    status: statusNode.textContent
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('forum-user', $result['generatedUsername']);
        assertSame(2, $result['linkIdentityCalls']);
        assertSame(2, count(array_filter($result['fetches'], static fn (array $fetch): bool => $fetch['url'] === '/api/prepare_identity')));
        assertSame(2, count(array_filter($result['fetches'], static fn (array $fetch): bool => $fetch['url'] === '/api/link_identity')));
        assertStringContains('public_key=', implode('\n', array_map(static fn (array $fetch): string => $fetch['body'] ?? '', $result['fetches'])));
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
        assertSame('Creating your account…', $result['status']);
    }

    public function testReadyIdentityRetriesBootstrapSignatureVerificationFailure(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_public_key: 'public-key',
    forum_pki_private_key: 'private-key',
    forum_pki_fingerprint: fingerprint
  },
  prepareCalls: 0,
  createCalls: 0,
  fetches: []
};

global.localStorage = {
  getItem(key) { return state.localStore[key] || ''; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.window = {
  localStorage: global.localStorage,
  crypto: { randomUUID() { return '0b60dfd0-0161-4d34-9e89-bc4089bb23c4'; } },
  __forumOpenPgpLoader: { selectedVersion: 'v6' },
  openpgp: {
    async readKey() { return { getFingerprint() { return fingerprint; } }; },
    async readPrivateKey() { return { getFingerprint() { return fingerprint; } }; },
    async createMessage(input) { return input; },
    async sign() { return 'detached-signature'; }
  }
};
global.openpgp = global.window.openpgp;
global.document = {
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetches.push({ url: String(url), body: options && options.body ? String(options.body) : '' });
  if (String(url) === '/api/prepare_identity') {
    state.prepareCalls += 1;
    return { ok: true, async text() {
      return JSON.stringify({
        status: 'ok',
        prepare_token: 'token-' + state.prepareCalls,
        canonical_record: 'Post-ID: bootstrap-' + state.prepareCalls + '\\n'
      });
    }};
  }
  if (String(url) === '/api/create_identity') {
    state.createCalls += 1;
    return { ok: state.createCalls === 2, async text() {
      return state.createCalls === 1
        ? JSON.stringify({ status: 'error', error: 'Identity bootstrap signature verification failed: signature_verification_failed' })
        : JSON.stringify({ status: 'ok' });
    }};
  }
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, async text() { return 'ok'; } };
  }
  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumBrowserIdentity.ensureReadyIdentity(null, null, { verifyPublishedIdentity: true })
  .then(() => process.stdout.write(JSON.stringify({
    prepareCalls: state.prepareCalls,
    createCalls: state.createCalls,
    diagnosticRequests: state.fetches
      .filter((request) => request.url === '/api/prepare_identity' || request.url === '/api/create_identity')
      .map((request) => Object.fromEntries(new URLSearchParams(request.body))),
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || ''
  })))
  .catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        $result = $this->runScript($script);

        assertSame(2, $result['prepareCalls']);
        assertSame(2, $result['createCalls']);
        assertSame([
            [
                'public_key' => 'public-key',
                'bootstrap_attempt_id' => '0b60dfd0-0161-4d34-9e89-bc4089bb23c4',
                'bootstrap_retry_index' => '0',
                'openpgp_bundle_version' => 'v6',
            ],
            [
                'prepare_token' => 'token-1',
                'canonical_record' => 'Post-ID: bootstrap-1\\n',
                'detached_signature' => "detached-signature\n",
                'bootstrap_attempt_id' => '0b60dfd0-0161-4d34-9e89-bc4089bb23c4',
                'bootstrap_retry_index' => '0',
                'openpgp_bundle_version' => 'v6',
            ],
            [
                'public_key' => 'public-key',
                'bootstrap_attempt_id' => '0b60dfd0-0161-4d34-9e89-bc4089bb23c4',
                'bootstrap_retry_index' => '1',
                'openpgp_bundle_version' => 'v6',
            ],
            [
                'prepare_token' => 'token-2',
                'canonical_record' => 'Post-ID: bootstrap-2\\n',
                'detached_signature' => "detached-signature\n",
                'bootstrap_attempt_id' => '0b60dfd0-0161-4d34-9e89-bc4089bb23c4',
                'bootstrap_retry_index' => '1',
                'openpgp_bundle_version' => 'v6',
            ],
        ], $result['diagnosticRequests']);
        assertSame('0168FF20EB09C3EA6193BD3C92A73AA7D20A0954', $result['publishedFingerprint']);
    }

    public function testReadyIdentityStopsAfterRepeatedBootstrapSignatureVerificationFailures(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const state = {
  localStore: {
    forum_pki_public_key: 'public-key',
    forum_pki_private_key: 'private-key',
    forum_pki_fingerprint: fingerprint
  },
  prepareCalls: 0,
  createCalls: 0
};

global.localStorage = {
  getItem(key) { return state.localStore[key] || ''; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.window = {
  localStorage: global.localStorage,
  crypto: { randomUUID() { return '0b60dfd0-0161-4d34-9e89-bc4089bb23c4'; } },
  __forumOpenPgpLoader: { selectedVersion: 'v6' },
  openpgp: {
    async readKey() { return { getFingerprint() { return fingerprint; } }; },
    async readPrivateKey() { return { getFingerprint() { return fingerprint; } }; },
    async createMessage(input) { return input; },
    async sign() { return 'detached-signature'; }
  }
};
global.openpgp = global.window.openpgp;
global.document = {
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.setTimeout = (callback) => { Promise.resolve().then(callback); return 0; };
global.fetch = async function(url) {
  if (String(url) === '/api/prepare_identity') {
    state.prepareCalls += 1;
    return { ok: true, async text() {
      return JSON.stringify({
        status: 'ok',
        prepare_token: 'token-' + state.prepareCalls,
        canonical_record: 'Post-ID: bootstrap-' + state.prepareCalls + '\\n'
      });
    }};
  }
  if (String(url) === '/api/create_identity') {
    state.createCalls += 1;
    return { ok: false, async text() {
      return JSON.stringify({ status: 'error', error: 'Identity bootstrap signature verification failed: signature_verification_failed' });
    }};
  }
  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumBrowserIdentity.ensureReadyIdentity(null, null, { verifyPublishedIdentity: true })
  .then(() => { throw new Error('expected identity setup to fail'); })
  .catch((error) => process.stdout.write(JSON.stringify({
    prepareCalls: state.prepareCalls,
    createCalls: state.createCalls,
    publishedFingerprint: state.localStore.forum_pki_published_fingerprint || '',
    message: error.message,
    technicalDetails: error.technicalDetails || ''
  })));
NODE;

        $result = $this->runScript($script);

        // One attempt plus four spaced retries, then the cause is reported.
        assertSame(5, $result['prepareCalls']);
        assertSame(5, $result['createCalls']);
        assertSame('', $result['publishedFingerprint']);
        assertSame('Could not prepare your browser identity automatically. Open /account/key/ to finish manually. Diagnostic code: signature_verification_failed.', $result['message']);
        assertSame("Identity bootstrap signature verification failed: signature_verification_failed\nAttempt ID: 0b60dfd0-0161-4d34-9e89-bc4089bb23c4", $result['technicalDetails']);
    }

    public function testActionIdentityReadinessUsesTheSharedRecoveryPath(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const fingerprint = '0168FF20EB09C3EA6193BD3C92A73AA7D20A0954';
const storage = {
  forum_pki_public_key: 'public-key',
  forum_pki_private_key: 'private-key',
  forum_pki_fingerprint: fingerprint,
  forum_pki_published_fingerprint: fingerprint
};
const fetches = [];

global.localStorage = {
  getItem(key) { return storage[key] || ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  localStorage: global.localStorage,
  openpgp: { async readKey() { return { getFingerprint() { return fingerprint; } }; } }
};
global.openpgp = global.window.openpgp;
global.document = {
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url) {
  fetches.push(String(url));
  if (String(url).indexOf('/api/set_identity_hint?') === 0) {
    return { ok: true, async text() { return 'ok'; } };
  }
  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.ForumBrowserSigning.ensureActionIdentity(null, null)
  .then(() => process.stdout.write(JSON.stringify({ fetches })))
  .catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        $result = $this->runScript($script);

        assertSame(['/api/set_identity_hint?identity_hint=openpgp%3A0168ff20eb09c3ea6193bd3c92a73aa7d20a0954'], $result['fetches']);
    }

    public function testSubmittedComposePageClearsDraftWithoutImmediatelySavingBlankReplacement(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    'forum_compose_draft:reply:root-001:root-001': '{"fields":{"board_tags":"saved","body":"saved body"}}'
  },
  localSetCalls: [],
  localRemoveCalls: [],
  sessionStore: {},
  domContentLoaded: null
};

function makeField(tagName, name, value, defaultValue, type) {
  return {
    tagName,
    name,
    value,
    defaultValue,
    dataset: {},
    hidden: false,
    disabled: false,
    getAttribute(attribute) {
      if (attribute === 'type') {
        return type || null;
      }
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'thread_id', 'root-001', 'root-001', 'hidden'),
  makeField('INPUT', 'parent_id', 'root-001', 'root-001', 'hidden'),
  makeField('INPUT', 'author_identity_id', '', '', 'hidden'),
  makeField('INPUT', 'board_tags', '', 'general', 'hidden'),
  Object.assign(makeField('TEXTAREA', 'body', '', '', null), { dataset: { composeFieldLabel: 'Body' } })
];

const submitButton = { disabled: false };
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    if (selector === 'input[name="thread_id"]') {
      return fields[0];
    }
    if (selector === 'input[name="parent_id"]') {
      return fields[1];
    }
    return null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') {
      return fields;
    }
    if (selector === 'button[type="submit"], input[type="submit"]') {
      return [submitButton];
    }
    return [];
  },
  addEventListener() {},
  submit() {},
  reset() {
    fields.forEach((field) => {
      field.value = field.defaultValue;
    });
  }
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false };
const root = {
  dataset: { composeSubmitted: '1' },
  querySelector(selector) {
    if (selector === '[data-compose-form]') {
      return form;
    }
    if (selector === '[data-role="compose-identity-status"]') {
      return statusNode;
    }
    return null;
  },
  querySelectorAll() {
    return [];
  }
};

global.window = {
  addEventListener() {},
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) {
      state.localSetCalls.push([key, String(value)]);
      state.localStore[key] = String(value);
    },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  },
  sessionStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.sessionStore, key) ? state.sessionStore[key] : null; },
    setItem(key, value) { state.sessionStore[key] = String(value); },
    removeItem(key) { delete state.sessionStore[key]; }
  },
  __forumComposeNormalization: null
};

global.localStorage = global.window.localStorage;
global.sessionStorage = global.window.sessionStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return null;
    }
    if (selector === '[data-compose-root]') {
      return root;
    }
    return null;
  },
  createElement() { return { setAttribute() {}, style: {}, select() {}, value: '' }; },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};

vm.runInThisContext(source);
state.domContentLoaded();

process.stdout.write(JSON.stringify({
  removeCalls: state.localRemoveCalls,
  setCalls: state.localSetCalls,
  boardTags: fields[3].value,
  body: fields[4].value
}));
NODE;

        $result = $this->runScript($script);

        assertSame(['forum_compose_draft:reply:root-001:root-001'], $result['removeCalls']);
        assertSame([], $result['setCalls']);
        assertSame('general', $result['boardTags']);
        assertSame('', $result['body']);
    }

    public function testComposeQueryPrefillOverridesSavedDraft(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    'forum_compose_draft:thread': '{"fields":{"board_tags":"general","subject":"","body":""}}'
  },
  domContentLoaded: null
};

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: value,
    dataset: {},
    hidden: false,
    disabled: false,
    getAttribute(attribute) {
      if (attribute === 'type') {
        return type || null;
      }
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  Object.assign(makeField('INPUT', 'subject', 'Luke 19 NIV - Zacchaeus the Tax Collector - Jesus - Bible Gateway', 'text'), { dataset: { composeFieldLabel: 'Subject' } }),
  Object.assign(makeField('TEXTAREA', 'body', '19 Jesus entered Jericho and was passing through.\n\nhttps://www.biblegateway.com/passage/?search=Luke%2019&version=NIV', null), { dataset: { composeFieldLabel: 'Body' } })
];

const form = {
  dataset: { composeKind: 'thread' },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') {
      return fields;
    }
    return [];
  },
  addEventListener() {},
  submit() {},
  reset() {
    fields.forEach((field) => {
      field.value = field.defaultValue;
    });
  }
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false };
const root = {
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') {
      return form;
    }
    if (selector === '[data-role="compose-identity-status"]') {
      return statusNode;
    }
    return null;
  },
  querySelectorAll() {
    return [];
  }
};

global.window = {
  location: {
    search: '?board_tags=general&subject=Luke%2019%20NIV%20-%20Zacchaeus%20the%20Tax%20Collector%20-%20Jesus%20-%20Bible%20Gateway&body=19%20Jesus%20entered%20Jericho%20and%20was%20passing%20through.%0A%0Ahttps%3A%2F%2Fwww.biblegateway.com%2Fpassage%2F%3Fsearch%3DLuke%252019%26version%3DNIV'
  },
  addEventListener() {},
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) { state.localStore[key] = String(value); },
    removeItem(key) { delete state.localStore[key]; }
  },
  sessionStorage: {
    getItem() { return null; },
    removeItem() {}
  }
};

global.localStorage = global.window.localStorage;
global.sessionStorage = global.window.sessionStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return null;
    }
    if (selector === '[data-compose-root]') {
      return root;
    }
    return null;
  },
  createElement() { return { setAttribute() {}, style: {}, select() {}, value: '' }; },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};

vm.runInThisContext(source);
state.domContentLoaded();

process.stdout.write(JSON.stringify({
  subject: fields[2].value,
  body: fields[3].value,
  savedDraft: JSON.parse(state.localStore['forum_compose_draft:thread'])
}));
NODE;

        $result = $this->runScript($script);

        assertSame('Luke 19 NIV - Zacchaeus the Tax Collector - Jesus - Bible Gateway', $result['subject']);
        assertStringContains('19 Jesus entered Jericho and was passing through.', $result['body']);
        assertSame($result['subject'], $result['savedDraft']['fields']['subject']);
        assertSame($result['body'], $result['savedDraft']['fields']['body']);
    }

    public function testComposeLinkOpenedAfterPublishingKeepsItsPrefill(): void
    {
        $result = $this->runComposeAttemptScript('thread', '?subject=Clipped&body=Clipped%20text', 'navigate', true);

        assertSame('Clipped', $result['subject']);
        assertSame('Clipped text', $result['body']);
    }

    public function testBackToComposeLinkAfterPublishingDropsPublishedText(): void
    {
        $result = $this->runComposeAttemptScript('thread', '?subject=Clipped&body=Clipped%20text', 'back_forward', true);

        assertSame('', $result['subject']);
        assertSame('', $result['body']);
    }

    public function testBackClearsTextTheBrowserRestoresAfterInit(): void
    {
        $result = $this->runComposeAttemptScript('thread', '', 'back_forward', true);

        assertSame('', $result['bodyAfterRestore']);
        assertSame(null, $result['draftAfterRestore']);
    }

    public function testAnonymousThreadAttemptHasNoClientDate(): void
    {
        $result = $this->runComposeAttemptScript('thread', '', 'navigate', false);

        assertSame(1, preg_match('/^[a-f0-9]{32}$/', $result['attempt']));
        assertSame(['/api/get_post?post_id=thread-' . $result['attempt']], $result['lookups']);
    }

    public function testAnonymousReplyAttemptReconcilesWithReplyId(): void
    {
        $result = $this->runComposeAttemptScript('reply', '', 'navigate', false);

        assertSame(1, preg_match('/^[a-f0-9]{32}$/', $result['attempt']));
        assertSame(['/api/get_post?post_id=reply-' . $result['attempt']], $result['lookups']);
        assertSame('', $result['body']);
    }

    public function testAnonymousAttemptKeepsTextWhenTheServerPostDiffers(): void
    {
        $result = $this->runComposeAttemptScript('thread', '', 'navigate', false, 'Some other text');

        assertSame('Anonymous text', $result['body']);
    }

    /** @return array<string, mixed> */
    private function runComposeAttemptScript(string $kind, string $search, string $navigation, bool $recentlyCleared, string $serverBody = 'Anonymous text'): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const config = __CONFIG__;
const local = {};
const session = config.recentlyCleared ? { forum_recently_cleared_compose_draft: 'forum_compose_draft:' + config.kind } : {};
const lookups = [];
let domReady = null;
let submitHandler = null;
const pageShow = [];
const prefill = new URLSearchParams(config.search);

function makeField(tagName, name, value, type) {
  return {
    tagName, name, value, defaultValue: value, dataset: { composeFieldLabel: name }, hidden: false, disabled: false,
    getAttribute(attribute) { return attribute === 'type' ? (type || null) : null; },
    addEventListener() {}
  };
}
const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  makeField('INPUT', 'subject', prefill.get('subject') || '', 'text'),
  makeField('TEXTAREA', 'body', prefill.get('body') || '', null)
];
const button = { dataset: { action: 'submit-anonymous-compose' }, disabled: false };
const form = {
  dataset: { composeKind: config.kind, threadId: 'root-001', parentId: 'root-001' },
  querySelector(selector) {
    const name = /^\[name="([^"]+)"\]$/.exec(selector)?.[1];
    return fields.find((field) => field.name === name) || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector.includes('submit')) return [button];
    return [];
  },
  addEventListener(type, handler) { if (type === 'submit') submitHandler = handler; },
  appendChild(field) { fields.push(field); },
  submit() {},
  reset() { fields.forEach((field) => { field.value = field.defaultValue; }); }
};
const statusNode = { dataset: {}, textContent: '', hidden: false, querySelector() { return null; } };
const root = {
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    return null;
  },
  querySelectorAll() { return []; }
};
const store = (data) => ({
  getItem(key) { return Object.prototype.hasOwnProperty.call(data, key) ? data[key] : null; },
  setItem(key, value) { data[key] = String(value); },
  removeItem(key) { delete data[key]; }
});
global.window = {
  location: { search: config.search, pathname: '/compose/' + config.kind },
  performance: { getEntriesByType() { return [{ type: config.navigation }]; } },
  crypto: require('node:crypto').webcrypto,
  addEventListener(type, handler) { if (type === 'pageshow') pageShow.push(handler); },
  localStorage: store(local),
  sessionStorage: store(session),
  confirm() { return true; }
};
global.localStorage = global.window.localStorage;
global.sessionStorage = global.window.sessionStorage;
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') domReady = handler; },
  querySelector(selector) { return selector === '[data-compose-root]' ? root : null; },
  createElement() { return { setAttribute() {}, style: {}, select() {}, value: '' }; },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};
global.fetch = async function (url) {
  lookups.push(url);
  const postId = url.split('post_id=')[1];
  return { ok: true, async text() { return 'Post-ID: ' + postId + '\n\n' + config.serverBody + '\n'; } };
};

(async () => {
  vm.runInThisContext(source);
  domReady();
  const result = { subject: fields[2].value, body: fields[3].value, attempt: '', lookups };
  if (config.recentlyCleared) {
    // Browsers restore typed text after init and before pageshow on a Back that reloads.
    const typed = fields[3].value;
    fields[3].value = 'Published text';
    pageShow.forEach((handler) => handler({ persisted: false }));
    result.bodyAfterRestore = fields[3].value;
    result.draftAfterRestore = local['forum_compose_draft:' + config.kind] ?? null;
    fields[3].value = typed;
  }
  if (!config.recentlyCleared) {
    fields[3].value = 'Anonymous text';
    await submitHandler({ submitter: button, preventDefault() {} });
    result.attempt = fields.find((field) => field.name === 'compose_attempt').value;
    pageShow.forEach((handler) => handler({ persisted: true }));
    for (let i = 0; i < 20; i += 1) await Promise.resolve();
    result.body = fields[3].value;
  }
  process.stdout.write(JSON.stringify(result));
})().catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        return $this->runScript(str_replace('__CONFIG__', json_encode([
            'kind' => $kind, 'search' => $search, 'navigation' => $navigation, 'recentlyCleared' => $recentlyCleared, 'serverBody' => $serverBody,
        ], JSON_THROW_ON_ERROR), $script));
    }

    public function testClearComposeFieldsButtonClearsEditableFieldsAndSavedDraft(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    'forum_compose_draft:thread': '{"fields":{"board_tags":"general","subject":"Saved subject","body":"Saved body"}}'
  },
  localRemoveCalls: [],
  domContentLoaded: null,
  clearClickHandler: null
};

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: value,
    dataset: {},
    hidden: false,
    disabled: false,
    getAttribute(attribute) {
      if (attribute === 'type') {
        return type || null;
      }
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  Object.assign(makeField('INPUT', 'subject', 'Saved subject', 'text'), { dataset: { composeFieldLabel: 'Subject' } }),
  Object.assign(makeField('TEXTAREA', 'body', 'Saved body', null), { dataset: { composeFieldLabel: 'Body' } })
];

const clearButton = {
  addEventListener(type, handler) {
    if (type === 'click') {
      state.clearClickHandler = handler;
    }
  }
};

const form = {
  dataset: { composeKind: 'thread' },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') {
      return fields;
    }
    return [];
  },
  addEventListener() {},
  submit() {},
  reset() {}
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false };
const root = {
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') {
      return form;
    }
    if (selector === '[data-role="compose-identity-status"]') {
      return statusNode;
    }
    return null;
  },
  querySelectorAll(selector) {
    if (selector === '[data-action="clear-compose-fields"]') {
      return [clearButton];
    }
    return [];
  }
};

global.window = {
  addEventListener() {},
  localStorage: {
    getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
    setItem(key, value) { state.localStore[key] = String(value); },
    removeItem(key) {
      state.localRemoveCalls.push(key);
      delete state.localStore[key];
    }
  },
  sessionStorage: {
    getItem() { return null; },
    removeItem() {}
  }
};

global.localStorage = global.window.localStorage;
global.sessionStorage = global.window.sessionStorage;
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      state.domContentLoaded = handler;
    }
  },
  querySelector(selector) {
    if (selector === '[data-account-key-root]') {
      return null;
    }
    if (selector === '[data-compose-root]') {
      return root;
    }
    return null;
  },
  createElement() { return { setAttribute() {}, style: {}, select() {}, value: '' }; },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};

vm.runInThisContext(source);
state.domContentLoaded();
state.clearClickHandler();

process.stdout.write(JSON.stringify({
  boardTags: fields[1].value,
  subject: fields[2].value,
  body: fields[3].value,
  removeCalls: state.localRemoveCalls,
  savedDraftExists: Object.prototype.hasOwnProperty.call(state.localStore, 'forum_compose_draft:thread')
}));
NODE;

        $result = $this->runScript($script);

        assertSame('', $result['boardTags']);
        assertSame('', $result['subject']);
        assertSame('', $result['body']);
        assertSame(['forum_compose_draft:thread'], $result['removeCalls']);
        assertSame(false, $result['savedDraftExists']);
    }

    public function testAnonymousComposeSubmitSkipsBrowserIdentity(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {},
  submitHandler: null,
  submitted: 0,
  promptCalls: 0,
  fetchCalls: 0,
  pageShow: []
};

function makeField(tagName, name, value, defaultValue, type) {
  return {
    tagName,
    name,
    value,
    defaultValue,
    dataset: {},
    hidden: false,
    disabled: false,
    getAttribute(attribute) {
      if (attribute === 'type') {
        return type || null;
      }
      return null;
    },
    addEventListener() {}
  };
}

const authorField = makeField('INPUT', 'author_identity_id', 'openpgp:aaaaaaaa', '', 'hidden');
const fields = [
  authorField,
  Object.assign(makeField('INPUT', 'subject', 'Anonymous subject', '', 'text'), { dataset: { composeFieldLabel: 'Subject' } }),
  Object.assign(makeField('TEXTAREA', 'body', 'Anonymous body', '', null), { dataset: { composeFieldLabel: 'Body' } })
];
const normalButton = { dataset: {}, disabled: false };
const anonymousButton = { dataset: { action: 'submit-anonymous-compose' }, disabled: false };
const statusNode = { dataset: {}, textContent: '', querySelector(){ return null; } };
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    if (selector === 'input[name="author_identity_id"]') {
      return authorField;
    }
    const name = /^\[name="([^"]+)"\]$/.exec(selector)?.[1];
    return fields.find((field) => field.name === name) || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') {
      return fields;
    }
    if (selector === 'button[type="submit"], input[type="submit"]') {
      return [normalButton, anonymousButton];
    }
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') {
      state.submitHandler = handler;
    }
  },
  appendChild(field) { fields.push(field); },
  submit() {
    state.submitted += 1;
  },
  reset() {}
};
const root = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    if (selector === '[data-compose-form]') {
      return form;
    }
    if (selector === '[data-role="compose-identity-status"]') {
      return statusNode;
    }
    return null;
  },
  querySelectorAll() {
    return [];
  }
};

global.window = {
  prompt() {
    state.promptCalls += 1;
    return 'guest';
  },
  confirm() { return true; },
  crypto: require('node:crypto').webcrypto,
  addEventListener(type, handler) {
    if (type === 'pageshow') state.pageShow.push(handler);
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = {
  getItem(){ return ''; },
  setItem(){},
  removeItem(){}
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') {
      return root;
    }
    return null;
  },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'', addEventListener(){}, appendChild(){} }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} },
};
global.navigator = {};
global.fetch = async function(url) {
  state.fetchCalls += 1;
  const attempt = JSON.parse(state.localStore['forum_compose_draft:thread']).anonymousAttempt;
  const postId = 'thread-' + attempt.id;
  require('node:assert/strict').equal(url, '/api/get_post?post_id=' + postId);
  return { ok: true, async text() { return 'Post-ID: ' + postId + '\n\nAnonymous body\n'; } };
};

vm.runInThisContext(source);
state.submitHandler({
  submitter: anonymousButton,
  preventDefault() {}
}).then(async () => {
  const saved = JSON.parse(state.localStore['forum_compose_draft:thread']);
  const attempt = fields.find((field) => field.name === 'compose_attempt').value;
  const status = statusNode.textContent;
  const submitEvent = { submitter: anonymousButton, preventDefault() {} };
  await state.submitHandler(submitEvent);
  state.pageShow.forEach((handler) => handler({ persisted: true }));
  for (let i = 0; i < 10; i += 1) await Promise.resolve();
  process.stdout.write(JSON.stringify({
    attemptPersisted: saved.anonymousAttempt.id === attempt,
    draftCleared: !state.localStore['forum_compose_draft:thread'],
    formReady: !anonymousButton.disabled && fields.find((field) => field.name === 'body').value === '',
    submitted: state.submitted,
    authorIdentityId: authorField.value,
    promptCalls: state.promptCalls,
    fetchCalls: state.fetchCalls,
    status
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(1, $result['submitted']);
        assertSame('', $result['authorIdentityId']);
        assertSame(0, $result['promptCalls']);
        assertSame(1, $result['fetchCalls']);
        assertSame(true, $result['attemptPersisted']);
        assertSame(true, $result['draftCleared']);
        assertSame(true, $result['formReady']);
        assertSame('Sending anonymous post...', $result['status']);
    }

    public function testComposeTypingFieldCtrlEnterRequestsPrimarySubmit(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  keydownHandler: null,
  requestSubmitCalls: [],
  primaryClicks: 0,
  anonymousClicks: 0,
  prevented: []
};

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: value,
    dataset: {},
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const body = Object.assign(makeField('TEXTAREA', 'body', 'Draft body', null), { dataset: { composeFieldLabel: 'Body' } });
const subject = Object.assign(makeField('INPUT', 'subject', 'Draft subject', 'text'), { dataset: { composeFieldLabel: 'Subject' } });
const author = makeField('INPUT', 'author_identity_id', '', 'hidden');
const tags = makeField('INPUT', 'board_tags', 'general', 'text');
const markdown = makeField('INPUT', 'body_format', 'markdown', 'checkbox');
const primaryButton = {
  dataset: {},
  disabled: false,
  click() { state.primaryClicks += 1; }
};
const anonymousButton = {
  dataset: { action: 'submit-anonymous-compose' },
  disabled: false,
  click() { state.anonymousClicks += 1; }
};
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    if (selector === 'input[name="author_identity_id"]') return author;
    return null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return [author, subject, body];
    if (selector === 'button[type="submit"], input[type="submit"]') return [primaryButton, anonymousButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'keydown') state.keydownHandler = handler;
  },
  requestSubmit(submitter) {
    state.requestSubmitCalls.push(submitter === primaryButton ? 'primary' : 'anonymous');
  },
  reset() {},
  submit() {}
};
const statusNode = { dataset: {}, textContent: '', hidden: true, querySelector(){ return null; } };
const root = {
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    return null;
  },
  querySelectorAll() {
    return [];
  }
};

function keyEvent(label, overrides) {
  return Object.assign({
    key: 'Enter',
    ctrlKey: false,
    metaKey: false,
    shiftKey: false,
    altKey: false,
    target: body,
    preventDefault() { state.prevented.push(label); }
  }, overrides || {});
}

global.window = { addEventListener() {}, setTimeout(callback) { callback(); } };
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]' || selector.indexOf('[data-compose-root]') !== -1) return root;
    return null;
  },
  createElement(){ return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, querySelector(){ return null; } }; },
  createTextNode(text){ return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
state.keydownHandler(keyEvent('plain'));
state.keydownHandler(keyEvent('shift', { ctrlKey: true, shiftKey: true }));
state.keydownHandler(keyEvent('title', { ctrlKey: true, target: subject }));
state.keydownHandler(keyEvent('tags', { ctrlKey: true, target: tags }));
state.keydownHandler(keyEvent('checkbox', { ctrlKey: true, target: markdown }));
state.keydownHandler(keyEvent('ctrl', { ctrlKey: true }));
state.keydownHandler(keyEvent('meta', { metaKey: true }));
primaryButton.disabled = true;
state.keydownHandler(keyEvent('disabled', { ctrlKey: true }));

process.stdout.write(JSON.stringify({
  requestSubmitCalls: state.requestSubmitCalls,
  prevented: state.prevented,
  primaryClicks: state.primaryClicks,
  anonymousClicks: state.anonymousClicks
}));
NODE;

        $result = $this->runScript($script);

        assertSame(['primary', 'primary', 'primary', 'primary'], $result['requestSubmitCalls']);
        assertSame(['title', 'tags', 'ctrl', 'meta'], $result['prevented']);
        assertSame(0, $result['primaryClicks']);
        assertSame(0, $result['anonymousClicks']);
    }

    // Approved members' pages load browser_signing.js with the messaging scripts,
    // after DOMContentLoaded; it must still bind the composer and its Ctrl+Enter.
    public function testLateLoadBindsComposerCtrlEnterWithoutDomContentLoaded(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = { keydownHandler: null, requestSubmitCalls: [], domContentLoadedListeners: 0 };

function makeField(tagName, name, value, type) {
  return {
    tagName, name, value, defaultValue: value, dataset: {}, disabled: false, hidden: false,
    getAttribute(attribute) { return attribute === 'type' ? (type || null) : null; },
    addEventListener() {}
  };
}

const body = Object.assign(makeField('TEXTAREA', 'body', 'Draft body', null), { dataset: { composeFieldLabel: 'Body' } });
const author = makeField('INPUT', 'author_identity_id', '', 'hidden');
const primaryButton = { dataset: {}, disabled: false, click() {} };
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) { return selector === 'input[name="author_identity_id"]' ? author : null; },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return [author, body];
    if (selector === 'button[type="submit"], input[type="submit"]') return [primaryButton];
    return [];
  },
  addEventListener(type, handler) { if (type === 'keydown') state.keydownHandler = handler; },
  requestSubmit(submitter) { state.requestSubmitCalls.push(submitter === primaryButton ? 'primary' : 'other'); },
  reset() {},
  submit() {}
};
const statusNode = { dataset: {}, textContent: '', hidden: true, querySelector() { return null; } };
const root = {
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    return null;
  },
  querySelectorAll() { return []; }
};

global.window = { addEventListener() {}, setTimeout(callback) { callback(); } };
global.localStorage = { getItem() { return null; }, setItem() {}, removeItem() {} };
global.sessionStorage = { getItem() { return null; }, setItem() {}, removeItem() {} };
global.document = {
  readyState: 'complete',
  // DOMContentLoaded has already fired; a listener added now is never called.
  addEventListener(type) { if (type === 'DOMContentLoaded') state.domContentLoadedListeners += 1; },
  querySelector(selector) { return selector.indexOf('[data-compose-root]') !== -1 ? root : null; },
  createElement() { return { setAttribute() {}, style: {}, addEventListener() {}, appendChild() {}, querySelector() { return null; } }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild() {}, removeChild() {} }
};
global.navigator = {};

vm.runInThisContext(source);
let prevented = false;
if (state.keydownHandler) {
  state.keydownHandler({ key: 'Enter', ctrlKey: true, metaKey: false, shiftKey: false, altKey: false, target: body, preventDefault() { prevented = true; } });
}

process.stdout.write(JSON.stringify({
  bound: root.dataset.browserSigningBound || '',
  hasKeydownHandler: Boolean(state.keydownHandler),
  prevented,
  requestSubmitCalls: state.requestSubmitCalls,
  domContentLoadedListeners: state.domContentLoadedListeners
}));
NODE;

        $result = $this->runScript($script);

        assertSame('1', $result['bound']);
        assertSame(true, $result['hasKeydownHandler']);
        assertSame(true, $result['prevented']);
        assertSame(['primary'], $result['requestSubmitCalls']);
        assertSame(0, $result['domContentLoadedListeners']);
    }

    public function testReplySubmitTransportHelpersCollectFieldsAndParseResponses(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

function field(name, value) {
  return { name, value };
}

const fields = [
  field('thread_id', 'root-001'),
  field('parent_id', 'reply-001'),
  field('author_identity_id', 'openpgp:abc123'),
  field('board_tags', 'general'),
  field('body', 'Reply body')
];
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
process.stdout.write(JSON.stringify({
  isReply: helper.isReplyComposeForm(form),
  fields: helper.collectReplySubmitFields(form),
  success: helper.parseCreateReplyResponse('status=ok\npost_id=reply-002\nthread_id=root-001\ncommit_sha=abc999\n', { total: 12.3 }),
  failure: helper.parseCreateReplyResponse('error=Body is required.\n', {}),
  timing: helper.parseServerTimingHeader('lock_wait;dur=1.2, total;dur=4.5, invalid-name;dur=9, git_commit;dur=nope')
}));
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['isReply']);
        assertSame(
            [
                'thread_id' => 'root-001',
                'parent_id' => 'reply-001',
                'author_identity_id' => 'openpgp:abc123',
                'board_tags' => 'general',
                'body' => 'Reply body',
            ],
            $result['fields']
        );
        assertSame(true, $result['success']['ok']);
        assertSame('reply-002', $result['success']['postId']);
        assertSame('root-001', $result['success']['threadId']);
        assertSame('abc999', $result['success']['commitSha']);
        assertSame(12.3, $result['success']['serverTiming']['total']);
        assertSame(false, $result['failure']['ok']);
        assertSame('Body is required.', $result['failure']['error']);
        assertSame(1.2, $result['timing']['lock_wait']);
        assertSame(4.5, $result['timing']['total']);
        assertSame(false, array_key_exists('invalid-name', $result['timing']));
        assertSame(false, array_key_exists('git_commit', $result['timing']));
    }

    public function testReplySubmitTransportPostsUrlEncodedPayload(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let fetchCall = null;

function field(name, value) {
  return { name, value };
}

const fields = [
  field('thread_id', 'root-001'),
  field('parent_id', 'root-001'),
  field('author_identity_id', 'openpgp:abc123'),
  field('board_tags', 'general'),
  field('body', 'Reply body with spaces')
];
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  fetchCall = { url, options };
  return {
    headers: {
      get(name) {
        return name === 'Server-Timing' ? 'total;dur=9.5' : '';
      }
    },
    async text() {
      return 'status=ok\npost_id=reply-002\nthread_id=root-001\ncommit_sha=abc999\n';
    }
  };
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitReplyFormToApi(form).then((result) => {
  process.stdout.write(JSON.stringify({
    result,
    url: fetchCall.url,
    method: fetchCall.options.method,
    credentials: fetchCall.options.credentials,
    contentType: fetchCall.options.headers['Content-Type'],
    body: fetchCall.options.body
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/create_reply', $result['url']);
        assertSame('POST', $result['method']);
        assertSame('same-origin', $result['credentials']);
        assertSame('application/x-www-form-urlencoded; charset=UTF-8', $result['contentType']);
        assertStringContains('thread_id=root-001', $result['body']);
        assertStringContains('parent_id=root-001', $result['body']);
        assertStringContains('author_identity_id=openpgp%3Aabc123', $result['body']);
        assertStringContains('board_tags=general', $result['body']);
        assertStringContains('body=Reply+body+with+spaces', $result['body']);
        assertSame(true, $result['result']['ok']);
        assertSame('reply-002', $result['result']['postId']);
        assertSame(9.5, $result['result']['serverTiming']['total']);
    }

    public function testThreadSubmitTransportHelpersCollectFieldsAndParseResponses(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general updates'),
  field('subject', 'Thread subject'),
  field('body', 'Thread body')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
process.stdout.write(JSON.stringify({
  isThread: helper.isThreadComposeForm(form),
  fields: helper.collectThreadSubmitFields(form),
  success: helper.parseCreateThreadResponse('status=ok\npost_id=thread-002\nthread_id=thread-001\ncommit_sha=def999\n', { total: 22.4 }),
  failure: helper.parseCreateThreadResponse('error=Subject is required.\n', {})
}));
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['isThread']);
        assertSame(
            [
                'author_identity_id' => 'openpgp:def456',
                'board_tags' => 'general updates',
                'subject' => 'Thread subject',
                'body' => 'Thread body',
                'event_date' => '',
                'event_end_date' => '',
                'event_time' => '',
                'event_end_time' => '',
                'event_location' => '',
                'event_link' => '',
                'event_when' => '',
            ],
            $result['fields']
        );
        assertSame(true, $result['success']['ok']);
        assertSame('thread-002', $result['success']['postId']);
        assertSame('thread-001', $result['success']['threadId']);
        assertSame('def999', $result['success']['commitSha']);
        assertSame(22.4, $result['success']['serverTiming']['total']);
        assertSame(false, $result['failure']['ok']);
        assertSame('Subject is required.', $result['failure']['error']);
    }

    public function testThreadSubmitTransportHelperCollectsEventFieldsWhenPresent(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general'),
  field('subject', 'Cypher Night'),
  field('body', 'Doors open sharp.'),
  field('event_date', '2026-11-14'),
  field('event_end_date', '2026-11-15'),
  field('event_time', '19:30'),
  field('event_end_time', '22:00'),
  field('event_location', 'MIT Media Lab, E14'),
  field('event_link', 'https://example.test/cypher-night'),
  field('event_when', 'Saturday 7:30pm')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
process.stdout.write(JSON.stringify({
  fields: helper.collectThreadSubmitFields(form)
}));
NODE;

        $result = $this->runScript($script);

        assertSame(
            [
                'author_identity_id' => 'openpgp:def456',
                'board_tags' => 'general',
                'subject' => 'Cypher Night',
                'body' => 'Doors open sharp.',
                'event_date' => '2026-11-14',
                'event_end_date' => '2026-11-15',
                'event_time' => '19:30',
                'event_end_time' => '22:00',
                'event_location' => 'MIT Media Lab, E14',
                'event_link' => 'https://example.test/cypher-night',
                'event_when' => 'Saturday 7:30pm',
            ],
            $result['fields']
        );
    }

    public function testThreadSubmitTransportPostsUrlEncodedPayload(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let fetchCall = null;

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general updates'),
  field('subject', 'Thread subject with spaces'),
  field('body', 'Thread body with spaces')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  fetchCall = { url, options };
  return {
    headers: {
      get(name) {
        return name === 'Server-Timing' ? 'total;dur=14.25' : '';
      }
    },
    async text() {
      return 'status=ok\npost_id=thread-002\nthread_id=thread-001\ncommit_sha=def999\n';
    }
  };
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitThreadFormToApi(form).then((result) => {
  process.stdout.write(JSON.stringify({
    result,
    url: fetchCall.url,
    method: fetchCall.options.method,
    credentials: fetchCall.options.credentials,
    contentType: fetchCall.options.headers['Content-Type'],
    body: fetchCall.options.body
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/create_thread', $result['url']);
        assertSame('POST', $result['method']);
        assertSame('same-origin', $result['credentials']);
        assertSame('application/x-www-form-urlencoded; charset=UTF-8', $result['contentType']);
        assertStringContains('author_identity_id=openpgp%3Adef456', $result['body']);
        assertStringContains('board_tags=general+updates', $result['body']);
        assertStringContains('subject=Thread+subject+with+spaces', $result['body']);
        assertStringContains('body=Thread+body+with+spaces', $result['body']);
        assertSame(true, $result['result']['ok']);
        assertSame('thread-002', $result['result']['postId']);
        assertSame('thread-001', $result['result']['threadId']);
        assertSame('def999', $result['result']['commitSha']);
        assertSame(14.25, $result['result']['serverTiming']['total']);
    }

    public function testQuoteThreadTransportSelectsQuoteCreateAndPrepareEndpoints(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const form = { dataset: { composeKind: 'thread', authoringOperation: 'quote' } };

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {}, querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; }, body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
process.stdout.write(JSON.stringify({
  isQuote: helper.isQuoteComposeForm(form),
  createPath: helper.threadCreateApiPath(form),
  preparePath: helper.threadPrepareApiPath(form)
}));
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['isQuote']);
        assertSame('/api/create_quote', $result['createPath']);
        assertSame('/api/prepare_quote', $result['preparePath']);
    }

    public function testSignedQuoteSubmitPreparesSignsAndFinalizes(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture\n-----END PGP PRIVATE KEY BLOCK-----'
  },
  fetchCalls: [],
  signedText: '',
  detached: null,
  privateKeyArmored: ''
};

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general updates'),
  field('subject', 'Thread subject'),
  field('body', 'Thread body')
];
const form = {
  dataset: { composeKind: 'thread', authoringOperation: 'quote' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {
  openpgp: {
    async readKey(options) {
      state.publicKeyArmored = options.armoredKey;
      return { getFingerprint() { return 'DEF456'; } };
    },
    async readPrivateKey(options) {
      state.privateKeyArmored = options.armoredKey;
      return { key: 'private', getFingerprint() { return 'DEF456'; } };
    },
    async createMessage(options) {
      state.signedText = options.text;
      return { text: options.text };
    },
    async sign(options) {
      state.detached = options.detached;
      return '-----BEGIN PGP SIGNATURE-----\nfixture-signature\n-----END PGP SIGNATURE-----\n';
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetchCalls.push({ url: String(url), body });
  if (String(url) === '/api/prepare_quote') {
    return {
      headers: { get(name) { return name === 'Server-Timing' ? 'prepare;dur=2.5' : ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-123-qdb-1',
          thread_id: 'thread-123-qdb-1',
          record_path: 'records/posts/thread-123-qdb-1.txt',
          canonical_record: 'Post-ID: thread-123-qdb-1\n\nThread body\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }
  if (String(url) === '/api/create_prepared_post') {
    return {
      headers: { get(name) { return name === 'Server-Timing' ? 'total;dur=9.5' : ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'thread-123-qdb-1',
          thread_id: 'thread-123-qdb-1',
          record_path: 'records/posts/thread-123-qdb-1.txt',
          signature_path: 'records/posts/thread-123-qdb-1.txt.asc',
          commit_sha: 'def999'
        });
      }
    };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitSignedThreadFormToApi(form).then((result) => {
  const prepareBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[0].body));
  const finalizeBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[1].body));
  process.stdout.write(JSON.stringify({
    result,
    urls: state.fetchCalls.map((call) => call.url),
    prepareBody,
    finalizeBody,
    signedText: state.signedText,
    detached: state.detached,
    privateKeyArmored: state.privateKeyArmored
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(['/api/prepare_quote', '/api/create_prepared_post'], $result['urls']);
        assertSame('Thread subject', $result['prepareBody']['subject']);
        assertSame('Thread body', $result['prepareBody']['body']);
        assertSame('Post-ID: thread-123-qdb-1' . "\n\n" . 'Thread body' . "\n", $result['signedText']);
        assertSame(true, $result['detached']);
        assertStringContains('PRIVATE KEY BLOCK', $result['privateKeyArmored']);
        assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $result['finalizeBody']['prepare_token']);
        assertSame('thread-123-qdb-1', $result['finalizeBody']['post_id']);
        assertSame('records/posts/thread-123-qdb-1.txt', $result['finalizeBody']['record_path']);
        assertSame('openpgp:def456', $result['finalizeBody']['author_identity_id']);
        assertSame($result['signedText'], $result['finalizeBody']['canonical_record']);
        assertStringContains('BEGIN PGP SIGNATURE', $result['finalizeBody']['detached_signature']);
        assertSame(true, $result['result']['ok']);
        assertSame('thread-123-qdb-1', $result['result']['postId']);
        assertSame('def999', $result['result']['commitSha']);
        assertSame(9.5, $result['result']['serverTiming']['total']);
    }

    public function testSignedThreadSubmitRejectsMismatchedStoredKeypairBeforeFinalize(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\npublic\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nprivate\n-----END PGP PRIVATE KEY BLOCK-----'
  },
  fetchCalls: []
};

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general'),
  field('subject', 'Thread subject'),
  field('body', 'Thread body')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {
  openpgp: {
    async readKey() {
      return { getFingerprint() { return 'DEF456'; } };
    },
    async readPrivateKey() {
      return { getFingerprint() { return 'ABC123'; } };
    },
    async createMessage() {
      throw new Error('createMessage should not run for mismatched keys');
    },
    async sign() {
      throw new Error('sign should not run for mismatched keys');
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetchCalls.push({ url: String(url), body: options && options.body ? String(options.body) : '' });
  if (String(url) === '/api/prepare_thread') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-123',
          thread_id: 'thread-123',
          record_path: 'records/posts/thread-123.txt',
          canonical_record: 'Post-ID: thread-123\n\nThread body\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitSignedThreadFormToApi(form).then(() => {
  process.stderr.write('submit should have failed');
  process.exit(1);
}).catch((error) => {
  process.stdout.write(JSON.stringify({
    message: error.message,
    technicalDetails: error.technicalDetails || '',
    urls: state.fetchCalls.map((call) => call.url)
  }));
});
NODE;

        $result = $this->runScript($script);

        assertSame(['/api/prepare_thread'], $result['urls']);
        assertStringContains('private key does not match', $result['message']);
        assertStringContains('public_key_fingerprint=DEF456', $result['technicalDetails']);
        assertStringContains('private_key_fingerprint=ABC123', $result['technicalDetails']);
    }

    public function testSignedThreadSubmitRefreshesCachedAuthorIdentityBeforePrepare(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const oldFingerprint = '1111111111111111111111111111111111111111';
const newFingerprint = '2222222222222222222222222222222222222222';
const state = {
  localStore: {
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nnew public\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nnew private\n-----END PGP PRIVATE KEY BLOCK-----',
    forum_pki_fingerprint: oldFingerprint
  },
  fetchCalls: [],
  signedText: ''
};

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:' + oldFingerprint),
  field('board_tags', 'general'),
  field('subject', 'Thread subject'),
  field('body', 'Thread body')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  },
  appendChild(node) {
    fields.push(node);
  }
};

global.window = {
  openpgp: {
    async readKey() {
      return { getFingerprint() { return newFingerprint.toUpperCase(); } };
    },
    async readPrivateKey() {
      return { key: 'private', getFingerprint() { return newFingerprint.toUpperCase(); } };
    },
    async createMessage(options) {
      state.signedText = options.text;
      return { text: options.text };
    },
    async sign() {
      return '-----BEGIN PGP SIGNATURE-----\nsignature\n-----END PGP SIGNATURE-----\n';
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { type: '', name: '', value: '', setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetchCalls.push({ url: String(url), body });
  if (String(url) === '/api/prepare_thread') {
    const submitted = Object.fromEntries(new URLSearchParams(body));
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-123',
          thread_id: 'thread-123',
          record_path: 'records/posts/thread-123.txt',
          canonical_record: 'Post-ID: thread-123\nAuthor-Identity-ID: ' + submitted.author_identity_id + '\n\nThread body\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }
  if (String(url) === '/api/create_prepared_post') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'thread-123',
          thread_id: 'thread-123',
          record_path: 'records/posts/thread-123.txt',
          signature_path: 'records/posts/thread-123.txt.asc',
          commit_sha: 'abc123'
        });
      }
    };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitSignedThreadFormToApi(form).then((result) => {
  const prepareBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[0].body));
  const finalizeBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[1].body));
  process.stdout.write(JSON.stringify({
    result,
    prepareBody,
    finalizeBody,
    hiddenAuthorIdentityId: fields.find((item) => item.name === 'author_identity_id').value,
    storedFingerprint: state.localStore.forum_pki_fingerprint,
    signedText: state.signedText
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        $expectedIdentityId = 'openpgp:2222222222222222222222222222222222222222';
        assertSame(true, $result['result']['ok']);
        assertSame($expectedIdentityId, $result['prepareBody']['author_identity_id']);
        assertSame($expectedIdentityId, $result['finalizeBody']['author_identity_id']);
        assertSame($expectedIdentityId, $result['hiddenAuthorIdentityId']);
        assertSame('2222222222222222222222222222222222222222', strtolower($result['storedFingerprint']));
        assertStringContains('Author-Identity-ID: ' . $expectedIdentityId, $result['signedText']);
    }

    public function testSignedThreadSubmitRetriesDetachedSignatureFailureWithFreshPreparedRecord(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture\n-----END PGP PRIVATE KEY BLOCK-----'
  },
  fetchCalls: [],
  prepareCount: 0,
  finalizeCount: 0,
  signedTexts: []
};

function field(name, value) {
  return { name, value };
}

const fields = [
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general'),
  field('subject', 'Thread subject'),
  field('body', 'Thread body')
];
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {
  openpgp: {
    async readKey() {
      return { getFingerprint() { return 'DEF456'; } };
    },
    async readPrivateKey() {
      return { getFingerprint() { return 'DEF456'; } };
    },
    async createMessage(options) {
      state.signedTexts.push(options.text);
      return { text: options.text };
    },
    async sign() {
      return '-----BEGIN PGP SIGNATURE-----\nsignature-' + state.signedTexts.length + '\n-----END PGP SIGNATURE-----\n';
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetchCalls.push({ url: String(url), body });
  if (String(url) === '/api/prepare_thread') {
    state.prepareCount += 1;
    const suffix = String(state.prepareCount);
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: suffix.repeat(32),
          post_id: 'thread-' + suffix,
          thread_id: 'thread-' + suffix,
          record_path: 'records/posts/thread-' + suffix + '.txt',
          canonical_record: 'Post-ID: thread-' + suffix + '\n\nThread body\n',
          canonical_sha256: 'hash-' + suffix
        });
      }
    };
  }
  if (String(url) === '/api/create_prepared_post') {
    state.finalizeCount += 1;
    if (state.finalizeCount === 1) {
      return {
        headers: { get() { return ''; } },
        async text() {
          return JSON.stringify({
            status: 'error',
            error: 'Detached signature verification failed: signature_verification_failed ([GNUPG:] BADSIG DEF456 alice)'
          });
        }
      };
    }

    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'thread-2',
          thread_id: 'thread-2',
          record_path: 'records/posts/thread-2.txt',
          signature_path: 'records/posts/thread-2.txt.asc',
          commit_sha: 'abc999'
        });
      }
    };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitSignedThreadFormToApi(form).then((result) => {
  const firstFinalizeBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[1].body));
  const secondFinalizeBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[3].body));
  process.stdout.write(JSON.stringify({
    result,
    urls: state.fetchCalls.map((call) => call.url),
    signedTexts: state.signedTexts,
    firstFinalizeBody,
    secondFinalizeBody
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(['/api/prepare_thread', '/api/create_prepared_post', '/api/prepare_thread', '/api/create_prepared_post'], $result['urls']);
        assertSame(['Post-ID: thread-1' . "\n\n" . 'Thread body' . "\n", 'Post-ID: thread-2' . "\n\n" . 'Thread body' . "\n"], $result['signedTexts']);
        assertSame('11111111111111111111111111111111', $result['firstFinalizeBody']['prepare_token']);
        assertSame('22222222222222222222222222222222', $result['secondFinalizeBody']['prepare_token']);
        assertStringContains('signature-2', $result['secondFinalizeBody']['detached_signature']);
        assertSame(true, $result['result']['ok']);
        assertSame('thread-2', $result['result']['postId']);
    }

    public function testSignedReplySubmitPreparesSignsAndFinalizes(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_public_key: '-----BEGIN PGP PUBLIC KEY BLOCK-----\nfixture\n-----END PGP PUBLIC KEY BLOCK-----',
    forum_pki_private_key: '-----BEGIN PGP PRIVATE KEY BLOCK-----\nfixture\n-----END PGP PRIVATE KEY BLOCK-----'
  },
  fetchCalls: [],
  signedText: ''
};

function field(name, value) {
  return { name, value };
}

const fields = [
  field('thread_id', 'root-001'),
  field('parent_id', 'root-001'),
  field('author_identity_id', 'openpgp:def456'),
  field('board_tags', 'general'),
  field('body', 'Reply body')
];
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const match = selector.match(/^\[name="([^"]+)"\]$/);
    if (!match) {
      return null;
    }

    return fields.find((item) => item.name === match[1]) || null;
  }
};

global.window = {
  openpgp: {
    async readKey() {
      return { getFingerprint() { return 'DEF456'; } };
    },
    async readPrivateKey() {
      return { key: 'private', getFingerprint() { return 'DEF456'; } };
    },
    async createMessage(options) {
      state.signedText = options.text;
      return { text: options.text };
    },
    async sign() {
      return '-----BEGIN PGP SIGNATURE-----\nreply-signature\n-----END PGP SIGNATURE-----';
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement() { return { setAttribute(){}, style:{}, addEventListener(){}, appendChild(){}, select(){} }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  const body = options && options.body ? String(options.body) : '';
  state.fetchCalls.push({ url: String(url), body });
  if (String(url) === '/api/prepare_reply') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
          post_id: 'reply-123',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-123.txt',
          canonical_record: 'Post-ID: reply-123\nThread-ID: root-001\nParent-ID: root-001\n\nReply body\n',
          canonical_sha256: 'hash456'
        });
      }
    };
  }
  if (String(url) === '/api/create_prepared_post') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'reply-123',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-123.txt',
          signature_path: 'records/posts/reply-123.txt.asc',
          commit_sha: 'abc999'
        });
      }
    };
  }

  throw new Error('Unexpected fetch: ' + url);
};

vm.runInThisContext(source);
window.__forumComposeNormalization.submitSignedReplyFormToApi(form).then((result) => {
  const prepareBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[0].body));
  const finalizeBody = Object.fromEntries(new URLSearchParams(state.fetchCalls[1].body));
  process.stdout.write(JSON.stringify({
    result,
    urls: state.fetchCalls.map((call) => call.url),
    prepareBody,
    finalizeBody,
    signedText: state.signedText
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(['/api/prepare_reply', '/api/create_prepared_post'], $result['urls']);
        assertSame('root-001', $result['prepareBody']['thread_id']);
        assertSame('root-001', $result['prepareBody']['parent_id']);
        assertSame('Reply body', $result['prepareBody']['body']);
        assertSame('Post-ID: reply-123' . "\n" . 'Thread-ID: root-001' . "\n" . 'Parent-ID: root-001' . "\n\n" . 'Reply body' . "\n", $result['signedText']);
        assertSame('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', $result['finalizeBody']['prepare_token']);
        assertSame('reply-123', $result['finalizeBody']['post_id']);
        assertSame('records/posts/reply-123.txt', $result['finalizeBody']['record_path']);
        assertSame('openpgp:def456', $result['finalizeBody']['author_identity_id']);
        assertSame($result['signedText'], $result['finalizeBody']['canonical_record']);
        assertStringContains('reply-signature', $result['finalizeBody']['detached_signature']);
        assertSame(true, $result['result']['ok']);
        assertSame('reply-123', $result['result']['postId']);
        assertSame('root-001', $result['result']['threadId']);
        assertSame('abc999', $result['result']['commitSha']);
    }

    public function testPendingReplyCardRendererEscapesBodyAndInsertsBeforeComposer(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    children: [],
    parentNode: null,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      return child;
    },
    querySelector(selector) {
      if (selector === '.body') {
        return this.children.find((child) => child.className === 'body') || null;
      }
      if (selector === '[data-role="pending-reply-status"]') {
        return this.children.find((child) => child.attributes['data-role'] === 'pending-reply-status') || null;
      }
      return null;
    }
  };
}

const parent = {
  children: [],
  insertBefore(child, before) {
    child.parentNode = this;
    const index = this.children.indexOf(before);
    if (index === -1) {
      this.children.push(child);
      return child;
    }
    this.children.splice(index, 0, child);
    return child;
  }
};
const composer = { parentNode: parent, id: 'composer' };
parent.children.push({ id: 'existing-reply' }, composer);

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
const card = helper.createPendingReplyCard({
  pendingId: 'pending-reply:test',
  parentId: 'root-001',
  body: '<script>alert(1)</script>\nsecond line',
  authorLabel: 'Posting as Alice',
  status: 'Posting...'
});
const inserted = helper.insertPendingReplyCard(composer, card);
const anonymousCard = helper.createPendingReplyCard({ body: 'Reply without an author label' });
process.stdout.write(JSON.stringify({
  inserted,
  anonymousChildren: anonymousCard.children.map((child) => child.className),
  anonymousBody: anonymousCard.querySelector('.body').textContent,
  anonymousStatus: anonymousCard.querySelector('[data-role="pending-reply-status"]').textContent,
  cardId: card.id,
  className: card.className,
  pendingId: card.attributes['data-pending-reply-id'],
  parentId: card.attributes['data-parent-id'],
  author: card.children[0].textContent,
  bodyText: card.querySelector('.body').textContent,
  bodyChildCount: card.querySelector('.body').children.length,
  status: card.querySelector('[data-role="pending-reply-status"]').textContent,
  order: parent.children.map((child) => child.id)
}));
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['inserted']);
        assertSame(['body', 'meta pending-reply-status'], $result['anonymousChildren']);
        assertSame('Reply without an author label', $result['anonymousBody']);
        assertSame('Posting...', $result['anonymousStatus']);
        assertSame('pending-reply:test', $result['cardId']);
        assertSame('card post-card pending-reply-card', $result['className']);
        assertSame('pending-reply:test', $result['pendingId']);
        assertSame('root-001', $result['parentId']);
        assertSame('Posting as Alice', $result['author']);
        assertSame("<script>alert(1)</script>\nsecond line", $result['bodyText']);
        assertSame(0, $result['bodyChildCount']);
        assertSame('Posting...', $result['status']);
        assertSame(['existing-reply', 'pending-reply:test', 'composer'], $result['order']);
    }

    public function testPendingThreadShellRendererEscapesContentAndInsertsBeforeComposeCard(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    children: [],
    parentNode: null,
    firstChild: null,
    get nextSibling() {
      if (!this.parentNode) {
        return null;
      }
      const index = this.parentNode.children.indexOf(this);
      return index === -1 ? null : (this.parentNode.children[index + 1] || null);
    },
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    getAttribute(name) {
      return this.attributes[name] || null;
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      if (!this.firstChild) {
        this.firstChild = child;
      }
      return child;
    },
    insertBefore(child, before) {
      child.parentNode = this;
      const index = this.children.indexOf(before);
      if (index === -1) {
        this.children.push(child);
      } else {
        this.children.splice(index, 0, child);
      }
      this.firstChild = this.children[0] || null;
      return child;
    },
    querySelector(selector) {
      if (selector === 'h2') {
        return this.children.find((child) => child.tagName === 'h2') || null;
      }
      if (selector === '.body') {
        return this.children.find((child) => child.className === 'body') || null;
      }
      if (selector === '.pending-thread-tags') {
        return this.children.find((child) => child.className === 'meta pending-thread-tags') || null;
      }
      if (selector === '[data-role="pending-thread-status"]') {
        return this.children.find((child) => child.attributes['data-role'] === 'pending-thread-status') || null;
      }
      return null;
    }
  };
}

const root = makeNode('section');
const intro = makeNode('p');
intro.id = 'intro';
const formCard = makeNode('article');
formCard.id = 'compose-card';
const form = {
  id: 'compose-form',
  closest(selector) {
    return selector === '.card' ? formCard : null;
  }
};
root.appendChild(intro);
root.appendChild(formCard);
root.querySelector = function(selector) {
  return selector === '[data-compose-form]' ? form : null;
};

global.window = {};
global.localStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return null; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
const helper = window.__forumComposeNormalization;
const shell = helper.createPendingThreadShell({
  pendingId: 'pending-thread:test',
  subject: '<img src=x onerror=alert(1)>',
  boardTags: 'general <script>',
  body: '<script>alert(1)</script>\nsecond line',
  status: 'Creating thread...'
});
const inserted = helper.insertPendingThreadShell(root, shell);

const boardRoot = makeNode('section');
boardRoot.setAttribute('data-pending-thread-position', 'after');
const boardComposeCard = makeNode('article');
boardComposeCard.id = 'board-compose-card';
const firstThread = makeNode('article');
firstThread.id = 'first-thread';
const boardForm = {
  id: 'board-compose-form',
  closest(selector) {
    return selector === '.card' ? boardComposeCard : null;
  }
};
boardRoot.appendChild(boardComposeCard);
boardRoot.appendChild(firstThread);
boardRoot.querySelector = function(selector) {
  return selector === '[data-compose-form]' ? boardForm : null;
};
const boardShell = helper.createPendingThreadShell({ pendingId: 'pending-thread:board' });
const boardInserted = helper.insertPendingThreadShell(boardRoot, boardShell);

// A composer after the list: the pending thread goes above the first thread, not below the composer.
const listSection = makeNode('section');
const topPinnedThread = makeNode('article');
topPinnedThread.id = 'top-pinned-thread';
topPinnedThread.querySelector = function(selector) {
  return selector === '.pinned-thread-marker' ? {} : null;
};
const topFirstThread = makeNode('article');
topFirstThread.id = 'top-first-thread';
const topSecondThread = makeNode('article');
topSecondThread.id = 'top-second-thread';
const bottomComposeRoot = makeNode('article');
bottomComposeRoot.id = 'bottom-compose-card';
bottomComposeRoot.setAttribute('data-pending-thread-position', 'top');
listSection.appendChild(topPinnedThread);
listSection.appendChild(topFirstThread);
listSection.appendChild(topSecondThread);
listSection.appendChild(bottomComposeRoot);
listSection.querySelectorAll = function() {
  return [topPinnedThread, topFirstThread, topSecondThread];
};
const topInserted = helper.insertPendingThreadShell(bottomComposeRoot, helper.createPendingThreadShell({ pendingId: 'pending-thread:top' }));

process.stdout.write(JSON.stringify({
  inserted,
  boardInserted,
  shellId: shell.id,
  className: shell.className,
  pendingId: shell.attributes['data-pending-thread-id'],
  subjectText: shell.querySelector('h2').textContent,
  tagsText: shell.querySelector('.pending-thread-tags').textContent,
  bodyText: shell.querySelector('.body').textContent,
  bodyChildCount: shell.querySelector('.body').children.length,
  status: shell.querySelector('[data-role="pending-thread-status"]').textContent,
  order: root.children.map((child) => child.id),
  boardOrder: boardRoot.children.map((child) => child.id),
  topInserted,
  topOrder: listSection.children.map((child) => child.id)
}));
NODE;

        $result = $this->runScript($script);

        assertSame(true, $result['inserted']);
        assertSame('pending-thread:test', $result['shellId']);
        assertSame('card pending-thread-shell', $result['className']);
        assertSame('pending-thread:test', $result['pendingId']);
        assertSame('<img src=x onerror=alert(1)>', $result['subjectText']);
        assertSame('Board tags: general <script>', $result['tagsText']);
        assertSame("<script>alert(1)</script>\nsecond line", $result['bodyText']);
        assertSame(0, $result['bodyChildCount']);
        assertSame('Creating thread...', $result['status']);
        assertSame(['intro', 'pending-thread:test', 'compose-card'], $result['order']);
        assertSame(true, $result['boardInserted']);
        assertSame(true, $result['topInserted']);
        assertSame(['top-pinned-thread', 'pending-thread:top', 'top-first-thread', 'top-second-thread', 'bottom-compose-card'], $result['topOrder']);
        assertSame(['board-compose-card', 'pending-thread:board', 'first-thread'], $result['boardOrder']);
    }

    public function testThreadSubmitRendersPendingShellBeforeApiResponseAndNavigatesOnSuccess(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'DEF456',
    forum_pki_published_fingerprint: 'DEF456',
    'forum_compose_draft:thread': '{"fields":{"board_tags":"general","subject":"Thread subject","body":"Thread body\\nsecond line"}}'
  },
  sessionStore: {},
  localRemoveCalls: [],
  submitHandler: null,
  pageShowHandlers: [],
  fetchCalls: [],
  assignedUrl: '',
  resolveCreatePreparedPost: null,
  formSubmitted: 0,
  marks: [],
  debugEvents: [],
  now: 0
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    firstChild: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      if (!this.firstChild) this.firstChild = child;
      return child;
    },
    insertBefore(child, before) {
      child.parentNode = this;
      const index = this.children.indexOf(before);
      this.children.splice(index < 0 ? this.children.length : index, 0, child);
      this.firstChild = this.children[0] || null;
      return child;
    },
    removeChild(child) {
      const index = this.children.indexOf(child);
      if (index >= 0) this.children.splice(index, 1);
      this.firstChild = this.children[0] || null;
    },
    querySelector(selector) {
      if (selector === 'h2') return this.children.find((child) => child.tagName === 'h2') || null;
      if (selector === '.body') return this.children.find((child) => child.className === 'body') || null;
      if (selector === '.pending-thread-tags') return this.children.find((child) => child.className === 'meta pending-thread-tags') || null;
      if (selector === '[data-role="pending-thread-status"]') return this.children.find((child) => child.attributes['data-role'] === 'pending-thread-status') || null;
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    listeners: {},
    addEventListener(type, handler) { this.listeners[type] = handler; }
  };
}

const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  makeField('INPUT', 'subject', 'Thread subject', 'text'),
  makeField('TEXTAREA', 'body', 'Thread body\nsecond line', null)
];
const submitButton = { disabled: false, dataset: {} };
const formCard = makeNode('article');
formCard.id = 'compose-card';
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const exact = {
      'input[name="author_identity_id"]': fields[0],
      '[name="author_identity_id"]': fields[0],
      '[name="board_tags"]': fields[1],
      '[name="subject"]': fields[2],
      '[name="body"]': fields[3]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') state.submitHandler = handler;
  },
  appendChild(field) {
    fields.push(field);
  },
  closest(selector) {
    return selector === '.card' ? formCard : null;
  },
  submit() {
    state.formSubmitted += 1;
  },
  reset() {
    fields.find((field) => field.name === 'body').value = 'Prefilled body';
    fields.find((field) => field.name === 'subject').value = 'Prefilled subject';
  }
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const root = makeNode('section');
root.dataset = {};
const intro = makeNode('p');
intro.id = 'intro';
root.appendChild(intro);
root.appendChild(formCard);
root.querySelector = function(selector) {
  if (selector === '[data-compose-form]') return form;
  if (selector === '[data-role="compose-identity-status"]') return statusNode;
  return null;
};
root.querySelectorAll = function() { return []; };

global.window = {
  addEventListener(type, handler) {
    if (type === 'pageshow') state.pageShowHandlers.push(handler);
  },
  openpgp: {
    async readKey() { return { getFingerprint() { return 'DEF456'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'DEF456'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nthread-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: {
    search: '?debug_timing=1',
    assign(url) {
      state.assignedUrl = url;
    }
  },
  performance: {
    now() {
      state.now += 10;
      return state.now;
    },
    mark(name, options) {
      state.marks.push({
        name,
        action: options && options.detail ? options.detail.action : '',
        status: options && options.detail ? options.detail.status || '' : ''
      });
    }
  }
};
global.console = {
  info(label, payload) {
    state.debugEvents.push({ label, payload });
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) {
    state.localRemoveCalls.push(key);
    delete state.localStore[key];
  }
};
global.sessionStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.sessionStore, key) ? state.sessionStore[key] : ''; },
  setItem(key, value) { state.sessionStore[key] = String(value); },
  removeItem(key) { delete state.sessionStore[key]; }
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetchCalls.push({ url, options });
  if (String(url).indexOf('/api/get_profile') === 0) {
    return { ok: true };
  }
  if (String(url).indexOf('/api/set_identity_hint') === 0) {
    return { async text() { return 'status=ok\n'; } };
  }
  if (url === '/api/prepare_thread') {
    return {
      headers: { get(name) { return name === 'Server-Timing' ? 'prepare;dur=3.5' : ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-001',
          thread_id: 'thread-001',
          record_path: 'records/posts/thread-001.txt',
          canonical_record: 'Post-ID: thread-001\n\nThread body\nsecond line\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    return new Promise((resolve) => {
      state.resolveCreatePreparedPost = function () {
        resolve({
          headers: { get(name) { return name === 'Server-Timing' ? 'total;dur=11.5' : ''; } },
          async text() {
            return JSON.stringify({
              status: 'ok',
              post_id: 'thread-001',
              thread_id: 'thread-001',
              record_path: 'records/posts/thread-001.txt',
              signature_path: 'records/posts/thread-001.txt.asc',
              commit_sha: 'def999'
            });
          }
        });
      };
    });
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
(async function () {
  const submitPromise = state.submitHandler({
    submitter: submitButton,
    preventDefault() {}
  });
  for (let index = 0; index < 100 && state.resolveCreatePreparedPost === null; index += 1) {
    await Promise.resolve();
  }
  const pendingShell = root.children.find((child) => child.attributes && child.attributes['data-pending-thread-id']);
  const optimistic = {
    fetchUrls: state.fetchCalls.map((call) => call.url),
    pendingExists: Boolean(pendingShell),
    order: root.children.map((child) => child.id),
    pendingSubject: pendingShell ? pendingShell.querySelector('h2').textContent : '',
    pendingTags: pendingShell ? pendingShell.querySelector('.pending-thread-tags').textContent : '',
    pendingBody: pendingShell ? pendingShell.querySelector('.body').textContent : '',
    pendingBodyChildren: pendingShell ? pendingShell.querySelector('.body').children.length : -1,
    status: statusNode.textContent,
    submitDisabled: submitButton.disabled,
    authorIdentityId: fields[0].value,
    formSubmitted: state.formSubmitted,
    draftExists: Object.prototype.hasOwnProperty.call(state.localStore, 'forum_compose_draft:thread'),
    recentlyClearedDraft: state.sessionStore.forum_recently_cleared_compose_draft || ''
  };
  const inFlightBody = fields.find((field) => field.name === 'body');
  inFlightBody.listeners.input();
  inFlightBody.listeners.change();
  const draftSavedInFlight = Object.prototype.hasOwnProperty.call(state.localStore, 'forum_compose_draft:thread');
  await state.submitHandler({ submitter: submitButton, preventDefault() {} });
  const finalizeCallsAfterRepeatClick = state.fetchCalls.filter((call) => call.url === '/api/create_prepared_post').length;
  state.resolveCreatePreparedPost();
  await submitPromise;
  state.pageShowHandlers.forEach((handler) => handler({ persisted: true }));
  const restored = {
    disabled: submitButton.disabled,
    subject: fields.find((field) => field.name === 'subject').value,
    body: fields.find((field) => field.name === 'body').value,
    draftExists: Object.prototype.hasOwnProperty.call(state.localStore, 'forum_compose_draft:thread')
  };
  const completedMarks = state.marks.slice();
  const completedRemoveCalls = state.localRemoveCalls.slice();
  fields.find((field) => field.name === 'body').value = 'A new post after Back';
  state.resolveCreatePreparedPost = null;
  const secondSubmit = state.submitHandler({ submitter: submitButton, preventDefault() {} });
  for (let index = 0; index < 100 && state.resolveCreatePreparedPost === null; index += 1) {
    await Promise.resolve();
  }
  const newPostReachedFinalize = state.resolveCreatePreparedPost !== null;
  if (newPostReachedFinalize) state.resolveCreatePreparedPost();
  await secondSubmit;
  process.stdout.write(JSON.stringify({
    optimistic,
    draftSavedInFlight,
    finalizeCallsAfterRepeatClick,
    restored,
    newPostReachedFinalize,
    assignedUrl: state.assignedUrl,
    removeCalls: completedRemoveCalls,
    finalFormSubmitted: state.formSubmitted,
    marks: completedMarks,
    debugEvents: state.debugEvents
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame([
            '/api/set_identity_hint?identity_hint=openpgp%3Adef456',
            '/api/set_identity_hint?identity_hint=openpgp%3Adef456',
            '/api/prepare_thread',
            '/api/create_prepared_post',
        ], $result['optimistic']['fetchUrls']);
        assertSame(true, $result['optimistic']['pendingExists']);
        assertSame(false, $result['draftSavedInFlight']);
        assertSame(1, $result['finalizeCallsAfterRepeatClick']);
        assertSame(['disabled' => false, 'subject' => '', 'body' => '', 'draftExists' => false], $result['restored']);
        assertSame(true, $result['newPostReachedFinalize']);
        assertSame(['intro', 'post-thread-001', 'compose-card'], $result['optimistic']['order']);
        assertSame('Thread subject', $result['optimistic']['pendingSubject']);
        assertSame('Board tags: general', $result['optimistic']['pendingTags']);
        assertSame("Thread body\nsecond line", $result['optimistic']['pendingBody']);
        assertSame(0, $result['optimistic']['pendingBodyChildren']);
        assertSame('Creating signed thread...', $result['optimistic']['status']);
        assertSame(true, $result['optimistic']['submitDisabled']);
        assertSame('openpgp:def456', $result['optimistic']['authorIdentityId']);
        assertSame(0, $result['optimistic']['formSubmitted']);
        assertSame(false, $result['optimistic']['draftExists']);
        assertSame('forum_compose_draft:thread', $result['optimistic']['recentlyClearedDraft']);
        assertSame('/threads/thread-001?created_post_id=thread-001', $result['assignedUrl']);
        assertSame(['forum_compose_draft:thread'], $result['removeCalls']);
        assertSame(0, $result['finalFormSubmitted']);
        assertSame(
            [
                'forum_action_start',
                'forum_identity_start',
                'forum_identity_hint_fetch_start',
                'forum_identity_hint_response',
                'forum_identity_ready',
                'forum_first_feedback',
                'forum_fetch_start',
                'forum_prepare_complete',
                'forum_signing_start',
                'forum_signing_complete',
                'forum_response_received',
                'forum_reconcile_complete',
                'forum_action_complete',
            ],
            array_column($result['marks'], 'name')
        );
        assertSame('compose_thread', $result['marks'][0]['action']);
        assertSame('ok', $result['marks'][12]['status']);
        assertSame('[forum timing]', $result['debugEvents'][0]['label']);
        assertSame('compose_thread', $result['debugEvents'][0]['payload']['action']);
        assertSame('ok', $result['debugEvents'][0]['payload']['status']);
        assertSame(11.5, $result['debugEvents'][0]['payload']['server_timing']['total']);
        assertSame(false, array_key_exists('subject', $result['debugEvents'][0]['payload']));
        assertSame(false, array_key_exists('body', $result['debugEvents'][0]['payload']));
        assertSame(false, array_key_exists('private_key', $result['debugEvents'][0]['payload']));
    }

    public function testThreadSubmitFailureRemovesPendingShellAndRestoresDraft(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'DEF456',
    forum_pki_published_fingerprint: 'DEF456'
  },
  sessionStore: {},
  submitHandler: null,
  fetchCalls: [],
  assignedUrl: '',
  formSubmitted: 0
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    firstChild: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      if (!this.firstChild) this.firstChild = child;
      return child;
    },
    insertBefore(child, before) {
      child.parentNode = this;
      const index = this.children.indexOf(before);
      this.children.splice(index < 0 ? this.children.length : index, 0, child);
      this.firstChild = this.children[0] || null;
      return child;
    },
    removeChild(child) {
      const index = this.children.indexOf(child);
      if (index >= 0) this.children.splice(index, 1);
      this.firstChild = this.children[0] || null;
    },
    querySelector() {
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  makeField('INPUT', 'subject', 'Thread subject', 'text'),
  makeField('TEXTAREA', 'body', 'Thread body', null)
];
const submitButton = { disabled: false, dataset: {} };
const formCard = makeNode('article');
formCard.id = 'compose-card';
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const exact = {
      'input[name="author_identity_id"]': fields[0],
      '[name="author_identity_id"]': fields[0],
      '[name="board_tags"]': fields[1],
      '[name="subject"]': fields[2],
      '[name="body"]': fields[3]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') state.submitHandler = handler;
  },
  appendChild(field) {
    fields.push(field);
  },
  closest(selector) {
    return selector === '.card' ? formCard : null;
  },
  submit() {
    state.formSubmitted += 1;
  },
  reset() {}
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const root = makeNode('section');
root.dataset = {};
const intro = makeNode('p');
intro.id = 'intro';
root.appendChild(intro);
root.appendChild(formCard);
root.querySelector = function(selector) {
  if (selector === '[data-compose-form]') return form;
  if (selector === '[data-role="compose-identity-status"]') return statusNode;
  return null;
};
root.querySelectorAll = function() { return []; };

global.window = {
  addEventListener() {},
  openpgp: {
    async readKey() { return { getFingerprint() { return 'DEF456'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'DEF456'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nthread-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: {
    search: '',
    assign(url) {
      state.assignedUrl = url;
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.sessionStore, key) ? state.sessionStore[key] : ''; },
  setItem(key, value) { state.sessionStore[key] = String(value); },
  removeItem(key) { delete state.sessionStore[key]; }
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetchCalls.push({ url, options });
  if (String(url).indexOf('/api/get_profile') === 0) {
    return { ok: true };
  }
  if (String(url).indexOf('/api/set_identity_hint') === 0) {
    return { async text() { return 'status=ok\n'; } };
  }
  if (url === '/api/prepare_thread') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-001',
          thread_id: 'thread-001',
          record_path: 'records/posts/thread-001.txt',
          canonical_record: 'Post-ID: thread-001\n\nThread body\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({ status: 'error', error: 'Subject is required.' });
      }
    };
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
(async function () {
  await state.submitHandler({
    submitter: submitButton,
    preventDefault() {}
  });
  process.stdout.write(JSON.stringify({
    fetchUrls: state.fetchCalls.map((call) => call.url),
    pendingCount: root.children.filter((child) => child.attributes && child.attributes['data-pending-thread-id']).length,
    order: root.children.map((child) => child.id),
    status: statusNode.textContent,
    statusKind: statusNode.dataset.kind || '',
    submitDisabled: submitButton.disabled,
    assignedUrl: state.assignedUrl,
    formSubmitted: state.formSubmitted,
    draft: JSON.parse(state.localStore['forum_compose_draft:thread'] || '{}'),
    recentlyClearedDraft: state.sessionStore.forum_recently_cleared_compose_draft || ''
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('/api/prepare_thread', $result['fetchUrls'][2]);
        assertSame('/api/create_prepared_post', $result['fetchUrls'][3]);
        assertSame(0, $result['pendingCount']);
        assertSame(['intro', 'compose-card'], $result['order']);
        assertSame('Subject is required.', $result['status']);
        assertSame('error', $result['statusKind']);
        assertSame(false, $result['submitDisabled']);
        assertSame('', $result['assignedUrl']);
        assertSame(0, $result['formSubmitted']);
        assertSame('general', $result['draft']['fields']['board_tags']);
        assertSame('Thread subject', $result['draft']['fields']['subject']);
        assertSame('Thread body', $result['draft']['fields']['body']);
        assertSame('', $result['recentlyClearedDraft']);
    }

    public function testThreadSubmitIgnoresDuplicatePendingSubmitAndAllowsRetryAfterFailure(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'DEF456',
    forum_pki_published_fingerprint: 'DEF456'
  },
  submitHandler: null,
  prepareFetchCount: 0,
  finalizeFetchCount: 0,
  preventDefaultCount: 0,
  resolveFirstFinalize: null,
  assignedUrl: ''
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    firstChild: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      if (!this.firstChild) this.firstChild = child;
      return child;
    },
    insertBefore(child, before) {
      child.parentNode = this;
      const index = this.children.indexOf(before);
      this.children.splice(index < 0 ? this.children.length : index, 0, child);
      this.firstChild = this.children[0] || null;
      return child;
    },
    removeChild(child) {
      const index = this.children.indexOf(child);
      if (index >= 0) this.children.splice(index, 1);
      this.firstChild = this.children[0] || null;
    },
    querySelector() {
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'text'),
  makeField('INPUT', 'subject', 'Retry thread', 'text'),
  makeField('TEXTAREA', 'body', 'Retry body', null)
];
const submitButton = { disabled: false, dataset: {} };
const formCard = makeNode('article');
formCard.id = 'compose-card';
const form = {
  dataset: { composeKind: 'thread' },
  querySelector(selector) {
    const exact = {
      'input[name="author_identity_id"]': fields[0],
      '[name="author_identity_id"]': fields[0],
      '[name="board_tags"]': fields[1],
      '[name="subject"]': fields[2],
      '[name="body"]': fields[3]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') state.submitHandler = handler;
  },
  appendChild(field) {
    fields.push(field);
  },
  closest(selector) {
    return selector === '.card' ? formCard : null;
  },
  submit() {},
  reset() {}
};
const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const root = makeNode('section');
root.dataset = {};
root.appendChild(formCard);
root.querySelector = function(selector) {
  if (selector === '[data-compose-form]') return form;
  if (selector === '[data-role="compose-identity-status"]') return statusNode;
  return null;
};
root.querySelectorAll = function() { return []; };

function submitEvent() {
  return {
    submitter: submitButton,
    preventDefault() {
      state.preventDefaultCount += 1;
    }
  };
}

global.window = {
  addEventListener() {},
  openpgp: {
    async readKey() { return { getFingerprint() { return 'DEF456'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'DEF456'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nthread-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: {
    search: '',
    assign(url) {
      state.assignedUrl = url;
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url) {
  if (String(url).indexOf('/api/get_profile') === 0) return { ok: true };
  if (String(url).indexOf('/api/set_identity_hint') === 0) return { async text() { return 'status=ok\n'; } };
  if (url === '/api/prepare_thread') {
    state.prepareFetchCount += 1;
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
          post_id: 'thread-001',
          thread_id: 'thread-001',
          record_path: 'records/posts/thread-001.txt',
          canonical_record: 'Post-ID: thread-001\n\nRetry body\n',
          canonical_sha256: 'hash123'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    state.finalizeFetchCount += 1;
    if (state.finalizeFetchCount === 1) {
      return new Promise((resolve) => {
        state.resolveFirstFinalize = function () {
          resolve({
            headers: { get() { return ''; } },
            async text() { return JSON.stringify({ status: 'error', error: 'Temporary failure.' }); }
          });
        };
      });
    }
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'thread-001',
          thread_id: 'thread-001',
          record_path: 'records/posts/thread-001.txt',
          signature_path: 'records/posts/thread-001.txt.asc',
          commit_sha: 'def999'
        });
      }
    };
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
(async function () {
  const firstSubmit = state.submitHandler(submitEvent());
  for (let index = 0; index < 20 && state.resolveFirstFinalize === null; index += 1) {
    await Promise.resolve();
  }
  await state.submitHandler(submitEvent());
  const duplicateSnapshot = {
    prepareFetchCount: state.prepareFetchCount,
    finalizeFetchCount: state.finalizeFetchCount,
    preventDefaultCount: state.preventDefaultCount,
    submitDisabled: submitButton.disabled,
    pendingCount: root.children.filter((child) => child.attributes && child.attributes['data-pending-thread-id']).length
  };
  state.resolveFirstFinalize();
  await firstSubmit;
  const afterFailure = {
    prepareFetchCount: state.prepareFetchCount,
    finalizeFetchCount: state.finalizeFetchCount,
    submitDisabled: submitButton.disabled,
    pendingCount: root.children.filter((child) => child.attributes && child.attributes['data-pending-thread-id']).length,
    status: statusNode.textContent
  };
  await state.submitHandler(submitEvent());
  process.stdout.write(JSON.stringify({
    duplicateSnapshot,
    afterFailure,
    finalPrepareFetchCount: state.prepareFetchCount,
    finalFinalizeFetchCount: state.finalizeFetchCount,
    finalPreventDefaultCount: state.preventDefaultCount,
    finalPendingCount: root.children.filter((child) => child.attributes && child.attributes['data-pending-thread-id']).length,
    assignedUrl: state.assignedUrl
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(1, $result['duplicateSnapshot']['prepareFetchCount']);
        assertSame(1, $result['duplicateSnapshot']['finalizeFetchCount']);
        assertSame(2, $result['duplicateSnapshot']['preventDefaultCount']);
        assertSame(true, $result['duplicateSnapshot']['submitDisabled']);
        assertSame(1, $result['duplicateSnapshot']['pendingCount']);
        assertSame(1, $result['afterFailure']['prepareFetchCount']);
        assertSame(1, $result['afterFailure']['finalizeFetchCount']);
        assertSame(false, $result['afterFailure']['submitDisabled']);
        assertSame(0, $result['afterFailure']['pendingCount']);
        assertSame('Temporary failure.', $result['afterFailure']['status']);
        assertSame(2, $result['finalPrepareFetchCount']);
        assertSame(2, $result['finalFinalizeFetchCount']);
        assertSame(3, $result['finalPreventDefaultCount']);
        assertSame(1, $result['finalPendingCount']);
        assertSame('/threads/thread-001?created_post_id=thread-001', $result['assignedUrl']);
    }

    public function testInlineReplySubmitRendersPendingCardBeforeApiResponseAndNavigatesOnSuccess(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'ABC123',
    forum_pki_published_fingerprint: 'ABC123',
    'forum_compose_draft:reply:root-001:root-001': '{"fields":{"body":"Hello <b>world</b>\\nsecond line"}}'
  },
  sessionStore: {},
  localRemoveCalls: [],
  submitHandler: null,
  fetchCalls: [],
  assignedUrl: '',
  resolveCreatePreparedPost: null,
  formSubmitted: 0,
  marks: [],
  debugEvents: [],
  now: 0
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      return child;
    },
    querySelector(selector) {
      if (selector === '.body') {
        return this.children.find((child) => child.className === 'body') || null;
      }
      if (selector === '[data-role="pending-reply-status"]') {
        return this.children.find((child) => child.attributes['data-role'] === 'pending-reply-status') || null;
      }
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name === 'body' ? 'Body' : name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'thread_id', 'root-001', 'hidden'),
  makeField('INPUT', 'parent_id', 'root-001', 'hidden'),
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'hidden'),
  makeField('TEXTAREA', 'body', 'Hello <b>world</b>\nsecond line', null)
];
const submitButton = { disabled: false, dataset: {} };
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const exact = {
      'input[name="thread_id"]': fields[0],
      'input[name="parent_id"]': fields[1],
      'input[name="author_identity_id"]': fields[2],
      '[name="thread_id"]': fields[0],
      '[name="parent_id"]': fields[1],
      '[name="author_identity_id"]': fields[2],
      '[name="board_tags"]': fields[3],
      '[name="body"]': fields[4]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') {
      state.submitHandler = handler;
    }
  },
  appendChild(field) {
    fields.push(field);
  },
  submit() {
    state.formSubmitted += 1;
  },
  reset() {}
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const parent = {
  children: [],
  insertBefore(child, before) {
    child.parentNode = this;
    const index = this.children.indexOf(before);
    this.children.splice(index < 0 ? this.children.length : index, 0, child);
    return child;
  },
  removeChild(child) {
    const index = this.children.indexOf(child);
    if (index >= 0) this.children.splice(index, 1);
  }
};
const inlineDetails = {};
const root = {
  id: 'composer',
  parentNode: parent,
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    if (selector === '[data-inline-reply-details]') return inlineDetails;
    return null;
  },
  querySelectorAll() {
    return [];
  }
};
parent.children.push({ id: 'existing-reply' }, root);

global.window = {
  addEventListener() {},
  openpgp: {
    async readKey() { return { getFingerprint() { return 'ABC123'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'ABC123'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nreply-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: {
    search: '?debug_timing=1',
    assign(url) {
      state.assignedUrl = url;
    }
  },
  performance: {
    now() {
      state.now += 10;
      return state.now;
    },
    mark(name, options) {
      state.marks.push({
        name,
        action: options && options.detail ? options.detail.action : '',
        status: options && options.detail ? options.detail.status || '' : ''
      });
    }
  }
};
global.console = {
  info(label, payload) {
    state.debugEvents.push({ label, payload });
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) {
    state.localRemoveCalls.push(key);
    delete state.localStore[key];
  }
};
global.sessionStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.sessionStore, key) ? state.sessionStore[key] : ''; },
  setItem(key, value) { state.sessionStore[key] = String(value); },
  removeItem(key) { delete state.sessionStore[key]; }
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url, options) {
  state.fetchCalls.push({ url, options });
  if (String(url).indexOf('/api/get_profile') === 0) {
    return { ok: true };
  }
  if (String(url).indexOf('/api/set_identity_hint') === 0) {
    return { async text() { return 'status=ok\n'; } };
  }
  if (url === '/api/prepare_reply') {
    return {
      headers: { get(name) { return name === 'Server-Timing' ? 'prepare;dur=2.5' : ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
          post_id: 'reply-002',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-002.txt',
          canonical_record: 'Post-ID: reply-002\nThread-ID: root-001\nParent-ID: root-001\n\nHello <b>world</b>\nsecond line\n',
          canonical_sha256: 'hash456'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    return new Promise((resolve) => {
      state.resolveCreatePreparedPost = function () {
        resolve({
          headers: { get(name) { return name === 'Server-Timing' ? 'lock_wait;dur=1.5, total;dur=7.5' : ''; } },
          async text() {
            return JSON.stringify({
              status: 'ok',
              post_id: 'reply-002',
              thread_id: 'root-001',
              record_path: 'records/posts/reply-002.txt',
              signature_path: 'records/posts/reply-002.txt.asc',
              commit_sha: 'abc999'
            });
          }
        });
      };
    });
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
(async function () {
  const submitPromise = state.submitHandler({
    submitter: submitButton,
    preventDefault() {}
  });
  for (let index = 0; index < 100 && state.resolveCreatePreparedPost === null; index += 1) {
    await Promise.resolve();
  }
  const pendingCard = parent.children.find((child) => child.attributes && child.attributes['data-pending-reply-id']);
  const optimistic = {
    fetchUrls: state.fetchCalls.map((call) => call.url),
    pendingExists: Boolean(pendingCard),
    order: parent.children.map((child) => child.id),
    pendingBody: pendingCard ? pendingCard.querySelector('.body').textContent : '',
    pendingBodyChildren: pendingCard ? pendingCard.querySelector('.body').children.length : -1,
    status: statusNode.textContent,
    bodyValue: fields[4].value,
    submitDisabled: submitButton.disabled,
    authorIdentityId: fields[2].value,
    formSubmitted: state.formSubmitted,
    draftExists: Object.prototype.hasOwnProperty.call(state.localStore, 'forum_compose_draft:reply:root-001:root-001'),
    recentlyClearedDraft: state.sessionStore.forum_recently_cleared_compose_draft || ''
  };
  state.resolveCreatePreparedPost();
  await submitPromise;
  process.stdout.write(JSON.stringify({
    optimistic,
    assignedUrl: state.assignedUrl,
    removeCalls: state.localRemoveCalls,
    finalFormSubmitted: state.formSubmitted,
    marks: state.marks,
    debugEvents: state.debugEvents
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame([
            '/api/set_identity_hint?identity_hint=openpgp%3Aabc123',
            '/api/set_identity_hint?identity_hint=openpgp%3Aabc123',
            '/api/prepare_reply',
            '/api/create_prepared_post',
        ], $result['optimistic']['fetchUrls']);
        assertSame(true, $result['optimistic']['pendingExists']);
        assertSame(['existing-reply', 'post-reply-002', 'composer'], $result['optimistic']['order']);
        assertSame("Hello <b>world</b>\nsecond line", $result['optimistic']['pendingBody']);
        assertSame(0, $result['optimistic']['pendingBodyChildren']);
        assertSame('Posting signed reply...', $result['optimistic']['status']);
        assertSame("Hello <b>world</b>\nsecond line", $result['optimistic']['bodyValue']);
        assertSame(true, $result['optimistic']['submitDisabled']);
        assertSame('openpgp:abc123', $result['optimistic']['authorIdentityId']);
        assertSame(0, $result['optimistic']['formSubmitted']);
        assertSame(false, $result['optimistic']['draftExists']);
        assertSame('forum_compose_draft:reply:root-001:root-001', $result['optimistic']['recentlyClearedDraft']);
        assertSame('/threads/root-001?created_post_id=reply-002#post-reply-002', $result['assignedUrl']);
        assertSame(['forum_compose_draft:reply:root-001:root-001'], $result['removeCalls']);
        assertSame(0, $result['finalFormSubmitted']);
        assertSame(
            [
                'forum_action_start',
                'forum_identity_start',
                'forum_identity_hint_fetch_start',
                'forum_identity_hint_response',
                'forum_identity_ready',
                'forum_first_feedback',
                'forum_fetch_start',
                'forum_prepare_complete',
                'forum_signing_start',
                'forum_signing_complete',
                'forum_response_received',
                'forum_reconcile_complete',
                'forum_action_complete',
            ],
            array_column($result['marks'], 'name')
        );
        assertSame('compose_reply', $result['marks'][0]['action']);
        assertSame('ok', $result['marks'][12]['status']);
        assertSame('[forum timing]', $result['debugEvents'][0]['label']);
        assertSame('compose_reply', $result['debugEvents'][0]['payload']['action']);
        assertSame('ok', $result['debugEvents'][0]['payload']['status']);
        assertSame(1.5, $result['debugEvents'][0]['payload']['server_timing']['lock_wait']);
        assertSame(7.5, $result['debugEvents'][0]['payload']['server_timing']['total']);
        assertSame(false, array_key_exists('body', $result['debugEvents'][0]['payload']));
    }

    public function testInlineReplySubmitFailureRemovesPendingCardAndPreservesDraft(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'ABC123',
    forum_pki_published_fingerprint: 'ABC123'
  },
  sessionStore: {},
  submitHandler: null,
  fetchCalls: []
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      return child;
    },
    querySelector() {
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name === 'body' ? 'Body' : name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'thread_id', 'root-001', 'hidden'),
  makeField('INPUT', 'parent_id', 'root-001', 'hidden'),
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'hidden'),
  makeField('TEXTAREA', 'body', 'Draft body', null)
];
const submitButton = { disabled: false, dataset: {} };
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const exact = {
      'input[name="thread_id"]': fields[0],
      'input[name="parent_id"]': fields[1],
      'input[name="author_identity_id"]': fields[2],
      '[name="thread_id"]': fields[0],
      '[name="parent_id"]': fields[1],
      '[name="author_identity_id"]': fields[2],
      '[name="board_tags"]': fields[3],
      '[name="body"]': fields[4]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') state.submitHandler = handler;
  },
  appendChild(field) {
    fields.push(field);
  },
  submit() {},
  reset() {}
};

const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const parent = {
  children: [],
  insertBefore(child, before) {
    child.parentNode = this;
    const index = this.children.indexOf(before);
    this.children.splice(index < 0 ? this.children.length : index, 0, child);
    return child;
  },
  removeChild(child) {
    const index = this.children.indexOf(child);
    if (index >= 0) this.children.splice(index, 1);
  }
};
const root = {
  id: 'composer',
  parentNode: parent,
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    if (selector === '[data-inline-reply-details]') return {};
    return null;
  },
  querySelectorAll() { return []; }
};
parent.children.push({ id: 'existing-reply' }, root);

global.window = {
  addEventListener() {},
  openpgp: {
    async readKey() { return { getFingerprint() { return 'ABC123'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'ABC123'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nreply-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: { assign() {} }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.sessionStore, key) ? state.sessionStore[key] : ''; },
  setItem(key, value) { state.sessionStore[key] = String(value); },
  removeItem(key) { delete state.sessionStore[key]; }
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url) {
  state.fetchCalls.push(url);
  if (String(url).indexOf('/api/get_profile') === 0) return { ok: true };
  if (String(url).indexOf('/api/set_identity_hint') === 0) return { async text() { return 'status=ok\n'; } };
  if (url === '/api/prepare_reply') {
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
          post_id: 'reply-002',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-002.txt',
          canonical_record: 'Post-ID: reply-002\nThread-ID: root-001\nParent-ID: root-001\n\nDraft body\n',
          canonical_sha256: 'hash456'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    return {
      headers: { get() { return ''; } },
      async text() { return JSON.stringify({ status: 'error', error: 'Body is required.' }); }
    };
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
state.submitHandler({
  submitter: submitButton,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    bodyValue: fields[4].value,
    submitDisabled: submitButton.disabled,
    status: statusNode.textContent,
    statusKind: statusNode.dataset.kind,
    order: parent.children.map((child) => child.id),
    pendingCount: parent.children.filter((child) => child.attributes && child.attributes['data-pending-reply-id']).length,
    fetchCalls: state.fetchCalls,
    restoredDraft: JSON.parse(state.localStore['forum_compose_draft:reply:root-001:root-001'] || '{}'),
    recentlyClearedDraft: state.sessionStore.forum_recently_cleared_compose_draft || ''
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame('Draft body', $result['bodyValue']);
        assertSame(false, $result['submitDisabled']);
        assertSame('Body is required.', $result['status']);
        assertSame('error', $result['statusKind']);
        assertSame(['existing-reply', 'composer'], $result['order']);
        assertSame(0, $result['pendingCount']);
        assertSame('Draft body', $result['restoredDraft']['fields']['body']);
        assertSame('', $result['recentlyClearedDraft']);
        assertSame([
            '/api/set_identity_hint?identity_hint=openpgp%3Aabc123',
            '/api/set_identity_hint?identity_hint=openpgp%3Aabc123',
            '/api/prepare_reply',
            '/api/create_prepared_post',
        ], $result['fetchCalls']);
    }

    public function testInlineReplySubmitIgnoresDuplicatePendingSubmitAndAllowsRetryAfterFailure(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const state = {
  localStore: {
    forum_pki_username: 'alice',
    forum_pki_public_key: 'public',
    forum_pki_private_key: 'private',
    forum_pki_fingerprint: 'ABC123',
    forum_pki_published_fingerprint: 'ABC123'
  },
  submitHandler: null,
  prepareFetchCount: 0,
  finalizeFetchCount: 0,
  preventDefaultCount: 0,
  resolveFirstFinalize: null,
  assignedUrl: ''
};

function makeNode(tagName) {
  return {
    tagName,
    id: '',
    className: '',
    textContent: '',
    attributes: {},
    dataset: {},
    children: [],
    parentNode: null,
    hidden: false,
    disabled: false,
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      return child;
    },
    querySelector(selector) {
      if (selector === '.body') {
        return this.children.find((child) => child.className === 'body') || null;
      }
      return null;
    }
  };
}

function makeField(tagName, name, value, type) {
  return {
    tagName,
    name,
    value,
    defaultValue: '',
    dataset: { composeFieldLabel: name === 'body' ? 'Body' : name },
    disabled: false,
    hidden: false,
    getAttribute(attribute) {
      if (attribute === 'type') return type || null;
      return null;
    },
    addEventListener() {}
  };
}

const fields = [
  makeField('INPUT', 'thread_id', 'root-001', 'hidden'),
  makeField('INPUT', 'parent_id', 'root-001', 'hidden'),
  makeField('INPUT', 'author_identity_id', '', 'hidden'),
  makeField('INPUT', 'board_tags', 'general', 'hidden'),
  makeField('TEXTAREA', 'body', 'Retry body', null)
];
const submitButton = { disabled: false, dataset: {} };
const form = {
  dataset: { composeKind: 'reply' },
  querySelector(selector) {
    const exact = {
      'input[name="thread_id"]': fields[0],
      'input[name="parent_id"]': fields[1],
      'input[name="author_identity_id"]': fields[2],
      '[name="thread_id"]': fields[0],
      '[name="parent_id"]': fields[1],
      '[name="author_identity_id"]': fields[2],
      '[name="board_tags"]': fields[3],
      '[name="body"]': fields[4]
    };
    return exact[selector] || null;
  },
  querySelectorAll(selector) {
    if (selector === 'input[name], textarea[name]') return fields;
    if (selector === 'button[type="submit"], input[type="submit"]') return [submitButton];
    return [];
  },
  addEventListener(type, handler) {
    if (type === 'submit') state.submitHandler = handler;
  },
  appendChild(field) {
    fields.push(field);
  },
  submit() {},
  reset() {}
};
const statusNode = { dataset: {}, textContent: 'Ready.', hidden: false, querySelector() { return null; } };
const parent = {
  children: [],
  insertBefore(child, before) {
    child.parentNode = this;
    const index = this.children.indexOf(before);
    this.children.splice(index < 0 ? this.children.length : index, 0, child);
    return child;
  },
  removeChild(child) {
    const index = this.children.indexOf(child);
    if (index >= 0) this.children.splice(index, 1);
  }
};
const root = {
  id: 'composer',
  parentNode: parent,
  dataset: {},
  querySelector(selector) {
    if (selector === '[data-compose-form]') return form;
    if (selector === '[data-role="compose-identity-status"]') return statusNode;
    if (selector === '[data-inline-reply-details]') return {};
    return null;
  },
  querySelectorAll() { return []; }
};
parent.children.push(root);

function submitEvent() {
  return {
    submitter: submitButton,
    preventDefault() {
      state.preventDefaultCount += 1;
    }
  };
}

global.window = {
  addEventListener() {},
  openpgp: {
    async readKey() { return { getFingerprint() { return 'ABC123'; } }; },
    async readPrivateKey() { return { key: 'private', getFingerprint() { return 'ABC123'; } }; },
    async createMessage(options) { return { text: options.text }; },
    async sign() { return '-----BEGIN PGP SIGNATURE-----\nreply-signature\n-----END PGP SIGNATURE-----\n'; }
  },
  location: {
    assign(url) {
      state.assignedUrl = url;
    }
  }
};
global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(state.localStore, key) ? state.localStore[key] : null; },
  setItem(key, value) { state.localStore[key] = String(value); },
  removeItem(key) { delete state.localStore[key]; }
};
global.sessionStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector(selector) {
    if (selector === '[data-compose-root]') return root;
    return null;
  },
  createElement(tagName) { return makeNode(tagName); },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};
global.fetch = async function(url) {
  if (String(url).indexOf('/api/get_profile') === 0) return { ok: true };
  if (String(url).indexOf('/api/set_identity_hint') === 0) return { async text() { return 'status=ok\n'; } };
  if (url === '/api/prepare_reply') {
    state.prepareFetchCount += 1;
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          prepare_token: 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
          post_id: 'reply-002',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-002.txt',
          canonical_record: 'Post-ID: reply-002\nThread-ID: root-001\nParent-ID: root-001\n\nRetry body\n',
          canonical_sha256: 'hash456'
        });
      }
    };
  }
  if (url === '/api/create_prepared_post') {
    state.finalizeFetchCount += 1;
    if (state.finalizeFetchCount === 1) {
      return new Promise((resolve) => {
        state.resolveFirstFinalize = function () {
          resolve({
            headers: { get() { return ''; } },
            async text() { return JSON.stringify({ status: 'error', error: 'Temporary failure.' }); }
          });
        };
      });
    }
    return {
      headers: { get() { return ''; } },
      async text() {
        return JSON.stringify({
          status: 'ok',
          post_id: 'reply-002',
          thread_id: 'root-001',
          record_path: 'records/posts/reply-002.txt',
          signature_path: 'records/posts/reply-002.txt.asc',
          commit_sha: 'abc999'
        });
      }
    };
  }
  throw new Error('Unexpected fetch ' + url);
};

vm.runInThisContext(source);
(async function () {
  const firstSubmit = state.submitHandler(submitEvent());
  for (let index = 0; index < 20 && state.resolveFirstFinalize === null; index += 1) {
    await Promise.resolve();
  }
  await state.submitHandler(submitEvent());
  const duplicateSnapshot = {
    prepareFetchCount: state.prepareFetchCount,
    finalizeFetchCount: state.finalizeFetchCount,
    preventDefaultCount: state.preventDefaultCount,
    submitDisabled: submitButton.disabled,
    pendingCount: parent.children.filter((child) => child.attributes && child.attributes['data-pending-reply-id']).length
  };
  state.resolveFirstFinalize();
  await firstSubmit;
  const afterFailure = {
    prepareFetchCount: state.prepareFetchCount,
    finalizeFetchCount: state.finalizeFetchCount,
    submitDisabled: submitButton.disabled,
    pendingCount: parent.children.filter((child) => child.attributes && child.attributes['data-pending-reply-id']).length,
    status: statusNode.textContent
  };
  await state.submitHandler(submitEvent());
  process.stdout.write(JSON.stringify({
    duplicateSnapshot,
    afterFailure,
    finalPrepareFetchCount: state.prepareFetchCount,
    finalFinalizeFetchCount: state.finalizeFetchCount,
    finalPreventDefaultCount: state.preventDefaultCount,
    assignedUrl: state.assignedUrl
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(1, $result['duplicateSnapshot']['prepareFetchCount']);
        assertSame(1, $result['duplicateSnapshot']['finalizeFetchCount']);
        assertSame(2, $result['duplicateSnapshot']['preventDefaultCount']);
        assertSame(true, $result['duplicateSnapshot']['submitDisabled']);
        assertSame(1, $result['duplicateSnapshot']['pendingCount']);
        assertSame(1, $result['afterFailure']['prepareFetchCount']);
        assertSame(1, $result['afterFailure']['finalizeFetchCount']);
        assertSame(false, $result['afterFailure']['submitDisabled']);
        assertSame(0, $result['afterFailure']['pendingCount']);
        assertSame('Temporary failure.', $result['afterFailure']['status']);
        assertSame(2, $result['finalPrepareFetchCount']);
        assertSame(2, $result['finalFinalizeFetchCount']);
        assertSame(3, $result['finalPreventDefaultCount']);
        assertSame('/threads/root-001?created_post_id=reply-002#post-reply-002', $result['assignedUrl']);
    }

    public function testThreadReactionUsesAppliedMessageForStatus(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const events = [];
const marks = [];
const debugEvents = [];
let now = 0;
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    if (name === 'data-applied-message') return 'Like added';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  location: { search: '?debug_timing=1' },
  performance: {
    now() {
      now += 10;
      return now;
    },
    mark(name, options) {
      marks.push({ name, action: options && options.detail ? options.detail.action : '' });
    }
  },
  __forumBrowserIdentity: {
    async ensureActionIdentity(receivedRoot, receivedFeedback) {
      events.push(receivedRoot === root ? 'ensure-root' : 'ensure-wrong-root');
      events.push(receivedFeedback === feedbackNode ? 'ensure-feedback' : 'ensure-wrong-feedback');
      events.push(arguments[2] && arguments[2].verifyPublishedIdentity === false ? 'ensure-fast' : 'ensure-verified');
      events.push('ensure');
    }
  }
};
global.console = {
  info(label, payload) {
    debugEvents.push({ label, payload });
  }
};
global.fetch = async function(url) {
  events.push(url);
  return {
    headers: {
      get(name) {
        return name === 'Server-Timing' ? 'lock_wait;dur=1.2, total;dur=3.4' : '';
      }
    },
    async text() {
      return 'status=ok\nscore_total=1\nwrote_record=yes\nviewer_is_approved=yes\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    events,
    score: scoreNode.textContent,
    feedback: feedbackNode.textContent,
    feedbackHidden: feedbackNode.hidden,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || '',
    marks,
    debugEvents
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('Like added.', $result['feedback']);
        assertSame('Liked', $result['buttonText']);
    }

    public function testThreadReactionBootstrapsIdentityBeforeApplyingLike(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const events = [];
const marks = [];
const debugEvents = [];
let now = 0;
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  location: { search: '?debug_timing=1' },
  performance: {
    now() {
      now += 10;
      return now;
    },
    mark(name, options) {
      marks.push({ name, action: options && options.detail ? options.detail.action : '' });
    }
  },
  __forumBrowserIdentity: {
    async ensureActionIdentity(receivedRoot, receivedFeedback) {
      events.push(receivedRoot === root ? 'ensure-root' : 'ensure-wrong-root');
      events.push(receivedFeedback === feedbackNode ? 'ensure-feedback' : 'ensure-wrong-feedback');
      events.push(arguments[2] && arguments[2].verifyPublishedIdentity === false ? 'ensure-fast' : 'ensure-verified');
      events.push('ensure');
    }
  }
};
global.console = {
  info(label, payload) {
    debugEvents.push({ label, payload });
  }
};
global.fetch = async function(url) {
  events.push(url);
  return {
    headers: {
      get(name) {
        return name === 'Server-Timing' ? 'lock_wait;dur=1.2, total;dur=3.4' : '';
      }
    },
    async text() {
      return 'status=ok\nscore_total=1\nwrote_record=yes\nviewer_is_approved=yes\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    events,
    score: scoreNode.textContent,
    feedback: feedbackNode.textContent,
    feedbackHidden: feedbackNode.hidden,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || '',
    marks,
    debugEvents
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(['ensure-root', 'ensure-feedback', 'ensure-fast', 'ensure', '/api/apply_thread_tag'], array_slice($result['events'], 0, 5));
        assertSame('Score: 1', $result['score']);
        assertSame('Liked.', $result['feedback']);
        assertSame(false, $result['feedbackHidden']);
        assertSame(true, $result['buttonDisabled']);
        assertSame('Liked', $result['buttonText']);
        assertSame('true', $result['ariaPressed']);
        assertSame(
            [
                'forum_action_start',
                'forum_identity_start',
                'forum_identity_ready',
                'forum_first_feedback',
                'forum_fetch_start',
                'forum_response_received',
                'forum_reconcile_complete',
                'forum_action_complete',
            ],
            array_column($result['marks'], 'name')
        );
        assertSame('apply_thread_tag', $result['marks'][0]['action']);
        assertSame('[forum timing]', $result['debugEvents'][0]['label']);
        assertSame('apply_thread_tag', $result['debugEvents'][0]['payload']['action']);
        assertSame('ok', $result['debugEvents'][0]['payload']['status']);
        assertSame(1.2, $result['debugEvents'][0]['payload']['server_timing']['lock_wait']);
        assertSame(3.4, $result['debugEvents'][0]['payload']['server_timing']['total']);
    }

    public function testThreadReactionReportsLazyLoaderFailuresWithoutWritingAndUsesALoadedIdentity(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

async function run(mode) {
  let clickHandler = null;
  let fetchCount = 0;
  let loadCount = 0;
  let identityCount = 0;
  const button = new HTMLButtonElement();
  const feedbackNode = {
    textContent: '',
    hidden: true,
    setAttribute() {},
    querySelector() { return null; }
  };
  const root = {
    getAttribute(name) {
      return name === 'data-thread-id' ? 'root-001' : '';
    },
    querySelector(selector) {
      return selector === '[data-role="thread-reaction-feedback"]' ? feedbackNode : null;
    },
    addEventListener(type, handler) {
      if (type === 'click') clickHandler = handler;
    }
  };

  global.Element = HTMLButtonElement;
  global.HTMLButtonElement = HTMLButtonElement;
  global.window = {};
  if (mode === 'loaded') {
    window.ForumLazyComposeSigning = {
      async load() {
        loadCount += 1;
        window.__forumBrowserIdentity = {
          async ensureActionIdentity() {
            identityCount += 1;
          }
        };
      }
    };
  } else if (mode === 'rejected') {
    window.ForumLazyComposeSigning = {
      async load() {
        loadCount += 1;
        throw new Error('Signing bundle request failed.');
      }
    };
  }
  global.fetch = async function() {
    fetchCount += 1;
    return {
      headers: { get() { return ''; } },
      async text() { return 'status=ok\nscore_total=1\nwrote_record=yes\n'; }
    };
  };
  global.document = {
    addEventListener(type, handler) {
      if (type === 'DOMContentLoaded') handler();
    },
    querySelectorAll(selector) {
      return selector === '[data-thread-reactions-root]' ? [root] : [];
    }
  };

  vm.runInThisContext(source);
  await clickHandler({ target: button, preventDefault() {} });
  return { loadCount, identityCount, fetchCount, feedback: feedbackNode.textContent, buttonDisabled: button.disabled };
}

(async function () {
  process.stdout.write(JSON.stringify({
    loaded: await run('loaded'),
    rejected: await run('rejected'),
    missing: await run('missing')
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(1, $result['loaded']['loadCount']);
        assertSame(1, $result['loaded']['identityCount']);
        assertSame(1, $result['loaded']['fetchCount']);
        assertSame('Liked.', $result['loaded']['feedback']);
        assertSame(true, $result['loaded']['buttonDisabled']);

        assertSame(1, $result['rejected']['loadCount']);
        assertSame(0, $result['rejected']['identityCount']);
        assertSame(0, $result['rejected']['fetchCount']);
        assertSame("Couldn't load identity tools. Reload the page and try again. If this keeps happening, contact the site operator.", $result['rejected']['feedback']);
        assertSame(false, $result['rejected']['buttonDisabled']);

        assertSame(0, $result['missing']['loadCount']);
        assertSame(0, $result['missing']['identityCount']);
        assertSame(0, $result['missing']['fetchCount']);
        assertSame("This page's identity tools did not start. Reload the page and try again. If this keeps happening, contact the site operator.", $result['missing']['feedback']);
        assertSame(false, $result['missing']['buttonDisabled']);
    }

    public function testReactionCacheHydratesOnlyTheMatchingSiteIdentityAndAction(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const identity = 'openpgp:0123456789abcdef0123456789abcdef01234567';
const storage = {
  forum_pki_fingerprint: '0123456789ABCDEF0123456789ABCDEF01234567',
  'forum-reaction-state-v1:qdb:openpgp%3A0123456789abcdef0123456789abcdef01234567': JSON.stringify({
    version: 1,
    markers: [{ kind: 'thread', id: 'thread-001', tag: 'like' }]
  })
};

class HTMLButtonElement {
  constructor(action, tag) {
    this.disabled = false;
    this.textContent = action === 'apply-thread-tag' ? 'Like' : 'Flag';
    this.attributes = { 'data-action': action, 'data-tag': tag, 'data-applied-label': action === 'apply-thread-tag' ? 'Liked' : 'Flagged' };
  }
  getAttribute(name) { return this.attributes[name] || null; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  closest(selector) {
    if (selector === '[data-thread-reactions-root]' || selector === '.post-card[data-post-id]') return root;
    return null;
  }
}

const root = { getAttribute(name) { return name === 'data-thread-id' || name === 'data-post-id' ? 'thread-001' : ''; } };
const like = new HTMLButtonElement('apply-thread-tag', 'like');
const flag = new HTMLButtonElement('apply-post-tag', 'flag');
global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  forumBrowserRuntime: { namespace: 'zenmemes' },
  localStorage: { getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : null; }, setItem() {} }
};
global.localStorage = window.localStorage;
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelectorAll(selector) {
    if (selector === '[data-action="apply-thread-tag"]') return [like];
    if (selector === '[data-action="apply-post-tag"]') return [flag];
    return [];
  }
};

vm.runInThisContext(source);
const otherSite = { likeDisabled: like.disabled, flagDisabled: flag.disabled };
window.forumBrowserRuntime.namespace = 'qdb';
window.ForumThreadReactions.hydrateRememberedReactions();
process.stdout.write(JSON.stringify({
  identity,
  otherSite,
  qdb: { likeDisabled: like.disabled, likeText: like.textContent, likePressed: like.attributes['aria-pressed'], flagDisabled: flag.disabled }
}));
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(false, $result['otherSite']['likeDisabled']);
        assertSame(false, $result['otherSite']['flagDisabled']);
        assertSame(true, $result['qdb']['likeDisabled']);
        assertSame('Liked', $result['qdb']['likeText']);
        assertSame('true', $result['qdb']['likePressed']);
        assertSame(false, $result['qdb']['flagDisabled']);
    }

    public function testQdbVoteCacheDisablesBothCaptionsButNotTheFlag(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const identity = 'openpgp:0123456789abcdef0123456789abcdef01234567';
const storage = {
  forum_pki_fingerprint: '0123456789ABCDEF0123456789ABCDEF01234567',
  'forum-reaction-state-v1:qdb:openpgp%3A0123456789abcdef0123456789abcdef01234567': JSON.stringify({
    version: 1,
    markers: [{ kind: 'thread', id: 'quote-001', tag: 'retired-caption' }]
  })
};

class HTMLButtonElement {
  constructor(action, tag, text) {
    this.disabled = false;
    this.textContent = text;
    this.attributes = { 'data-action': action, 'data-tag': tag, 'data-applied-label': text.slice(2) };
  }
  getAttribute(name) { return this.attributes[name] || null; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  closest(selector) {
    if (selector === '[data-thread-reactions-root]' || selector === '.post-card[data-post-id]') return root;
    return null;
  }
}

const up = new HTMLButtonElement('apply-thread-tag', 'good', '↑ Good');
const down = new HTMLButtonElement('apply-thread-tag', 'bad', '↓ Bad');
const flag = new HTMLButtonElement('apply-post-tag', 'flag', '⚑ Flag');
const pair = {
  getAttribute(name) { return name === 'data-qdb-vote-tags' ? JSON.stringify(['upvote', 'downvote', 'good', 'bad', 'retired-caption']) : null; },
  querySelectorAll(selector) { return selector === '[data-action="apply-thread-tag"]' ? [up, down] : []; }
};
const root = {
  getAttribute(name) { return name === 'data-thread-id' || name === 'data-post-id' ? 'quote-001' : ''; },
  querySelector(selector) { return selector === '[data-qdb-vote-pair]' ? pair : null; },
  addEventListener() {}
};
global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  forumBrowserRuntime: { namespace: 'qdb' },
  localStorage: { getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : null; }, setItem() {} }
};
global.localStorage = window.localStorage;
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelectorAll(selector) {
    if (selector === '[data-thread-reactions-root]') return [root];
    if (selector === '[data-action="apply-thread-tag"]') return [up, down];
    if (selector === '[data-action="apply-post-tag"]') return [flag];
    return [];
  }
};

vm.runInThisContext(source);
process.stdout.write(JSON.stringify({
  up: { disabled: up.disabled, text: up.textContent, pressed: up.attributes['aria-pressed'] || '' },
  down: { disabled: down.disabled, text: down.textContent, pressed: down.attributes['aria-pressed'] || '' },
  flag: { disabled: flag.disabled, text: flag.textContent }
}));
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(true, $result['up']['disabled']);
        assertSame('↑ Good', $result['up']['text']);
        assertSame('true', $result['up']['pressed']);
        assertSame(true, $result['down']['disabled']);
        assertSame('↓ Bad', $result['down']['text']);
        assertSame('true', $result['down']['pressed']);
        assertSame(false, $result['flag']['disabled']);
        assertSame('⚑ Flag', $result['flag']['text']);
    }

    public function testQdbVoteCacheMarksOnlyTheChosenCaption(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const identity = 'openpgp:0123456789abcdef0123456789abcdef01234567';
const storage = {
  forum_pki_fingerprint: '0123456789ABCDEF0123456789ABCDEF01234567',
  'forum-reaction-state-v1:qdb:openpgp%3A0123456789abcdef0123456789abcdef01234567': JSON.stringify({
    version: 1,
    markers: [{ kind: 'thread', id: 'quote-001', tag: 'good' }]
  })
};

class HTMLButtonElement {
  constructor(action, tag, text) {
    this.disabled = false;
    this.textContent = text;
    this.attributes = { 'data-action': action, 'data-tag': tag, 'data-applied-label': text.slice(2) };
  }
  getAttribute(name) { return this.attributes[name] || null; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  closest(selector) {
    if (selector === '[data-thread-reactions-root]' || selector === '.post-card[data-post-id]') return root;
    return null;
  }
}

const up = new HTMLButtonElement('apply-thread-tag', 'good', '↑ Good');
const down = new HTMLButtonElement('apply-thread-tag', 'bad', '↓ Bad');
const flag = new HTMLButtonElement('apply-post-tag', 'flag', '⚑ Flag');
const pair = {
  getAttribute(name) { return name === 'data-qdb-vote-tags' ? JSON.stringify(['upvote', 'downvote', 'good', 'bad', 'retired-caption']) : null; },
  querySelectorAll(selector) { return selector === '[data-action="apply-thread-tag"]' ? [up, down] : []; }
};
const root = {
  getAttribute(name) { return name === 'data-thread-id' || name === 'data-post-id' ? 'quote-001' : ''; },
  querySelector(selector) { return selector === '[data-qdb-vote-pair]' ? pair : null; },
  addEventListener() {}
};
global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  forumBrowserRuntime: { namespace: 'qdb' },
  localStorage: { getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : null; }, setItem() {} }
};
global.localStorage = window.localStorage;
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelectorAll(selector) {
    if (selector === '[data-thread-reactions-root]') return [root];
    if (selector === '[data-action="apply-thread-tag"]') return [up, down];
    if (selector === '[data-action="apply-post-tag"]') return [flag];
    return [];
  }
};

vm.runInThisContext(source);
process.stdout.write(JSON.stringify({
  up: { chosen: up.attributes['data-vote-chosen'] || '', disabled: up.disabled, text: up.textContent, pressed: up.attributes['aria-pressed'] || '' },
  down: { chosen: down.attributes['data-vote-chosen'] || '', disabled: down.disabled, text: down.textContent, pressed: down.attributes['aria-pressed'] || '' },
  flag: { disabled: flag.disabled, text: flag.textContent }
}));
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('true', $result['up']['chosen']);
        assertSame('', $result['down']['chosen']);
        assertSame(true, $result['up']['disabled']);
        assertSame(true, $result['down']['disabled']);
    }

    public function testQdbReactionStatusReplacesThePreviousVoteOrFlagStatus(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const clickHandlers = [];
let fetchCount = 0;

class HTMLButtonElement {
  constructor(action, tag, label, text) {
    this.action = action;
    this.disabled = false;
    this.textContent = text;
    this.attributes = {
      'data-tag': tag,
      'data-applied-label': label,
      'aria-pressed': 'false',
    };
  }
  getAttribute(name) { return this.attributes[name] || null; }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  removeAttribute(name) { delete this.attributes[name]; }
  closest(selector) { return selector === `[data-action="${this.action}"]` ? this : null; }
}

const sharedFeedback = {
  _text: 'Older vote.',
  history: [],
  hidden: false,
  attributes: { 'data-kind': 'ok' },
  get textContent() { return this._text; },
  set textContent(value) { this.history.push(String(value)); this._text = String(value); },
  setAttribute(name, value) { this.attributes[name] = String(value); },
  removeAttribute(name) { delete this.attributes[name]; },
  querySelector() { return null; },
};
const voteButton = new HTMLButtonElement('apply-thread-tag', 'good', 'Good', '↑ Good');
const flagButton = new HTMLButtonElement('apply-post-tag', 'flag', '⚑ Flagged', '⚑ Flag');
const scoreNode = { textContent: 'Score: 0' };
const root = {
  hidden: false,
  getAttribute(name) {
    if (name === 'data-thread-id') return 'quote-001';
    if (name === 'data-post-id') return 'quote-001';
    return '';
  },
  querySelector(selector) {
    if (selector === '[data-role="qdb-reaction-feedback"]') return sharedFeedback;
    if (selector === '[data-role="thread-score"]') return scoreNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') clickHandlers.push(handler);
  },
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = { __forumBrowserIdentity: { async ensureActionIdentity() {} } };
global.fetch = async function() {
  fetchCount += 1;
  const text = fetchCount === 1
    ? 'status=ok\nscore_total=1\nvote_count=1\nwrote_record=yes\nviewer_is_approved=yes\n'
    : 'status=ok\nwrote_record=yes\nis_hidden=no\n';
  return { headers: { get() { return ''; } }, async text() { return text; } };
};
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelector(selector) {
    return selector === '[data-thread-reactions-root]' || selector === '.post-card[data-post-id]'
      ? root
      : null;
  },
};

vm.runInThisContext(source);
async function dispatch(button) {
  for (const handler of clickHandlers) {
    await handler({ target: button, preventDefault() {} });
  }
}
(async function () {
  await dispatch(voteButton);
  const afterVote = sharedFeedback.textContent;
  await dispatch(flagButton);
  process.stdout.write(JSON.stringify({
    fetchCount,
    afterVote,
    finalStatus: sharedFeedback.textContent,
    clearCount: sharedFeedback.history.filter((value) => value === '').length,
    hidden: sharedFeedback.hidden,
    kind: sharedFeedback.attributes['data-kind'] || '',
  }));
})().catch((error) => { process.stderr.write(error.stack || String(error)); process.exit(1); });
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(2, $result['fetchCount']);
        assertSame('', $result['afterVote']);
        assertSame('⚑ Flagged.', $result['finalStatus']);
        assertSame(3, $result['clearCount']);
        assertSame(false, $result['hidden']);
        assertSame('ok', $result['kind']);
    }

    public function testThreadReactionFeedbackCopyFollowsAppliedLabelForNonLikeTags(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Upvote';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'upvote';
    if (name === 'data-applied-label') return 'Upvoted';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureActionIdentity() {}
  }
};
global.fetch = async function() {
  return {
    headers: { get() { return ''; } },
    async text() {
      return 'status=ok\nscore_total=4\nwrote_record=no\nviewer_is_approved=yes\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    feedback: feedbackNode.textContent,
    buttonText: button.textContent
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('Already upvoted.', $result['feedback']);
        assertSame('Upvoted', $result['buttonText']);
    }

    public function testThreadReactionRefreshesStructuredQdbScoreWithoutReplacingTheRatio(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;

class TokenList {
  constructor(tokens) { this.tokens = new Set(tokens); }
  add(token) { this.tokens.add(token); }
  remove(...tokens) { tokens.forEach((token) => this.tokens.delete(token)); }
  values() { return Array.from(this.tokens).sort(); }
}

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Upvote';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'upvote';
    if (name === 'data-applied-label') return 'Upvoted';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  closest(selector) { return selector === '[data-action="apply-thread-tag"]' ? this : null; }
}

const button = new HTMLButtonElement();
const scoreValueNode = { textContent: '1', classList: new TokenList(['quote-card-score-positive']) };
const voteCountNode = { textContent: '7' };
const scoreNode = {
  get textContent() { return `(${scoreValueNode.textContent}/${voteCountNode.textContent})`; },
  set textContent(value) { this.replacedText = value; },
  getAttribute(name) { return name === 'data-score-format' ? 'bare-ratio' : ''; },
  querySelector(selector) {
    if (selector === '[data-role="thread-score-value"]') return scoreValueNode;
    if (selector === '[data-role="thread-vote-count"]') return voteCountNode;
    return null;
  }
};
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) { return name === 'data-thread-id' ? 'root-001' : ''; },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) { if (type === 'click') clickHandler = handler; }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = { __forumBrowserIdentity: { async ensureActionIdentity() {} } };
global.fetch = async function() {
  return {
    headers: { get() { return ''; } },
    async text() { return 'status=ok\nscore_total=-1\nvote_count=8\nwrote_record=yes\nviewer_is_approved=yes\n'; }
  };
};
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelector(selector) { return selector === '[data-thread-reactions-root]' ? root : null; }
};

vm.runInThisContext(source);
clickHandler({ target: button, preventDefault() {} }).then(() => {
  process.stdout.write(JSON.stringify({
    score: scoreNode.textContent,
    scoreValue: scoreValueNode.textContent,
    voteCount: voteCountNode.textContent,
    classes: scoreValueNode.classList.values(),
    replacedText: scoreNode.replacedText || ''
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('(-1/8)', $result['score']);
        assertSame('-1', $result['scoreValue']);
        assertSame('8', $result['voteCount']);
        assertSame(['quote-card-score-negative'], $result['classes']);
        assertSame('', $result['replacedText']);
    }

    public function testThreadReactionAppliesOptimisticStateBeforeFetchResolves(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;
let fetchCount = 0;
let resolveFetch = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {}
  }
};
global.fetch = async function() {
  fetchCount += 1;
  return new Promise((resolve) => {
    resolveFetch = function () {
      resolve({
        headers: { get() { return ''; } },
        async text() {
          return 'status=ok\nscore_total=5\nwrote_record=yes\nviewer_is_approved=yes\n';
        }
      });
    };
  });
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
(async function () {
  const clickPromise = clickHandler({
    target: button,
    preventDefault() {}
  });
  for (let attempt = 0; attempt < 20 && !resolveFetch; attempt++) await Promise.resolve();
  if (!resolveFetch) throw new Error("Reaction did not start its request");
  const optimistic = {
    fetchCount,
    score: scoreNode.textContent,
    feedback: feedbackNode.textContent,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || ''
  };
  resolveFetch();
  await clickPromise;
  process.stdout.write(JSON.stringify({
    optimistic,
    finalScore: scoreNode.textContent,
    finalFeedback: feedbackNode.textContent,
    finalButtonText: button.textContent
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(1, $result['optimistic']['fetchCount']);
        assertSame('Score: 1', $result['optimistic']['score']);
        assertSame('Saving tag...', $result['optimistic']['feedback']);
        assertSame(true, $result['optimistic']['buttonDisabled']);
        assertSame('Liked', $result['optimistic']['buttonText']);
        assertSame('true', $result['optimistic']['ariaPressed']);
        assertSame('Score: 5', $result['finalScore']);
        assertSame('Liked.', $result['finalFeedback']);
        assertSame('Liked', $result['finalButtonText']);
    }

    public function testThreadReactionShowsBootstrapFailureInlineAndSkipsLikeWrite(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;
let fetchCount = 0;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return null;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {
      throw new Error('Choose a name before continuing.');
    }
  }
};
global.fetch = async function() {
  fetchCount += 1;
  throw new Error('fetch should not run');
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    fetchCount,
    feedback: feedbackNode.textContent,
    feedbackHidden: feedbackNode.hidden,
    buttonDisabled: button.disabled,
    buttonText: button.textContent
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(0, $result['fetchCount']);
        assertSame('Choose a name before continuing.', $result['feedback']);
        assertSame(false, $result['feedbackHidden']);
        assertSame(false, $result['buttonDisabled']);
        assertSame('Like', $result['buttonText']);
    }

    public function testThreadReactionServerFailureRollsBackOptimisticState(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {}
  }
};
global.fetch = async function() {
  return {
    headers: { get() { return ''; } },
    async text() {
      return 'error=Unable to save tag.\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    score: scoreNode.textContent,
    feedback: feedbackNode.textContent,
    feedbackKind: feedbackNode['data-kind'] || '',
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || ''
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('Score: 0', $result['score']);
        assertSame('Unable to save tag.', $result['feedback']);
        assertSame('error', $result['feedbackKind']);
        assertSame(false, $result['buttonDisabled']);
        assertSame('Like', $result['buttonText']);
        assertSame('', $result['ariaPressed']);
    }

    public function testThreadReactionDuplicatePendingClickIssuesOneFetchAndClearsAfterSuccess(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;
let fetchCount = 0;
let resolveFirstFetch = null;
const debugEvents = [];

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-thread-tag"]' ? this : null;
  }
}

const firstButton = new HTMLButtonElement();
const secondButton = new HTMLButtonElement();
const scoreNode = { textContent: 'Score: 0' };
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  getAttribute(name) {
    return name === 'data-thread-id' ? 'root-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="thread-score"]') return scoreNode;
    if (selector === '[data-role="thread-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  location: { search: '?debug_timing=1' },
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {}
  }
};
global.console = {
  info(label, payload) {
    debugEvents.push({ label, payload });
  }
};
global.fetch = async function() {
  fetchCount += 1;
  if (fetchCount === 1) {
    return new Promise((resolve) => {
      resolveFirstFetch = function () {
        resolve({
          headers: { get() { return ''; } },
          async text() {
            return 'status=ok\nscore_total=1\nwrote_record=yes\nviewer_is_approved=yes\n';
          }
        });
      };
    });
  }

  return {
    headers: { get() { return ''; } },
    async text() {
      return 'status=ok\nscore_total=2\nwrote_record=no\nviewer_is_approved=yes\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    if (selector === '[data-thread-reactions-root]') {
      return root;
    }
    return null;
  }
};

vm.runInThisContext(source);
(async function () {
  const firstClick = clickHandler({
    target: firstButton,
    preventDefault() {}
  });
  await Promise.resolve();
  await Promise.resolve();
  await clickHandler({
    target: secondButton,
    preventDefault() {}
  });
  // Reactions are sent through one queue, so the first fetch starts a few ticks after the click.
  while (!resolveFirstFetch) await new Promise((done) => setImmediate(done));
  const fetchesWhilePending = fetchCount;
  resolveFirstFetch();
  await firstClick;
  await clickHandler({
    target: secondButton,
    preventDefault() {}
  });
  process.stdout.write(JSON.stringify({
    fetchesWhilePending,
    finalFetchCount: fetchCount,
    score: scoreNode.textContent,
    secondButtonText: secondButton.textContent,
    debugStatuses: debugEvents.map((event) => event.payload.status)
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(1, $result['fetchesWhilePending']);
        assertSame(2, $result['finalFetchCount']);
        assertSame('Score: 2', $result['score']);
        assertSame('Liked', $result['secondButtonText']);
        assertSame(['ignored_pending', 'ok', 'ok'], $result['debugStatuses']);
    }

    public function testPostReactionLikeUsesLikeFeedbackCopy(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const events = [];
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Like';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  closest(selector) {
    return selector === '[data-action="apply-post-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  hidden: false,
  getAttribute(name) {
    return name === 'data-post-id' ? 'reply-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="post-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureActionIdentity(receivedRoot, receivedFeedback) {
      events.push(receivedRoot === root ? 'ensure-root' : 'ensure-wrong-root');
      events.push(receivedFeedback === feedbackNode ? 'ensure-feedback' : 'ensure-wrong-feedback');
      events.push(arguments[2] && arguments[2].verifyPublishedIdentity === false ? 'ensure-fast' : 'ensure-verified');
    }
  }
};
global.fetch = async function(url) {
  events.push(url);
  return {
    async text() {
      return 'status=ok\nwrote_record=no\nis_hidden=no\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    return selector === '.post-card[data-post-id]' ? [root] : [];
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    events,
    feedback: feedbackNode.textContent,
    feedbackHidden: feedbackNode.hidden,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || '',
    rootHidden: root.hidden
  }));
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(['ensure-root', 'ensure-feedback', 'ensure-fast', '/api/apply_post_tag'], array_slice($result['events'], 0, 4));
        assertSame('Already liked.', $result['feedback']);
        assertSame(false, $result['feedbackHidden']);
        assertSame(true, $result['buttonDisabled']);
        assertSame('Liked', $result['buttonText']);
        assertSame('true', $result['ariaPressed']);
        assertSame(false, $result['rootHidden']);
    }

    public function testPostReactionAppliesOptimisticStateBeforeFetchResolvesAndHidesAfterResponse(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;
let fetchCount = 0;
let resolveFetch = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Flag';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'flag';
    if (name === 'data-applied-label') return 'Flagged';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-post-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const feedbackHistory = [];
const feedbackNode = { hidden: true, setAttribute(name, value) { this[name] = value; } };
Object.defineProperty(feedbackNode, 'textContent', {
  get() { return this.value || ''; },
  set(value) { this.value = String(value); feedbackHistory.push(String(value)); }
});
const root = {
  hidden: false,
  getAttribute(name) {
    return name === 'data-post-id' ? 'reply-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="post-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    storedVoteIdentityReadinessState() { return 'ready'; },
    async ensureReadyIdentity() {}
  }
};
global.fetch = async function() {
  fetchCount += 1;
  return new Promise((resolve) => {
    resolveFetch = function () {
      resolve({
        headers: { get() { return ''; } },
        async text() {
          return 'status=ok\nwrote_record=yes\nis_hidden=yes\n';
        }
      });
    };
  });
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    return selector === '.post-card[data-post-id]' ? [root] : [];
  }
};

vm.runInThisContext(source);
(async function () {
  const clickPromise = clickHandler({
    target: button,
    preventDefault() {}
  });
  for (let attempt = 0; attempt < 20 && !resolveFetch; attempt++) await Promise.resolve();
  if (!resolveFetch) throw new Error("Reaction did not start its request");
  const optimistic = {
    fetchCount,
    feedback: feedbackNode.textContent,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || '',
    rootHidden: root.hidden
  };
  resolveFetch();
  await clickPromise;
  process.stdout.write(JSON.stringify({
    optimistic,
    feedbackHistory,
    finalButtonText: button.textContent,
    finalAriaPressed: button.attributes['aria-pressed'] || '',
    finalRootHidden: root.hidden
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(1, $result['optimistic']['fetchCount']);
        assertSame('Saving tag...', $result['optimistic']['feedback']);
        assertSame(false, in_array('Preparing identity...', $result['feedbackHistory'], true));
        assertSame(true, $result['optimistic']['buttonDisabled']);
        assertSame('Flagged', $result['optimistic']['buttonText']);
        assertSame('true', $result['optimistic']['ariaPressed']);
        assertSame(false, $result['optimistic']['rootHidden']);
        assertSame('Flagged', $result['finalButtonText']);
        assertSame('true', $result['finalAriaPressed']);
        assertSame(true, $result['finalRootHidden']);
    }

    public function testPostReactionServerFailureRollsBackOptimisticState(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Flag';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'flag';
    if (name === 'data-applied-label') return 'Flagged';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-post-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  hidden: false,
  getAttribute(name) {
    return name === 'data-post-id' ? 'reply-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="post-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {}
  }
};
global.fetch = async function() {
  return {
    headers: { get() { return ''; } },
    async text() {
      return 'error=Unable to save tag.\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    return selector === '.post-card[data-post-id]' ? [root] : [];
  }
};

vm.runInThisContext(source);
clickHandler({
  target: button,
  preventDefault() {}
}).then(() => {
  process.stdout.write(JSON.stringify({
    feedback: feedbackNode.textContent,
    feedbackKind: feedbackNode['data-kind'] || '',
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || '',
    rootHidden: root.hidden
  }));
}).catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame('Unable to save tag.', $result['feedback']);
        assertSame('error', $result['feedbackKind']);
        assertSame(false, $result['buttonDisabled']);
        assertSame('Flag', $result['buttonText']);
        assertSame('', $result['ariaPressed']);
        assertSame(false, $result['rootHidden']);
    }

    public function testPostReactionPendingKeyClearsAfterFailureAndRetryWorks(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
let clickHandler = null;
let fetchCount = 0;

class HTMLButtonElement {
  constructor() {
    this.disabled = false;
    this.textContent = 'Flag';
    this.attributes = {};
  }
  getAttribute(name) {
    if (name === 'data-tag') return 'flag';
    if (name === 'data-applied-label') return 'Flagged';
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }
  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }
  removeAttribute(name) {
    delete this.attributes[name];
  }
  closest(selector) {
    return selector === '[data-action="apply-post-tag"]' ? this : null;
  }
}

const button = new HTMLButtonElement();
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; } };
const root = {
  hidden: false,
  getAttribute(name) {
    return name === 'data-post-id' ? 'reply-001' : '';
  },
  querySelector(selector) {
    if (selector === '[data-role="post-reaction-feedback"]') return feedbackNode;
    return null;
  },
  addEventListener(type, handler) {
    if (type === 'click') {
      clickHandler = handler;
    }
  }
};

global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  __forumBrowserIdentity: {
    async ensureReadyIdentity() {}
  }
};
global.fetch = async function() {
  fetchCount += 1;
  return {
    headers: { get() { return ''; } },
    async text() {
      if (fetchCount === 1) {
        return 'error=Unable to save tag.\n';
      }

      return 'status=ok\nwrote_record=yes\nis_hidden=no\n';
    }
  };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector() {
    return null;
  },
  querySelectorAll(selector) {
    return selector === '.post-card[data-post-id]' ? [root] : [];
  }
};

vm.runInThisContext(source);
(async function () {
  await clickHandler({
    target: button,
    preventDefault() {}
  });
  const afterFailure = {
    fetchCount,
    feedback: feedbackNode.textContent,
    buttonDisabled: button.disabled,
    buttonText: button.textContent,
    ariaPressed: button.attributes['aria-pressed'] || ''
  };
  await clickHandler({
    target: button,
    preventDefault() {}
  });
  process.stdout.write(JSON.stringify({
    afterFailure,
    finalFetchCount: fetchCount,
    finalFeedback: feedbackNode.textContent,
    finalButtonDisabled: button.disabled,
    finalButtonText: button.textContent,
    finalAriaPressed: button.attributes['aria-pressed'] || ''
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runThreadReactionScript($script);

        assertSame(1, $result['afterFailure']['fetchCount']);
        assertSame('Unable to save tag.', $result['afterFailure']['feedback']);
        assertSame(false, $result['afterFailure']['buttonDisabled']);
        assertSame('Flag', $result['afterFailure']['buttonText']);
        assertSame('', $result['afterFailure']['ariaPressed']);
        assertSame(2, $result['finalFetchCount']);
        assertSame('Flagged.', $result['finalFeedback']);
        assertSame(true, $result['finalButtonDisabled']);
        assertSame('Flagged', $result['finalButtonText']);
        assertSame('true', $result['finalAriaPressed']);
    }

    public function testAutomaticGuestIdentityDefersPublicationUntilFirstSignedAction(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const storage = {};
const fingerprint = '0123456789ABCDEF0123456789ABCDEF01234567';
let promptCount = 0;
let generationCount = 0;
const fetchUrls = [];

global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  forumBrowserIdentityOptions: { automaticGuestKeypairEnabled: true },
  prompt() { promptCount += 1; return 'named-user'; },
  __forumOpenPgpLoader: { load: async () => global.window.openpgp },
  openpgp: {
    async generateKey() {
      generationCount += 1;
      return { publicKey: 'public-key', privateKey: 'private-key' };
    },
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  }
};
global.openpgp = global.window.openpgp;
global.fetch = async function(url) {
  fetchUrls.push(String(url));
  if (String(url).indexOf('/api/get_profile?') === 0) {
    return { ok: true, async text() { return ''; } };
  }
  return { ok: true, async text() { return ''; } };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') handler();
  },
  querySelector() { return null; },
  querySelectorAll() { return []; },
  createElement() { return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
(async function () {
  for (let i = 0; i < 20 && !storage.forum_pki_fingerprint; i += 1) {
    await Promise.resolve();
  }
  const afterAutomaticPreparation = { fetchUrls: fetchUrls.slice(), published: storage.forum_pki_published_fingerprint || '' };
  await window.__forumBrowserIdentity.ensureActionIdentity(null, null);
  process.stdout.write(JSON.stringify({
    promptCount,
    generationCount,
    username: storage.forum_pki_username,
    afterAutomaticPreparation,
    finalFetchUrls: fetchUrls,
    published: storage.forum_pki_published_fingerprint || ''
  }));
})().catch((error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(0, $result['promptCount']);
        assertSame(1, $result['generationCount']);
        assertSame('guest', $result['username']);
        assertSame('', $result['afterAutomaticPreparation']['published']);
        assertSame(false, in_array('/api/prepare_identity', $result['afterAutomaticPreparation']['fetchUrls'], true));
        assertStringContains('/api/get_profile?profile_slug=openpgp-0123456789abcdef0123456789abcdef01234567', implode("\n", $result['finalFetchUrls']));
        assertSame('0123456789ABCDEF0123456789ABCDEF01234567', $result['published']);
    }

    public function testAutomaticGuestIdentityPreservesExistingBrowserKeypair(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const storage = {
  forum_pki_public_key: 'existing-public',
  forum_pki_private_key: 'existing-private',
  forum_pki_fingerprint: 'ABC123',
  forum_pki_username: 'resident'
};
let generationCount = 0;
let promptCount = 0;

global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  forumBrowserIdentityOptions: { automaticGuestKeypairEnabled: true },
  prompt() { promptCount += 1; return 'replacement'; },
  openpgp: {
    async generateKey() { generationCount += 1; throw new Error('must not generate'); }
  }
};
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelector() { return null; },
  querySelectorAll() { return []; },
  createElement() { return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
Promise.resolve().then(() => {
  process.stdout.write(JSON.stringify({ generationCount, promptCount, storage }));
});
NODE;

        $result = $this->runScript($script);

        assertSame(0, $result['generationCount']);
        assertSame(0, $result['promptCount']);
        assertSame('existing-public', $result['storage']['forum_pki_public_key']);
        assertSame('resident', $result['storage']['forum_pki_username']);
    }

    public function testIdentityPrewarmRepublishesRegisteredKeyUnknownToServer(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const storage = {
  forum_pki_public_key: 'public-key',
  forum_pki_private_key: 'private-key',
  forum_pki_username: 'guest',
  forum_pki_fingerprint: 'ABC123',
  forum_pki_published_fingerprint: 'ABC123'
};
let generateCalled = false;
const fetchUrls = [];

global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  setTimeout(callback) { callback(); },
  __forumOpenPgpLoader: { ready: Promise.resolve({}) },
  openpgp: {
    generateKey() {
      generateCalled = true;
      throw new Error('generateKey should not run during prewarm');
    },
    async readKey() {
      return { getFingerprint() { return 'ABC123'; } };
    },
    async readPrivateKey() {
      return { getFingerprint() { return 'ABC123'; } };
    },
    async createMessage() {
      return {};
    },
    async sign() {
      return 'signature';
    }
  }
};
global.openpgp = global.window.openpgp;
global.fetch = async function(url) {
  fetchUrls.push(String(url));
  if (String(url).indexOf('/api/get_profile?') === 0) {
    return { ok: false, async text() { return ''; } };
  }
  if (String(url) === '/api/prepare_identity') {
    return { ok: true, async text() { return JSON.stringify({ status: 'ok', prepare_token: 'token', canonical_record: 'record' }); } };
  }
  if (String(url) === '/api/create_identity') {
    return { ok: true, async text() { return JSON.stringify({ status: 'ok' }); } };
  }
  return { ok: true, async text() { return 'ok'; } };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    return selector.indexOf('[data-thread-reactions-root]') !== -1 ? {} : null;
  },
  querySelectorAll() {
    return [];
  },
  createElement() {
    return { setAttribute(){}, style:{}, select(){}, value:'' };
  },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
setTimeout(() => {
  process.stdout.write(JSON.stringify({
    generateCalled,
    fingerprint: storage.forum_pki_fingerprint || '',
    published: storage.forum_pki_published_fingerprint || '',
    readiness: window.__forumBrowserIdentity.storedVoteIdentityReadinessState(),
    fetchUrls
  }));
}, 0);
process.on('unhandledRejection', (error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(false, $result['generateCalled']);
        assertSame('ABC123', $result['fingerprint']);
        assertSame('ABC123', $result['published']);
        assertSame('ready', $result['readiness']);
        assertSame(
            [
                '/api/get_profile?profile_slug=openpgp-abc123',
                '/api/get_profile?profile_slug=openpgp-abc123',
                '/api/prepare_identity',
                '/api/create_identity',
                '/api/set_identity_hint?identity_hint=openpgp%3Aabc123',
            ],
            $result['fetchUrls'],
        );
    }

    public function testIdentityPrewarmLeavesUnregisteredKeyLocal(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const storage = {
  forum_pki_public_key: 'public-key',
  forum_pki_private_key: 'private-key',
  forum_pki_username: 'guest',
  forum_pki_fingerprint: 'ABC123'
};
let generateCalled = false;
const fetchUrls = [];

global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  setTimeout(callback) { callback(); },
  __forumOpenPgpLoader: { ready: Promise.resolve({}) },
  openpgp: {
    generateKey() {
      generateCalled = true;
      throw new Error('generateKey should not run during prewarm');
    },
    async readKey() {
      return { getFingerprint() { return 'ABC123'; } };
    },
    async readPrivateKey() {
      return { getFingerprint() { return 'ABC123'; } };
    },
    async createMessage() {
      return {};
    },
    async sign() {
      return 'signature';
    }
  }
};
global.openpgp = global.window.openpgp;
global.fetch = async function(url) {
  fetchUrls.push(String(url));
  if (String(url).indexOf('/api/get_profile?') === 0) {
    return { ok: false, async text() { return ''; } };
  }
  if (String(url) === '/api/prepare_identity') {
    return { ok: true, async text() { return JSON.stringify({ status: 'ok', prepare_token: 'token', canonical_record: 'record' }); } };
  }
  if (String(url) === '/api/create_identity') {
    return { ok: true, async text() { return JSON.stringify({ status: 'ok' }); } };
  }
  return { ok: true, async text() { return 'ok'; } };
};
global.document = {
  addEventListener(type, handler) {
    if (type === 'DOMContentLoaded') {
      handler();
    }
  },
  querySelector(selector) {
    return selector.indexOf('[data-thread-reactions-root]') !== -1 ? {} : null;
  },
  querySelectorAll() {
    return [];
  },
  createElement() {
    return { setAttribute(){}, style:{}, select(){}, value:'' };
  },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
setTimeout(() => {
  process.stdout.write(JSON.stringify({
    generateCalled,
    fingerprint: storage.forum_pki_fingerprint || '',
    published: storage.forum_pki_published_fingerprint || '',
    readiness: window.__forumBrowserIdentity.storedVoteIdentityReadinessState(),
    fetchUrls
  }));
}, 0);
process.on('unhandledRejection', (error) => {
  process.stderr.write(error.stack || String(error));
  process.exit(1);
});
NODE;

        $result = $this->runScript($script);

        assertSame(false, $result['generateCalled']);
        assertSame('', $result['published']);
        assertSame('not_applicable', $result['readiness']);
        assertSame([], $result['fetchUrls']);
    }

    public function testIdentityPrewarmWithoutStoredKeypairDoesNotCreateOrPublishIdentity(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const storage = {};
let generateCalled = false;
const fetchUrls = [];

global.localStorage = {
  getItem(key) { return Object.prototype.hasOwnProperty.call(storage, key) ? storage[key] : ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  setTimeout(callback) { callback(); },
  __forumOpenPgpLoader: { ready: Promise.resolve({}) },
  openpgp: {
    generateKey() {
      generateCalled = true;
      throw new Error('generateKey must not run during prewarm');
    }
  }
};
global.openpgp = global.window.openpgp;
global.fetch = async function(url) {
  fetchUrls.push(String(url));
  return { ok: true, async text() { return 'ok'; } };
};
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') handler(); },
  querySelector(selector) { return selector.indexOf('[data-thread-reactions-root]') !== -1 ? {} : null; },
  querySelectorAll() { return []; },
  createElement() { return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
setTimeout(() => {
  process.stdout.write(JSON.stringify({ generateCalled, fetchUrls }));
}, 0);
NODE;

        $result = $this->runScript($script);

        assertSame(false, $result['generateCalled']);
        assertSame([], $result['fetchUrls']);
    }

    public function testClearPendingComposeArtifactsRemovesOptimisticNodesAndFormKeys(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');

global.window = {};
global.localStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.sessionStorage = { getItem(){ return ''; }, setItem(){}, removeItem(){} };
global.navigator = {};
global.document = {
  addEventListener(){},
  querySelector(){ return null; },
  createElement(){ return { setAttribute(){}, appendChild(){}, style:{}, select(){}, value:'' }; },
  createTextNode(text) { return { textContent: text }; },
  body: { appendChild(){}, removeChild(){} }
};

const removed = [];
function pendingNode(id) {
  return {
    id,
    parentNode: {
      removeChild(node) {
        removed.push(node.id);
      }
    }
  };
}

const pendingThread = pendingNode('pending-thread:1');
const pendingReply = pendingNode('pending-reply:1');
const parent = {
  querySelectorAll(selector) {
    return selector === '[data-pending-thread-id], [data-pending-reply-id]'
      ? [pendingThread, pendingReply]
      : [];
  }
};
const root = { parentNode: parent };
const form = {
  dataset: {
    pendingThreadOperationKey: 'thread:1',
    pendingReplyOperationKey: 'reply:1'
  }
};

vm.runInThisContext(source);
const count = window.__forumComposeNormalization.clearPendingComposeArtifacts(root, form);
process.stdout.write(JSON.stringify({
  count,
  removed,
  hasThreadKey: Object.prototype.hasOwnProperty.call(form.dataset, 'pendingThreadOperationKey'),
  hasReplyKey: Object.prototype.hasOwnProperty.call(form.dataset, 'pendingReplyOperationKey')
}));
NODE;

        $result = $this->runScript($script);

        assertSame(2, $result['count']);
        assertSame(['pending-thread:1', 'pending-reply:1'], $result['removed']);
        assertSame(false, $result['hasThreadKey']);
        assertSame(false, $result['hasReplyKey']);
    }

    public function testPrivateIdentityVerificationSupportsMissingPresentationRoot(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const fingerprint = '0123456789ABCDEF0123456789ABCDEF01234567';
const storage = {
  forum_pki_public_key: 'public-key',
  forum_pki_private_key: 'private-key',
  forum_pki_fingerprint: fingerprint,
  forum_pki_published_fingerprint: fingerprint,
  forum_pki_username: 'resident'
};
const fetchUrls = [];

global.localStorage = {
  getItem(key) { return storage[key] || ''; },
  setItem(key, value) { storage[key] = String(value); },
  removeItem(key) { delete storage[key]; }
};
global.window = {
  localStorage: global.localStorage,
  __forumOpenPgpLoader: { ready: Promise.resolve({}) },
  openpgp: {
    async readKey() {
      return { getFingerprint() { return fingerprint; } };
    }
  }
};
global.openpgp = global.window.openpgp;
global.fetch = async function(url) {
  fetchUrls.push(String(url));
  if (String(url) === '/api/prepare_identity') {
    return {
      ok: false,
      async text() {
        return JSON.stringify({ status: 'error', error: 'Identity already exists for this fingerprint.' });
      }
    };
  }

  return { ok: true, async text() { return 'ok'; } };
};
global.document = {
  documentElement: { dataset: { approvedMembersOnly: '1' } },
  addEventListener(){},
  querySelector(){ return null; },
  querySelectorAll(){ return []; },
  createElement(){ return { setAttribute(){}, style:{}, select(){}, value:'' }; },
  body: { appendChild(){}, removeChild(){} }
};
global.navigator = {};

vm.runInThisContext(source);
window.__forumBrowserIdentity.ensureReadyIdentity(null, null, { verifyPublishedIdentity: true })
  .then(() => {
    process.stdout.write(JSON.stringify({ fetchUrls, published: storage.forum_pki_published_fingerprint }));
  })
  .catch((error) => {
    process.stderr.write(error.stack || String(error));
    process.exit(1);
  });
NODE;

        $result = $this->runScript($script);

        assertSame(
            [
                '/api/prepare_identity',
                '/api/set_identity_hint?identity_hint=openpgp%3A0123456789abcdef0123456789abcdef01234567',
            ],
            $result['fetchUrls'],
        );
        assertSame('0123456789ABCDEF0123456789ABCDEF01234567', $result['published']);
    }

}

if (!function_exists('assertSame')) {
    function assertSame(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Failed asserting that values are identical. Expected '
                . var_export($expected, true)
                . ' but got '
                . var_export($actual, true)
                . '.'
            );
        }
    }
}

if (!function_exists('assertStringContains')) {
    function assertStringContains(string $needle, string $haystack): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException('Failed asserting that output contains: ' . $needle);
        }
    }
}
