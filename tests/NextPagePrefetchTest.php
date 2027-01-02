<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Http\BoardViewOptions;

/** Next page ahead (next_page_prefetch): qdb's paginator marks its Next link, the layout loads the script with the flag on, and the worker keeps and hands over the page. */
final class NextPagePrefetchTest
{
    private function paginator(int $page, int $totalPages): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $pagination = BoardViewOptions::pagination('/latest', $page, $totalPages);
        ob_start();
        require __DIR__ . '/../templates/partials/board_pagination_nav.php';
        return (string) ob_get_clean();
    }

    public function testQdbPaginatorMarksOnlyItsNextLink(): void
    {
        $first = $this->paginator(1, 3);
        assertTrue(str_contains($first, '<a class="nav-link" rel="next" data-prefetch-next href="/latest/2">Next&gt;</a>'), $first);
        assertSame(1, substr_count($first, 'data-prefetch-next'));

        $middle = $this->paginator(2, 3);
        assertTrue(str_contains($middle, 'data-prefetch-next href="/latest/3"'), $middle);
        // <Prev keeps its place: site.css moves a rel="prev" link to the left edge.
        assertTrue(str_contains($middle, '<a class="nav-link" href="/latest">&lt;Prev</a>'), $middle);

        assertTrue(!str_contains($this->paginator(3, 3), 'data-prefetch-next'), 'The last page has nothing to fetch.');
    }

    public function testLayoutLoadsTheScriptOnlyWhenTheFlagIsOn(): void
    {
        $script = <<<'PHP'
require $argv[1] . '/autoload.php';
$databasePath = sys_get_temp_dir() . '/next-page-prefetch-' . bin2hex(random_bytes(6)) . '.sqlite3';
putenv('FORUM_SECRETS_PATH=' . sys_get_temp_dir() . '/next-page-prefetch-absent-secrets.php');
$_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
function page(string $root, string $repository, string $databasePath): string
{
    ob_start();
    (new ForumRewrite\Application($root, $repository, $databasePath))->handle('GET', '/');
    return (string) ob_get_clean();
}
try {
    putenv('FORUM_NEXT_PAGE_PREFETCH_ENABLED=1');
    if (preg_match('~<script src="/assets/next_page_prefetch\.[0-9a-f]{12}\.js" defer></script>~', page($argv[1], $argv[2], $databasePath)) !== 1) {
        throw new RuntimeException('flag on: script missing');
    }
    putenv('FORUM_NEXT_PAGE_PREFETCH_ENABLED=0');
    if (str_contains(page($argv[1], $argv[2], $databasePath), '/assets/next_page_prefetch.')) {
        throw new RuntimeException('flag off: script loaded');
    }
} finally {
    @unlink($databasePath);
}
PHP;
        exec(sprintf(
            'php -r %s %s %s 2>&1',
            escapeshellarg($script),
            escapeshellarg(dirname(__DIR__)),
            escapeshellarg(__DIR__ . '/fixtures/parity_minimal_v1'),
        ), $output, $exitCode);

        assertSame(0, $exitCode, implode("\n", $output));
    }

    /** @return array<string, mixed> */
    private function worker(array $scenario): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const scenario = JSON.parse(process.argv[2]);
const ORIGIN = 'https://forum.test';
const stores = new Map();
function store(name) {
  if (!stores.has(name)) stores.set(name, new Map());
  const entries = stores.get(name);
  return {
    match: async (key) => { const found = entries.get(typeof key === 'string' ? key : key.url); return found ? found.clone() : undefined; },
    put: async (key, response) => { entries.delete(key); entries.set(key, response); },
    delete: async (key) => entries.delete(typeof key === 'string' ? key : key.url),
    keys: async () => [...entries.keys()].map((url) => ({ url })),
  };
}
const listeners = {};
global.self = {
  location: { href: ORIGIN + '/service_worker.js', origin: ORIGIN },
  navigator: { onLine: true },
  addEventListener(type, listener) { listeners[type] = listener; }
};
global.caches = { open: async (name) => store(name), has: async (name) => stores.has(name) };
let offline = false;
let fetches = 0;
global.fetch = (request) => {
  fetches++;
  if (offline) return Promise.reject(new Error('offline'));
  const path = new URL(typeof request === 'string' ? request : request.url).pathname;
  const cacheControl = (scenario.noStore || []).includes(path) ? 'no-store' : 'private, no-cache, must-revalidate, max-age=0';
  // Same-origin network answers are "basic" in a browser; Node's Response says "default".
  return Promise.resolve(Object.defineProperty(new Response('network ' + path, { headers: { 'Content-Type': 'text/html', 'Cache-Control': cacheControl } }), 'type', { value: 'basic' }));
};
vm.runInThisContext(source);
(async () => {
  for (const path of scenario.prefetch || []) {
    const waits = [];
    listeners.message({ data: { type: 'prefetch-page', url: ORIGIN + path }, ports: [], waitUntil(promise) { waits.push(promise); } });
    await Promise.all(waits);
  }
  const prefetchedBefore = fetches;
  const kept = stores.has('zenmemes-offline-reader-prefetch') ? [...stores.get('zenmemes-offline-reader-prefetch').keys()].map((url) => new URL(url).pathname) : [];
  if (scenario.ageMs) { const now = Date.now; Date.now = () => now() + scenario.ageMs; }
  offline = true;
  let body = null;
  if (scenario.path) {
    let answer;
    listeners.fetch({
      request: { mode: 'navigate', method: 'GET', url: ORIGIN + scenario.path },
      preloadResponse: undefined,
      waitUntil() {},
      respondWith(promise) { answer = promise; }
    });
    try { body = await (await answer).text(); } catch (error) { body = null; }
  }
  const after = stores.has('zenmemes-offline-reader-prefetch') ? [...stores.get('zenmemes-offline-reader-prefetch').keys()].map((url) => new URL(url).pathname) : [];
  process.stdout.write(JSON.stringify({ body, prefetchedBefore, kept, after }));
  process.exit(0);
})().catch((error) => { console.error(error); process.exit(1); });
NODE;
        exec(sprintf(
            'node -e %s %s %s 2>&1',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
            escapeshellarg(json_encode($scenario, JSON_THROW_ON_ERROR)),
        ), $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Prefetch worker scenario failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testWorkerAnswersTheNextPageFromItsPrefetchOnce(): void
    {
        $result = $this->worker(['prefetch' => ['/latest/2'], 'path' => '/latest/2']);

        assertSame(1, $result['prefetchedBefore']);
        assertSame(['/latest/2'], $result['kept']);
        assertSame('network /latest/2', $result['body']);
        assertSame([], $result['after'], 'The navigation takes the kept page.');
    }

    public function testRepeatedAskFetchesOnce(): void
    {
        $result = $this->worker(['prefetch' => ['/latest/2', '/latest/2']]);

        assertSame(1, $result['prefetchedBefore']);
    }

    public function testOldPrefetchIsNotUsed(): void
    {
        $result = $this->worker(['prefetch' => ['/latest/2'], 'path' => '/latest/2', 'ageMs' => 11 * 60 * 1000]);

        assertTrue($result['body'] !== 'network /latest/2', 'A prefetch older than ten minutes answered the navigation.');
        assertSame([], $result['after']);
    }

    public function testNoStorePagesAreNotKeptAndOnlyTheNewestThirtyStay(): void
    {
        assertSame([], $this->worker(['prefetch' => ['/search'], 'noStore' => ['/search']])['kept']);

        // The limit went from 4 to 30 when the Tools pages were added to what is fetched ahead.
        $pages = array_map(static fn (int $page): string => '/latest/' . $page, range(2, 33));
        $result = $this->worker(['prefetch' => $pages]);
        assertSame(array_slice($pages, 2), $result['kept']);
    }

    public function testShippedLimits(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../public/service_worker.js');
        assertTrue(str_contains($source, 'const PREFETCH_KEEP_MS = 10 * 60 * 1000;'));
        assertTrue(str_contains($source, 'const PREFETCH_LIMIT = 30;'));
    }
}
