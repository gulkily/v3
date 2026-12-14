<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\ReadModel\TagGrouping;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\View\TemplateRenderer;

final class ForteBoardReaderTest
{
    /** @return array<string, mixed> */
    private function runScript(string $asset, string $script): array
    {
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/assets/' . $asset),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Forte board reader helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testStandaloneLayoutResolvesColorSchemeFromSavedThemeOrSystem(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $html = $renderer->renderStandalonePage('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title');
        assertSame(true, str_contains($html, '<meta name="color-scheme" content="light dark">'));

        $htmlPath = tempnam(sys_get_temp_dir(), 'forte-scheme-');
        file_put_contents($htmlPath, $html);
        try {
            $command = sprintf(
                'node -e %s %s',
                escapeshellarg(<<<'NODE'
const fs = require("fs");
const html = fs.readFileSync(process.argv[1], "utf8");
const source = html.match(/<script>\s*\(function \(\) \{[\s\S]*?<\/script>/)[0].replace(/<\/?script>/g, "");
function resolve(stored, osDark) {
  let scheme = null;
  global.localStorage = { getItem() { return stored; } };
  global.window = { matchMedia() { return { matches: osDark }; } };
  global.document = { documentElement: { setAttribute(name, value) { if (name === "data-forte-scheme") scheme = value; } } };
  eval(source);
  return scheme;
}
console.log(JSON.stringify({
  autoDarkSystem: resolve(null, true),
  autoLightSystem: resolve(null, false),
  lightOnDarkSystem: resolve("light", true),
  darkOnLightSystem: resolve("dark", false),
  darkNamedTheme: resolve("console", false),
  lightNamedTheme: resolve("whitehot", true),
  unknownStoredTheme: resolve("not-a-theme", false)
}));
NODE),
                escapeshellarg($htmlPath),
            );
            exec($command . ' 2>&1', $output, $exitCode);
        } finally {
            unlink($htmlPath);
        }
        if ($exitCode !== 0) {
            throw new RuntimeException('Forte scheme helper failed: ' . implode("\n", $output));
        }

        assertSame([
            'autoDarkSystem' => 'dark',
            'autoLightSystem' => 'light',
            'lightOnDarkSystem' => 'light',
            'darkOnLightSystem' => 'dark',
            'darkNamedTheme' => 'dark',
            'lightNamedTheme' => 'light',
            'unknownStoredTheme' => 'light',
        ], json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testStandaloneLayoutRestoresSavedPhoneZoomBeforePaint(): void
    {
        $renderer = new TemplateRenderer(dirname(__DIR__) . '/templates');
        $html = $renderer->renderStandalonePage('message.php', ['heading' => 'Test', 'message' => 'Test'], 'Title');
        preg_match('/<script>\s*\/\/ Phone text zoom[\s\S]*?<\/script>/', $html, $match);
        assertSame(1, count($match));

        $command = sprintf(
            'node -e %s %s',
            escapeshellarg(<<<'NODE'
const source = process.argv[1].replace(/<\/?script>/g, "");
function restore(stored) {
  let zoom = null;
  global.localStorage = { getItem() { if (stored === undefined) throw new Error("blocked"); return stored; } };
  global.document = { documentElement: { style: { setProperty(name, value) { if (name === "--forte-zoom") zoom = value; } } } };
  eval(source);
  return zoom;
}
console.log(JSON.stringify([restore("1.3"), restore(null), restore("abc"), restore("9"), restore(undefined)]));
NODE),
            escapeshellarg($match[0]),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        assertSame(0, $exitCode, implode("\n", $output));
        assertSame(['1.3', null, null, null, null], json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testSelectingThreadFetchesItsDetailPane(): void
    {
        $result = $this->runScript('paned_board_reader.js', <<<'NODE'
const fs = require("fs");
const vm = require("vm");
const source = fs.readFileSync(process.argv[1], "utf8");
const documentListeners = {};
const fetches = [];
const windowListeners = {};

function createElement(attributes) {
  const listeners = {};
  const values = Object.assign({}, attributes || {});
  return {
    hidden: false,
    listeners,
    classList: {
      values: {},
      contains(name) { return !!this.values[name]; },
      toggle(name, enabled) { this.values[name] = !!enabled; },
      remove(name) { delete this.values[name]; }
    },
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(values, name) ? values[name] : null; },
    setAttribute(name, value) { values[name] = String(value); },
    addEventListener(name, listener) { listeners[name] = listener; },
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild() {},
    scrollIntoView() {},
    insertAdjacentHTML() {}
  };
}

const row = createElement({ "data-paned-thread-id": "root-002", "data-paned-thread-tags": "general" });
row.closest = function(selector) { return selector === ".paned-list-row" ? row : null; };
const folderTree = createElement();
const generalFolder = createElement({ "data-paned-folder": "general" });
generalFolder.closest = () => generalFolder;
const otherFolder = createElement({ "data-paned-folder": "other" });
otherFolder.closest = () => otherFolder;
folderTree.querySelectorAll = () => [generalFolder, otherFolder];
const listBody = createElement();
listBody.querySelectorAll = function(selector) { return selector === ".paned-list-row" ? [row] : []; };
const placeholder = createElement();
const contentPane = createElement();
contentPane.querySelector = function(selector) {
  return selector === "[data-paned-board-content-placeholder]" ? placeholder : null;
};

global.window = {
  location: { pathname: "/forte", search: "?tag=GeNeRaL" },
  addEventListener(name, listener) { windowListeners[name] = listener; },
  ForumThreadReactions: { bindWithin() {} }
};
global.location = window.location;
global.history = { pushState(state, title, url) { location.search = new URL(url, "http://localhost").search; }, replaceState() {} };
global.document = {
  addEventListener(name, listener) { documentListeners[name] = listener; },
  querySelector(selector) {
    if (selector === "[data-paned-folder-tree]") return folderTree;
    if (selector === "[data-paned-board-list-body]") return listBody;
    if (selector === "[data-paned-board-content-pane]") return contentPane;
    return null;
  }
};
global.fetch = function(url) {
  fetches.push(String(url));
  return new Promise(function() {});
};

vm.runInThisContext(source);
documentListeners.DOMContentLoaded();
windowListeners.popstate();
const mixedCaseVisible = !row.hidden;
folderTree.listeners.click({ target: otherFolder, preventDefault() {} });
const otherHidden = row.hidden;
folderTree.listeners.click({ target: generalFolder, preventDefault() {} });
const switchedVisible = !row.hidden;
location.search = "?tag=GENERAL";
windowListeners.popstate();
const historyVisible = !row.hidden && generalFolder.classList.contains("paned-folder-item--selected");
listBody.listeners.click({ target: row, preventDefault() {} });
process.stdout.write(JSON.stringify({ mixedCaseVisible, otherHidden, switchedVisible, historyVisible, fetches, selected: row.classList.contains("paned-list-row--selected"), placeholderHidden: placeholder.hidden }));
NODE);

        foreach (['mixedCaseVisible', 'otherHidden', 'switchedVisible', 'historyVisible'] as $check) {
            assertSame(true, $result[$check]);
        }
        assertSame(['/api/forte_thread_detail?thread_id=root-002'], $result['fetches']);
        assertSame(true, $result['selected']);
        assertSame(true, $result['placeholderHidden']);
    }

    public function testThreadReactionBinderSupportsInjectedPaneRoots(): void
    {
        $result = $this->runScript('thread_reactions.js', <<<'NODE'
const fs = require("fs");
const vm = require("vm");
const source = fs.readFileSync(process.argv[1], "utf8");
const documentListeners = {};

function createElement(attributes) {
  const values = Object.assign({}, attributes || {});
  let listenerCount = 0;
  return {
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(values, name) ? values[name] : null; },
    setAttribute(name, value) { values[name] = String(value); },
    addEventListener() { listenerCount++; },
    querySelector() { return null; },
    querySelectorAll() { return []; },
    matches() { return false; },
    listenerCount() { return listenerCount; }
  };
}

const post = createElement({ "data-post-id": "reply-001" });
post.matches = function(selector) { return selector === ".post-card[data-post-id]"; };
const article = createElement({ "data-thread-id": "root-001" });
article.matches = function(selector) { return selector === "[data-thread-reactions-root]"; };
article.querySelectorAll = function(selector) { return selector === ".post-card[data-post-id]" ? [post] : []; };

global.window = {};
global.document = { addEventListener(name, listener) { documentListeners[name] = listener; } };
vm.runInThisContext(source);
window.ForumThreadReactions.bindWithin(article);
window.ForumThreadReactions.bindWithin(article);
process.stdout.write(JSON.stringify({ threadListeners: article.listenerCount(), postListeners: post.listenerCount() }));
NODE);

        assertSame(1, $result['threadListeners']);
        assertSame(1, $result['postListeners']);
    }

    public function testPaneCacheUsesByteBoundedLruEviction(): void
    {
        $result = $this->runScript('paned_board_reader.js', <<<'NODE'
const fs = require("fs");
const vm = require("vm");
const source = fs.readFileSync(process.argv[1], "utf8");
const documentListeners = {};
function element() {
  return {
    hidden: false,
    classList: { contains() { return false; }, toggle() {}, remove() {} },
    getAttribute() { return null; }, setAttribute() {}, addEventListener() {},
    querySelector() { return null; }, querySelectorAll() { return []; }, insertAdjacentHTML() {}
  };
}
const folderTree = element();
const listBody = element();
const contentPane = element();
global.window = { location: { pathname: "/forte", search: "" }, addEventListener() {}, setTimeout() {} };
global.location = window.location;
global.history = { pushState() {}, replaceState() {} };
global.document = {
  addEventListener(name, listener) { documentListeners[name] = listener; },
  querySelector(selector) {
    if (selector === "[data-paned-folder-tree]") return folderTree;
    if (selector === "[data-paned-board-list-body]") return listBody;
    if (selector === "[data-paned-board-content-pane]") return contentPane;
    return null;
  }
};
vm.runInThisContext(source);
documentListeners.DOMContentLoaded();
const cache = window.ForteBoardReader.createPaneCache(2, 12);
cache.set("alpha", "aaa", "alpha");
cache.set("beta", "bbb", "alpha");
cache.get("alpha");
cache.set("gamma", "ccc", "alpha");
const oversized = cache.set("large", "1234567", "alpha");
process.stdout.write(JSON.stringify({ alpha: cache.get("alpha"), beta: cache.get("beta"), gamma: cache.get("gamma"), oversized, snapshot: cache.snapshot() }));
NODE);

        assertSame('aaa', $result['alpha']);
        assertSame(null, $result['beta']);
        assertSame('ccc', $result['gamma']);
        assertSame(false, $result['oversized']);
        assertSame(2, $result['snapshot']['count']);
        assertSame(12, $result['snapshot']['bytes']);
    }

    public function testFolderCountsStayLinearOnLargeBoards(): void
    {
        $threads = [];
        for ($i = 0; $i < 20000; $i++) {
            $threads[] = [
                'root_post_id' => 'thread-' . $i,
                'board_tags' => $i % 2 === 0 ? ['General', 'general', 'upvote'] : ['general'],
                'thread_labels' => $i % 4 === 0 ? ['Upvote'] : [],
            ];
        }

        $started = microtime(true);
        $groups = TagGrouping::byTag($threads);
        $elapsed = microtime(true) - $started;

        // Each thread counts once per tag, whatever the case or field it came from.
        assertSame(['general' => 20000, 'upvote' => 10000], array_combine(array_column($groups, 'tag'), array_column($groups, 'count')));
        assertSame(10000, count(TagGrouping::find($groups, 'upvote')['threads']));
        // The quadratic version took several seconds here; the linear one takes milliseconds.
        assertTrue($elapsed < 1.5, sprintf('byTag took %.2fs on 20,000 threads', $elapsed));
    }

    public function testListRowsLeaveOutRootPostBodies(): void
    {
        $pdo = (new BoardListingQueryTest())->fixture();
        $full = ThreadRepository::fetchThreads($pdo);
        $list = ThreadRepository::fetchListThreads($pdo);

        assertTrue($full !== [] && array_key_exists('root_post_body', $full[0]));
        assertSame(array_column($full, 'root_post_id'), array_column($list, 'root_post_id'));
        foreach ($list as $index => $row) {
            assertSame(false, array_key_exists('root_post_body', $row));
            $expected = $full[$index];
            unset($expected['root_post_body']);
            assertSame($expected, $row);
        }
    }

    public function testListSortReadsValuesFromRowCells(): void
    {
        $result = $this->runScript('paned_board_reader.js', <<<'NODE'
const fs = require("fs");
const vm = require("vm");
const source = fs.readFileSync(process.argv[1], "utf8");
const documentListeners = {};

function element(extra) {
  const listeners = {};
  const values = {};
  return Object.assign({
    hidden: false,
    listeners,
    classList: { values: {}, contains(n) { return !!this.values[n]; }, toggle(n, on) { this.values[n] = !!on; }, remove(n) { delete this.values[n]; } },
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(values, name) ? values[name] : null; },
    setAttribute(name, value) { values[name] = String(value); },
    addEventListener(name, listener) { listeners[name] = listener; },
    querySelector() { return null; },
    querySelectorAll() { return []; },
    appendChild() {},
    scrollIntoView() {},
    insertAdjacentHTML() {}
  }, extra || {});
}

// Rows as the template renders them: no sort attributes, values in the cells.
function row(id, subject, from, datetime, replies, score) {
  const cells = {
    ".paned-list-subject": { textContent: subject },
    ".paned-list-from": { textContent: from },
    ".paned-list-date": { textContent: "Dec 6", querySelector: () => ({ getAttribute: () => datetime }) },
    ".paned-list-replies": { textContent: String(replies) },
    ".paned-list-score": { textContent: String(score) }
  };
  const r = element({ querySelector: (selector) => cells[selector] || null });
  r.setAttribute("data-paned-thread-id", id);
  r.setAttribute("data-paned-thread-tags", "general");
  return r;
}

const rows = [
  row("a", "banana split", "Zed", "2007-01-01T00:00:00Z", 3, 10),
  row("b", "Apple pie", "amy", "2009-01-01T00:00:00Z", 12, 2),
  row("c", "cherry", "Bob", "2003-01-01T00:00:00Z", 0, 500)
];
let appended = [];
const listBody = element({
  querySelectorAll: (selector) => selector === ".paned-list-row" ? rows.slice() : [],
  appendChild(node) { appended.push(node.getAttribute("data-paned-thread-id")); }
});
const sortButtons = ["subject", "from", "date", "replies", "score"].map(function (column) {
  const holder = element();
  const button = element({ parentElement: holder });
  button.setAttribute("data-paned-sort-column", column);
  holder.setAttribute("aria-sort", "none");
  button.closest = () => button;
  return button;
});
const sortHead = element({ querySelectorAll: () => sortButtons });

global.window = { location: { pathname: "/forte", search: "" }, addEventListener() {}, ForumThreadReactions: { bindWithin() {} } };
global.location = window.location;
global.history = { pushState() {}, replaceState() {} };
global.document = {
  addEventListener(name, listener) { documentListeners[name] = listener; },
  querySelector(selector) {
    if (selector === "[data-paned-folder-tree]") return element();
    if (selector === "[data-paned-board-list-body]") return listBody;
    if (selector === "[data-paned-board-content-pane]") return element();
    if (selector === "[data-paned-sort-head]") return sortHead;
    return null;
  }
};
global.fetch = () => new Promise(function () {});

vm.runInThisContext(source);
documentListeners.DOMContentLoaded();
const results = {};
sortButtons.forEach(function (button) {
  appended = [];
  sortHead.listeners.click({ target: button, preventDefault() {} });
  results[button.getAttribute("data-paned-sort-column")] = appended.join("");
});
process.stdout.write(JSON.stringify(results));
NODE);

        // Subject and From ignore case and sort ascending; Date, Replies and Score sort descending.
        assertSame([
            'subject' => 'bac',
            'from' => 'bca',
            'date' => 'bac',
            'replies' => 'bac',
            'score' => 'cab',
        ], $result);
    }
}
