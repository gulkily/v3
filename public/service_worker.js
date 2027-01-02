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
// Offline images (offline_images): small copies of recent images, saved one by one from numbered
// packs. Kept across reader updates, like the hashed assets.
const IMAGE_CACHE = CACHE_PREFIX + "images";
const IMAGE_PACK_URL = "/offline/images/";
const IMAGE_URL = "/offline/image/";
const IMAGE_STATE_KEY = "/__offline_images_state__";
const IMAGE_ERROR_KEY = "/__offline_images_error__";

// A first install caches only the reader shell so the worker activates at once (Chrome's
// install offer waits for it); the page then asks for the full refresh. On a private site
// the shell needs a member's session, and a refusal doesn't stop the install. An update keeps
// the full refresh here so an installed copy never loses its snapshot.
// An update is judged by the reader's own caches: the page writes the kept-copy cache before
// any worker exists (nav_cached_copy.js), and it says nothing about an installed reader
// (owa_install_fix: taking it for one sent first installs into the full refresh).
function isReaderCacheName(name) {
  return isOwnedCacheName(name) && name !== CACHE_PREFIX + "nav-copy" && name !== CACHE_PREFIX + "assets" && name !== CACHE_PREFIX + "toys" && name !== CACHE_PREFIX + "images";
}

self.addEventListener("install", (event) => event.waitUntil((async () => {
  try {
    if ((await caches.keys()).some(isReaderCacheName)) {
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
// A new version drops the old reader cache but keeps kept copies and the hashed assets they
// name (owa_never_blank): a copy from the old version still draws from the device, and the
// network refreshes it as usual. Hashed assets that no kept page names are dropped.
async function pruneAssets() {
  if (!(await caches.has(ASSET_CACHE))) return;
  const named = new Set();
  if (await caches.has(NAV_COPY_CACHE)) {
    const copies = await caches.open(NAV_COPY_CACHE);
    for (const request of await copies.keys()) {
      if (isCopyControlKey(request.url)) continue;
      const copy = await copies.match(request.url);
      if (copy) for (const url of pageAssets(await copy.text())) named.add(url);
    }
  }
  if (await caches.has(TOY_CACHE)) {
    const toys = await caches.open(TOY_CACHE);
    for (const request of await toys.keys()) {
      if (toyAddress(new URL(request.url)) === null) continue;
      for (const url of pageAssets(await (await toys.match(request.url)).text())) named.add(url);
    }
  }
  const assets = await caches.open(ASSET_CACHE);
  for (const request of await assets.keys()) {
    if (!named.has(request.url)) await assets.delete(request.url);
  }
}

self.addEventListener("activate", (event) => event.waitUntil((async () => {
  const names = await caches.keys();
  const kept = new Set([CACHE_NAME, NAV_COPY_CACHE, ASSET_CACHE, TOY_CACHE, IMAGE_CACHE]);
  await Promise.all(names.filter((name) => isOwnedCacheName(name) && !kept.has(name)).map((name) => caches.delete(name)));
  await pruneAssets().catch(() => {});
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

// Images are optional: one that fails (a missing launch image answered 404 in production and
// failed every install, owa_install_fix) is skipped and named in the error log. Pages,
// stylesheets, scripts and the manifest stay required, so a broken reader still fails loudly.
const OPTIONAL_RESOURCE = /\.(?:png|jpe?g|gif|svg|webp|ico)$/i;

// Saving for offline keeps what arrives (owa_refresh_once): each file is saved as soon as it
// downloads, at most REFRESH_PARALLEL at a time, and a content-hashed file already saved is not
// downloaded again (it never changes). An interrupted refresh therefore resumes where it stopped.
// The pages (`alreadyFetched`) are saved last, only after every required file, so a saved shell
// never points at scripts that aren't there.
const REFRESH_PARALLEL = 6;

async function refreshResources(urls, alreadyFetched = [], progress = null) {
  const skipped = [];
  const cache = await caches.open(CACHE_NAME);
  const queue = [...new Set(urls)];
  if (progress) progress.total += queue.length + alreadyFetched.length;
  let failure = null;
  const worker = async () => {
    while (queue.length && !failure) {
      const url = queue.shift();
      try {
        const address = new URL(url, self.location.origin);
        if (!(isHashedAsset(address) && await cachedResponse(cache, url))) {
          const response = await fetchOfflineResource(url, "cache resource");
          await cache.put(cacheKey(url), response);
        }
      } catch (error) {
        if (!OPTIONAL_RESOURCE.test(new URL(url, self.location.origin).pathname)) { failure = failure || error; break; }
        skipped.push(url + " (" + (error.status ? "HTTP " + error.status : errorDetails(error).errorMessage) + ")");
      }
      if (progress) progress.done += 1;
    }
  };
  await Promise.all(Array.from({ length: REFRESH_PARALLEL }, worker));
  if (skipped.length) console.error("[offline reading] skipped optional files", Object.assign(workerDetails(), { skipped }));
  if (failure) throw failure;
  for (const [url, response] of alreadyFetched) {
    await cache.put(cacheKey(url), response.clone());
    if (progress) progress.done += 1;
  }
}

async function refreshOfflineReader(extraUrls, progress = null) {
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
  ], progress);
  if (progress) progress.total += 1;
  const snapshotSaved = await refreshSnapshot();
  if (progress) progress.done += 1;
  // The revision covers the pages currentRevision() checks; the not-on-device page is optional.
  // Without any saved snapshot the refresh isn't complete: leave the revision so the next request
  // tries again (snapshot_retry), instead of answering "unchanged" until the next deploy.
  if (snapshotSaved) await storeRevision(await revisionFromBodies(shellBodies.slice(0, 5)));
  // After the archive, so a refresh that fails here still leaves the text saved.
  await refreshImages();
}

// Offline images (offline_images). The site keeps small copies of recent images in numbered
// packs: /offline/images/1.pack, 2.pack, ... Images are added to the end of the newest pack; a
// full pack is closed and the next number starts. This device remembers its newest pack and its
// place in it, and asks only for the part after that place: one request for each refresh, two
// when a pack closed. It keeps the images of the newest packs (the server says how many) and
// deletes older ones. An entry is one line, "<kind> <sha256> <type> <length>", then the bytes:
// Image (a copy), Blank (a removed copy: skipped), Gone (delete that image from this device).
// Search aliases: offline images, image packs, pack download.
const IMAGE_ENTRY = /^(Image|Blank|Gone) ([a-f0-9]{64}) (webp|png|jpg|-) (0|[1-9][0-9]*)$/;
const IMAGE_TYPES = { webp: "image/webp", png: "image/png", jpg: "image/jpeg" };

// The kept reader shell says whether its site saves images (FORUM_OFFLINE_IMAGES_ENABLED).
async function readerSavesImages() {
  const shell = await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_READER_URL);
  return Boolean(shell) && (await shell.text()).includes('data-offline-images="1"');
}

// { pack, place }: the newest pack this device has, and how many of its bytes. Null before the first download.
async function imageState(images) {
  const saved = await images.match(IMAGE_STATE_KEY);
  const text = saved ? await saved.text() : "";
  const pack = /^Pack: ([1-9][0-9]*)$/m.exec(text);
  const place = /^Place: (0|[1-9][0-9]*)$/m.exec(text);
  return pack && place ? { pack: Number(pack[1]), place: Number(place[1]) } : null;
}

function saveImageState(images, state) {
  return images.put(IMAGE_STATE_KEY, new Response("Pack: " + state.pack + "\nPlace: " + state.place + "\n"));
}

// Deletes the saved images that `drop` says yes to (it gets the image's pack number).
async function dropImages(images, drop) {
  for (const request of await images.keys()) {
    if (!new URL(request.url).pathname.startsWith(IMAGE_URL)) continue;
    const saved = await images.match(request);
    if (saved && drop(Number(saved.headers.get("X-Offline-Pack")))) await images.delete(request);
  }
}

// Saves every whole entry in `bytes` and returns how many bytes those entries took. An entry
// that is cut off at the end is left for the next request. A line that is not an entry throws.
async function saveImageEntries(images, bytes, pack) {
  const decoder = new TextDecoder();
  let offset = 0;
  while (offset < bytes.length) {
    const end = bytes.indexOf(10, offset);
    if (end === -1) {
      if (bytes.length - offset > 120) throw new Error("bad entry at " + offset);
      break;
    }
    const entry = IMAGE_ENTRY.exec(decoder.decode(bytes.subarray(offset, end)));
    if (!entry) throw new Error("bad entry at " + offset);
    const length = Number(entry[4]);
    if (end + 1 + length > bytes.length) break;
    const address = IMAGE_URL + entry[2];
    if (entry[1] === "Image") {
      await images.put(address, new Response(bytes.slice(end + 1, end + 1 + length), {
        headers: { "Content-Type": IMAGE_TYPES[entry[3]] || "application/octet-stream", "X-Offline-Pack": String(pack) }
      }));
    } else if (entry[1] === "Gone") {
      await images.delete(address);
    }
    offset = end + 1 + length;
  }
  return offset;
}

// One pack request. Null when the site has no such pack.
async function fetchImagePack(name, from) {
  const response = await fetch(new Request(IMAGE_PACK_URL + name + ".pack?from=" + from, { credentials: "same-origin", cache: "no-store" }));
  if (response.status === 404) return null;
  if (!response.ok) { const error = new Error("HTTP " + response.status); error.status = response.status; throw error; }
  const number = (header) => Number(response.headers.get(header));
  const pack = number("X-Offline-Pack");
  if (!(pack >= 1)) throw new Error("the answer does not name its pack");
  return {
    pack,
    closed: response.headers.get("X-Offline-Pack-Closed") === "yes",
    newest: number("X-Offline-Pack-Newest") || pack,
    size: number("X-Offline-Pack-Size"),
    keep: number("X-Offline-Packs-On-Device") || 2,
    bytes: new Uint8Array(await response.arrayBuffer())
  };
}

async function refreshImages() {
  const reader = await caches.open(CACHE_NAME);
  try {
    if (!(await readerSavesImages())) { await caches.delete(IMAGE_CACHE); await reader.delete(cacheKey(IMAGE_ERROR_KEY)); return; }
    const images = await caches.open(IMAGE_CACHE);
    let state = await imageState(images);
    // Each round is one request. A pack that closed, or a first download, takes a few rounds.
    for (let round = 0; round < 8; round++) {
      const from = state ? state.place : 0;
      const answer = await fetchImagePack(state ? String(state.pack) : "newest", from);
      if (!answer || (state && answer.size < state.place)) {
        // No such pack, or the pack is shorter than this device's place: the site made its packs
        // again (the flag went off and on). Start over; with no packs at all there is nothing to save.
        await dropImages(images, () => true);
        await images.delete(IMAGE_STATE_KEY);
        if (!state) break;
        state = null;
        continue;
      }
      let taken;
      try {
        taken = await saveImageEntries(images, answer.bytes, answer.pack);
      } catch (error) {
        // This pack cannot be read from this place: drop its images and read it from the start next time.
        await dropImages(images, (pack) => pack === answer.pack);
        await saveImageState(images, { pack: answer.pack, place: 0 });
        throw error;
      }
      const oldestKept = Math.max(1, answer.newest - answer.keep + 1);
      if (!state) {
        // First download: the newest pack is saved; now the closed packs before it that a device keeps.
        for (let pack = answer.pack - 1; pack >= oldestKept; pack--) {
          const earlier = await fetchImagePack(String(pack), 0);
          if (earlier) await saveImageEntries(images, earlier.bytes, earlier.pack);
        }
      }
      state = { pack: answer.pack, place: from + taken };
      await saveImageState(images, state);
      if (!(answer.closed && answer.newest > answer.pack)) break;
      // This pack is closed: go on to the next one. A device far behind skips to the oldest pack it keeps.
      await dropImages(images, (pack) => pack < oldestKept);
      state = { pack: Math.max(answer.pack + 1, oldestKept), place: 0 };
      await saveImageState(images, state);
    }
    await reader.delete(cacheKey(IMAGE_ERROR_KEY));
  } catch (error) {
    // The text is saved and the images stay as they were; the failure is named and the next refresh tries again.
    const reason = error && error.status ? "HTTP " + error.status : errorDetails(error).errorName + ": " + errorDetails(error).errorMessage;
    await reader.put(cacheKey(IMAGE_ERROR_KEY), new Response(new Date().toISOString() + " | " + reason)).catch(() => {});
  }
}

// A saved image, for the offline reader. Not on this device: 404, and the reader shows its text line.
async function savedImage(url) {
  return (await (await caches.open(IMAGE_CACHE)).match(url.pathname)) || new Response("", { status: 404 });
}

// The last failed snapshot download, kept beside the snapshot so Offline Reading can name it
// (snapshot_retry). Cleared when a snapshot is saved.
const SNAPSHOT_ERROR_KEY = "/__offline_snapshot_error__";

async function hasSnapshot() {
  return Boolean(await cachedResponse(await caches.open(CACHE_NAME), SNAPSHOT_URL));
}

// Whether a snapshot is saved afterwards: a new one, or the one kept from before.
async function refreshSnapshot() {
  const cache = await caches.open(CACHE_NAME);
  try {
    const update = await fetchOfflineResource(UPDATE_URL, "offline update");
    await cache.put(cacheKey(UPDATE_URL), update.clone());
  } catch (error) {
    // A compact update is optional; retain the last saved database.
  }
  try {
    const response = await fetchOfflineResource(SNAPSHOT_URL, "offline snapshot");
    await cache.put(cacheKey(SNAPSHOT_URL), response.clone());
    await cache.delete(cacheKey(SNAPSHOT_ERROR_KEY));
    return true;
  } catch (error) {
    // The reader shell and assets stay usable; the failure is named and the next refresh tries again.
    const reason = error && error.status ? "HTTP " + error.status : errorDetails(error).errorName + ": " + errorDetails(error).errorMessage;
    await cache.put(cacheKey(SNAPSHOT_ERROR_KEY), new Response(new Date().toISOString() + " | " + reason)).catch(() => {});
    return hasSnapshot();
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

// Recent from the saved archive (offline_public_navigation): offline only, after a kept copy.
// It is not in supportsOfflineNavigation, so Recent online is never answered by the reader.
function recentAddress(url) {
  return url.pathname === "/recent" || url.pathname === "/recent/";
}

// The kept reader shell says whether its site draws Recent (FORUM_OFFLINE_RECENT_ENABLED).
async function readerDrawsRecent(cache) {
  const shell = await cachedResponse(cache, OFFLINE_READER_URL);
  return Boolean(shell) && (await shell.text()).includes('data-offline-recent="1"');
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
const PREFETCH_LIMIT = 30;
const PREFETCH_AT = "X-V3-Prefetched-At";
const PREFETCH_KEEP = "X-V3-Prefetch-Keep";
// A write from this browser (a flag switched, a post, sign-out) can change any page: copies
// fetched before it are not used, and none is fetched until the write has had time to land.
const PREFETCH_AFTER_WRITE_MS = 3000;
let lastWriteAt = 0;
const prefetchesRunning = new Map();

function prefetchFresh(response) {
  const at = Number(response && response.headers.get(PREFETCH_AT));
  const keep = Number(response && response.headers.get(PREFETCH_KEEP)) || PREFETCH_KEEP_MS;
  return Number.isFinite(at) && at > 0 && at > lastWriteAt && Date.now() - at < keep;
}

function prefetchPage(href, keepMs) {
  let url;
  try { url = new URL(href, self.location.origin); } catch (error) { return null; }
  if (url.origin !== self.location.origin || self.navigator.onLine === false) return null;
  if (Date.now() - lastWriteAt < PREFETCH_AFTER_WRITE_MS) return null;
  url.hash = "";
  if (prefetchesRunning.has(url.href)) return prefetchesRunning.get(url.href);
  const startedAt = Date.now();
  const running = (async () => {
    const cache = await caches.open(PREFETCH_CACHE);
    if (prefetchFresh(await cache.match(url.href))) return;
    const response = await fetch(url.href, { credentials: "same-origin", headers: { Accept: "text/html" } });
    if (!keepable(response) || lastWriteAt >= startedAt) return;
    const headers = new Headers(response.headers);
    headers.set(PREFETCH_AT, String(startedAt));
    if (keepMs > 0) headers.set(PREFETCH_KEEP, String(Math.min(keepMs, PREFETCH_KEEP_MS)));
    await cache.put(url.href, new Response(await response.blob(), { status: response.status, statusText: response.statusText, headers }));
    const kept = await cache.keys();
    for (const request of kept.slice(0, Math.max(0, kept.length - PREFETCH_LIMIT))) await cache.delete(request);
  })().catch(() => {}).finally(() => prefetchesRunning.delete(url.href));
  prefetchesRunning.set(url.href, running);
  return running;
}

// Several pages ahead (the Tools page): one request at a time, so the server never answers more
// than one of them at once. A second ask while a list is running adds nothing.
let prefetchList = null;
function prefetchPages(hrefs, keepMs) {
  if (!prefetchList) {
    prefetchList = (async () => {
      for (const href of hrefs.slice(0, PREFETCH_LIMIT)) await prefetchPage(href, keepMs);
    })().finally(() => { prefetchList = null; });
  }
  return prefetchList;
}

// Requests that change something. The deploy page's own checks run on every operator page and
// change nothing a reader sees, so they don't count.
function noteWrite(request) {
  if (request.method === "GET" || request.method === "HEAD") return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin || url.pathname === "/tools/deploy/") return;
  lastWriteAt = Date.now();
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
// Installed app never opens blank (owa_never_blank): the device answers before the network.
// A page with no kept copy gets the reader or Still loading at once; nothing waits first.
const INSTANT_FALLBACK_MS = 0;
const INSTANT_KEPT_LIMIT = 150;

// Which navigations the copy machinery handles. `instant` says the installed app is in instant
// mode; `target` is set for pages that are kept: navbar pages, and in instant mode every page
// the app opens (owa_never_blank), except the device's own offline and compose pages. Pages the
// server marks no-store are still never kept (`keepable`).
async function navCopyMode(request) {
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
  const devicePage = url.pathname.startsWith("/offline") || url.pathname.startsWith("/tools/outbox") || Boolean(composePageFor(url))
    // A toy's page is kept with its files, or not at all (keepToys).
    || Boolean(toyAddress(url));
  url.hash = "";
  const target = paths.includes(url.pathname) || reader || (instant && !devicePage)
    ? { cache, key: url.href, path: url.pathname + url.search, reader }
    : null;
  return { instant, target, devicePage };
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
  // In the installed app, threads linked from the page are kept too (reader_online_preview), so a
  // tap on one opens the thread page itself from the device instead of the offline reader.
  const instant = Boolean(await cache.match(cacheKey(INSTANT_LAUNCH_KEY)));
  const wanted = (address) => {
    const pathname = new URL(address, self.location.origin).pathname;
    return paths.includes(pathname) || (instant && /^\/threads\/[^/]+\/?$/.test(pathname));
  };
  const addresses = [...new Set([...paths, ...extra.filter(wanted)])];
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

// Assets with a content hash in their name (site.52090f10cbde.css) never change, so a copy of
// one is good for as long as anything names it (owa_never_blank). A kept page's stylesheets and
// scripts are kept with it, so the page draws from the device even when the browser never
// loaded them: a page first shown as the reader or Still loading was never drawn itself.
const ASSET_CACHE = CACHE_PREFIX + "assets";
const HASHED_ASSET = /^\/assets\/[^?#]+\.[0-9a-f]{12}\.[a-z0-9]+$/i;

function isHashedAsset(url) {
  return url.origin === self.location.origin && HASHED_ASSET.test(url.pathname);
}

function pageAssets(html) {
  return [...new Set([...html.matchAll(/<(?:link|script)\b[^>]*\s(?:href|src)="([^"]+)"/g)]
    .map((match) => { try { return new URL(match[1], self.location.origin); } catch (error) { return null; } })
    .filter((url) => url && !url.search && isHashedAsset(url))
    .map((url) => url.href))];
}

async function keepAssets(urls) {
  if (!urls.length) return;
  const cache = await caches.open(ASSET_CACHE);
  const main = await caches.open(CACHE_NAME);
  await Promise.all(urls.map(async (url) => {
    if ((await cache.match(url)) || (await cachedResponse(main, url))) return;
    const response = await fetch(url, { credentials: "same-origin" });
    if (response.ok) await cache.put(url, response);
  }));
}

// Toys (toy_packs): the Toys page, each toy's own page and the one document it runs, kept
// together so a toy plays with no connection. A toy is saved by default; the ones the reader
// turned off are listed under TOYS_OFF_KEY. A toy's page is stored after its document and the
// page's assets, so a kept page always plays. A toy that reads a thread (toy_data) has the last
// list the site gave kept with it; the toy plays without one.
const TOY_CACHE = CACHE_PREFIX + "toys";
const TOYS_URL = "/toys/";
const TOYS_OFF_KEY = "/__toys_off__";
const TOYS_CHECKED_KEY = "/__toys_checked__";
const TOYS_ERROR_KEY = "/__toys_error__";
const TOY_KEPT_AS = "X-V3-Toy-Kept-As";
const TOYS_FRESH_MS = 5 * 60 * 1000;
const TOY_FILE = /^\/assets\/toys\/([a-z][a-z0-9-]*)-[0-9a-f]{12}\/[a-z]+\.[a-z]+$/;
const TOY_LIST = /^\/toys\/([a-z][a-z0-9-]*)\/data\.txt$/;
const TOY_LIST_HEADER = "Toy-Data: 1";
// Less than the toy page waits for its list (toys.js), so a kept list arrives in time.
const TOY_LIST_LIMIT_MS = 2000;

// "" for the Toys page, the toy's name for its own page, null for anything else.
function toyAddress(url) {
  const match = url.pathname.match(/^\/toys(?:\/([a-z][a-z0-9-]*)?)?\/?$/);
  return match ? match[1] || "" : null;
}

function toyPageKey(slug) {
  return cacheKey(slug === "" ? TOYS_URL : TOYS_URL + slug + "/");
}

async function toyCache() {
  return (await caches.has(TOY_CACHE)) ? caches.open(TOY_CACHE) : null;
}

async function keptToyFile(href) {
  const cache = await toyCache();
  return cache ? (await cache.match(href)) || null : null;
}

async function keptToyPage(slug) {
  const cache = await toyCache();
  const page = cache ? await cache.match(toyPageKey(slug)) : null;
  // The browser can clear one file and leave another: a page without its document doesn't play.
  if (page && slug !== "" && !(await cache.match(cacheKey(toyDocument(await page.clone().text()))))) return null;
  return page || null;
}

function toyDocument(html) {
  const match = html.match(/ data-toy-document="([^"]+)"/);
  return match ? match[1] : "";
}

function listedToys(html) {
  return [...html.matchAll(/ data-toy="([a-z][a-z0-9-]*)" data-toy-document="([^"]+)" data-toy-icon="([^"]+)" data-toy-thread="([^"]*)"(?: data-toy-data="([^"]+)")?/g)]
    .map((match) => ({ slug: match[1], document: match[2], icon: match[3], thread: match[4], list: match[5] || "" }));
}

// The list as the site answers it now, or null: a sign-in page, a wait page or an error is not a list.
async function fetchToyList(address, signal) {
  const response = await fetch(cacheKey(address), { credentials: "omit", cache: "no-store", signal });
  if (!response.ok) return null;
  const text = await response.text();
  if (text.split("\n")[0] !== TOY_LIST_HEADER) return null;
  return new Response(text, { status: 200, headers: { "Content-Type": response.headers.get("Content-Type") || "text/plain; charset=utf-8" } });
}

// Keeps the list only beside a kept toy, so turning a toy off leaves nothing of it.
async function keepToyList(address, list) {
  const cache = await toyCache();
  const slug = (new URL(cacheKey(address)).pathname.match(TOY_LIST) || [])[1];
  if (cache && slug && await cache.match(toyPageKey(slug))) await cache.put(cacheKey(address), list);
}

// The toy page asks for its list: the newest when the site answers soon, else the last one kept.
async function toyList(event) {
  const address = event.request.url;
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TOY_LIST_LIMIT_MS);
  let fresh = null;
  try {
    fresh = await fetchToyList(address, controller.signal);
  } catch (error) { /* offline or slow */ }
  clearTimeout(timer);
  if (fresh) {
    event.waitUntil(keepToyList(address, fresh.clone()).catch(() => {}));
    return fresh;
  }
  return (await keptToyFile(cacheKey(address))) || new Response("", { status: 504, statusText: "No list" });
}

async function toysOff() {
  const cache = await toyCache();
  const kept = cache ? await cache.match(cacheKey(TOYS_OFF_KEY)) : null;
  return new Set(kept ? (await kept.text()).split("\n").filter(Boolean) : []);
}

// What this device holds, read from the cache each time: "saved" or "off" by toy name.
async function toyStates() {
  const states = {};
  for (const slug of await toysOff()) states[slug] = "off";
  const cache = await toyCache();
  for (const request of cache ? await cache.keys() : []) {
    const slug = toyAddress(new URL(request.url));
    if (slug && !states[slug] && await keptToyPage(slug)) states[slug] = "saved";
  }
  return states;
}

// The Toys page says which toys are saved before it is painted, so the marks never change in view.
async function withToyStates(response) {
  if (!response || !response.ok || !/text\/html/i.test(response.headers.get("Content-Type") || "")) return response;
  const states = await toyStates().catch(() => null);
  if (!states) return response;
  const html = (await response.text())
    .replace(/ data-toy="([a-z][a-z0-9-]*)"/g, (whole, slug) => whole + ' data-toy-state="' + (states[slug] || "missing") + '"')
    .replace(/ data-toy-keep="([a-z][a-z0-9-]*)" checked/g, (whole, slug) => (states[slug] === "off" ? ' data-toy-keep="' + slug + '"' : whole));
  return new Response(html, { status: response.status, statusText: response.statusText, headers: response.headers });
}

async function tellToyStates() {
  const states = await toyStates();
  for (const client of await self.clients.matchAll({ type: "window" })) client.postMessage({ type: "toy-states", states });
}

// Drops a toy's page and documents, or with `current` only its documents from older versions.
async function forgetToy(cache, slug, current = null) {
  for (const request of await cache.keys()) {
    const url = new URL(request.url);
    const file = url.pathname.match(TOY_FILE);
    const document = file && file[1] === slug && url.pathname.endsWith("/toy.txt") && url.pathname !== current;
    const list = (url.pathname.match(TOY_LIST) || [])[1] === slug;
    if (document || (current === null && (toyAddress(url) === slug || list))) await cache.delete(request);
  }
}

async function saveToyFile(cache, address) {
  if (await cache.match(cacheKey(address))) return;
  const response = await fetch(cacheKey(address), { credentials: "same-origin" });
  if (!response.ok) throw new Error("HTTP " + response.status + " for " + address);
  await cache.put(cacheKey(address), response);
}

// What the panel for writing about a toy loads when it opens. The toy plays without it.
function toyWritingFiles(html) {
  return pageAssets((html.match(/<link itemprop="toy-writing" [^>]*>/g) || []).join(""));
}

// The newest list for a toy that reads a thread; none kept for a toy that doesn't (any more).
// A list that can't be fetched now leaves the last one: the toy is saved all the same.
async function saveToyList(cache, toy) {
  if (!toy.list) {
    for (const request of await cache.keys()) {
      if ((new URL(request.url).pathname.match(TOY_LIST) || [])[1] === toy.slug) await cache.delete(request);
    }
    return;
  }
  const list = await fetchToyList(toy.list).catch(() => null);
  if (list) await cache.put(cacheKey(toy.list), list);
}

// The page changes with the site's version, the toy's thread and whether it reads one; the
// document only with the toy.
async function saveToy(cache, toy, version) {
  const as = version + " " + toy.document + " " + toy.thread + (toy.list ? " " + toy.list : "");
  const kept = await keptToyPage(toy.slug);
  if (kept && kept.headers.get(TOY_KEPT_AS) === as) {
    await saveToyList(cache, toy);
    return keepAssets(toyWritingFiles(await kept.text()));
  }
  const page = await fetchOfflineResource(TOYS_URL + toy.slug + "/", "toy page");
  const html = await page.text();
  if (toyDocument(html) !== toy.document) throw new Error("The toy changed while it was being saved.");
  const writing = toyWritingFiles(html);
  await keepAssets(pageAssets(html).filter((url) => !writing.includes(url)));
  await saveToyFile(cache, toy.document);
  const headers = new Headers(page.headers);
  headers.set(TOY_KEPT_AS, as);
  await cache.put(toyPageKey(toy.slug), new Response(html, { status: page.status, statusText: page.statusText, headers }));
  await forgetToy(cache, toy.slug, toy.document);
  await saveToyList(cache, toy);
  await keepAssets(writing);
}

// Saves every toy the site lists and the reader hasn't turned off; drops the ones no longer listed.
async function keepToys(force) {
  if (self.navigator.onLine === false) return;
  const known = await toyCache();
  const checked = known ? await known.match(cacheKey(TOYS_CHECKED_KEY)) : null;
  if (!force && checked && Date.now() - Number(await checked.text()) < TOYS_FRESH_MS) return;
  let list;
  try {
    list = await fetchOfflineResource(TOYS_URL, "toys page");
  } catch (error) {
    // The site has no toys any more.
    if (error.status === 404) await caches.delete(TOY_CACHE);
    return "Toys page: " + errorDetails(error).errorName + ": " + errorDetails(error).errorMessage;
  }
  const html = await list.text();
  const toys = listedToys(html);
  if (!toys.length) return; // a sign-in or wait page, not the list
  const version = await pageVersion(new Response(html));
  const cache = await caches.open(TOY_CACHE);
  const off = await toysOff();
  const failed = [];
  for (const toy of toys) {
    try {
      await saveToyFile(cache, toy.icon);
      if (off.has(toy.slug)) await forgetToy(cache, toy.slug);
      else await saveToy(cache, toy, version);
    } catch (error) {
      failed.push(toy.slug + ": " + errorDetails(error).errorName + ": " + errorDetails(error).errorMessage);
    }
  }
  const icons = new Set(toys.map((toy) => toy.icon));
  for (const request of await cache.keys()) {
    const url = new URL(request.url);
    const slug = toyAddress(url) || (url.pathname.match(TOY_FILE) || [])[1] || (url.pathname.match(TOY_LIST) || [])[1];
    if (slug && !toys.some((toy) => toy.slug === slug)) await cache.delete(request);
    else if (/\/icon\.[a-z]+$/.test(url.pathname) && !icons.has(url.pathname)) await cache.delete(request);
  }
  await keepAssets(pageAssets(html)).catch((error) => failed.push("Toys page: " + errorDetails(error).errorMessage));
  await cache.put(toyPageKey(""), new Response(html, { status: list.status, statusText: list.statusText, headers: list.headers }));
  if (failed.length) {
    // Named on Offline Reading; the next page load tries again.
    await cache.put(cacheKey(TOYS_ERROR_KEY), new Response(new Date().toISOString() + " | " + failed.join("; "))).catch(() => {});
    await cache.delete(cacheKey(TOYS_CHECKED_KEY));
    return failed.join("; ");
  }
  await cache.delete(cacheKey(TOYS_ERROR_KEY));
  await cache.put(cacheKey(TOYS_CHECKED_KEY), new Response(String(Date.now())));
}

// One at a time; a request that finds one running waits for it.
let toysKeeping = Promise.resolve();
function runKeepToys(force) {
  const run = toysKeeping.then(() => keepToys(force));
  toysKeeping = run.catch(() => {});
  return run;
}

// The Toys page's "Keep offline" switch. Answers with what went wrong, or null.
async function setToyOffline(slug, keep) {
  await toysKeeping;
  const cache = await caches.open(TOY_CACHE);
  const off = await toysOff();
  if (keep) off.delete(slug); else off.add(slug);
  await cache.put(cacheKey(TOYS_OFF_KEY), new Response([...off].join("\n")));
  if (!keep) { await forgetToy(cache, slug); return null; }
  const failed = await runKeepToys(true);
  if ((await toyStates())[slug] === "saved") return null;
  return failed || (self.navigator.onLine === false ? "This device is offline." : "The toy was not saved.");
}

// Keep a fresh copy and the assets it names; past the limit, drop the copies stored longest ago.
async function keepCopy(target, response) {
  const html = await response.clone().text().catch(() => "");
  await target.cache.put(target.key, response);
  await keepAssets(pageAssets(html)).catch(() => {});
  const pages = (await target.cache.keys()).filter((request) => !isCopyControlKey(request.url));
  for (const request of pages.slice(0, Math.max(0, pages.length - INSTANT_KEPT_LIMIT))) await target.cache.delete(request);
}

// Installed app never waits blank (owa_launch_bound): an answer counts only once it is whole.
// An HTML body is read to the end, because headers can arrive in time while the page itself
// trickles in for half a minute; anything else (a redirect, an image) passes as it came.
// A rebuilt response is no longer "basic", so whether it may be kept is decided first.
async function wholeAnswer(response) {
  const keep = keepable(response);
  if (!response || response.type !== "basic" || response.redirected || !response.body
    || !/text\/html/i.test(response.headers.get("Content-Type") || "")) {
    return { response, keep };
  }
  const body = await response.arrayBuffer();
  return { response: new Response(body, { status: response.status, statusText: response.statusText, headers: response.headers }), keep };
}

// Answers that missed the limit, held for the next navigation to their address: the
// Still loading page reloads into one as soon as it lands. Kept LATE_ANSWER_MS after landing.
const LATE_ANSWER_MS = 60000;
const lateAnswers = new Map();

function holdLateAnswer(key, whole) {
  const entry = { at: Date.now(), landed: false, whole };
  entry.settled = whole.then((answer) => {
    entry.landed = true;
    entry.at = Date.now();
    return answer;
  }, () => {
    entry.landed = true;
    entry.at = Date.now();
    return null;
  });
  lateAnswers.set(key, entry);
  for (const [address, held] of lateAnswers) {
    if (held.landed && Date.now() - held.at >= LATE_ANSWER_MS) lateAnswers.delete(address);
  }
  return entry.settled;
}

// The held answer for this address, once. When the held request failed or the server answered
// with an error, LATE_FAILED says so: the reload then waits for the network and gets the usual
// offline or error page, instead of Still loading again (which would reload in a loop).
const LATE_FAILED = Symbol("late answer failed");
async function takeLateAnswer(request) {
  if (request.method !== "GET") return null;
  const key = new URL(request.url);
  key.hash = "";
  const entry = lateAnswers.get(key.href);
  if (!entry || !entry.landed) return null;
  lateAnswers.delete(key.href);
  if (Date.now() - entry.at >= LATE_ANSWER_MS) return null;
  const answer = await entry.settled;
  return answer && answer.response && answer.response.ok ? answer.response : LATE_FAILED;
}

// The Still loading page: the not-on-device page with its other card showing. The worker
// chooses the card before the page is delivered, so it looks final on first paint.
async function stillLoadingPage() {
  const cached = await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_MISSING_URL);
  if (!cached) return null;
  const html = (await cached.text())
    .replace('data-offline-missing-state="offline"', 'data-offline-missing-state="offline" hidden')
    .replace('data-offline-missing-state="slow" hidden', 'data-offline-missing-state="slow"')
    .replace(/<title>[^<]*/, "<title>Still loading");
  return new Response(html, { status: 200, headers: { "Content-Type": "text/html; charset=utf-8", "Cache-Control": "no-store" } });
}

// The whole network answer, or, if none came within the limit, the reader (reader routes) or
// the Still loading page (any other page). The network request goes on either way: a reader
// route keeps it as next time's copy, and any page holds it for the reload the page asks for.
async function boundedNetwork(event, mode, network) {
  const target = mode && mode.target;
  const whole = network.then(wholeAnswer);
  let timer;
  const late = new Promise((done) => { timer = setTimeout(() => done(null), INSTANT_FALLBACK_MS); });
  const outcome = await Promise.race([whole.then((answer) => ({ answer }), (error) => ({ error })), late]);
  clearTimeout(timer);
  if (outcome && outcome.error) throw outcome.error; // the usual offline fallback follows
  if (outcome) {
    if (target && outcome.answer.keep) event.waitUntil(keepCopy(target, outcome.answer.response.clone()).catch(() => {}));
    return outcome.answer.response;
  }
  const fallback = target && target.reader
    ? await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_READER_URL)
    : await stillLoadingPage();
  // A device with neither page cached waits for the network, as before.
  if (!fallback) {
    const answer = await whole;
    if (target && answer.keep) event.waitUntil(keepCopy(target, answer.response.clone()).catch(() => {}));
    return answer.response;
  }
  const key = new URL(event.request.url);
  key.hash = "";
  event.waitUntil(holdLateAnswer(key.href, whole).then((answer) => (
    target && answer && answer.keep ? keepCopy(target, answer.response.clone()) : null
  )).catch(() => {}));
  return fallback;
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
  if (request.method === "GET" && toyAddress(url) !== null) return keptToyPage(toyAddress(url));
  const fallbackUrl = (url.pathname === "/offline" || url.pathname === OFFLINE_HEALTH_URL)
    ? OFFLINE_HEALTH_URL
    : url.pathname === OFFLINE_OUTBOX_URL || url.pathname === "/tools/outbox"
      ? OFFLINE_OUTBOX_URL
    : supportsOfflineNavigation(url) ? OFFLINE_READER_URL : null;
  const cache = await caches.open(CACHE_NAME);
  if (!fallbackUrl && request.method === "GET" && recentAddress(url) && await readerDrawsRecent(cache)) {
    return (await cachedResponse(cache, OFFLINE_READER_URL)) || null;
  }
  if (!fallbackUrl) return null;
  return (await cachedResponse(cache, fallbackUrl)) || null;
}

// Offline with nothing kept for a same-origin page: the in-app not-on-device page, never the
// browser's error. Only when the network failed; a wait page or an error page from the server stays.
async function notOnDevicePage(request) {
  if (request.method !== "GET" || new URL(request.url).origin !== self.location.origin) return null;
  const page = (await cachedResponse(await caches.open(CACHE_NAME), OFFLINE_MISSING_URL)) || null;
  if (!page || !toyAddress(new URL(request.url))) return page;
  const html = (await page.text()).replace("<h1>Not on this device</h1>", "<h1>Not saved on this device</h1>");
  return new Response(html, { status: page.status, statusText: page.statusText, headers: page.headers });
}

async function networkFirstNavigation(event) {
  const request = event.request;
  // Settle the preload even when another response answers, so the browser does not cancel it noisily.
  const preload = event.preloadResponse ? Promise.resolve(event.preloadResponse).catch(() => undefined) : Promise.resolve(undefined);
  event.waitUntil(preload);
  try {
    // An answer that already landed for this address (Still loading reloading into it) is on
    // the device and fresh: serve it at once. boundedNetwork kept its copy when it landed.
    const landed = await takeLateAnswer(request).catch(() => null);
    if (landed && landed !== LATE_FAILED) return landed;
    const earlyFetch = takeEarlyFetch(request);
    const mode = await navCopyMode(request).catch(() => null);
    const target = mode ? mode.target : null;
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
    // Offline, or a retry after the held answer failed: the network decides at once, and a
    // failure falls through to the offline pages below.
    // The device's own pages (Offline Reading, the outbox, compose) are kept by the reader refresh:
    // in the installed app they open from the device at once, like a kept copy.
    if (mode && mode.instant && mode.devicePage) {
      const local = await offlineFallback(request).catch(() => null);
      if (local) return local;
    }
    if (mode && mode.instant && landed !== LATE_FAILED && self.navigator.onLine !== false) {
      // Installed app: the device answers at once (reader or Still loading) unless the whole
      // page is already here; boundedNetwork holds the network answer and keeps the copy.
      const response = await boundedNetwork(event, mode, network);
      if (response && response.status === 503 && response.headers.get("X-V3-Wait") === "1") {
        return (await offlineFallback(request)) || response;
      }
      return response;
    }
    const response = await network;
    // The site is updating (its wait page): show what this device keeps, like offline; else the wait page.
    if (response && response.status === 503 && response.headers.get("X-V3-Wait") === "1") {
      return (await offlineFallback(request)) || response;
    }
    if (target && keepable(response)) event.waitUntil(keepCopy(target, response.clone()).catch(() => {}));
    return response;
  } catch (error) {
    const page = (await offlineFallback(request)) || (await notOnDevicePage(request));
    if (page) return page;
    throw error;
  }
}

// The running reader refresh, shared by every request while it lasts (owa_refresh_once).
let readerRefresh = null;
function runReaderRefresh(extraUrls) {
  if (!readerRefresh) {
    const progress = { done: 0, total: 0 };
    progress.promise = refreshOfflineReader(extraUrls, progress)
      .finally(() => { if (readerRefresh === progress) readerRefresh = null; });
    readerRefresh = progress;
  }
  return readerRefresh.promise;
}

self.addEventListener("message", (event) => {
  if (event.data && event.data.type === "nav-copy-status" && typeof event.data.path === "string" && event.ports[0]) {
    const port = event.ports[0];
    const refresh = navCopyRefreshes.get(event.data.path);
    if (!refresh) { port.postMessage({ type: "nav-copy-status", version: null }); return; }
    event.waitUntil(refresh.then((version) => port.postMessage({ type: "nav-copy-status", version: version || null })));
    return;
  }
  // The Still loading page asks whether its address has an answer on the way (owa_launch_bound).
  // "ready" once it has landed (the page then reloads into it); "none" when nothing is held,
  // for example after the worker was restarted.
  if (event.data && event.data.type === "late-page-wait" && typeof event.data.url === "string" && event.ports[0]) {
    const port = event.ports[0];
    let key;
    try { key = new URL(event.data.url, self.location.origin); } catch (error) { key = null; }
    if (key) key.hash = "";
    const entry = key && key.origin === self.location.origin ? lateAnswers.get(key.href) : null;
    if (!entry) { port.postMessage({ type: "late-page", status: "none" }); return; }
    event.waitUntil(entry.settled.then((answer) => port.postMessage({
      type: "late-page",
      status: answer && answer.response && answer.response.ok ? "ready" : "failed"
    })));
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
  if (event.data && event.data.type === "keep-toys") {
    // After the navbar copies, so toys never hold up a page.
    event.waitUntil(Promise.resolve(navCopyWarming).then(() => runKeepToys(event.data.force === true)).then(tellToyStates));
    return;
  }
  if (event.data && event.data.type === "toy-offline" && typeof event.data.slug === "string" && event.ports[0]) {
    const port = event.ports[0];
    event.waitUntil(setToyOffline(event.data.slug, event.data.keep === true)
      .then(async (failed) => port.postMessage({ type: "toy-states", states: await toyStates(), error: failed }))
      .catch((error) => port.postMessage({ type: "toy-states", states: {}, error: errorDetails(error).errorName + ": " + errorDetails(error).errorMessage })));
    return;
  }
  if (event.data && event.data.type === "prefetch-page" && typeof event.data.url === "string") {
    const started = prefetchPage(event.data.url, Number(event.data.keepMs) || 0);
    if (started) event.waitUntil(started);
    return;
  }
  if (event.data && event.data.type === "prefetch-pages" && Array.isArray(event.data.urls)) {
    event.waitUntil(prefetchPages(event.data.urls.filter((url) => typeof url === "string"), Number(event.data.keepMs) || 0));
    return;
  }
  if (event.data && event.data.type === "early-fetch" && typeof event.data.url === "string") {
    const started = startEarlyFetch(event.data.url);
    // Keep the worker alive until the response arrives; the navigation picks it up.
    if (started) event.waitUntil(started);
    return;
  }
  // Offline Reading asks how far a running refresh has got (owa_refresh_once).
  if (event.data && event.data.type === "reader-refresh-status" && event.ports[0]) {
    event.ports[0].postMessage({
      type: "reader-refresh-status",
      running: Boolean(readerRefresh),
      done: readerRefresh ? readerRefresh.done : 0,
      total: readerRefresh ? readerRefresh.total : 0,
    });
    return;
  }
  if (event.data && event.data.type === "refresh-offline-reader") {
    event.waitUntil((async () => {
      try {
        // One refresh at a time: every page load asks, so a request that finds one running joins it.
        if (!readerRefresh && !event.data.force && await hasSnapshot() && await currentRevision() === await storedRevision()) {
          if (event.ports[0]) event.ports[0].postMessage({ type: "offline-reader-refreshed", status: "unchanged", cacheName: CACHE_NAME });
          return;
        }
        await runReaderRefresh(Array.isArray(event.data.urls) ? event.data.urls : []);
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
  noteWrite(event.request);
  if (event.request.mode === "navigate") {
    const toys = event.request.method === "GET" && toyAddress(new URL(event.request.url)) === "";
    event.respondWith(toys ? networkFirstNavigation(event).then(withToyStates) : networkFirstNavigation(event));
    return;
  }
  if (event.request.method === "GET" && TOY_LIST.test(new URL(event.request.url).pathname)) {
    event.respondWith(toyList(event));
    return;
  }
  if (event.request.method === "GET" && new URL(event.request.url).pathname.startsWith(IMAGE_URL)) {
    event.respondWith(savedImage(new URL(event.request.url)));
    return;
  }
  if (!cacheableRequest(event.request)) return;
  event.respondWith((async () => {
    const cached = await cachedResponse(await caches.open(CACHE_NAME), event.request.url);
    if (cached) return cached;
    const url = new URL(event.request.url);
    if (TOY_FILE.test(url.pathname)) return (await keptToyFile(url.href)) || fetch(event.request);
    if (!isHashedAsset(url)) return fetch(event.request);
    // A hashed asset: from the device when kept, else from the network, and kept for next time.
    const assets = await caches.open(ASSET_CACHE);
    const kept = await assets.match(url.href);
    if (kept) return kept;
    const response = await fetch(event.request);
    if (response.ok) event.waitUntil(assets.put(url.href, response.clone()).catch(() => {}));
    return response;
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
