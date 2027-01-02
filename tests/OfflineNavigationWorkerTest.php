<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';
require_once __DIR__ . '/Support/ProfileRegressionContract.php';
require_once __DIR__ . '/Support/ProfileRegressionFixture.php';

final class OfflineNavigationWorkerTest
{
    /** @return array<string, bool> */
    private function navigationPolicy(): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.self = {
  location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
  addEventListener() {}
};
const paths = [
  '/', '/threads', '/threads/?view=liked&sort=top', '/threads/root-001',
  '/tags', '/tags/', '/tags/general', '/tags/bug-fix', '/tags/BUG-Fix/', '/tags/Bad',
  '/tools/outbox/',
  '/recent/', '/recent/?page=2', '/activity/', '/activity/?view=all&page=2', '/activity/?view=security', '/forte/activity/?view=security', '/api/forte_activity_page?view=security',
  '/compose/thread', '/profiles/alice', '/profiles/alice?posts_page=2', '/search/', '/tags/bug/extra', '/TAGS/bug', '/tags/bug_fix'
];
vm.runInThisContext(source);
const policy = Object.fromEntries(paths.map((path) => [
  path,
  supportsOfflineNavigation(new URL(path, 'https://forum.test'))
]));
process.stdout.write(JSON.stringify(policy));
NODE;

        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker policy helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testOfflineNavigationPolicyAdmitsOnlySupportedReadRoutes(): void
    {
        $policy = $this->navigationPolicy();

        foreach (['/', '/threads', '/threads/?view=liked&sort=top', '/threads/root-001', '/tags', '/tags/', '/tags/general', '/tags/bug-fix', '/tags/BUG-Fix/', '/tags/Bad'] as $path) {
            assertSame(true, $policy[$path]);
        }
        foreach (['/recent/', '/recent/?page=2', '/activity/', '/activity/?view=all&page=2', '/activity/?view=security', '/forte/activity/?view=security', '/api/forte_activity_page?view=security', '/compose/thread', '/profiles/alice', '/profiles/alice?posts_page=2', '/search/', '/tags/bug/extra', '/TAGS/bug', '/tags/bug_fix'] as $path) {
            assertSame(false, $policy[$path]);
        }
    }

    public function testUncachedActivityPositionGetsTheNotOnDevicePageNotTheReaderShell(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
global.self = { location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' }, addEventListener() {} };
let cacheLookups = 0;
// Only the not-on-device page may answer (instant_taps); the reader shell or another page must not.
global.caches = { open: async () => ({ match: async (key) => {
  if (String(key.url || key).includes('/offline/missing/')) return new Response('Not on this device yet');
  cacheLookups++; return new Response('Wrong first page');
} }) };
global.fetch = async () => { throw new Error('offline'); };
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  for (const path of ['/activity/?view=all&page=2', '/recent/', '/recent/?page=2']) {
  const request = new Request('https://forum.test' + path);
  if (cacheableRequest(request)) throw new Error('A later page was cacheable');
  const response = await networkFirstNavigation({ request, waitUntil() {} });
  if ((await response.text()) !== 'Not on this device yet') throw new Error('Wrong fallback supplied');
  // Recent reads the kept reader shell to learn its flag (offline_public_navigation, OfflineRecentTest); this shell has none.
  if (cacheLookups !== (path.startsWith('/recent') ? 1 : 0)) throw new Error('An unrelated shell was read');
  cacheLookups = 0;
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
NODE;
        $output = [];
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/service_worker.js') . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
    }

    /** While the site updates, the installed app shows what it keeps (the reader) instead of the wait page. */
    public function testAWaitAnswerFallsBackLikeOfflineAndOtherErrorsDoNot(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
global.self = { location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' }, navigator: { onLine: true }, addEventListener() {} };
global.caches = {
  has: async () => false,
  open: async () => ({ match: async (key) => String(key.url || key).includes('/offline/reader/') ? new Response('Reader') : undefined }),
};
let marked = true;
global.fetch = async () => new Response('Wait page', { status: 503, headers: marked ? { 'X-V3-Wait': '1' } : {} });
vm.runInThisContext(fs.readFileSync(process.argv[1], 'utf8'));
(async () => {
  const answer = async (path) => (await networkFirstNavigation({ request: new Request('https://forum.test' + path), waitUntil() {} })).text();
  const results = { reader: await answer('/threads'), noFallback: await answer('/profiles/alice') };
  marked = false;
  results.unmarked = await answer('/threads');
  process.stdout.write(JSON.stringify(results));
})().catch(error => { console.error(error); process.exitCode = 1; });
NODE;
        $output = [];
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/service_worker.js') . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
        assertSame(['reader' => 'Reader', 'noFallback' => 'Wait page', 'unmarked' => 'Wait page'], json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testRefreshMessageReportsSuccessAndFailureToRequester(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const runtime = JSON.parse(process.argv[2]);
async function refreshResult(fail) {
  const listeners = {};
  const port = { messages: [], postMessage(message) { this.messages.push(message); } };
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
    self: {
      __forumBrowserRuntime: runtime,
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() { return Promise.resolve({ put() { return Promise.resolve(); }, match() { return Promise.resolve(undefined); }, keys() { return Promise.resolve([]); } }); },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      if (fail) throw new Error('Network unavailable');
      const pathname = new URL(request.url).pathname;
      const html = pathname === '/offline/reader/'
        ? '<section data-offline-reader data-runtime-url="/assets/sql-wasm.wasm"><script src="/assets/offline_reader.js"></script></section>'
        : pathname === '/offline/' ? '<script src="/assets/offline_health.js"></script>' : 'asset';
      return new Response(html, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  let completion;
  listeners.message({ data: { type: 'refresh-offline-reader' }, ports: [port], waitUntil(promise) { completion = promise; } });
  try { await completion; } catch (error) {}
  return port.messages[0];
}
Promise.all([refreshResult(false), refreshResult(true)]).then((results) => process.stdout.write(JSON.stringify(results)));
NODE;
        foreach (ProfileRegressionContract::all() as $contract) {
            $command = sprintf(
                'node -e %s %s %s',
                escapeshellarg($script),
                escapeshellarg(__DIR__ . '/../public/service_worker.js'),
                escapeshellarg(json_encode($contract['runtime'], JSON_THROW_ON_ERROR)),
            );
            $output = [];
            exec($command . ' 2>&1', $output, $exitCode);
            if ($exitCode !== 0) {
                throw new RuntimeException('Worker refresh-message contract failed: ' . implode("\n", $output));
            }
            $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

            assertSame('offline-reader-refreshed', $result[0]['type']);
            assertSame('ready', $result[0]['status']);
            assertSame($contract['runtime']['offlineCacheName'], $result[0]['cacheName']);
            assertSame('offline-reader-refreshed', $result[1]['type']);
            assertSame('error', $result[1]['status']);
            assertSame('Network unavailable', $result[1]['errorMessage']);
        }
    }

    /** owa_refresh_once: one reader refresh at a time, files kept as they arrive, progress reported. */
    private function refreshOnceScenario(): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const stores = new Map();
const store = (name) => {
  if (!stores.has(name)) stores.set(name, new Map());
  const entries = stores.get(name);
  return {
    match: async (key) => { const found = entries.get(typeof key === 'string' ? key : key.url); return found ? found.clone() : undefined; },
    put: async (key, response) => { entries.set(typeof key === 'string' ? key : key.url, response); },
    delete: async (key) => entries.delete(typeof key === 'string' ? key : key.url),
    keys: async () => [...entries.keys()].map((url) => ({ url })),
  };
};
const listeners = {};
const fetches = {};
let failing = '';
const context = {
  URL, Request, Response, Promise, TextEncoder, setTimeout, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
  self: {
    location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
    navigator: { onLine: true },
    addEventListener(type, listener) { listeners[type] = listener; },
    skipWaiting() { return Promise.resolve(); },
    clients: { claim() { return Promise.resolve(); } }
  },
  caches: { open: async (name) => store(name), has: async (name) => stores.has(name), keys: async () => [...stores.keys()], delete: async (name) => stores.delete(name) },
  fetch: async function (request) {
    const pathname = new URL(request.url).pathname;
    fetches[pathname] = (fetches[pathname] || 0) + 1;
    await new Promise((done) => setTimeout(done, 20));
    if (pathname === failing) return new Response('gone', { status: 500 });
    const html = pathname === '/offline/reader/'
      ? '<section data-offline-reader><script src="/assets/a.0123456789ab.js"></script><link rel="stylesheet" href="/assets/b.0123456789ab.css"><script src="/assets/c.0123456789ab.js"></script></section>'
      : 'asset ' + pathname;
    return new Response(html, { status: 200 });
  }
};
vm.runInNewContext(source, context);
const ask = (data) => new Promise((resolve) => {
  const port = { postMessage(message) { resolve(message); } };
  let pending = null;
  listeners.message({ data, ports: [port], waitUntil(promise) { pending = promise; } });
  if (pending) pending.catch(() => {});
});
const saved = () => [...(stores.get('zenmemes-offline-reader-v16') || new Map()).keys()].map((url) => new URL(url).pathname).filter((path) => path.startsWith('/assets/')).sort();
(async () => {
  const out = {};
  // Two page loads ask at once: one refresh, each file fetched once, both answered.
  const first = ask({ type: 'refresh-offline-reader' });
  const second = ask({ type: 'refresh-offline-reader' });
  // After the six offline pages (20 ms each), while the files download.
  await new Promise((done) => setTimeout(done, 150));
  out.during = await ask({ type: 'reader-refresh-status' });
  out.answers = (await Promise.all([first, second])).map((message) => message.status);
  out.after = await ask({ type: 'reader-refresh-status' });
  out.fetchesA = fetches['/assets/a.0123456789ab.js'];
  // A required file fails: the files saved before it stay; the next refresh skips them.
  stores.clear();
  for (const key of Object.keys(fetches)) delete fetches[key];
  failing = '/assets/c.0123456789ab.js';
  out.failed = (await ask({ type: 'refresh-offline-reader', force: true })).status;
  out.keptAfterFailure = saved();
  out.shellAfterFailure = stores.has('zenmemes-offline-reader-v16') && stores.get('zenmemes-offline-reader-v16').has('https://forum.test/offline/reader/');
  failing = '';
  for (const key of Object.keys(fetches)) delete fetches[key];
  out.retried = (await ask({ type: 'refresh-offline-reader', force: true })).status;
  out.fetchesAfterRetry = { a: fetches['/assets/a.0123456789ab.js'], b: fetches['/assets/b.0123456789ab.css'], c: fetches['/assets/c.0123456789ab.js'] };
  out.savedAfterRetry = saved();
  process.stdout.write(JSON.stringify(out));
})().catch((error) => { console.log(String(error && error.stack)); process.exit(1); });
NODE;
        exec(sprintf('node -e %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/service_worker.js')) . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Refresh-once scenario failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testConcurrentRefreshRequestsShareOneRefreshAndReportProgress(): void
    {
        $result = $this->refreshOnceScenario();

        assertSame(['ready', 'ready'], $result['answers']);
        assertSame(1, $result['fetchesA'], 'Two requests downloaded the same file twice.');
        assertTrue($result['during']['running'], 'No refresh reported while one ran.');
        assertTrue($result['during']['total'] > 0, 'Progress has no total.');
        assertSame(false, $result['after']['running']);
    }

    public function testAnInterruptedRefreshKeepsWhatArrivedAndResumes(): void
    {
        $result = $this->refreshOnceScenario();

        assertSame('error', $result['failed']);
        assertTrue(in_array('/assets/a.0123456789ab.js', $result['keptAfterFailure'], true) || in_array('/assets/b.0123456789ab.css', $result['keptAfterFailure'], true), 'Nothing kept from a failed refresh.');
        assertSame(false, $result['shellAfterFailure'], 'The shell was saved without its scripts.');
        assertSame('ready', $result['retried']);
        $saved = array_flip($result['keptAfterFailure']);
        foreach (['a' => '/assets/a.0123456789ab.js', 'b' => '/assets/b.0123456789ab.css'] as $name => $path) {
            assertSame(isset($saved[$path]) ? 0 : 1, (int) ($result['fetchesAfterRetry'][$name] ?? 0), "$path fetched again although saved.");
        }
        assertSame(1, $result['fetchesAfterRetry']['c']);
        assertSame(['/assets/a.0123456789ab.js', '/assets/b.0123456789ab.css', '/assets/c.0123456789ab.js'], $result['savedAfterRetry']);
    }

    /** snapshot_retry: a save without a snapshot isn't complete, its failure is named, and it is retried. */
    public function testAFailedSnapshotIsRetriedAndItsFailureNamed(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const stores = new Map();
const store = (name) => {
  if (!stores.has(name)) stores.set(name, new Map());
  const entries = stores.get(name);
  return {
    match: async (key) => { const found = entries.get(typeof key === 'string' ? key : key.url); return found ? found.clone() : undefined; },
    put: async (key, response) => { entries.set(typeof key === 'string' ? key : key.url, response); },
    delete: async (key) => entries.delete(typeof key === 'string' ? key : key.url),
    keys: async () => [...entries.keys()].map((url) => ({ url })),
  };
};
const listeners = {};
let snapshotStatus = 500;
let snapshotFetches = 0;
const context = {
  URL, Request, Response, Promise, TextEncoder, setTimeout, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
  self: {
    location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
    navigator: { onLine: true },
    addEventListener(type, listener) { listeners[type] = listener; },
    skipWaiting() { return Promise.resolve(); },
    clients: { claim() { return Promise.resolve(); } }
  },
  caches: { open: async (name) => store(name), has: async (name) => stores.has(name), keys: async () => [...stores.keys()], delete: async (name) => stores.delete(name) },
  fetch: async function (request) {
    const pathname = new URL(request.url).pathname;
    if (pathname === '/offline/snapshot.sqlite3') { snapshotFetches++; return new Response(snapshotStatus === 200 ? 'SQLite format 3' : 'busy', { status: snapshotStatus }); }
    return new Response(pathname === '/offline/reader/' ? '<section data-offline-reader></section>' : 'page', { status: 200 });
  }
};
vm.runInNewContext(source, context);
const ask = (data) => new Promise((resolve) => {
  listeners.message({ data, ports: [{ postMessage: resolve }], waitUntil(promise) { promise.catch(() => {}); } });
});
const reader = () => stores.get('zenmemes-offline-reader-v16') || new Map();
const text = async (key) => { const hit = reader().get('https://forum.test' + key); return hit ? hit.clone().text() : null; };
(async () => {
  const out = {};
  out.first = (await ask({ type: 'refresh-offline-reader' })).status;
  out.revisionAfterFailure = await text('/__offline_reader_revision__');
  out.errorAfterFailure = await text('/__offline_snapshot_error__');
  snapshotFetches = 0;
  snapshotStatus = 200;
  out.second = (await ask({ type: 'refresh-offline-reader' })).status;
  out.retriedSnapshot = snapshotFetches;
  out.revisionAfterSuccess = await text('/__offline_reader_revision__');
  out.errorAfterSuccess = await text('/__offline_snapshot_error__');
  out.snapshot = await text('/offline/snapshot.sqlite3');
  snapshotFetches = 0;
  out.third = (await ask({ type: 'refresh-offline-reader' })).status;
  out.thirdSnapshotFetches = snapshotFetches;
  process.stdout.write(JSON.stringify(out));
})().catch((error) => { console.log(String(error && error.stack)); process.exit(1); });
NODE;
        exec(sprintf('node -e %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/service_worker.js')) . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Snapshot retry scenario failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('ready', $result['first'], 'The shell and files are still saved.');
        assertSame(null, $result['revisionAfterFailure'], 'A save without a snapshot was marked complete.');
        assertTrue(is_string($result['errorAfterFailure']) && str_contains($result['errorAfterFailure'], 'HTTP 500'), 'The failure is not named: ' . var_export($result['errorAfterFailure'], true));
        assertSame('ready', $result['second'], 'The next ordinary request did not try again.');
        assertSame(1, $result['retriedSnapshot']);
        assertTrue(is_string($result['revisionAfterSuccess']), 'A complete save stores the revision.');
        assertSame(null, $result['errorAfterSuccess'], 'The old failure stayed after a success.');
        assertSame('SQLite format 3', $result['snapshot']);
        assertSame('unchanged', $result['third']);
        assertSame(0, $result['thirdSnapshotFetches']);
    }

    public function testMissingSnapshotDoesNotBlockReaderShellAndAssetCaching(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
async function refreshWithMissingSnapshot() {
  const listeners = {};
  const stored = [];
  const port = { messages: [], postMessage(message) { this.messages.push(message); } };
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
    self: {
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() { return Promise.resolve({ put(request) { stored.push(new URL(request.url || request).pathname); return Promise.resolve(); }, match() { return Promise.resolve(undefined); }, keys() { return Promise.resolve([]); } }); },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      const pathname = new URL(request.url).pathname;
      if (pathname === '/offline/snapshot.sqlite3') return new Response('missing', { status: 404 });
      const html = pathname === '/offline/reader/'
        ? '<section data-offline-reader><script src="/assets/offline_reader.js"></script></section>'
        : pathname === '/offline/' ? '<script src="/assets/offline_health.js"></script>' : 'asset';
      return new Response(html, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  let completion;
  listeners.message({ data: { type: 'refresh-offline-reader' }, ports: [port], waitUntil(promise) { completion = promise; } });
  await completion;
  return { result: port.messages[0], stored };
}
refreshWithMissingSnapshot().then((outcome) => process.stdout.write(JSON.stringify(outcome)));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker missing-snapshot contract failed: ' . implode("\n", $output));
        }
        $outcome = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('ready', $outcome['result']['status']);
        assertTrue(in_array('/offline/reader/', $outcome['stored'], true), 'Reader shell should be cached.');
        assertTrue(in_array('/assets/offline_reader.js', $outcome['stored'], true), 'Reader assets should be cached.');
        assertTrue(in_array('/compose/thread', $outcome['stored'], true), 'The New post page should be cached for offline use.');
        assertTrue(in_array('/compose/reply', $outcome['stored'], true), 'The reply page should be cached for offline use.');
        assertTrue(!in_array('/offline/snapshot.sqlite3', $outcome['stored'], true), 'A missing snapshot must not be cached.');
    }

    /** private_site_offline: a refresh on a private site, signed in ('member') or not ('signed-out'). */
    private function privateSiteRefresh(string $site): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const site = process.argv[2];
async function refresh() {
  const listeners = {};
  const stored = [];
  const port = { messages: [], postMessage(message) { this.messages.push(message); } };
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
    self: {
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() { return Promise.resolve({ put(request) { stored.push(new URL(request.url || request).pathname); return Promise.resolve(); }, match() { return Promise.resolve(undefined); }, keys() { return Promise.resolve([]); } }); },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      const pathname = new URL(request.url).pathname;
      if (site === 'signed-out' || request.credentials === 'omit') return new Response('sign in', { status: 401 });
      if (pathname === '/offline/update.sqlite3') return new Response('none', { status: 404 });
      const body = pathname === '/offline/reader/' ? '<script src="/assets/offline_reader.js"></script>' : pathname === '/offline/snapshot.sqlite3' ? 'SQLite format 3' : 'page';
      return new Response(body, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  let completion;
  listeners.message({ data: { type: 'refresh-offline-reader', force: true }, ports: [port], waitUntil(promise) { completion = promise; } });
  await completion.catch(() => {});
  return { result: port.messages[0], stored };
}
refresh().then((outcome) => process.stdout.write(JSON.stringify(outcome)));
NODE;
        exec(sprintf('node -e %s %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/service_worker.js'), escapeshellarg($site)) . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker private-site refresh contract failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testPrivateSiteRefreshSavesTheMembersSnapshot(): void
    {
        $outcome = $this->privateSiteRefresh('member');

        assertSame('ready', $outcome['result']['status']);
        foreach (['/offline/reader/', '/offline/', '/compose/reply', '/assets/offline_reader.js', '/offline/snapshot.sqlite3'] as $path) {
            assertTrue(in_array($path, $outcome['stored'], true), $path . ' should be saved for a member.');
        }
    }

    public function testPrivateSiteRefreshWithoutASessionKeepsTheSavedCopy(): void
    {
        // An expired session: report the refusal, and write nothing over the last saved copy.
        $outcome = $this->privateSiteRefresh('signed-out');

        assertSame('error', $outcome['result']['status']);
        assertStringContains('HTTP 401', $outcome['result']['errorMessage']);
        assertSame([], $outcome['stored']);
    }

    public function testReaderRevisionFollowsEmbeddedSnapshotRevisionAndIsStoredByRefresh(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const { webcrypto } = require('crypto');
const source = fs.readFileSync(process.argv[1], 'utf8');
async function run() {
  const state = { snapshotRevision: 'a1' };
  const store = new Map();
  const listeners = {};
  const port = { messages: [], postMessage(message) { this.messages.push(message); } };
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: webcrypto, console: { info() {}, error() {} },
    self: {
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() {
        return Promise.resolve({
          put(key, response) { store.set(key, response); return Promise.resolve(); },
          match(key) { const hit = store.get(key); return Promise.resolve(hit ? hit.clone() : undefined); },
          keys() { return Promise.resolve([...store.keys()].map((url) => ({ url }))); }
        });
      },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      const pathname = new URL(request.url).pathname;
      // A saved snapshot: without one a refresh isn't complete (snapshot_retry), which these tests don't cover.
      if (pathname === '/offline/snapshot.sqlite3') return new Response('SQLite format 3', { status: 200 });
      const html = pathname === '/offline/reader/'
        ? `<section data-offline-reader data-snapshot-revision="${state.snapshotRevision}"><script src="/assets/offline_reader.js"></script></section>`
        : pathname === '/offline/' ? `<section data-snapshot-revision="${state.snapshotRevision}"></section>`
        : pathname === '/tools/outbox/' ? '<section></section>' : 'asset';
      return new Response(html, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  const a = await context.currentRevision();
  const aAgain = await context.currentRevision();
  state.snapshotRevision = 'b2';
  const b = await context.currentRevision();
  let completion;
  listeners.message({ data: { type: 'refresh-offline-reader' }, ports: [port], waitUntil(promise) { completion = promise; } });
  await completion;
  const stored = await context.storedRevision();
  return { a, aAgain, b, stored, status: port.messages[0].status };
}
run().then((outcome) => process.stdout.write(JSON.stringify(outcome)));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker revision contract failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertTrue(preg_match('/^[a-f0-9]{64}$/', (string) $result['a']) === 1, 'Revision should be a SHA-256 hex digest.');
        assertSame($result['a'], $result['aAgain']);
        assertTrue($result['a'] !== $result['b'], 'A changed embedded snapshot revision should change the reader revision.');
        assertSame($result['b'], $result['stored']);
        assertSame('ready', $result['status']);
    }

    public function testUnchangedRevisionSkipsRefreshAndFailedRefreshKeepsPreviousRevision(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const { webcrypto } = require('crypto');
const source = fs.readFileSync(process.argv[1], 'utf8');
async function run() {
  const state = { snapshotRevision: 'a1', failAssets: false };
  const fetched = [];
  const store = new Map();
  const listeners = {};
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: webcrypto, console: { info() {}, error() {} },
    self: {
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() {
        return Promise.resolve({
          put(key, response) { store.set(key, response); return Promise.resolve(); },
          match(key) { const hit = store.get(key); return Promise.resolve(hit ? hit.clone() : undefined); },
          keys() { return Promise.resolve([...store.keys()].map((url) => ({ url }))); }
        });
      },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      const pathname = new URL(request.url).pathname;
      fetched.push(pathname);
      if (pathname === '/offline/snapshot.sqlite3') return new Response('SQLite format 3', { status: 200 }); // saved snapshot (snapshot_retry)
      if (pathname.startsWith('/assets/') && state.failAssets) return new Response('boom', { status: 500 });
      const html = pathname === '/offline/reader/'
        ? `<section data-offline-reader data-snapshot-revision="${state.snapshotRevision}"><script src="/assets/offline_reader.js"></script></section>`
        : pathname === '/offline/' ? `<section data-snapshot-revision="${state.snapshotRevision}"></section>`
        : pathname === '/tools/outbox/' ? '<section></section>' : 'asset';
      return new Response(html, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  async function message() {
    const port = { messages: [], postMessage(message) { this.messages.push(message); } };
    fetched.length = 0;
    let completion;
    listeners.message({ data: { type: 'refresh-offline-reader' }, ports: [port], waitUntil(promise) { completion = promise; } });
    try { await completion; } catch (error) {}
    return {
      status: port.messages[0].status,
      assetFetches: fetched.filter((path) => path.startsWith('/assets/')).length,
      snapshotFetches: fetched.filter((path) => path === '/offline/snapshot.sqlite3').length
    };
  }
  const first = await message();
  const revisionAfterFirst = await context.storedRevision();
  const second = await message();
  state.snapshotRevision = 'b2';
  state.failAssets = true;
  const third = await message();
  const revisionAfterFailure = await context.storedRevision();
  const cachedAssetAfterFailure = store.has('https://forum.test/assets/offline_reader.js');
  state.failAssets = false;
  const fourth = await message();
  return { first, second, third, fourth, revisionAfterFirst, revisionAfterFailure, cachedAssetAfterFailure, revisionAfterRecovery: await context.storedRevision() };
}
run().then((outcome) => process.stdout.write(JSON.stringify(outcome)));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker gating contract failed: ' . implode("\n", $output));
        }
        $outcome = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('ready', $outcome['first']['status']);
        assertSame('unchanged', $outcome['second']['status']);
        assertSame(0, $outcome['second']['assetFetches']);
        assertSame(0, $outcome['second']['snapshotFetches']);
        assertSame('error', $outcome['third']['status']);
        assertSame($outcome['revisionAfterFirst'], $outcome['revisionAfterFailure']);
        assertTrue($outcome['cachedAssetAfterFailure'], 'A failed refresh should keep previously cached assets.');
        assertSame('ready', $outcome['fourth']['status']);
        assertTrue($outcome['revisionAfterRecovery'] !== $outcome['revisionAfterFirst'], 'A successful refresh should store the new revision.');
    }

    public function testForcedRefreshRefetchesEvenWhenRevisionMatches(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const { webcrypto } = require('crypto');
const source = fs.readFileSync(process.argv[1], 'utf8');
async function run() {
  const fetched = [];
  const store = new Map();
  const listeners = {};
  const context = {
    URL, Request, Response, Promise, TextEncoder, crypto: webcrypto, console: { info() {}, error() {} },
    self: {
      location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
      navigator: { onLine: true },
      addEventListener(type, listener) { listeners[type] = listener; },
      skipWaiting() { return Promise.resolve(); },
      clients: { claim() { return Promise.resolve(); } }
    },
    caches: {
      open() {
        return Promise.resolve({
          put(key, response) { store.set(key, response); return Promise.resolve(); },
          match(key) { const hit = store.get(key); return Promise.resolve(hit ? hit.clone() : undefined); },
          keys() { return Promise.resolve([...store.keys()].map((url) => ({ url }))); }
        });
      },
      keys() { return Promise.resolve([]); }, delete() { return Promise.resolve(true); }
    },
    fetch: async function (request) {
      const pathname = new URL(request.url).pathname;
      fetched.push(pathname);
      if (pathname === '/offline/snapshot.sqlite3') return new Response('SQLite format 3', { status: 200 }); // saved snapshot (snapshot_retry)
      const html = pathname === '/offline/reader/'
        ? '<section data-offline-reader data-snapshot-revision="a1"><script src="/assets/offline_reader.js"></script></section>'
        : pathname === '/offline/' ? '<section data-snapshot-revision="a1"></section>'
        : pathname === '/tools/outbox/' ? '<section></section>' : 'asset';
      return new Response(html, { status: 200 });
    }
  };
  vm.runInNewContext(source, context);
  async function message(data) {
    const port = { messages: [], postMessage(message) { this.messages.push(message); } };
    fetched.length = 0;
    let completion;
    listeners.message({ data, ports: [port], waitUntil(promise) { completion = promise; } });
    try { await completion; } catch (error) {}
    const count = (path) => fetched.filter((fetchedPath) => fetchedPath === path).length;
    return {
      status: port.messages[0].status,
      assetFetches: fetched.filter((path) => path.startsWith('/assets/')).length,
      shellFetches: [count('/offline/reader/'), count('/offline/'), count('/tools/outbox/')]
    };
  }
  await message({ type: 'refresh-offline-reader' });
  const unchanged = await message({ type: 'refresh-offline-reader' });
  const forced = await message({ type: 'refresh-offline-reader', force: true });
  return { unchanged, forced };
}
run().then((outcome) => process.stdout.write(JSON.stringify(outcome)));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker force-refresh contract failed: ' . implode("\n", $output));
        }
        $outcome = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('unchanged', $outcome['unchanged']['status']);
        assertSame('ready', $outcome['forced']['status']);
        assertTrue($outcome['forced']['assetFetches'] > 0, 'A forced refresh should refetch assets even when the revision matches.');
        assertSame([1, 1, 1], $outcome['forced']['shellFetches'], 'A full refresh should fetch each shell page once.');
    }

    public function testOutboxNavigationFallsBackToItsDedicatedCachedShell(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const listeners = {};
global.self = {
  location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
  navigator: { onLine: false },
  addEventListener(type, listener) { listeners[type] = listener; }
};
global.caches = { open: async () => ({ match: async (url) => url.endsWith('/tools/outbox/') ? { shell: 'outbox' } : null }) };
global.fetch = async () => { throw new Error('Offline'); };
vm.runInThisContext(source);
let responsePromise;
listeners.fetch({
  request: { mode: 'navigate', method: 'GET', url: 'https://forum.test/tools/outbox/' },
  waitUntil() {},
  respondWith(promise) { responsePromise = promise; }
});
responsePromise.then((response) => process.stdout.write(JSON.stringify(response)));
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Outbox worker fallback failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame('outbox', $result['shell']);
    }

    /** private_site_offline: sign-out removes the site's offline caches on a private site, and kept page copies everywhere. */
    private function dropOnSignOut(bool $privateSite): array
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
const privateSite = process.argv[2] === '1';
let names = ['zenmemes-offline-reader-v16', 'zenmemes-offline-reader-nav-copy', 'someone-elses-cache'];
const window = {
  forumBrowserRuntime: { offlineDiagnosticKey: 'zenmemes-offline-registration-error', offlineCachePrefix: 'zenmemes-offline-reader-' },
  caches: { keys: async () => names, delete: async (name) => { names = names.filter((n) => n !== name); return true; } },
  addEventListener() {}, localStorage: { setItem() {}, removeItem() {} }, location: { href: 'https://forum.test/', origin: 'https://forum.test' }
};
const document = { documentElement: { getAttribute: (name) => name === 'data-approved-members-only' ? (privateSite ? '1' : '0') : null } };
const navigator = { serviceWorker: { addEventListener() {} }, onLine: true };
vm.runInNewContext(fs.readFileSync(process.argv[1], 'utf8'), { window, document, navigator, console, Promise });
window.forumDropPrivateOfflineCopies().then((dropped) => process.stdout.write(JSON.stringify({ dropped, left: names })));
NODE;
        exec(sprintf('node -e %s %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/assets/pwa_registration.js'), $privateSite ? '1' : '0') . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Sign-out cache contract failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testSignOutOnAPrivateSiteRemovesTheSavedCopies(): void
    {
        $outcome = $this->dropOnSignOut(true);

        assertSame(['someone-elses-cache'], $outcome['left']);
        $signing = (string) file_get_contents(__DIR__ . '/../public/assets/browser_signing.js');
        $start = strpos($signing, 'async function clearAuthenticatedIdentity()');
        assertStringContains('forumDropPrivateOfflineCopies', substr($signing, $start, 900));
    }

    public function testSignOutOnAPublicSiteKeepsThePublicCopyButNotKeptPages(): void
    {
        // owa_never_blank: the installed app keeps private pages (Messages, Unread), so their
        // copies leave with the session even on a public site; the public reader copy stays.
        $outcome = $this->dropOnSignOut(false);

        assertSame(['zenmemes-offline-reader-nav-copy'], $outcome['dropped']);
        assertSame(['zenmemes-offline-reader-v16', 'someone-elses-cache'], $outcome['left']);
    }

    public function testNotificationTapOpensItsPageInTheOpenWindowOrANewOne(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
const listeners = {};
const log = [];
let windows = [];
const self = {
  location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
  navigator: { onLine: true },
  addEventListener(type, listener) { listeners[type] = listener; },
  clients: { matchAll: async () => windows, openWindow: async (url) => { log.push(['open', url]); return null; } }
};
vm.runInNewContext(fs.readFileSync(process.argv[1], 'utf8'), { self, URL, Response, caches: {}, fetch, console });
const win = (url, navigate) => {
  const client = { url, focus: async () => { log.push(['focus', client.url]); return client; }, postMessage: (message) => log.push(['message', message.type, message.url]) };
  if (navigate === 'works') client.navigate = async (to) => { log.push(['navigate', to]); return { url: to }; };
  if (navigate === 'fails') client.navigate = async () => { throw new TypeError('not controlled'); };
  return client;
};
const tap = (url) => new Promise((done) => listeners.notificationclick({ notification: { data: { url }, close() {} }, waitUntil: (promise) => promise.then(done) }));
const reply = '/threads/root-1#post-reply-2';
(async () => {
  const results = {};
  windows = [];
  await tap(reply); results.closed = log.splice(0);
  windows = [win('https://forum.test/tags/', 'works')];
  await tap(reply); results.navigates = log.splice(0);
  windows = [win('https://forum.test/tags/', 'fails')];
  await tap('/messages/conversation/alice'); results.asksThePage = log.splice(0);
  windows = [win('https://forum.test/tags/')];
  await tap('/unread/'); results.noNavigate = log.splice(0);
  windows = [win('https://forum.test/', 'works'), win('https://forum.test/unread/', 'works')];
  await tap('/unread/'); results.alreadyThere = log.splice(0);
  windows = [win('https://other.test/', 'works')];
  await tap('https://evil.test/x'); results.otherOrigin = log.splice(0);
  self.navigator.onLine = false;
  windows = [];
  await tap('/messages/conversation/alice'); await tap('/unread/'); await tap(reply); results.offline = log.splice(0);
  process.stdout.write(JSON.stringify(results));
})().catch((error) => { console.error(error); process.exitCode = 1; });
NODE;
        $output = [];
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/service_worker.js') . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
        $r = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertSame([['open', 'https://forum.test/threads/root-1#post-reply-2']], $r['closed']);
        assertSame([['focus', 'https://forum.test/tags/'], ['navigate', 'https://forum.test/threads/root-1#post-reply-2']], $r['navigates']);
        assertSame([['focus', 'https://forum.test/tags/'], ['message', 'open-url', '/messages/conversation/alice']], $r['asksThePage']);
        assertSame([['focus', 'https://forum.test/tags/'], ['message', 'open-url', '/unread/']], $r['noNavigate']);
        assertSame([['focus', 'https://forum.test/unread/']], $r['alreadyThere'], 'a window already on the page is only focused');
        assertSame([['open', 'https://forum.test/']], $r['otherOrigin'], 'another site is never opened, and its windows are not used');
        assertSame([['open', 'https://forum.test/'], ['open', 'https://forum.test/'], ['open', 'https://forum.test/threads/root-1#post-reply-2']], $r['offline'],
            'offline, pages with no offline copy open the home page; a thread still opens');
    }

    public function testPageFollowsOnlySameSiteOpenUrlMessages(): void
    {
        $script = <<<'NODE'
const fs = require('fs'), vm = require('vm');
let listener = null;
const assigned = [];
const window = {
  forumBrowserRuntime: { offlineDiagnosticKey: 'diag' },
  location: { origin: 'https://forum.test', href: 'https://forum.test/tags/', assign: (url) => assigned.push(url) },
  addEventListener() {}, localStorage: { setItem() {}, removeItem() {} }
};
const navigator = { serviceWorker: { addEventListener(type, fn) { if (type === 'message') listener = fn; }, startMessages() {} } };
vm.runInNewContext(fs.readFileSync(process.argv[1], 'utf8'), { window, navigator, URL, console });
for (const data of [{ type: 'open-url', url: '/threads/t#post-p' }, { type: 'open-url', url: '//evil.test/x' }, { type: 'open-url', url: 'https://evil.test/' },
  { type: 'open-url', url: '/tags/' }, { type: 'other', url: '/unread/' }, null]) listener({ data });
process.stdout.write(JSON.stringify(assigned));
NODE;
        $output = [];
        exec('node -e ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/../public/assets/pwa_registration.js') . ' 2>&1', $output, $code);
        assertSame(0, $code, implode("\n", $output));
        assertSame(['https://forum.test/threads/t#post-p'], json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testActivationRefreshesOnlyTheActiveProfileCacheFamily(): void
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const runtime = JSON.parse(process.argv[2]);
const cacheNames = JSON.parse(process.argv[3]);
const listeners = {};
const deleted = [];
const context = {
  URL, Promise, console: { info() {}, error() {} },
  self: {
    __forumBrowserRuntime: runtime,
    location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
    navigator: { onLine: true },
    addEventListener(type, listener) { listeners[type] = listener; },
    clients: { claim() { return Promise.resolve(); } }
  },
  caches: {
    keys() { return Promise.resolve(cacheNames); },
    delete(name) { deleted.push(name); return Promise.resolve(true); }
  }
};
vm.runInNewContext(source, context);
let completion;
listeners.activate({ waitUntil(promise) { completion = promise; } });
completion.then(() => process.stdout.write(JSON.stringify(deleted)));
NODE;
        $contracts = ProfileRegressionContract::all();
        foreach ($contracts as $contract) {
            $runtime = $contract['runtime'];
            $cacheNames = [$runtime['offlineCachePrefix'] . 'v13', $runtime['offlineCacheName']];
            foreach ($contracts as $foreignContract) {
                if ($foreignContract['runtime']['offlineCacheName'] !== $runtime['offlineCacheName']) {
                    $cacheNames[] = $foreignContract['runtime']['offlineCacheName'];
                }
            }
            $command = sprintf(
                'node -e %s %s %s %s',
                escapeshellarg($script),
                escapeshellarg(__DIR__ . '/../public/service_worker.js'),
                escapeshellarg(json_encode($runtime, JSON_THROW_ON_ERROR)),
                escapeshellarg(json_encode($cacheNames, JSON_THROW_ON_ERROR)),
            );
            $output = [];
            exec($command . ' 2>&1', $output, $exitCode);
            if ($exitCode !== 0) {
                throw new RuntimeException('Worker cache-isolation contract failed: ' . implode("\n", $output));
            }

            assertSame([$runtime['offlineCachePrefix'] . 'v13'], json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR));
        }
    }

    /** @return array{fetched: list<string>, stored: list<string>, skipped: bool} */
    /** @param string $site public, member (private site, signed in) or signed-out (private site) */
    private function installWithExistingCaches(array $cacheNames, string $site = 'public', array $missing = []): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const cacheNames = JSON.parse(process.argv[2]);
const site = process.argv[3];
// Paths the server answers 404 (owa_install_fix: the launch images in production).
const missing = JSON.parse(process.argv[4] || '[]');
const listeners = {};
const fetched = [];
const credentials = [];
const stored = [];
let skipped = false;
const context = {
  URL, Request, Response, Promise, TextEncoder, crypto: require('crypto').webcrypto, console: { info() {}, error() {} },
  self: {
    location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' },
    navigator: { onLine: true },
    addEventListener(type, listener) { listeners[type] = listener; },
    skipWaiting() { skipped = true; return Promise.resolve(); },
    clients: { claim() { return Promise.resolve(); } }
  },
  caches: {
    open() { return Promise.resolve({ put(request) { stored.push(new URL(request.url || request).pathname); return Promise.resolve(); }, match() { return Promise.resolve(undefined); } }); },
    keys() { return Promise.resolve(cacheNames); }, delete() { return Promise.resolve(true); }
  },
  fetch: async function (request) {
    const pathname = new URL(request.url).pathname;
    fetched.push(pathname);
    credentials.push(pathname + ' ' + request.credentials);
    // A private site refuses requests without a member's session.
    if (site !== 'public' && (site === 'signed-out' || request.credentials === 'omit')) return new Response('sign in', { status: 401 });
    if (missing.includes(pathname)) return new Response('not found', { status: 404 });
    return new Response(pathname === '/offline/reader/'
      ? '<script src="/assets/offline_reader.js"></script><link rel="stylesheet" href="/assets/site.css"><link rel="apple-touch-startup-image" href="/assets/launch-750x1334.png">'
      : 'asset', { status: 200 });
  }
};
vm.runInNewContext(source, context);
let completion;
listeners.install({ waitUntil(promise) { completion = promise; } });
completion.then(() => process.stdout.write(JSON.stringify({ fetched, stored, skipped, credentials })), (error) => process.stdout.write(JSON.stringify({ fetched, stored, skipped, credentials, failed: error.message })));
NODE;
        $command = sprintf(
            'node -e %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
            escapeshellarg(json_encode($cacheNames, JSON_THROW_ON_ERROR)),
        ) . ' ' . escapeshellarg($site) . ' ' . escapeshellarg(json_encode($missing, JSON_THROW_ON_ERROR));
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Worker install contract failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testFirstInstallCachesOnlyTheReaderShellSoTheWorkerActivatesAtOnce(): void
    {
        // Another site's cache on the same origin does not count as this site's install.
        $outcome = $this->installWithExistingCaches(['someone-elses-cache']);

        assertSame(['/offline/reader/'], $outcome['fetched']);
        assertSame(['/offline/reader/'], $outcome['stored']);
        assertTrue($outcome['skipped'], 'A first install should activate without waiting.');
    }

    public function testPrivateSiteFirstInstallFetchesTheShellWithTheMembersSession(): void
    {
        $outcome = $this->installWithExistingCaches([], 'member');

        assertSame(['/offline/reader/ omit', '/offline/reader/ same-origin'], $outcome['credentials']);
        assertSame(['/offline/reader/'], $outcome['stored']);
        assertTrue($outcome['skipped'], 'A member\'s first install should activate at once.');
    }

    public function testPrivateSiteFirstInstallStillActivatesWhenSignedOut(): void
    {
        // Notifications need the worker even when the reader can't be saved yet.
        $outcome = $this->installWithExistingCaches([], 'signed-out');

        assertTrue(!isset($outcome['failed']), 'A refused shell must not fail the install: ' . ($outcome['failed'] ?? ''));
        assertSame([], $outcome['stored']);
        assertTrue($outcome['skipped'], 'The worker should still activate.');
    }

    public function testPublicSiteFetchesWithoutCookies(): void
    {
        $outcome = $this->installWithExistingCaches(['zenmemes-offline-reader-v15']);

        foreach ($outcome['credentials'] as $line) {
            assertTrue(str_ends_with($line, ' omit'), 'A public site never sends the session: ' . $line);
        }
    }

    public function testUpdateInstallKeepsTheFullRefreshSoTheSnapshotIsNeverLost(): void
    {
        $outcome = $this->installWithExistingCaches(['zenmemes-offline-reader-v15']);

        assertTrue(in_array('/offline/snapshot.sqlite3', $outcome['fetched'], true), 'An update should refetch the snapshot.');
        assertTrue(in_array('/compose/reply', $outcome['stored'], true), 'An update should recache the compose pages.');
        assertTrue(in_array('/assets/offline_reader.js', $outcome['stored'], true), 'An update should recache reader assets.');
        assertTrue($outcome['skipped'], 'An update should activate without waiting.');
    }

    public function testTheKeptCopyCacheAloneIsStillAFirstInstall(): void
    {
        // owa_install_fix: the page writes the kept-copy cache before any worker exists; taking it
        // for an installed reader sent first installs into the full refresh, where one 404 failed them.
        $outcome = $this->installWithExistingCaches(['zenmemes-offline-reader-nav-copy', 'zenmemes-offline-reader-assets']);

        assertSame(['/offline/reader/'], $outcome['fetched']);
        assertTrue($outcome['skipped'], 'A first install should activate at once.');
    }

    public function testAMissingImageDoesNotStopAnUpdate(): void
    {
        // The iPhone launch images answered 404 in production and failed every install.
        $outcome = $this->installWithExistingCaches(['zenmemes-offline-reader-v15'], 'public', ['/assets/launch-750x1334.png']);

        assertTrue(!isset($outcome['failed']), 'A missing image failed the install: ' . ($outcome['failed'] ?? ''));
        assertTrue($outcome['skipped'], 'The update should activate.');
        assertTrue(in_array('/assets/site.css', $outcome['stored'], true), 'The stylesheet is saved.');
        assertTrue(!in_array('/assets/launch-750x1334.png', $outcome['stored'], true), 'The missing image is not saved.');
    }

    public function testAMissingStylesheetStillStopsAnUpdate(): void
    {
        // Only images are optional: a broken reader must fail loudly.
        $outcome = $this->installWithExistingCaches(['zenmemes-offline-reader-v15'], 'public', ['/assets/site.css']);

        assertTrue(isset($outcome['failed']) && str_contains($outcome['failed'], 'site.css'), 'A missing stylesheet should fail the install.');
    }

    public function testFourthProfileFixtureUsesTheSameWorkerMatrix(): void
    {
        ProfileRegressionFixture::withFourthProfile(function (): void {
            $this->testRefreshMessageReportsSuccessAndFailureToRequester();
            $this->testActivationRefreshesOnlyTheActiveProfileCacheFamily();
        });
    }

    public function testComposeNavigationServesTheCachedPageWithTheReplyTargetFromTheAddress(): void
    {
        // Offline, New post and Reply open the real compose pages at their usual addresses.
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
const listeners = {};
const page = (title) => '<title>' + title + '</title><section data-compose-root><input type="hidden" name="thread_id" value=""><input type="hidden" name="parent_id" value=""></section>';
const context = {
  URL, Response, Promise, console: { info() {}, error() {} },
  self: { location: { href: 'https://forum.test/service_worker.js', origin: 'https://forum.test' }, navigator: { onLine: false }, addEventListener(type, listener) { listeners[type] = listener; } },
  caches: { open: async () => ({ match: async (url) => {
    const path = new URL(url).pathname;
    return path === '/compose/thread' ? new Response(page('New Post')) : path === '/compose/reply' ? new Response(page('Reply')) : undefined;
  } }) },
  fetch: async () => { throw new TypeError('Failed to fetch'); },
};
vm.runInNewContext(source, context);
const navigate = (url, method = 'GET') => new Promise((resolve) => listeners.fetch({
  request: { mode: 'navigate', method, url },
  waitUntil() {},
  respondWith(promise) { promise.then((response) => response.text(), (error) => 'ERROR ' + error.message).then(resolve); },
}));
(async () => {
  process.stdout.write(JSON.stringify({
    thread: await navigate('https://forum.test/compose/thread'),
    reply: await navigate('https://forum.test/compose/reply?thread_id=root-001&parent_id=reply-001'),
    escaped: await navigate('https://forum.test/compose/reply?thread_id=a%22%3E%3Cb&parent_id='),
    posted: await navigate('https://forum.test/compose/reply', 'POST'),
  }));
})();
NODE;
        $command = sprintf(
            'node -e %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Compose worker fallback failed: ' . implode("\n", $output));
        }
        $result = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);

        assertStringContains('<title>New Post</title>', $result['thread']);
        assertStringContains('data-compose-root data-offline-copy="1"', $result['thread']);
        assertStringContains('data-compose-root data-offline-copy="1"', $result['reply']);
        assertStringContains('name="thread_id" value="root-001"', $result['reply']);
        assertStringContains('name="parent_id" value="reply-001"', $result['reply']);
        assertStringContains('name="thread_id" value="a&quot;&gt;&lt;b"', $result['escaped']);
        assertStringContains('ERROR', $result['posted']);
    }
}
