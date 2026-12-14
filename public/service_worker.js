const RUNTIME = self.__forumBrowserRuntime || {
  namespace: "zenmemes",
  offlineCachePrefix: "zenmemes-offline-reader-",
  offlineCacheName: "zenmemes-offline-reader-v16"
};
const CACHE_NAME = RUNTIME.offlineCacheName;
const CACHE_PREFIX = RUNTIME.offlineCachePrefix;
const SNAPSHOT_URL = "/offline/snapshot.sqlite3";
const UPDATE_URL = "/offline/update.sqlite3";
const OFFLINE_HEALTH_URL = "/offline/";
const OFFLINE_READER_URL = "/offline/reader/";
const OFFLINE_OUTBOX_URL = "/tools/outbox/";
// Shown offline, at the address asked for, when this device holds nothing for it.
const OFFLINE_MISSING_URL = "/offline/missing/";
// The compose pages are cached as they render with no target, and served offline at their usual addresses.
const COMPOSE_THREAD_URL = "/compose/thread";
const COMPOSE_REPLY_URL = "/compose/reply";
const BOOTSTRAP_QUERY_PARAMETER = "__offline_bootstrap";
const REVISION_KEY = "/__offline_reader_revision__";

// A first install caches only the reader shell so the worker activates at once (Chrome's
// install offer waits for it); the page then asks for the full refresh. On a private site
// the shell needs a member's session, and a refusal doesn't stop the install. An update keeps
// the full refresh here so an installed copy never loses its snapshot.
self.addEventListener("install", (event) => event.waitUntil((async () => {
  try {
    if ((await caches.keys()).some(isOwnedCacheName)) {
      await refreshOfflineReader([]);
    } else {
      try {
        const shell = await fetchOfflineResource(OFFLINE_READER_URL, "offline reader shell");
        await (await caches.open(CACHE_NAME)).put(cacheKey(OFFLINE_READER_URL), shell);
      } catch (error) {
        // A private site refuses a signed-out visitor; install anyway so notifications work,
        // and save the reader once a member's refresh can fetch it.
        if (error.status !== 401 && error.status !== 403) throw error;
      }
    }
    await self.skipWaiting();
  } catch (error) {
    console.error("[offline reading] worker install failed", Object.assign(workerDetails(), errorDetails(error)));
    throw error;
  }
})()));
self.addEventListener("activate", (event) => event.waitUntil((async () => {
  const names = await caches.keys();
  await Promise.all(names.filter((name) => isOwnedCacheName(name) && name !== CACHE_NAME).map((name) => caches.delete(name)));
  await self.clients.claim();
})()));

function workerDetails() {
  return {
    namespace: RUNTIME.namespace,
    cacheName: CACHE_NAME,
    workerScript: self.location.href,
    readerUrl: new URL(OFFLINE_READER_URL, self.location.origin).href,
    healthUrl: new URL(OFFLINE_HEALTH_URL, self.location.origin).href,
    outboxUrl: new URL(OFFLINE_OUTBOX_URL, self.location.origin).href,
    snapshotUrl: new URL(SNAPSHOT_URL, self.location.origin).href,
    online: self.navigator.onLine
  };
}

function isOwnedCacheName(name) {
  return typeof name === "string" && name.startsWith(CACHE_PREFIX);
}

function errorDetails(error) {
  return {
    errorName: error && error.name ? error.name : "Error",
    errorMessage: error && error.message ? error.message : String(error)
  };
}

function cacheKey(url) {
  return new URL(url, self.location.origin).href;
}

async function cachedResponse(cache, url) {
  return cache.match(cacheKey(url), { ignoreVary: true });
}

async function fetchOfflineResource(url, purpose) {
  const cacheKeyUrl = new URL(url, self.location.origin).href;
  const requestUrl = new URL(cacheKeyUrl);
  requestUrl.searchParams.set(BOOTSTRAP_QUERY_PARAMETER, CACHE_NAME);
  let response;
  try {
    // Cookie-free first, so public sites keep their static, cacheable copies. A private site
    // answers 401/403 without the session, so ask again with it.
    response = await fetch(new Request(requestUrl.href, { credentials: "omit", cache: "no-store" }));
    if (response.status === 401 || response.status === 403) {
      response = await fetch(new Request(requestUrl.href, { credentials: "same-origin", cache: "no-store" }));
    }
  } catch (error) {
    console.error("[offline reading] fetch failed", Object.assign(workerDetails(), {
      purpose,
      cacheKeyUrl,
      requestUrl: requestUrl.href
    }, errorDetails(error)));
    throw error;
  }
  if (!response.ok) {
    const error = new Error("Unable to cache " + cacheKeyUrl + " (HTTP " + response.status + ")");
    error.status = response.status;
    console.error("[offline reading] fetch returned an error response", Object.assign(workerDetails(), {
      purpose,
      cacheKeyUrl,
      requestUrl: requestUrl.href,
      status: response.status,
      statusText: response.statusText
    }, errorDetails(error)));
    throw error;
  }
  return response;
}

async function refreshResources(urls, alreadyFetched = []) {
  const responses = await Promise.all([...new Set(urls)].map(async (url) => {
    const response = await fetchOfflineResource(url, "cache resource");
    return [url, response];
  }));
  const cache = await caches.open(CACHE_NAME);
  for (const [url, response] of [...alreadyFetched, ...responses]) {
    await cache.put(cacheKey(url), response.clone());
  }
}

async function refreshOfflineReader(extraUrls) {
  const shell = await fetchOfflineResource(OFFLINE_READER_URL, "offline reader shell");
  const health = await fetchOfflineResource(OFFLINE_HEALTH_URL, "offline health page");
  const outbox = await fetchOfflineResource(OFFLINE_OUTBOX_URL, "offline outbox page");
  const composeThread = await fetchOfflineResource(COMPOSE_THREAD_URL, "offline new post page");
  const composeReply = await fetchOfflineResource(COMPOSE_REPLY_URL, "offline reply page");
  // Not required for the reader: a server without the page leaves the browser's error as before.
  const missing = await fetchOfflineResource(OFFLINE_MISSING_URL, "offline not-on-device page").catch(() => null);
  const pages = [shell, health, outbox, composeThread, composeReply, ...(missing ? [missing] : [])];
  const shellBodies = await Promise.all(pages.map((response) => response.clone().text()));
  const assetUrls = await Promise.all(pages.map(async (response) => {
    const html = await response.clone().text();
    return [...html.matchAll(/(?:<script[^>]*\ssrc|<link[^>]*\shref|data-runtime-url)="([^"]+)"/g)]
      .map((match) => new URL(match[1], self.location.origin))
      .filter((url) => url.origin === self.location.origin)
      .filter((url) => url.pathname.startsWith("/assets/"))
      .map((url) => url.pathname);
  }));
  await refreshResources([
    "/manifest.webmanifest",
    "/favicon.ico",
    ...assetUrls.flat(),
    ...extraUrls,
  ], [
    [OFFLINE_READER_URL, shell],
    [OFFLINE_HEALTH_URL, health],
    [OFFLINE_OUTBOX_URL, outbox],
    [COMPOSE_THREAD_URL, composeThread],
    [COMPOSE_REPLY_URL, composeReply],
    ...(missing ? [[OFFLINE_MISSING_URL, missing]] : []),
  ]);
  await refreshSnapshot();
  // The revision covers the pages currentRevision() checks; the not-on-device page is optional.
  await storeRevision(await revisionFromBodies(shellBodies.slice(0, 5)));
}

async function refreshSnapshot() {
  try {
    const update = await fetchOfflineResource(UPDATE_URL, "offline update");
    await (await caches.open(CACHE_NAME)).put(cacheKey(UPDATE_URL), update.clone());
  } catch (error) {
    // A compact update is optional; retain the last saved database.
  }
  try {
    const response = await fetchOfflineResource(SNAPSHOT_URL, "offline snapshot");
    await (await caches.open(CACHE_NAME)).put(cacheKey(SNAPSHOT_URL), response.clone());
  } catch (error) {
    // A snapshot is optional: retain the cached reader shell and assets when it is unavailable.
  }
}

// The shell pages embed every asset URL and the published snapshot revision,
// so hashing them captures a deploy or a snapshot publish.
async function revisionFromBodies(bodies) {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(bodies.join("\u0000")));
  return [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, "0")).join("");
}

async function currentRevision() {
  const bodies = await Promise.all([OFFLINE_READER_URL, OFFLINE_HEALTH_URL, OFFLINE_OUTBOX_URL, COMPOSE_THREAD_URL, COMPOSE_REPLY_URL].map(async (url) => {
    const response = await fetchOfflineResource(url, "revision shell");
    return response.text();
  }));
  return revisionFromBodies(bodies);
}

async function storeRevision(revision) {
  await (await caches.open(CACHE_NAME)).put(cacheKey(REVISION_KEY), new Response(revision));
}

async function storedRevision() {
  const response = await cachedResponse(await caches.open(CACHE_NAME), REVISION_KEY);
  return response ? response.text() : null;
}

function cacheableRequest(request) {
  if (request.method !== "GET") return false;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin || url.search) return false;
  return url.pathname === OFFLINE_HEALTH_URL || url.pathname === OFFLINE_READER_URL || url.pathname === SNAPSHOT_URL || url.pathname === UPDATE_URL
    || url.pathname === OFFLINE_OUTBOX_URL
    || url.pathname === "/manifest.webmanifest" || url.pathname === "/favicon.ico"
    || url.pathname.startsWith("/assets/");
}

function supportsOfflineNavigation(url) {
  return url.pathname === "/" || url.pathname === "/threads" || url.pathname === "/threads/"
    || /^\/threads\/[^/]+\/?$/.test(url.pathname)
    || url.pathname === "/tags" || url.pathname === "/tags/"
    || /^\/tags\/[a-zA-Z0-9]+(?:-[a-zA-Z0-9]+)*\/?$/.test(url.pathname);
}

function composePageFor(url) {
  const path = url.pathname.replace(/\/$/, "");
  return path === COMPOSE_THREAD_URL || path === COMPOSE_REPLY_URL ? path : null;
}

function escapeAttribute(value) {
  return String(value).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}

// The cached reply page has an empty target; fill it from the address, as the server would.
async function offlineComposePage(url) {
  const page = composePageFor(url);
  const cached = await cachedResponse(await caches.open(CACHE_NAME), page);
  if (!cached) return cached;
  // Marked so page scripts know this copy came from the device, not the server.
  let html = (await cached.text()).replace("data-compose-root", 'data-compose-root data-offline-copy="1"');
  if (page !== COMPOSE_REPLY_URL) return new Response(html, { status: cached.status, statusText: cached.statusText, headers: cached.headers });
  for (const name of ["thread_id", "parent_id"]) {
    const value = url.searchParams.get(name) || "";
    html = html.replace(`name="${name}" value=""`, `name="${name}" value="${escapeAttribute(value)}"`);
  }
  return new Response(html, { status: cached.status, statusText: cached.statusText, headers: cached.headers });
}

// Fast navigation: a page asks for a navbar destination as a finger or pointer goes down
// on it, and the navigation that follows within EARLY_FETCH_MS is answered with that
// response. Pages send nothing while the "Fast navigation" flag is off.
const EARLY_FETCH_MS = 10000;
const earlyFetches = new Map();

function startEarlyFetch(href) {
  let url;
  try { url = new URL(href, self.location.origin); } catch (error) { return; }
  if (url.origin !== self.location.origin) return;
  url.hash = "";
  const known = earlyFetches.get(url.href);
  if (known && Date.now() - known.at < EARLY_FETCH_MS) return;
  for (const [key, entry] of earlyFetches) if (Date.now() - entry.at >= EARLY_FETCH_MS) earlyFetches.delete(key);
  const response = fetch(url.href, { credentials: "same-origin", headers: { Accept: "text/html" } }).catch(() => null);
  earlyFetches.set(url.href, { at: Date.now(), response });
  return response;
}

// A redirected or failed response cannot answer the navigation; the caller falls back.
async function takeEarlyFetch(request) {
  if (request.method !== "GET") return null;
  const key = new URL(request.url);
  key.hash = "";
  const entry = earlyFetches.get(key.href);
  if (!entry) return null;
  earlyFetches.delete(key.href);
  if (Date.now() - entry.at >= EARLY_FETCH_MS) return null;
  const response = await entry.response;
  return response && response.ok && !response.redirected && response.type === "basic" ? response : null;
}

// Next page ahead (next_page_prefetch): a page asks for the page its Next link opens. The
// answer is kept in Cache Storage, not memory, because a phone stops an idle worker long
// before a page has been read. The navigation to it within PREFETCH_KEEP_MS takes it once.
const PREFETCH_CACHE = CACHE_PREFIX + "prefetch";
const PREFETCH_KEEP_MS = 10 * 60 * 1000;
const PREFETCH_LIMIT = 4;
const PREFETCH_AT = "X-V3-Prefetched-At";
const prefetchesRunning = new Map();

function prefetchFresh(response) {
  const at = Number(response && response.headers.get(PREFETCH_AT));
  return Number.isFinite(at) && at > 0 && Date.now() - at < PREFETCH_KEEP_MS;
}

function prefetchPage(href) {
  let url;
  try { url = new URL(href, self.location.origin); } catch (error) { return null; }
  if (url.origin !== self.location.origin || self.navigator.onLine === false) return null;
  url.hash = "";
  if (prefetchesRunning.has(url.href)) return prefetchesRunning.get(url.href);
  const running = (async () => {
    const cache = await caches.open(PREFETCH_CACHE);
    if (prefetchFresh(await cache.match(url.href))) return;
    const response = await fetch(url.href, { credentials: "same-origin", headers: { Accept: "text/html" } });
    if (!keepable(response)) return;
    const headers = new Headers(response.headers);
    headers.set(PREFETCH_AT, String(Date.now()));
    await cache.put(url.href, new Response(await response.blob(), { status: response.status, statusText: response.statusText, headers }));
    const kept = await cache.keys();
    for (const request of kept.slice(0, Math.max(0, kept.length - PREFETCH_LIMIT))) await cache.delete(request);
  })().catch(() => {}).finally(() => prefetchesRunning.delete(url.href));
  prefetchesRunning.set(url.href, running);
  return running;
}

// A prefetch still running is waited for, so a quick click doesn't start a second request.
async function takePrefetched(request) {
  if (request.method !== "GET") return null;
  const key = new URL(request.url);
  key.hash = "";
  const running = prefetchesRunning.get(key.href);
  if (running) await running;
  if (!(await caches.has(PREFETCH_CACHE))) return null;
  const cache = await caches.open(PREFETCH_CACHE);
  const kept = await cache.match(key.href);
  if (!kept) return null;
  await cache.delete(key.href);
  return prefetchFresh(kept) ? kept : null;
}

// Navbar pages from last copy: pages with the flag on write the navbar paths into this
// cache; pages with it off delete the cache. A listed page opened before is answered from
// its copy, and a fresh copy is fetched in the background for the next visit. The page on
// screen is never changed; it learns the fresh copy's version through "nav-copy-status".
const NAV_COPY_CACHE = CACHE_PREFIX + "nav-copy";
const NAV_COPY_PATHS_KEY = "/__nav_copy_paths__";
const navCopyRefreshes = new Map();

// Installed app opens instantly (owa_instant_launch): the installed app writes this marker
// into the copy cache. With it, every route the offline reader serves is answered from its
// kept copy like a navbar page, and one with no copy that the network has not answered
// within INSTANT_FALLBACK_MS gets the reader, so a slow connection never shows a blank app.
const INSTANT_LAUNCH_KEY = "/__instant_launch__";
const INSTANT_FALLBACK_MS = 3000;
const INSTANT_KEPT_LIMIT = 150;

async function navCopyTarget(request) {
  // Offline too: a kept copy answers, and its background refresh simply fails.
  if (request.method !== "GET") return null;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return null;
  // A copy is kept under its full address, so view, sort and page links get their own.
  // A reload for a new version, or a bootstrap, always asks the network.
  if (url.searchParams.has("__v") || url.searchParams.has(BOOTSTRAP_QUERY_PARAMETER)) return null;
  if (!(await caches.has(NAV_COPY_CACHE))) return null;
  const cache = await caches.open(NAV_COPY_CACHE);
  const instant = Boolean(await cache.match(cacheKey(INSTANT_LAUNCH_KEY)));
  const listed = await cache.match(cacheKey(NAV_COPY_PATHS_KEY));
  const paths = listed ? (await listed.text()).split("\n") : [];
  const reader = instant && supportsOfflineNavigation(url);
  if (!paths.includes(url.pathname) && !reader) return null;
  url.hash = "";
  return { cache, key: url.href, path: url.pathname + url.search, reader };
}

// Idle fetches (instant_taps): copies of listed pages this device lacks, one at a time, so
// a first tap on them is answered at once. A copy younger than NAV_COPY_FRESH_MS is left alone.
const NAV_COPY_FRESH_MS = 5 * 60 * 1000;
const NAV_COPY_WARM_LIMIT = 24;
let navCopyWarming = null;
// Addresses the server marks no-store (or answers with an error) are not fetched again while this worker lives.
const navCopyUnkeepable = new Set();

async function warmNavCopies(extra) {
  if (!(await caches.has(NAV_COPY_CACHE))) return 0;
  const cache = await caches.open(NAV_COPY_CACHE);
  const listed = await cache.match(cacheKey(NAV_COPY_PATHS_KEY));
  const paths = listed ? (await listed.text()).split("\n").filter(Boolean) : [];
  const addresses = [...new Set([...paths, ...extra.filter((address) => paths.includes(new URL(address, self.location.origin).pathname))])];
  let fetched = 0;
  for (const address of addresses.slice(0, NAV_COPY_WARM_LIMIT)) {
    if (self.navigator.onLine === false) break;
    const url = new URL(address, self.location.origin);
    if (url.origin !== self.location.origin || navCopyUnkeepable.has(url.href)) continue;
    const kept = await cache.match(url.href);
    const at = kept ? Date.parse(kept.headers.get("Date") || "") : NaN;
    if (kept && Number.isFinite(at) && Date.now() - at < NAV_COPY_FRESH_MS) continue;
    try {
      const response = await fetch(url.href, { credentials: "same-origin", headers: { Accept: "text/html" } });
      if (!keepable(response)) { navCopyUnkeepable.add(url.href); continue; }
      await keepCopy({ cache, key: url.href, path: url.pathname + url.search }, response);
      fetched += 1;
    } catch (error) {
      break; // the connection dropped; try again on the next launch
    }
  }
  return fetched;
}

function isCopyControlKey(url) {
  const path = new URL(url).pathname;
  return path === NAV_COPY_PATHS_KEY || path === INSTANT_LAUNCH_KEY;
}

// Keep a fresh copy; past the limit, drop the copies stored longest ago.
async function keepCopy(target, response) {
  await target.cache.put(target.key, response);
  const pages = (await target.cache.keys()).filter((request) => !isCopyControlKey(request.url));
  for (const request of pages.slice(0, Math.max(0, pages.length - INSTANT_KEPT_LIMIT))) await target.cache.delete(request);
}

// The network answer, or the cached reader if none came within the limit. The network
// request goes on either way and becomes the kept copy for next time.
async function networkOrReader(event, target, network) {
  if (!target || !target.reader) return { response: await network, reader: false };
  const shell = await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_READER_URL);
  if (!shell) return { response: await network, reader: false };
  let timer;
  const late = new Promise((done) => { timer = setTimeout(() => done(null), INSTANT_FALLBACK_MS); });
  const outcome = await Promise.race([network.then((response) => ({ response }), (error) => ({ error })), late]);
  clearTimeout(timer);
  if (outcome && outcome.error) throw outcome.error; // the usual offline fallback follows
  if (outcome) return { response: outcome.response, reader: false };
  event.waitUntil(network.then((response) => keepable(response) ? keepCopy(target, response.clone()) : null).catch(() => {}));
  return { response: shell, reader: true };
}

function keepable(response) {
  return Boolean(response) && response.ok && !response.redirected && response.type === "basic"
    && !/no-store/i.test(response.headers.get("Cache-Control") || "");
}

async function pageVersion(response) {
  const html = await response.clone().text();
  const match = html.match(/<meta name="page-version" content="([^"]*)">/)
    || html.match(/<meta name="app-version" content="([^"]*)">/);
  return match ? match[1] : null;
}

// What this device keeps for an address when the network can't answer it: the compose pages,
// offline health, the outbox, or the offline reader. Null when nothing fits.
async function offlineFallback(request) {
  const url = new URL(request.url);
  if (request.method === "GET" && composePageFor(url)) return (await offlineComposePage(url)) || null;
  const fallbackUrl = (url.pathname === "/offline" || url.pathname === OFFLINE_HEALTH_URL)
    ? OFFLINE_HEALTH_URL
    : url.pathname === OFFLINE_OUTBOX_URL || url.pathname === "/tools/outbox"
      ? OFFLINE_OUTBOX_URL
    : supportsOfflineNavigation(url) ? OFFLINE_READER_URL : null;
  if (!fallbackUrl) return null;
  return (await cachedResponse(await caches.open(CACHE_NAME), fallbackUrl)) || null;
}

// Offline with nothing kept for a same-origin page: the in-app not-on-device page, never the
// browser's error. Only when the network failed; a wait page or an error page from the server stays.
async function notOnDevicePage(request) {
  if (request.method !== "GET" || new URL(request.url).origin !== self.location.origin) return null;
  return (await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_MISSING_URL)) || null;
}

async function networkFirstNavigation(event) {
  const request = event.request;
  // Settle the preload even when another response answers, so the browser does not cancel it noisily.
  const preload = event.preloadResponse ? Promise.resolve(event.preloadResponse).catch(() => undefined) : Promise.resolve(undefined);
  event.waitUntil(preload);
  try {
    const earlyFetch = takeEarlyFetch(request);
    const target = await navCopyTarget(request).catch(() => null);
    const kept = target ? await target.cache.match(target.key) : null;
    if (kept) {
      const refresh = (async () => {
        let fresh = (await earlyFetch) || (await preload);
        if (!fresh) fresh = await fetch(target.key, { credentials: "same-origin", headers: { Accept: "text/html" } });
        if (!keepable(fresh)) return null;
        await keepCopy(target, fresh.clone());
        return pageVersion(fresh);
      })().catch(() => null);
      navCopyRefreshes.set(target.path, refresh);
      event.waitUntil(refresh.then(() => new Promise((done) => setTimeout(done, 30000))).then(() => {
        if (navCopyRefreshes.get(target.path) === refresh) navCopyRefreshes.delete(target.path);
      }));
      return kept;
    }
    // This page comes from the network, so an older background refresh says nothing about it.
    if (target) navCopyRefreshes.delete(target.path);
    const prefetched = takePrefetched(request).catch(() => null);
    const network = (async () => (await earlyFetch) || (await prefetched) || (await preload) || (await fetch(request)))();
    const { response, reader } = await networkOrReader(event, target, network);
    // The site is updating (its wait page): show what this device keeps, like offline; else the wait page.
    if (!reader && response && response.status === 503 && response.headers.get("X-V3-Wait") === "1") {
      return (await offlineFallback(request)) || response;
    }
    if (target && !reader && keepable(response)) event.waitUntil(keepCopy(target, response.clone()).catch(() => {}));
    return response;
  } catch (error) {
    const page = (await offlineFallback(request)) || (await notOnDevicePage(request));
    if (page) return page;
    throw error;
  }
}

self.addEventListener("message", (event) => {
  if (event.data && event.data.type === "nav-copy-status" && typeof event.data.path === "string" && event.ports[0]) {
    const port = event.ports[0];
    const refresh = navCopyRefreshes.get(event.data.path);
    if (!refresh) { port.postMessage({ type: "nav-copy-status", version: null }); return; }
    event.waitUntil(refresh.then((version) => port.postMessage({ type: "nav-copy-status", version: version || null })));
    return;
  }
  if (event.data && event.data.type === "warm-nav-copies") {
    const extra = Array.isArray(event.data.extra) ? event.data.extra.filter((address) => typeof address === "string") : [];
    if (!navCopyWarming) {
      navCopyWarming = warmNavCopies(extra).catch(() => 0).finally(() => { navCopyWarming = null; });
    }
    event.waitUntil(navCopyWarming);
    return;
  }
  if (event.data && event.data.type === "prefetch-page" && typeof event.data.url === "string") {
    const started = prefetchPage(event.data.url);
    if (started) event.waitUntil(started);
    return;
  }
  if (event.data && event.data.type === "early-fetch" && typeof event.data.url === "string") {
    const started = startEarlyFetch(event.data.url);
    // Keep the worker alive until the response arrives; the navigation picks it up.
    if (started) event.waitUntil(started);
    return;
  }
  if (event.data && event.data.type === "refresh-offline-reader") {
    event.waitUntil((async () => {
      try {
        if (!event.data.force && await currentRevision() === await storedRevision()) {
          if (event.ports[0]) event.ports[0].postMessage({ type: "offline-reader-refreshed", status: "unchanged", cacheName: CACHE_NAME });
          return;
        }
        await refreshOfflineReader(Array.isArray(event.data.urls) ? event.data.urls : []);
        if (event.ports[0]) event.ports[0].postMessage({ type: "offline-reader-refreshed", status: "ready", cacheName: CACHE_NAME });
      } catch (error) {
        console.error("[offline reading] reader refresh failed", Object.assign(workerDetails(), errorDetails(error)));
        if (event.ports[0]) event.ports[0].postMessage(Object.assign({ type: "offline-reader-refreshed", status: "error" }, errorDetails(error)));
        throw error;
      }
    })());
  }
});
self.addEventListener("fetch", (event) => {
  if (event.request.mode === "navigate") {
    event.respondWith(networkFirstNavigation(event));
    return;
  }
  if (!cacheableRequest(event.request)) return;
  event.respondWith((async () => {
    const cached = await cachedResponse(await caches.open(CACHE_NAME), event.request.url);
    return cached || fetch(event.request);
  })());
});

// Notifications (push_subscribe): show every push, because iPhone stops delivering to a site
// that receives a push without showing one. The payload is the server's JSON (title, body,
// url, tag); anything unreadable still shows a plain notice.
function pushNotice(event) {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (error) { data = {}; }
  if (!data || typeof data !== "object") data = {};
  let url = "/";
  try {
    const target = new URL(typeof data.url === "string" ? data.url : "/", self.location.origin);
    if (target.origin === self.location.origin) url = target.pathname + target.search + target.hash;
  } catch (error) { url = "/"; }
  const options = {
    body: typeof data.body === "string" ? data.body : "Something new",
    icon: "/assets/app-icon-192.png",
    data: { url }
  };
  if (typeof data.tag === "string" && data.tag) options.tag = data.tag;
  return { title: typeof data.title === "string" && data.title ? data.title : "ZenMemes", options };
}
self.addEventListener("push", (event) => {
  const notice = pushNotice(event);
  event.waitUntil(self.registration.showNotification(notice.title, notice.options));
});
// The page a tap opens. With no network, a page that has no offline copy (a DM conversation,
// Unread) gives way to the home page, which is the offline reader.
function noticeTapUrl(data) {
  let url;
  try { url = new URL((data && data.url) || "/", self.location.origin); } catch (error) { url = new URL("/", self.location.origin); }
  if (url.origin !== self.location.origin) url = new URL("/", self.location.origin);
  if (self.navigator && self.navigator.onLine === false && !supportsOfflineNavigation(url)) url = new URL("/", self.location.origin);
  return url.href;
}

// An open app window is brought to the front and sent to the page; navigate() is not
// available everywhere (nor for a window this worker doesn't control), so the page is
// asked to go there itself (pwa_registration.js). With no window, a new one opens there.
async function openNoticePage(url) {
  const windows = (await self.clients.matchAll({ type: "window", includeUncontrolled: true }))
    .filter((client) => new URL(client.url).origin === self.location.origin && "focus" in client);
  if (!windows.length) return self.clients.openWindow(url);
  const open = windows.find((client) => client.url === url) || windows[0];
  let client = open;
  try { client = (await open.focus()) || open; } catch (error) { client = open; }
  if (client.url === url) return client;
  if (typeof client.navigate === "function") {
    try {
      const moved = await client.navigate(url);
      if (moved) return moved;
    } catch (error) { /* fall through to asking the page */ }
  }
  client.postMessage({ type: "open-url", url: new URL(url).pathname + new URL(url).search + new URL(url).hash });
  return client;
}

self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  event.waitUntil(openNoticePage(noticeTapUrl(event.notification.data)));
});
