<?php

declare(strict_types=1);

final class OfflineOutboxPresentationTest
{
    public function testOutboxUsesCompactExpandableRowsWithBothTimestampMeanings(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const source = fs.readFileSync(process.argv[1], 'utf8');
process.stdout.write(JSON.stringify({
  details: source.includes('document.createElement("details")'),
  summary: source.includes('document.createElement("summary")'),
  summaryTitleLink: source.includes('heading.appendChild(titleAnchor)'),
  detailTitleLink: source.includes('detail.appendChild(titleAnchor)'),
  separateTargetLink: source.includes('View target thread'),
  actionTime: source.includes('Action time (signed)'),
  integrationTime: source.includes('Integration time '),
  privatePayload: !source.includes('item.payload')
}));
NODE;
        $command = sprintf('node -e %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/assets/outbox.js'));
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Outbox compact-presentation check failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame(['details' => true, 'summary' => true, 'summaryTitleLink' => false, 'detailTitleLink' => true, 'separateTargetLink' => false, 'actionTime' => true, 'integrationTime' => true, 'privatePayload' => true], $result);
    }

    public function testOutboxLinksEligibleOriginalTargetsWithoutLinkingIncompleteTargets(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
global.window = {};
global.document = { addEventListener() {} };
const source = fs.readFileSync(process.argv[1], 'utf8').replace(
  'document.addEventListener("DOMContentLoaded", function () {',
  'window.outboxTargetLink = targetLink; window.outboxTargetTitle = targetTitle; document.addEventListener("DOMContentLoaded", function () {'
);
vm.runInThisContext(source);
process.stdout.write(JSON.stringify({
  links: [
    window.outboxTargetLink({ target: { kind: 'thread', id: 'thread id' } }),
    window.outboxTargetLink({ target: { kind: 'post', id: 'post id' } }),
    window.outboxTargetLink({ target: { kind: 'board' } }),
    window.outboxTargetLink({ target: { kind: 'thread' } })
  ],
  reactionTitle: window.outboxTargetTitle({ action: 'reaction' }, 'Like "Thread title"'),
  otherTitle: window.outboxTargetTitle({ action: 'reply' }, 'Reply to thread thread-1')
}));
NODE;
        $command = sprintf('node -e %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/assets/outbox.js'));
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Outbox target-link rendering check failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame([
            ['href' => '/threads/thread%20id'],
            ['href' => '/posts/post%20id'],
            null,
            null,
        ], $result['links']);
        assertSame(['prefix' => 'Like ', 'text' => '"Thread title"'], $result['reactionTitle']);
        assertSame(['prefix' => '', 'text' => 'Reply to thread thread-1'], $result['otherTitle']);
    }

    public function testClearAllConfirmsTheCountAndIsHiddenWhenNothingCanGo(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
// Just enough DOM for the Outbox page: elements with children, listeners and attributes.
function element(tag) {
  return {
    tagName: tag, children: [], dataset: {}, hidden: false, disabled: false, textContent: '', listeners: {},
    get firstChild() { return this.children[0] || null; },
    appendChild(child) { this.children.push(child); return child; },
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); },
    addEventListener(type, handler) { (this.listeners[type] = this.listeners[type] || []).push(handler); },
    click() { (this.listeners.click || []).forEach((handler) => handler()); }
  };
}
let ready = null;
let root = null;
global.document = {
  addEventListener(type, handler) { if (type === 'DOMContentLoaded') ready = handler; },
  querySelector(selector) { return selector === '[data-outbox]' ? root : null; },
  createElement: element
};
global.window = { addEventListener() {} };
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
const pageSource = fs.readFileSync(process.argv[2], 'utf8');
function item(id, state) {
  return window.forumOutbox.createItem({ id, action: 'reply', state, createdAt: '2026-12-11T00:00:00Z', summary: 'Reply ' + id });
}
let items = [];
let discardCalls = 0;
window.forumOutboxStorage = {
  list: () => Promise.resolve(items.slice()),
  discardAll() {
    discardCalls += 1;
    const before = items.length;
    items = items.filter((entry) => !window.forumOutbox.canDiscard(entry));
    return Promise.resolve(before - items.length);
  }
};
const prompts = [];
let answer = false;
window.confirm = (message) => { prompts.push(message); return answer; };
const settle = () => new Promise((resolve) => setTimeout(resolve, 5));
// A fresh page: new nodes (the template's row starts hidden), then the page script's ready handler.
async function mount(list) {
  items = list;
  const nodes = {
    '[data-role="outbox-status"]': element('p'),
    '[data-role="outbox-items"]': element('div'),
    '[data-role="outbox-clear-row"]': element('p'),
    '[data-role="outbox-clear"]': element('button')
  };
  nodes['[data-role="outbox-clear-row"]'].hidden = true;
  root = element('section');
  root.querySelector = (selector) => nodes[selector] || null;
  vm.runInThisContext(pageSource);
  ready();
  await settle();
  return { row: nodes['[data-role="outbox-clear-row"]'], button: nodes['[data-role="outbox-clear"]'] };
}
(async function () {
  const seen = {};
  seen.emptyHidden = (await mount([])).row.hidden;
  seen.onlySendingHidden = (await mount([item('s', 'sending')])).row.hidden;
  const page = await mount([item('a', 'draft'), item('b', 'accepted'), item('c', 'sending')]);
  seen.shownWithItems = !page.row.hidden;
  page.button.click();
  await settle();
  seen.cancelled = { prompts: prompts.slice(), discardCalls, left: items.length };
  answer = true;
  page.button.click();
  await settle();
  seen.confirmed = { prompt: prompts[1], discardCalls, left: items.map((entry) => entry.state), hiddenAfter: page.row.hidden, enabled: !page.button.disabled };
  const single = await mount([item('a', 'draft')]);
  single.button.click();
  await settle();
  seen.singular = prompts[2];
  process.stdout.write(JSON.stringify(seen));
})();
NODE;
        $command = sprintf(
            'node -e %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/outbox_store.js'),
            escapeshellarg(__DIR__ . '/../public/assets/outbox.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Outbox Clear all check failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame(true, $result['emptyHidden']);
        assertSame(true, $result['onlySendingHidden']);
        assertSame(true, $result['shownWithItems']);
        assertSame(['prompts' => ['Discard 2 Outbox items?'], 'discardCalls' => 0, 'left' => 3], $result['cancelled']);
        assertSame(['prompt' => 'Discard 2 Outbox items?', 'discardCalls' => 1, 'left' => ['sending'], 'hiddenAfter' => true, 'enabled' => true], $result['confirmed']);
        assertSame('Discard 1 Outbox item?', $result['singular']);
    }
}
