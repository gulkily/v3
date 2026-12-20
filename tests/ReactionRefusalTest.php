<?php

declare(strict_types=1);

use ForumRewrite\Http\ReactionRefusal;

/**
 * A refused reaction reads as one plain sentence with a next step; the stable code and the
 * server's original words go to Details (CONTRIBUTING.md "Error messages and diagnostics").
 */
final class ReactionRefusalTest
{
    public function testKnownRefusalsGetAPlainSentenceAndACode(): void
    {
        $operator = ReactionRefusal::explain('Only an operator signing in this browser can approve or reject quotes.');
        assertSame('operator_only', $operator['code']);
        assertSame("Only an operator can approve or reject quotes, and this browser's key isn't an operator's.", $operator['message']);
        assertSame('Only an operator signing in this browser can approve or reject quotes.', $operator['detail']);

        assertSame('signature', ReactionRefusal::explain('Signed reaction must match the requested author, target, and tag exactly.')['code']);
        assertSame('signature', ReactionRefusal::explain('Detached signature verification failed: bad_signature')['code']);
        assertSame('wrong_target', ReactionRefusal::explain('thread_id must refer to a root thread.')['code']);
        assertSame('not_a_quote', ReactionRefusal::explain('Only quotes can be approved or rejected.')['code']);
        assertSame('retracted', ReactionRefusal::explain('This reaction was retracted and cannot be restored. Like again to add a new one.')['code']);
    }

    public function testAnUnknownRefusalKeepsItsOwnWords(): void
    {
        $refusal = ReactionRefusal::explain('Something new went wrong.');

        assertSame('refused', $refusal['code']);
        assertSame('Something new went wrong.', $refusal['message']);
        assertSame("error=Something new went wrong.\nerror_code=refused\n", ReactionRefusal::responseLines('Something new went wrong.'));
    }

    public function testResponseLinesCarryTheOriginalAsDetail(): void
    {
        assertSame(
            "error=This couldn't be saved on this post. Reload the page and try again.\n"
            . "error_code=wrong_target\n"
            . "error_detail=thread_id must refer to a root thread.\n",
            ReactionRefusal::responseLines('thread_id must refer to a root thread.')
        );
    }

    public function testEveryPlainMessageIsShortAndFreeOfInternals(): void
    {
        foreach ([
            'Only an operator signing in this browser can approve or reject quotes.',
            'Only quotes can be approved or rejected.',
            'QDB caption tags may be applied only to QDB quotes.',
            'thread_id must refer to a root thread.',
            'Signed reaction must match the requested author, target, and tag exactly.',
            'Prepared reaction is expired or does not match this action.',
        ] as $original) {
            $message = ReactionRefusal::explain($original)['message'];
            assertTrue(strlen($message) <= 100, $message);
            assertFalse((bool) preg_match('/thread_id|QDB caption|record|Action-At|intent_id/', $message), $message);
        }
    }

    public function testARefusedLikeShowsThePlainSentenceWithCodeAndOriginalInDetails(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
let clickHandler = null;
const shown = [];
class HTMLButtonElement {
  constructor() { this.disabled = false; this.textContent = 'Like'; this.attributes = {}; }
  getAttribute(name) {
    if (name === 'data-tag') return 'like';
    if (name === 'data-applied-label') return 'Liked';
    return this.attributes[name] || null;
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  removeAttribute(name) { delete this.attributes[name]; }
  closest(selector) { return selector === '[data-action="apply-post-tag"]' ? this : null; }
}
const button = new HTMLButtonElement();
const feedbackNode = { textContent: '', hidden: true, setAttribute(name, value) { this[name] = value; }, querySelector() { return null; }, append() {}, after() {} };
const root = {
  hidden: false,
  getAttribute(name) { return name === 'data-post-id' ? 'post-1' : ''; },
  querySelector(selector) { return selector === '[data-role="post-reaction-feedback"]' ? feedbackNode : null; },
  querySelectorAll() { return []; },
  addEventListener(type, handler) { if (type === 'click') clickHandler = handler; },
  matches(selector) { return selector === '.post-card[data-post-id]'; }
};
global.Element = HTMLButtonElement;
global.HTMLButtonElement = HTMLButtonElement;
global.window = {
  location: { search: '' },
  crypto: { randomUUID() { return 'uuid'; } },
  __forumBrowserIdentity: { async ensureActionIdentity() {} },
  ForumFailureDetails: { show(anchor, error, fields) { shown.push(fields); }, clear() {} }
};
global.setTimeout = function () { return 1; };
global.clearTimeout = function () {};
global.fetch = async function () {
  return { status: 400, headers: { get() { return ''; } }, async text() {
    return "error=Only an operator can approve or reject quotes, and this browser's key isn't an operator's.\n"
      + "error_code=operator_only\nerror_detail=Only an operator signing in this browser can approve or reject quotes.\n";
  } };
};
global.document = {
  addEventListener() {},
  querySelector() { return null; },
  querySelectorAll() { return []; },
  createElement() { return { addEventListener() {} }; }
};
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
window.ForumThreadReactions.bindWithin(root);
clickHandler({ target: button, preventDefault() {} }).then(() => {
  process.stdout.write(JSON.stringify({ feedback: feedbackNode.textContent, kind: feedbackNode['data-kind'], details: shown[shown.length - 1] || null, buttonText: button.textContent }));
});
NODE;
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/assets/thread_reactions.js') . ' 2>&1', $output, $exitCode);
        assertSame(0, $exitCode, implode("\n", $output));
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame("Only an operator can approve or reject quotes, and this browser's key isn't an operator's.", $result['feedback']);
        assertSame('error', $result['kind']);
        assertSame('Like', $result['buttonText']);
        assertSame([
            'step' => 'apply post tag',
            'error_code' => 'operator_only',
            'server_error' => 'Only an operator signing in this browser can approve or reject quotes.',
        ], $result['details']);
    }
}
