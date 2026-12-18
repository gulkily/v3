<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

/** Installed app opens instantly (owa_instant_launch): the worker side, under Node with fake caches. */
final class OwaInstantLaunchWorkerTest
{
    /** The not-on-device page as the reader refresh caches it: the real template inside a page. */
    private function missingPage(): string
    {
        $template = (string) file_get_contents(__DIR__ . '/../templates/pages/offline_missing.php');
        $body = preg_replace('/^<\?php.*?\?>\s*/s', '', $template);
        $path = sys_get_temp_dir() . '/owa_launch_bound_missing_' . getmypid() . '.html';
        file_put_contents($path, "<!doctype html>\n<html><head><title>Not on this device yet · ZenMemes</title></head><body>\n" . $body . "</body></html>\n");

        return $path;
    }

    /** @return array<string, mixed> */
    private function run(string $scenario): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const scenario = JSON.parse(process.argv[2]);
// Most scenarios test the race with a 60 ms limit so its timing is visible; "limitMs": 0 runs
// the shipped no-wait value (owa_never_blank), checked separately.
const limit = scenario.limitMs === undefined ? 60 : scenario.limitMs;
const source = fs.readFileSync(process.argv[1], 'utf8').replace('INSTANT_FALLBACK_MS = 0;', 'INSTANT_FALLBACK_MS = ' + limit + ';');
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
global.caches = {
  open: async (name) => store(name),
  has: async (name) => stores.has(name),
  keys: async () => [...stores.keys()],
  delete: async (name) => stores.delete(name),
};
self.clients = { claim: async () => {} };
// Same-origin network answers are "basic" in a browser; Node's Response says "default".
const page = (body) => Object.defineProperty(new Response(body, { headers: { 'Content-Type': 'text/html', 'Cache-Control': scenario.noStore ? 'no-store' : 'public, no-cache' } }), 'type', { value: 'basic' });
// A body that trickles: headers at networkMs, the last byte trickleMs later (owa_launch_bound).
const trickling = (body) => Object.defineProperty(new Response(new ReadableStream({
  start(controller) {
    controller.enqueue(new TextEncoder().encode(body.slice(0, 3)));
    setTimeout(() => { controller.enqueue(new TextEncoder().encode(body.slice(3))); controller.close(); }, scenario.trickleMs);
  }
}), { headers: { 'Content-Type': 'text/html', 'Cache-Control': 'public, no-cache' } }), 'type', { value: 'basic' });
let fetches = 0;
global.fetch = (request) => {
  fetches++;
  if (scenario.network === 'fail') return Promise.reject(new Error('offline'));
  if (scenario.failAfter) return new Promise((done, fail) => setTimeout(() => fail(new Error('dropped')), scenario.networkMs));
  const body = 'network ' + new URL(typeof request === 'string' ? request : request.url).pathname + (scenario.bodyExtra || '');
  return new Promise((done) => setTimeout(() => done(scenario.trickleMs ? trickling(body) : page(body)), scenario.networkMs));
};
vm.runInThisContext(source);
(async () => {
  const main = store('zenmemes-offline-reader-v16');
  await main.put(ORIGIN + '/offline/reader/', page('reader shell'));
  if (scenario.health) await main.put(ORIGIN + '/offline/', page('health page'));
  if (scenario.missing) {
    await main.put(ORIGIN + '/offline/missing/', page(fs.readFileSync(process.argv[3], 'utf8')));
  }
  const copies = 'zenmemes-offline-reader-nav-copy';
  if (scenario.marker) await store(copies).put(ORIGIN + '/__instant_launch__', new Response('1'));
  if (scenario.navbar) await store(copies).put(ORIGIN + '/__nav_copy_paths__', new Response(scenario.navbar.join('\n')));
  for (const path of scenario.kept || []) await store(copies).put(ORIGIN + path, page('kept ' + path));
  for (let i = 0; i < (scenario.filler || 0); i++) await store(copies).put(ORIGIN + '/threads/filler-' + i, page('old'));
  if (scenario.warm) {
    // Idle pre-saving (reader_online_preview): threads linked from the page join the run.
    let done;
    listeners.message({ data: { type: 'warm-nav-copies', extra: scenario.warm }, waitUntil(promise) { done = promise; } });
    await done;
    const kept = stores.has(copies) ? [...stores.get(copies).keys()].map((url) => url.slice(ORIGIN.length)).filter((path) => !path.startsWith('/__')).sort() : [];
    process.stdout.write(JSON.stringify({ kept }));
    process.exit(0);
  }
  if (scenario.activate) {
    // A new worker version takes over (owa_never_blank Stage 3).
    await store('zenmemes-offline-reader-v15').put(ORIGIN + '/offline/reader/', page('old reader'));
    await store(copies).put(ORIGIN + '/threads/root-009', page('<link rel="stylesheet" href="/assets/thread-list.ad4fc1444fdd.css">'));
    const assets = store('zenmemes-offline-reader-assets');
    await assets.put(ORIGIN + '/assets/thread-list.ad4fc1444fdd.css', page('named'));
    await assets.put(ORIGIN + '/assets/thread-list.000000000000.css', page('orphan'));
    let done;
    listeners.activate({ waitUntil(promise) { done = promise; } });
    await done;
    process.stdout.write(JSON.stringify({
      caches: [...stores.keys()].sort(),
      copy: stores.get(copies) && stores.get(copies).has(ORIGIN + '/threads/root-009'),
      marker: stores.get(copies) && stores.get(copies).has(ORIGIN + '/__instant_launch__'),
      assets: [...(stores.get('zenmemes-offline-reader-assets') || new Map()).keys()].map((url) => url.slice(ORIGIN.length)),
    }));
    process.exit(0);
  }
  const waits = [];
  const navigate = async () => {
    let answer;
    listeners.fetch({
      request: { mode: 'navigate', method: scenario.method || 'GET', url: ORIGIN + scenario.path },
      preloadResponse: undefined,
      waitUntil(promise) { waits.push(Promise.resolve(promise).catch(() => {})); },
      respondWith(promise) { answer = promise; }
    });
    return answer;
  };
  const started = Date.now();
  const response = await navigate();
  const elapsed = Date.now() - started;
  const body = await response.text();
  await new Promise((done) => setTimeout(done, (scenario.networkMs || 0) + (scenario.trickleMs || 0) + 100));
  // The Still loading page asks whether the answer landed, then reloads into it.
  let late = null;
  let second = null;
  let fetchesBeforeSecond = fetches;
  if (scenario.second) {
    const channel = new MessageChannel();
    late = await new Promise((done) => {
      channel.port1.onmessage = (event) => { done(event.data.status); channel.port1.close(); };
      listeners.message({ data: { type: 'late-page-wait', url: ORIGIN + scenario.path }, ports: [channel.port2], waitUntil(promise) { waits.push(Promise.resolve(promise).catch(() => {})); } });
    });
    fetchesBeforeSecond = fetches;
    second = await (await navigate()).text();
  }
  // The navbar-copy bookkeeping holds its waitUntil open for 30 s; the copies settle well before.
  await Promise.race([Promise.all(waits.splice(0)), new Promise((done) => setTimeout(done, 300))]);
  const kept = stores.has(copies) ? stores.get(copies) : new Map();
  const keptCopy = kept.get(ORIGIN + scenario.path);
  process.stdout.write(JSON.stringify({
    body, elapsed, fetches, late, second, secondFetches: fetches - fetchesBeforeSecond,
    keptAfter: keptCopy ? await keptCopy.text() : null,
    keptPages: [...kept.keys()].filter((url) => !url.endsWith('/__instant_launch__') && !url.endsWith('/__nav_copy_paths__')).length,
    marker: kept.has(ORIGIN + '/__instant_launch__'),
    assets: stores.has('zenmemes-offline-reader-assets') ? [...stores.get('zenmemes-offline-reader-assets').keys()].map((url) => url.slice(ORIGIN.length)) : [],
  }));
  process.exit(0);
})().catch((error) => { console.error(error); process.exit(1); });
NODE;
        $command = sprintf(
            'node -e %s %s %s %s',
            escapeshellarg($script),
            escapeshellarg(__DIR__ . '/../public/service_worker.js'),
            escapeshellarg($scenario),
            escapeshellarg($this->missingPage()),
        );
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Instant launch worker scenario failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testKeptCopyAnswersAtOnceWhileTheNetworkIsSlowAndIsRefreshed(): void
    {
        $result = $this->run('{"marker":true,"kept":["/threads/root-001"],"path":"/threads/root-001","networkMs":500}');

        assertSame('kept /threads/root-001', $result['body']);
        assertTrue($result['elapsed'] < 200, 'The kept copy waited for the network: ' . $result['elapsed'] . ' ms');
        assertSame('network /threads/root-001', $result['keptAfter']);
    }

    public function testHomePageIsAReaderRouteForTheInstalledApp(): void
    {
        $result = $this->run('{"marker":true,"kept":["/"],"path":"/","networkMs":500}');

        assertSame('kept /', $result['body']);
    }

    public function testPageWithNoCopyGetsTheReaderAfterTheLimitAndTheLateAnswerIsKept(): void
    {
        $result = $this->run('{"marker":true,"path":"/threads/root-002","networkMs":400}');

        assertSame('reader shell', $result['body']);
        assertTrue($result['elapsed'] >= 50 && $result['elapsed'] < 300, 'Reader shown after ' . $result['elapsed'] . ' ms');
        assertSame('network /threads/root-002', $result['keptAfter']);
    }

    public function testFastNetworkAnswersAndBecomesTheKeptCopy(): void
    {
        $result = $this->run('{"marker":true,"path":"/tags/general","networkMs":5}');

        assertSame('network /tags/general', $result['body']);
        assertSame('network /tags/general', $result['keptAfter']);
    }

    public function testFailedNetworkStillFallsBackToTheReader(): void
    {
        $result = $this->run('{"marker":true,"path":"/threads/root-003","network":"fail"}');

        assertSame('reader shell', $result['body']);
        assertSame(null, $result['keptAfter']);
    }

    public function testWithoutTheMarkerNavigationWaitsForTheNetworkAsBefore(): void
    {
        $result = $this->run('{"marker":false,"kept":["/threads/root-001"],"path":"/threads/root-001","networkMs":200}');

        assertSame('network /threads/root-001', $result['body']);
        assertTrue($result['elapsed'] >= 150, 'Answered before the network: ' . $result['elapsed'] . ' ms');
    }

    public function testNavbarCopiesStillWorkWithoutTheMarker(): void
    {
        $result = $this->run('{"marker":false,"navbar":["/threads/"],"kept":["/threads/"],"path":"/threads/","networkMs":300}');

        assertSame('kept /threads/', $result['body']);
    }

    public function testRoutesTheReaderCannotServeWaitWhenNoStillLoadingPageIsCached(): void
    {
        $result = $this->run('{"marker":true,"path":"/profiles/alice","networkMs":200}');

        assertSame('network /profiles/alice', $result['body']);
        assertSame('network /profiles/alice', $result['keptAfter'], 'Every opened page is kept (owa_never_blank).');
    }

    public function testPageOutsideTheReaderRoutesShowsStillLoadingAfterTheLimit(): void
    {
        // owa_launch_bound: a resume launch to Unread, a DM or Tools used to wait with no limit.
        $result = $this->run('{"marker":true,"missing":true,"path":"/unread/","networkMs":300}');

        assertTrue(str_contains($result['body'], '<title>Still loading'), 'Not the Still loading page: ' . $result['body']);
        assertTrue(str_contains($result['body'], 'data-offline-missing-state="offline" hidden'), 'The offline card still shows.');
        assertTrue(str_contains($result['body'], 'data-offline-missing-state="slow">'), 'The slow card is hidden.');
        assertTrue($result['elapsed'] >= 50 && $result['elapsed'] < 250, 'Still loading shown after ' . $result['elapsed'] . ' ms');
        assertSame('network /unread/', $result['keptAfter'], 'The late answer is kept for next time.');
    }

    public function testStillLoadingPageReloadsIntoTheLateAnswerWithoutAskingAgain(): void
    {
        $result = $this->run('{"marker":true,"missing":true,"second":true,"path":"/unread/","networkMs":300}');

        assertSame('ready', $result['late']);
        assertSame('network /unread/', $result['second']);
        assertSame(0, $result['secondFetches'], 'The reload asked the network again.');
    }

    public function testTricklingBodyCountsAsLateForAReaderRoute(): void
    {
        // Headers in time, the page itself not: the reader answers, the late page is kept.
        $result = $this->run('{"marker":true,"path":"/threads/root-005","networkMs":5,"trickleMs":400}');

        assertSame('reader shell', $result['body']);
        assertSame('network /threads/root-005', $result['keptAfter']);
    }

    public function testWholeAnswerInTimeIsServedAndKept(): void
    {
        $result = $this->run('{"marker":true,"path":"/threads/root-006","networkMs":5,"trickleMs":10}');

        assertSame('network /threads/root-006', $result['body']);
        assertSame('network /threads/root-006', $result['keptAfter']);
    }

    public function testFastPageOutsideTheReaderRoutesIsServedAndKept(): void
    {
        $result = $this->run('{"marker":true,"missing":true,"path":"/unread/","networkMs":5}');

        assertSame('network /unread/', $result['body']);
        assertSame('network /unread/', $result['keptAfter']);
    }

    public function testMessagesOpensFromItsCopyTheSecondTime(): void
    {
        // owa_never_blank Stage 4: private pages are kept too (maintainer, 2026-12-18).
        $result = $this->run('{"marker":true,"limitMs":0,"missing":true,"kept":["/messages/"],"path":"/messages/","networkMs":300}');

        assertSame('kept /messages/', $result['body']);
        assertTrue($result['elapsed'] < 100, 'Messages waited: ' . $result['elapsed'] . ' ms');
    }

    public function testDevicePagesAndNoStorePagesAreNotKept(): void
    {
        $offline = $this->run('{"marker":true,"path":"/offline/","networkMs":5}');
        assertSame(null, $offline['keptAfter']);
        $noStore = $this->run('{"marker":true,"path":"/tools/deploy/","networkMs":5,"noStore":true}');
        assertSame(null, $noStore['keptAfter']);
    }

    public function testAFailedHeldAnswerIsNotFollowedByStillLoadingAgain(): void
    {
        // Still loading reloads when its held answer fails; the reload must not get Still loading
        // again, or the page reloads in a loop (owa_never_blank).
        $result = $this->run('{"marker":true,"limitMs":0,"missing":true,"second":true,"path":"/unread/","networkMs":20,"failAfter":true}');

        assertTrue(str_contains($result['body'], '<title>Still loading'), 'Not the Still loading page first: ' . $result['body']);
        assertSame('failed', $result['late']);
        assertFalse(str_contains((string) $result['second'], '<title>Still loading'), 'Still loading again after a failure.');
    }

    public function testAKeptPageKeepsTheHashedAssetsItNames(): void
    {
        // owa_never_blank Stage 2: a page first shown as the reader was never drawn, so the browser
        // never loaded its stylesheets; the worker keeps them with the copy.
        $extra = '<link rel=\\"stylesheet\\" href=\\"/assets/thread-list.ad4fc1444fdd.css\\"><script src=\\"/assets/open_beside.e866bd00b4c4.js\\"></script><link rel=\\"stylesheet\\" href=\\"/assets/plain.css\\"><link href=\\"https://elsewhere.test/assets/x.0123456789ab.css\\">';
        $result = $this->run('{"marker":true,"limitMs":0,"path":"/threads/root-008","networkMs":20,"bodyExtra":"' . $extra . '"}');

        sort($result['assets']);
        assertSame(['/assets/open_beside.e866bd00b4c4.js', '/assets/thread-list.ad4fc1444fdd.css'], $result['assets']);
    }

    public function testAWorkerUpdateKeepsCopiesAndTheAssetsTheyName(): void
    {
        // Before owa_never_blank, activate deleted every owned cache but the reader's, so each
        // worker update emptied kept copies and dropped the instant-launch marker.
        $result = $this->run('{"activate":true,"marker":true}');

        assertSame(['zenmemes-offline-reader-assets', 'zenmemes-offline-reader-nav-copy', 'zenmemes-offline-reader-v16'], $result['caches']);
        assertTrue($result['copy'], 'The kept copy was dropped.');
        assertTrue($result['marker'], 'The instant-launch marker was dropped.');
        assertSame(['/assets/thread-list.ad4fc1444fdd.css'], $result['assets']);
    }

    public function testTheDevicesOwnPagesOpenFromTheDevice(): void
    {
        // Offline Reading is kept by the reader refresh; it never shows Still loading (owa_never_blank).
        $result = $this->run('{"marker":true,"limitMs":0,"missing":true,"health":true,"path":"/offline/","networkMs":300}');

        assertSame('health page', $result['body']);
        assertTrue($result['elapsed'] < 100, 'Offline Reading waited: ' . $result['elapsed'] . ' ms');
    }

    public function testIdlePreSavingKeepsThreadsLinkedFromThePageInTheInstalledApp(): void
    {
        $result = $this->run('{"marker":true,"navbar":["/users/"],"warm":["/threads/root-010","/threads/root-011/","/tools/","/threads/a/b","/users/?view=x"],"networkMs":1}');

        assertSame(['/threads/root-010', '/threads/root-011/', '/users/', '/users/?view=x'], $result['kept']);
    }

    public function testIdlePreSavingLeavesThreadsAloneOutsideTheInstalledApp(): void
    {
        $result = $this->run('{"marker":false,"navbar":["/users/"],"warm":["/threads/root-010"],"networkMs":1}');

        assertSame(['/users/'], $result['kept']);
    }

    public function testFormPostsAreNeverBounded(): void
    {
        $result = $this->run('{"marker":true,"missing":true,"method":"POST","path":"/compose/thread","networkMs":200}');

        assertSame('network /compose/thread', $result['body']);
        assertTrue($result['elapsed'] >= 150, 'A post was answered before the network: ' . $result['elapsed'] . ' ms');
    }

    public function testWithoutTheMarkerNoPageIsBounded(): void
    {
        $result = $this->run('{"marker":false,"missing":true,"path":"/unread/","networkMs":200}');

        assertSame('network /unread/', $result['body']);
    }

    public function testKeptCopiesAreCappedOldestFirst(): void
    {
        $result = $this->run('{"marker":true,"filler":160,"path":"/threads/root-004","networkMs":5}');

        assertSame(150, $result['keptPages']);
        assertSame('network /threads/root-004', $result['keptAfter']);
        assertTrue($result['marker'], 'The marker was pruned with the pages.');
    }

    public function testShippedLimitIsNoWait(): void
    {
        // owa_never_blank: the maintainer rejected 3 s and 1 s; the device answers first.
        $source = (string) file_get_contents(__DIR__ . '/../public/service_worker.js');

        assertTrue(str_contains($source, 'const INSTANT_FALLBACK_MS = 0;'), 'The launch limit changed.');
    }

    public function testWithNoWaitAReaderRouteGetsTheReaderEvenOnAFastNetwork(): void
    {
        $result = $this->run('{"marker":true,"limitMs":0,"path":"/threads/root-007","networkMs":20}');

        assertSame('reader shell', $result['body']);
        assertTrue($result['elapsed'] < 15, 'The reader waited: ' . $result['elapsed'] . ' ms');
        assertSame('network /threads/root-007', $result['keptAfter']);
    }

    public function testWithNoWaitAnotherPageShowsStillLoadingAtOnceThenOpens(): void
    {
        $result = $this->run('{"marker":true,"limitMs":0,"missing":true,"second":true,"path":"/unread/","networkMs":20}');

        assertTrue(str_contains($result['body'], '<title>Still loading'), 'Not the Still loading page: ' . $result['body']);
        assertTrue($result['elapsed'] < 15, 'Still loading waited: ' . $result['elapsed'] . ' ms');
        assertSame('ready', $result['late']);
        assertSame('network /unread/', $result['second']);
        assertSame(0, $result['secondFetches'], 'The reload asked the network again.');
    }
}
