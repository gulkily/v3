<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\View\TemplateRenderer;

/**
 * failure_details.js turns a fetch that got no answer ("Load failed", "Failed to fetch",
 * "NetworkError when attempting to fetch resource.") into plain words with a next step, keeps the
 * browser's own words in Details, and leaves every other message as it is.
 */
final class FailureDetailsTest
{
    public function testFetchFailuresAndTimeoutsGetPlainWordsAndANextStep(): void
    {
        $result = $this->run(<<<'JS'
const f = window.ForumFailureDetails;
const abort = new Error('This operation was aborted'); abort.name = 'AbortError';
const timeout = new Error('signal timed out'); timeout.name = 'TimeoutError';
out([
  f.message(new TypeError('Load failed')),
  f.message(new TypeError('Failed to fetch')),
  f.message(new TypeError('NetworkError when attempting to fetch resource.')),
  f.message(new Error('Network error attempting to fetch resource')),
  f.message(new Error('Unable to save.', { cause: new TypeError('Load failed') })),
  f.message(abort),
  f.message(timeout),
]);
JS);
        $offline = "Couldn't reach the server. Check your connection and try again.";
        $slow = 'The server took too long to answer. Try again.';
        assertSame([$offline, $offline, $offline, $offline, $offline, $slow, $slow], $result);
    }

    public function testOtherMessagesAreLeftAlone(): void
    {
        $result = $this->run(<<<'JS'
const f = window.ForumFailureDetails;
out([
  f.message(new Error('Post is closed.'), 'Unable to save.'),
  f.message(new Error('Image load failed for photo.jpg')),
  f.message(null, 'Unable to save.'),
  f.message(new Error(''), 'Unable to save.'),
  f.network(new Error('Post is closed.')),
  f.network(new TypeError('Some new browser wording'), true),
]);
JS);
        assertSame(['Post is closed.', 'Image load failed for photo.jpg', 'Unable to save.', 'Unable to save.', '', "Couldn't reach the server."], $result);
    }

    public function testNetworkDetailsKeepTheBrowserWordsUntilTheStatusChanges(): void
    {
        $result = $this->run(<<<'JS'
const f = window.ForumFailureDetails;
const shown = [];
const observers = [];
global.location = { pathname: '/tools/fastmod' };
global.navigator = { onLine: true, userAgent: 'node' };
function element(tag) {
  return { tag, dataset: {}, children: [], textContent: '', append(...nodes) { this.children.push(...nodes); },
    addEventListener() {}, remove() { shown.splice(shown.indexOf(this), 1); } };
}
global.document = { createElement: element };
global.MutationObserver = class { constructor(callback) { this.callback = callback; this.on = false; observers.push(this); }
  observe() { this.on = true; } disconnect() { this.on = false; } };
const status = { textContent: '', after(node) { shown.push(node); } };
const error = new TypeError('Load failed');
status.textContent = f.message(error, 'Unable to save rubrics.');
f.networkDetails(status, error, { step: 'save rubrics' });
const details = shown.length === 1 ? shown[0].children[1].textContent : '';
status.textContent = 'Saving…';
observers.filter((observer) => observer.on).forEach((observer) => observer.callback([]));
const afterChange = shown.length;
f.networkDetails(status, new Error('Enable at least one rubric.'), { step: 'save rubrics' });
out({ text: status.textContent, details, afterChange, afterServerMessage: shown.length });
JS);
        assertSame('Saving…', $result['text']);
        assertTrue(str_contains($result['details'], 'step: save rubrics'));
        assertTrue(str_contains($result['details'], 'error: TypeError: Load failed'));
        assertSame(0, $result['afterChange']);
        assertSame(0, $result['afterServerMessage']);
    }

    public function testEveryLayoutLoadsItOnceBeforePageScripts(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $pages = [
            $renderer->renderPageTemplate('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title', 'board',
                ['/assets/thread_reactions.js', '/assets/failure_details.js']),
            $renderer->renderStandalonePage('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title', '',
                ['/assets/thread_reactions.js']),
        ];
        foreach ($pages as $html) {
            assertSame(1, preg_match_all('#<script src="/assets/failure_details[^"]*"#', $html));
            assertTrue(strpos($html, 'failure_details') < strpos($html, 'thread_reactions'));
        }
    }

    private function run(string $js): mixed
    {
        $script = "const fs=require('fs');const vm=require('vm');global.window={};"
            . "const out=(value)=>process.stdout.write(JSON.stringify(value));"
            . "vm.runInThisContext(fs.readFileSync(process.argv[1],'utf8'));" . $js;
        exec(sprintf('node -e %s %s 2>&1', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/assets/failure_details.js')), $output, $code);
        if ($code !== 0) {
            throw new RuntimeException('failure_details.js failed: ' . implode("\n", $output));
        }
        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }
}
