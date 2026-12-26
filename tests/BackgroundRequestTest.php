<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\View\TemplateRenderer;

/**
 * background_request.js: a background request with no answer retries once, an action never does,
 * and a failure while the page is leaving (Firefox cancels in-flight fetches at link click) is
 * quiet. Only plain same-tab clicks and submits that no script cancelled mark the page leaving.
 */
final class BackgroundRequestTest
{
    public function testBackgroundRetriesOnceAndActionsNever(): void
    {
        $result = $this->run(<<<'JS'
(async () => {
  let calls = 0;
  global.fetch = async () => { calls++; if (calls === 1) throw new TypeError('NetworkError when attempting to fetch resource.'); return { ok: true }; };
  const r = window.ForumRequest;
  const background = await r.fetch('/a', {}, { kind: 'background' });
  const backgroundCalls = calls;
  calls = 0;
  let actionError = '';
  try { await r.fetch('/a', { method: 'POST' }); } catch (error) { actionError = error.message; }
  const actionCalls = calls;
  calls = 0;
  global.fetch = async () => { calls++; throw new TypeError('Failed to fetch'); };
  let twice = null;
  try { await r.fetch('/a', {}, { kind: 'background' }); } catch (error) { twice = { calls, quiet: r.quiet(error) }; }
  calls = 0;
  global.fetch = async () => { calls++; const error = new Error('aborted'); error.name = 'AbortError'; throw error; };
  const controller = new AbortController(); controller.abort();
  try { await r.fetch('/a', { signal: controller.signal }, { kind: 'background' }); } catch (error) {}
  out({ ok: background.ok, backgroundCalls, actionError, actionCalls, twice, cancelledCalls: calls });
})();
JS);
        assertSame(true, $result['ok']);
        assertSame(2, $result['backgroundCalls']);
        assertSame('NetworkError when attempting to fetch resource.', $result['actionError']);
        assertSame(1, $result['actionCalls']);
        assertSame(['calls' => 2, 'quiet' => false], $result['twice']);
        assertSame(1, $result['cancelledCalls']);
    }

    public function testFailureWhileLeavingIsQuietAndNotRetried(): void
    {
        $result = $this->run(<<<'JS'
(async () => {
  let calls = 0, release;
  global.fetch = () => { calls++; return new Promise((resolve, reject) => { release = () => reject(new TypeError('NetworkError when attempting to fetch resource.')); }); };
  const r = window.ForumRequest;
  const pending = r.fetch('/api/private_messages/unread', {}, { kind: 'background' }).catch(error => error);
  click({ href: 'https://zenmemes.com/messages/conversation/bob' });
  release();
  const error = await pending;
  out({ calls, quiet: r.quiet(error), marked: error.quiet === true, leaving: r.leaving() });
})();
JS);
        assertSame(['calls' => 1, 'quiet' => true, 'marked' => true, 'leaving' => true], $result);
    }

    public function testOnlyPlainSameTabClicksMarkThePageLeaving(): void
    {
        $result = $this->run(<<<'JS'
const r = window.ForumRequest;
const cases = {
  plain: [{ href: 'https://zenmemes.com/messages' }],
  ctrl: [{ href: 'https://zenmemes.com/messages' }, { ctrlKey: true }],
  middle: [{ href: 'https://zenmemes.com/messages' }, { button: 1 }],
  prevented: [{ href: 'https://zenmemes.com/messages' }, { defaultPrevented: true }],
  download: [{ href: 'https://zenmemes.com/export.zip', download: '' }],
  newTab: [{ href: 'https://zenmemes.com/messages', target: '_blank' }],
  hash: [{ href: 'https://zenmemes.com/messages#top' }],
  mailto: [{ href: 'mailto:a@b.c' }],
  notALink: [null],
};
const seen = {};
for (const [name, args] of Object.entries(cases)) { fire('pageshow', {}); click(...args); seen[name] = r.leaving(); }
fire('pageshow', {});
fire('submit', { target: { getAttribute: () => null } });
seen.submit = r.leaving();
fire('pageshow', {});
fire('submit', { target: { getAttribute: () => null }, defaultPrevented: true });
seen.preventedSubmit = r.leaving();
const form = settings => ({ getAttribute: name => settings[name] ?? null });
const leaves = event => r.leavesPage({ type: 'submit', ...event });
seen.pageForm = leaves({ target: form({}) });
seen.dialogForm = leaves({ target: form({ method: 'dialog' }) });
seen.newTabButton = leaves({ target: form({}), submitter: form({ formtarget: '_blank' }) });
click({ href: 'https://zenmemes.com/threads/' });
now += 3500;
seen.expired = r.leaving();
click({ href: 'https://zenmemes.com/threads/' });
fire('pageshow', {});
seen.cameBack = r.leaving();
out(seen);
JS);
        assertSame([
            'plain' => true, 'ctrl' => false, 'middle' => false, 'prevented' => false, 'download' => false,
            'newTab' => false, 'hash' => false, 'mailto' => false, 'notALink' => false,
            'submit' => true, 'preventedSubmit' => false,
            'pageForm' => true, 'dialogForm' => false, 'newTabButton' => false, 'expired' => false, 'cameBack' => false,
        ], $result);
    }

    public function testMessagesSendIsNeverRetriedAndReadsAre(): void
    {
        $result = $this->run(<<<'JS'
(async () => {
  global.document = { querySelectorAll: () => [], querySelector: () => null, dispatchEvent() {} };
  global.CustomEvent = class { constructor(type) { this.type = type; } };
  vm.runInThisContext(fs.readFileSync(process.argv[3], 'utf8'));
  const m = window.ForumPrivateMessageAvailability;
  const counts = {};
  global.fetch = async (url) => { counts[url] = (counts[url] || 0) + 1; throw new TypeError('Load failed'); };
  const attempt = (url, options, kind) => m.request(url, options, kind).catch(() => null);
  await attempt('/api/private_messages', { method: 'POST' });
  await attempt('/api/private_messages/unread', {});
  await attempt('/api/private_messages/read', { method: 'POST' }, 'background');
  out(counts);
})();
JS, [__DIR__ . '/../public/assets/private_message_availability.js']);
        assertSame(['/api/private_messages' => 1, '/api/private_messages/unread' => 2, '/api/private_messages/read' => 2], $result);
    }

    public function testEveryLayoutLoadsItAfterFailureDetails(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $pages = [
            $renderer->renderPageTemplate('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title', 'board',
                ['/assets/thread_reactions.js', '/assets/failure_details.js']),
            $renderer->renderStandalonePage('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title', '',
                ['/assets/thread_reactions.js']),
        ];
        foreach ($pages as $html) {
            assertSame(1, preg_match_all('#<script src="/assets/background_request[^"]*"#', $html));
            assertTrue(strpos($html, 'failure_details') < strpos($html, 'background_request'));
            assertTrue(strpos($html, 'background_request') < strpos($html, 'thread_reactions'));
        }
    }

    private function run(string $js, array $extra = []): mixed
    {
        $script = <<<'JS'
const fs = require('fs'); const vm = require('vm');
const listeners = {};
let now = 1000000; Date.now = () => now;
global.location = { href: 'https://zenmemes.com/messages', origin: 'https://zenmemes.com', pathname: '/messages', search: '' };
global.window = { addEventListener(type, fn) { (listeners[type] = listeners[type] || []).push(fn); } };
global.setTimeout = (fn) => { fn(); return 0; };
const fire = (type, event) => (listeners[type] || []).forEach(fn => fn(event));
const click = (link, options = {}) => {
  const anchor = link && { href: link.href, getAttribute: (name) => name in link ? link[name] : null, hasAttribute: (name) => name in link };
  fire('click', Object.assign({ button: 0, defaultPrevented: false, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false,
    target: { closest: () => anchor } }, options));
};
const out = (value) => process.stdout.write(JSON.stringify(value));
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
vm.runInThisContext(fs.readFileSync(process.argv[2], 'utf8'));
JS;
        exec(sprintf('node -e %s %s %s 2>&1', escapeshellarg($script . $js),
            escapeshellarg(__DIR__ . '/../public/assets/failure_details.js'),
            escapeshellarg(__DIR__ . '/../public/assets/background_request.js'))
            . ($extra ? ' ' . implode(' ', array_map('escapeshellarg', $extra)) : ''), $output, $code);
        if ($code !== 0) {
            throw new RuntimeException('background_request.js failed: ' . implode("\n", $output));
        }
        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }
}
