(function () {
  "use strict";

  var root = document.querySelector("[data-offline-health]");
  if (!root) return;

  var summary = root.querySelector('[data-role="offline-health-summary"]');
  var status = root.querySelector('[data-role="offline-health-status"]');
  var deviceChecks = root.querySelector('[data-role="offline-health-checks"]');
  var tapTimes = root.querySelector('[data-role="offline-tap-times"]');
  var launchesCard = root.querySelector('[data-role="offline-launches-card"]');
  var launches = root.querySelector('[data-role="offline-launches"]');
  var storagePrefix = (window.forumBrowserRuntime && window.forumBrowserRuntime.namespace) || "forum";
  function storedList(key) {
    try { var list = JSON.parse(window.localStorage.getItem(storagePrefix + key) || "[]"); return Array.isArray(list) ? list : []; } catch (ignored) { return []; }
  }
  var workerChecks = root.querySelector('[data-role="offline-worker-checks"]');
  var archiveChecks = root.querySelector('[data-role="offline-archive-checks"]');
  var publicationChecks = root.querySelector('[data-role="offline-publication-checks"]');
  var guidance = root.querySelector('[data-role="offline-health-guidance"]');
  var recheck = root.querySelector('[data-action="recheck-offline-health"]');
  var refreshReader = root.querySelector('[data-action="refresh-offline-reader"]');
  var openSavedArchive = root.querySelector('[data-role="open-saved-archive"]');
  var reportNode = root.querySelector('[data-role="offline-health-report"]');
  var copyReport = root.querySelector('[data-action="copy-offline-health-report"]');
  var readerUrl = root.getAttribute("data-reader-url") || "/offline/reader/";
  var snapshotUrl = root.getAttribute("data-snapshot-url") || "/offline/snapshot.sqlite3";
  var runtimeUrl = root.getAttribute("data-runtime-url") || "/assets/sql-wasm.wasm";
  var runtime = window.forumBrowserRuntime || null;
  if (!runtime || !runtime.offlineDiagnosticKey || !runtime.offlineCachePrefix) return;
  var diagnosticKey = runtime.offlineDiagnosticKey;
  // A private site serves the reader and snapshot only with a member's session.
  var offlineCredentials = document.documentElement.getAttribute("data-approved-members-only") === "1" ? "same-origin" : "omit";
  var checking = false;
  var pendingCheck = false;
  var refreshing = false;

  // The image copies the worker saved (offline_images); null when this site or device saves none.
  async function savedImagesSummary() {
    try {
      if (!window.caches || !(await window.caches.has(runtime.offlineCachePrefix + "images"))) return null;
      var cache = await window.caches.open(runtime.offlineCachePrefix + "images");
      var count = 0;
      var bytes = 0;
      var requests = await cache.keys();
      for (var index = 0; index < requests.length; index += 1) {
        if (new URL(requests[index].url).pathname.indexOf("/offline/image/") !== 0) continue;
        var saved = await cache.match(requests[index]);
        if (!saved) continue;
        count += 1;
        bytes += (await saved.blob()).size;
      }
      return { count: count, bytes: bytes };
    } catch (error) {
      return null;
    }
  }

  function absoluteUrl(url) {
    return new URL(url, window.location.origin).href;
  }

  function setCheck(section, label, state, detail, source) {
    var row = document.createElement("tr");
    row.setAttribute("data-state", state);
    var heading = document.createElement("th");
    heading.setAttribute("scope", "row");
    heading.textContent = label;
    var value = document.createElement("td");
    value.textContent = detail;
    if (source) {
      var sourceLine = document.createElement("div");
      sourceLine.className = "codebase-source";
      var sourceCode = document.createElement("code");
      sourceCode.textContent = source;
      sourceLine.appendChild(sourceCode);
      value.appendChild(sourceLine);
    }
    row.appendChild(heading);
    row.appendChild(value);
    section.appendChild(row);
  }

  function clearChecks() {
    [deviceChecks, workerChecks, archiveChecks, publicationChecks, tapTimes, launches].forEach(function (section) {
      if (section) section.textContent = "";
    });
  }

  function setHealthStatus(state, text) {
    status.setAttribute("data-status", state);
    status.textContent = text;
    summary.hidden = true;
    summary.textContent = "";
  }

  function diagnosticValue(value) {
    return value === null || value === undefined || value === "" ? "none" : String(value);
  }

  function savedRegistrationError() {
    try {
      var saved = window.localStorage.getItem(diagnosticKey);
      if (!saved) return null;
      var decoded = JSON.parse(saved);
      return {
        at: diagnosticValue(decoded.at),
        name: diagnosticValue(decoded.name),
        message: diagnosticValue(decoded.message)
      };
    } catch (error) {
      return { at: "unavailable", name: error && error.name ? error.name : "Error", message: error && error.message ? error.message : "Unable to read saved registration error" };
    }
  }

  async function offlineCache() {
    var names = await window.caches.keys();
    var matching = names.filter(function (name) {
      return name.indexOf(runtime.offlineCachePrefix) === 0 && /-v\d+$/.test(name);
    });
    matching.sort(function (left, right) {
      return Number(right.slice(right.lastIndexOf("v") + 1)) - Number(left.slice(left.lastIndexOf("v") + 1));
    });
    if (!matching.length) return null;
    return { name: matching[0], cache: await window.caches.open(matching[0]) };
  }

  async function cachedResponse(cache, url) {
    return cache.match(absoluteUrl(url), { ignoreVary: true });
  }

  function metadataValue(database, key) {
    var result = database.exec("SELECT value FROM metadata WHERE key = ?", [key])[0];
    return result && result.values && result.values[0] ? String(result.values[0][0] || "") : "";
  }

  function positiveInteger(value) {
    var number = Number(value);
    return Number.isFinite(number) && number >= 0 ? Math.floor(number) : null;
  }

  function formatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return "Unknown";
    if (bytes < 1024) return bytes + " bytes";
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(bytes % 1024 === 0 ? 0 : 1) + " KiB";
    return (bytes / (1024 * 1024)).toFixed(bytes % (1024 * 1024) === 0 ? 0 : 1) + " MiB";
  }

  async function savedArchiveStats(cache) {
    var unavailable = {
      available: false,
      sizeBytes: null,
      generatedAt: null,
      threadCount: null,
      postCount: null,
      publicKeyCount: null,
      maxBytes: null,
      error: null,
    };
    if (!cache) return unavailable;

    try {
      var response = await cachedResponse(cache, snapshotUrl);
      if (!response) return unavailable;

      var bytes = new Uint8Array(await response.arrayBuffer());
      var stats = Object.assign({}, unavailable, { available: true, sizeBytes: bytes.byteLength });
      if (typeof window.initSqlJs !== "function") {
        stats.error = "Browser SQLite runtime is unavailable.";
        return stats;
      }

      var SQL = await window.initSqlJs({
        locateFile: function (fileName) {
          return fileName === "sql-wasm.wasm" ? runtimeUrl : "/assets/" + fileName;
        }
      });
      var database = new SQL.Database(bytes);
      try {
        stats.generatedAt = metadataValue(database, "generated_at") || null;
        stats.threadCount = positiveInteger(metadataValue(database, "thread_count"));
        stats.postCount = positiveInteger(metadataValue(database, "post_count"));
        stats.publicKeyCount = positiveInteger(metadataValue(database, "public_key_count"));
        stats.maxBytes = positiveInteger(metadataValue(database, "max_bytes"));
      } finally {
        database.close();
      }
      return stats;
    } catch (error) {
      return Object.assign({}, unavailable, {
        error: error && error.message ? error.message : String(error),
      });
    }
  }

  async function readerAssetUrls(response) {
    var html = await response.text();
    var documentFragment = new DOMParser().parseFromString(html, "text/html");
    // Match the service worker's rule (refreshOfflineReader in service_worker.js): it saves
    // only same-origin /assets/ files from the shell. Checking every link made /llms.txt
    // (rel="alternate") and /manifest.webmanifest?v=… count as missing forever.
    var urls = Array.from(documentFragment.querySelectorAll("link[href], script[src]"))
      .map(function (node) { return node.getAttribute(node.tagName === "LINK" ? "href" : "src"); })
      .filter(Boolean)
      .map(function (url) { return new URL(url, window.location.origin); })
      .filter(function (url) { return url.origin === window.location.origin; })
      .filter(function (url) { return url.pathname.indexOf("/assets/") === 0; })
      .map(function (url) { return url.origin + url.pathname; });
    var reader = documentFragment.querySelector("[data-offline-reader]");
    var readerRuntimeUrl = reader ? reader.getAttribute("data-runtime-url") : null;
    urls.push(absoluteUrl(readerRuntimeUrl || "/assets/sql-wasm.wasm"));
    return Array.from(new Set(urls));
  }

  async function readerRevisionFromResponse(response) {
    var html = await response.text();
    var documentFragment = new DOMParser().parseFromString(html, "text/html");
    var reader = documentFragment.querySelector("[data-offline-reader]");
    return reader && reader.getAttribute("data-reader-revision") || null;
  }

  async function localArtifacts() {
    if (!("caches" in window)) return { available: false, ready: false, assetsReady: false, cacheName: null, cache: null, error: null };
    try {
      var cacheInfo = await offlineCache();
      if (!cacheInfo) return { available: true, ready: false, reader: false, snapshot: false, assetsReady: false, cacheName: null, cache: null, error: null };
      var reader = await cachedResponse(cacheInfo.cache, readerUrl);
      var snapshot = await cachedResponse(cacheInfo.cache, snapshotUrl);
      if (!reader) return { available: true, ready: false, reader: false, snapshot: Boolean(snapshot), assetsReady: false, cacheName: cacheInfo.name, cache: cacheInfo.cache, error: null };

      var assetAndRevision = await Promise.all([
        readerAssetUrls(reader.clone()),
        readerRevisionFromResponse(reader.clone()),
      ]);
      var assets = assetAndRevision[0];
      var responses = await Promise.all(assets.map(function (url) { return cachedResponse(cacheInfo.cache, url); }));
      var missingAssets = assets.filter(function (url, index) { return !responses[index]; });
      var assetsReady = missingAssets.length === 0;
      return {
        available: true,
        ready: Boolean(snapshot) && assetsReady,
        reader: true,
        snapshot: Boolean(snapshot),
        assetsReady: assetsReady,
        assetCount: assets.length,
        missingAssets: missingAssets,
        readerRevision: assetAndRevision[1],
        cacheName: cacheInfo.name,
        cache: cacheInfo.cache,
        error: null,
      };
    } catch (error) {
      return { available: false, ready: false, assetsReady: false, cacheName: null, cache: null, error: error && error.message ? error.message : String(error) };
    }
  }

  async function serviceWorkerStatus() {
    var rootScope = window.location.origin + "/";
    var result = {
      supported: "serviceWorker" in navigator,
      secure: window.isSecureContext === true,
      ready: false,
      registrationCount: null,
      registration: null,
      controller: null,
      error: null,
      savedError: savedRegistrationError(),
    };
    if (!result.supported) return result;
    try {
      var registrations = await navigator.serviceWorker.getRegistrations();
      var registration = registrations.find(function (candidate) { return candidate.scope === rootScope; }) || null;
      result.registrationCount = registrations.length;
      result.registration = registration;
      result.controller = navigator.serviceWorker.controller || null;
      result.ready = Boolean(registration && registration.active);
      return result;
    } catch (error) {
      result.error = error && error.message ? error.message : String(error);
      return result;
    }
  }

  async function publishedSnapshotStatus(online) {
    if (!online) return { checked: false, ready: false, status: null, error: null };
    var controller = "AbortController" in window ? new AbortController() : null;
    var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 3000) : null;
    try {
      var response = await window.fetch(snapshotUrl, {
        method: "HEAD",
        credentials: offlineCredentials,
        cache: "no-store",
        signal: controller ? controller.signal : undefined,
      });
      return { checked: true, ready: response.ok, status: response.status, error: null };
    } catch (error) {
      return { checked: true, ready: false, status: null, error: error && error.message ? error.message : String(error) };
    } finally {
      if (timeout !== null) window.clearTimeout(timeout);
    }
  }

  async function publishedReaderRevision(online) {
    if (!online) return { checked: false, revision: null, error: null };
    var controller = "AbortController" in window ? new AbortController() : null;
    var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 3000) : null;
    try {
      var response = await window.fetch(readerUrl, {
        credentials: offlineCredentials,
        cache: "no-store",
        signal: controller ? controller.signal : undefined,
      });
      if (!response.ok) return { checked: true, revision: null, error: "HTTP " + response.status };
      return { checked: true, revision: await readerRevisionFromResponse(response), error: null };
    } catch (error) {
      return { checked: true, revision: null, error: error && error.message ? error.message : String(error) };
    } finally {
      if (timeout !== null) window.clearTimeout(timeout);
    }
  }

  function readerRevisionStatus(savedRevision, publishedRevision) {
    if (!publishedRevision.checked) return { state: "unchecked", detail: "Not checked while offline" };
    if (publishedRevision.error) return { state: "missing", detail: "Unavailable — " + publishedRevision.error };
    if (!savedRevision || !publishedRevision.revision) return { state: "missing", detail: "Unknown" };
    return savedRevision === publishedRevision.revision
      ? { state: "ready", detail: "Matches current reader" }
      : { state: "missing", detail: "Different from current reader — refresh and recheck" };
  }

  function showHttpsGuidance() {
    var link = document.createElement("a");
    link.href = "https://" + window.location.host + "/offline/";
    link.textContent = "Open over HTTPS";
    guidance.replaceChildren(link);
    guidance.hidden = false;
  }

  function setGuidance(online, serviceWorker, artifacts, published) {
    guidance.hidden = false;
    if (!serviceWorker.secure) {
      showHttpsGuidance();
      return;
    }
    if (!serviceWorker.supported || !artifacts.available) {
      guidance.textContent = "Use the diagnostic values above to resolve browser storage or service-worker availability.";
      return;
    }
    if (!online) {
      guidance.textContent = artifacts.ready
        ? "This device has saved public content. Open the Board or a saved thread to read offline."
        : "Reconnect, reload a public page, wait for it to finish, then check again.";
      return;
    }
    if (!published.ready) {
      guidance.textContent = "The published public snapshot is unavailable. Wait for the site data update to finish, then check again.";
      return;
    }
    guidance.textContent = "Reload a public page and wait for it to finish, then check again.";
  }

  // Toys kept on this device (toy_packs), read from the worker's cache; no row on a site without toys.
  async function checkToys() {
    var name = runtime.offlineCachePrefix + "toys";
    if (!("caches" in window) || !(await window.caches.has(name))) return;
    var cache = await window.caches.open(name);
    var text = async function (url) { var kept = await cache.match(absoluteUrl(url)); return kept ? kept.text() : ""; };
    var parse = function (html) { return new DOMParser().parseFromString(html, "text/html"); };
    var off = (await text("/__toys_off__")).split("\n");
    var found = { saved: [], missing: [], off: [] };
    for (var item of parse(await text("/toys/")).querySelectorAll("[data-toy]")) {
      var slug = item.getAttribute("data-toy");
      var page = parse(await text("/toys/" + slug + "/")).querySelector("[data-toy-document]");
      var saved = page && await cache.match(absoluteUrl(page.getAttribute("data-toy-document")));
      found[off.indexOf(slug) !== -1 ? "off" : saved ? "saved" : "missing"].push((item.querySelector("h2") || item.querySelector("a")).textContent.trim()); // the link: a list saved before December 28, 2026
    }
    var bytes = 0;
    for (var request of await cache.keys()) bytes += (await (await cache.match(request)).blob()).size;
    setCheck(deviceChecks, "Toys", found.missing.length ? "missing" : "ready", [
      found.saved.length ? "Saved: " + found.saved.join(", ") + " (" + formatBytes(bytes) + ")" : "",
      found.missing.length ? "Not saved: " + found.missing.join(", ") : "",
      found.off.length ? "Turned off: " + found.off.join(", ") : "",
    ].filter(Boolean).join("; ") || "None", "caches.open(\"" + name + "\")");
    var problem = await text("/__toys_error__");
    if (problem) setCheck(deviceChecks, "Last toy save", "missing", problem, "worker keepToys()");
  }

  async function checkHealth() {
    if (checking) {
      pendingCheck = true;
      return;
    }
    checking = true;
    clearChecks();
    guidance.hidden = true;
    openSavedArchive.hidden = true;
    setHealthStatus("checking", "CHECKING");

    try {
      var online = navigator.onLine;
      setCheck(deviceChecks, "Connection", online ? "ready" : "offline", online ? "Online" : "Offline", "navigator.onLine");
      setCheck(deviceChecks, "Page URL", "ready", window.location.href, "window.location.href");
      setCheck(deviceChecks, "Secure context", window.isSecureContext === true ? "ready" : "missing", window.isSecureContext === true ? "true" : "false", "window.isSecureContext");
      setCheck(deviceChecks, "Service-worker API", "serviceWorker" in navigator ? "ready" : "missing", "serviceWorker" in navigator ? "present" : "missing", "\"serviceWorker\" in navigator");
      setCheck(deviceChecks, "Cache Storage API", "caches" in window ? "ready" : "missing", "caches" in window ? "present" : "missing", "\"caches\" in window");
      // owa_install_fix: the installed app asks for it once its worker runs (pwa_registration.js).
      if (navigator.storage && typeof navigator.storage.persisted === "function") {
        var persisted = await navigator.storage.persisted().catch(function () { return null; });
        setCheck(deviceChecks, "Persistent storage", persisted ? "ready" : "missing",
          persisted === null ? "Unknown" : persisted ? "Yes" : "No: the browser may clear saved pages", "navigator.storage.persisted()");
      }

      await checkToys();

      var serviceWorker = await serviceWorkerStatus();
      setCheck(workerChecks, "Service worker", serviceWorker.ready ? "ready" : "missing", serviceWorker.ready ? "Ready" : serviceWorker.supported ? "Not ready" : "Not supported", "navigator.serviceWorker.getRegistrations()");
      setCheck(workerChecks, "Worker registrations", serviceWorker.registrationCount === 0 ? "missing" : "ready", diagnosticValue(serviceWorker.registrationCount), "navigator.serviceWorker.getRegistrations()");
      setCheck(workerChecks, "Root registration scope", serviceWorker.registration ? "ready" : "missing", serviceWorker.registration ? serviceWorker.registration.scope : "none", "registration.scope");
      setCheck(workerChecks, "Active worker script", serviceWorker.registration && serviceWorker.registration.active ? "ready" : "missing", serviceWorker.registration && serviceWorker.registration.active ? serviceWorker.registration.active.scriptURL : "none", "registration.active.scriptURL");
      setCheck(workerChecks, "Installing worker state", serviceWorker.registration && serviceWorker.registration.installing ? "missing" : "ready", serviceWorker.registration && serviceWorker.registration.installing ? serviceWorker.registration.installing.state : "none", "registration.installing.state");
      setCheck(workerChecks, "Page controller", serviceWorker.controller ? "ready" : "missing", serviceWorker.controller ? serviceWorker.controller.scriptURL : "none", "navigator.serviceWorker.controller.scriptURL");
      if (serviceWorker.error) setCheck(workerChecks, "Registration inspection error", "missing", serviceWorker.error, "navigator.serviceWorker.getRegistrations()");
      var missingLaunches = storedList("-offline-worker-missing");
      var lastMissing = missingLaunches[missingLaunches.length - 1];
      setCheck(workerChecks, "Launches without a worker", missingLaunches.length ? "missing" : "ready",
        missingLaunches.length
          ? missingLaunches.length + " recently; last " + lastMissing.at + " on " + lastMissing.path + (lastMissing.online ? " (online)" : " (offline)") + ". The browser may have removed the offline helper."
          : "None recorded",
        "localStorage \"" + storagePrefix + "-offline-worker-missing\"");
      if (tapTimes) {
        var taps = storedList("-tap-times").slice().reverse();
        if (!taps.length) setCheck(tapTimes, "No taps yet", "ready", "Open a few pages, then come back.", null);
        taps.forEach(function (tap) {
          setCheck(tapTimes, tap.path, tap.ms <= 300 ? "ready" : "missing", tap.ms + " ms to " + tap.measure + ", from " + tap.from + " · " + tap.at, null);
        });
      }
      // Launch log (owa_never_blank), for operators: a launch is good when the device answered
      // and something was on screen within a second.
      if (launches && launchesCard && !launchesCard.hidden) {
        var launchList = storedList("-launches").slice().reverse();
        if (!launchList.length) setCheck(launches, "No launches yet", "ready", "Open the app from the Home Screen, then come back.", null);
        launchList.forEach(function (launch) {
          var fromDevice = launch.answer !== "network" && launch.answer !== "no worker";
          var timing = ["headers " + launch.headersMs + " ms", "page " + launch.pageMs + " ms", launch.measure + " " + launch.paintMs + " ms"].join(", ");
          setCheck(launches, launch.path, fromDevice && launch.paintMs <= 1000 ? "ready" : "missing",
            launch.answer + "; " + timing + (launch.online ? "" : "; offline") + " · " + launch.at, null);
        });
      }
      if (serviceWorker.savedError) setCheck(workerChecks, "Last registration error", "missing", serviceWorker.savedError.at + " | " + serviceWorker.savedError.name + ": " + serviceWorker.savedError.message, "localStorage.getItem(\"forum-offline-registration-error\")");

      if (!serviceWorker.secure) {
        setCheck(archiveChecks, "Saved archive", "missing", "Not checked — HTTPS is required.", "Cache Storage is unavailable without a secure context.");
        setCheck(publicationChecks, "Published archive", "missing", "Not checked — HTTPS is required.", "fetch(\"/offline/snapshot.sqlite3\", { method: \"HEAD\" })");
        setHealthStatus("not-ready", "NOT READY");
        summary.textContent = "Offline reading requires HTTPS.";
        summary.hidden = false;
        guidance.hidden = false;
        showHttpsGuidance();
        return;
      }

      var artifacts = await localArtifacts();
      setCheck(archiveChecks, "Offline reader cache", artifacts.cacheName ? "ready" : "missing", diagnosticValue(artifacts.cacheName), "caches.keys(); caches.open(cacheName)");
      setCheck(archiveChecks, "Saved reader shell", artifacts.reader ? "ready" : "missing", artifacts.reader ? "Available" : "Missing", "cache.match(\"" + readerUrl + "\", { ignoreVary: true })");
      setCheck(archiveChecks, "Saved reader revision", artifacts.readerRevision ? "ready" : "missing", artifacts.readerRevision || "Unknown", "data-reader-revision from cached reader shell");
      setCheck(archiveChecks, "Saved reader assets", artifacts.assetsReady ? "ready" : "missing",
        artifacts.assetsReady
          ? "Available (" + artifacts.assetCount + " files)"
          : artifacts.missingAssets
            ? artifacts.missingAssets.length + " of " + artifacts.assetCount + " missing: " + artifacts.missingAssets.map(function (url) { return new URL(url).pathname; }).join(", ")
            : "Missing",
        "DOMParser(reader shell); cache.match(assetUrl, { ignoreVary: true })");
      setCheck(archiveChecks, "Saved public snapshot", artifacts.snapshot ? "ready" : "missing", artifacts.snapshot ? "Available" : "Missing", "cache.match(\"" + snapshotUrl + "\", { ignoreVary: true })");
      // snapshot_retry: why the worker's last snapshot download failed, while none is saved.
      if (!artifacts.snapshot && artifacts.cache) {
        var snapshotError = await artifacts.cache.match(new URL("/__offline_snapshot_error__", window.location.origin).href).catch(function () { return null; });
        if (snapshotError) setCheck(archiveChecks, "Last snapshot download", "missing", await snapshotError.text(), "worker refreshSnapshot()");
      }
      var archive = await savedArchiveStats(artifacts.cache);
      // Saved image copies (offline_images): how many, their size, and the last failed download.
      var savedImages = await savedImagesSummary();
      if (savedImages) setCheck(archiveChecks, "Saved images", "ready", savedImages.count + (savedImages.count === 1 ? " image; " : " images; ") + formatBytes(savedImages.bytes), "caches.open(\"" + runtime.offlineCachePrefix + "images\")");
      if (artifacts.cache) {
        var imagesError = await artifacts.cache.match(new URL("/__offline_images_error__", window.location.origin).href).catch(function () { return null; });
        if (imagesError) setCheck(archiveChecks, "Last image download", "missing", await imagesError.text(), "worker refreshImages()");
      }
      setCheck(archiveChecks, "Saved archive size", archive.available ? "ready" : "missing", archive.available ? formatBytes(archive.sizeBytes) : "Missing", "cached /offline/snapshot.sqlite3 byte length");
      setCheck(archiveChecks, "Archive generated", archive.generatedAt ? "ready" : "missing", archive.generatedAt || "Unknown", "SQLite metadata: generated_at");
      setCheck(archiveChecks, "Archive contents", archive.threadCount !== null && archive.postCount !== null ? "ready" : "missing", archive.threadCount !== null && archive.postCount !== null ? archive.threadCount + " threads; " + archive.postCount + " posts" : "Unknown", "SQLite metadata: thread_count, post_count");
      setCheck(archiveChecks, "Saved public keys", archive.publicKeyCount !== null ? "ready" : "missing", archive.publicKeyCount !== null ? archive.publicKeyCount + " imported" : "Unknown", "SQLite metadata: public_key_count");
      setCheck(archiveChecks, "Archive capacity", archive.maxBytes !== null ? "ready" : "missing", archive.maxBytes !== null ? formatBytes(archive.maxBytes) + " configured maximum" : "Unknown", "SQLite metadata: max_bytes");
      if (archive.error) setCheck(archiveChecks, "Archive inspection error", "missing", archive.error, "window.initSqlJs(); new SQL.Database(bytes)");
      if (artifacts.error) setCheck(archiveChecks, "Cache inspection error", "missing", artifacts.error, "Cache Storage API");

      var published = await publishedSnapshotStatus(online);
      var publishedReader = await publishedReaderRevision(online);
      setCheck(publicationChecks, "Published public snapshot", published.checked ? (published.ready ? "ready" : "missing") : "unchecked", published.checked ? (published.ready ? "HTTP " + published.status : published.status ? "HTTP " + published.status : "Unavailable") : "Not checked while offline", "fetch(\"" + snapshotUrl + "\", { method: \"HEAD\", cache: \"no-store\" })");
      if (published.error) setCheck(publicationChecks, "Published snapshot error", "missing", published.error, "fetch(\"" + snapshotUrl + "\", { method: \"HEAD\" })");
      setCheck(publicationChecks, "Current reader revision", publishedReader.revision ? "ready" : publishedReader.checked ? "missing" : "unchecked", publishedReader.revision || (publishedReader.checked ? "Unavailable" : "Not checked while offline"), "fetch(\"" + readerUrl + "\", { cache: \"no-store\" })");
      var revisionStatus = readerRevisionStatus(artifacts.readerRevision, publishedReader);
      setCheck(publicationChecks, "Saved reader freshness", revisionStatus.state, revisionStatus.detail, "cached and current data-reader-revision");

      if (serviceWorker.ready && artifacts.ready) {
        setHealthStatus("ready", "READY");
        openSavedArchive.hidden = false;
        if (!published.ready && published.checked) {
          guidance.textContent = "Saved content remains ready, but the current published snapshot is unavailable.";
          guidance.hidden = false;
        } else guidance.hidden = true;
        return;
      }

      // Saving for offline (owa_refresh_once): while the worker is still saving, say so and check
      // again shortly, instead of PARTIAL. A first visit asks it to start once, if it hasn't.
      var savingWorker = serviceWorker.controller || (serviceWorker.registration && serviceWorker.registration.active);
      var saving = serviceWorker.ready && online ? await readerRefreshProgress(savingWorker) : null;
      if (saving && !saving.running && !saveAsked) {
        // The worker checks the reader's version before it starts, so report saving now and look
        // again shortly; a later check without a running save falls through to PARTIAL.
        saveAsked = true;
        savingWorker.postMessage({ type: "refresh-offline-reader" });
        saving = { running: true, done: 0, total: 0 };
      }
      if (saving && saving.running) {
        setHealthStatus("checking", "SAVING");
        summary.textContent = saving.total > 0
          ? "Saving for offline: " + saving.done + " of " + saving.total + " files."
          : "Saving for offline…";
        summary.hidden = false;
        guidance.hidden = true;
        window.setTimeout(checkHealth, 2000);
        return;
      }

      setHealthStatus(serviceWorker.ready || artifacts.snapshot ? "partial" : "not-ready", serviceWorker.ready || artifacts.snapshot ? "PARTIAL" : "NOT READY");
      // Say which READY condition failed, so PARTIAL is never a mystery.
      var reasons = [];
      if (!serviceWorker.ready) reasons.push("no active service worker");
      if (!artifacts.reader) reasons.push("saved reader shell missing");
      else if (!artifacts.assetsReady) reasons.push((artifacts.missingAssets ? artifacts.missingAssets.length : "some") + " saved reader asset(s) missing");
      if (!artifacts.snapshot) reasons.push("saved public snapshot missing");
      if (reasons.length) {
        summary.textContent = "Not ready because: " + reasons.join("; ") + ".";
        summary.hidden = false;
      }
      setGuidance(online, serviceWorker, artifacts, published);
    } finally {
      checking = false;
      updateReport();
      if (pendingCheck) {
        pendingCheck = false;
        checkHealth();
      }
    }
  }

  function requestReaderRefresh(worker) {
    if (!worker || typeof worker.postMessage !== "function") return Promise.reject(new Error("No active service worker is available."));
    if (typeof MessageChannel !== "function") return Promise.reject(new Error("This browser cannot confirm a saved-reader refresh."));
    return new Promise(function (resolve, reject) {
      var channel = new MessageChannel();
      var timeout = window.setTimeout(function () {
        channel.port1.close();
        reject(new Error("The saved-reader refresh did not report completion."));
      }, 15000);
      channel.port1.onmessage = function (event) {
        window.clearTimeout(timeout);
        channel.port1.close();
        var result = event.data || {};
        if (result.type === "offline-reader-refreshed" && (result.status === "ready" || result.status === "unchanged")) return resolve(result);
        reject(new Error(result.errorMessage || "The saved-reader refresh failed."));
      };
      worker.postMessage({ type: "refresh-offline-reader", force: true }, [channel.port2]);
    });
  }

  // How far the worker's running reader refresh has got, or null when it can't say.
  var saveAsked = false;
  function readerRefreshProgress(worker) {
    if (!worker || typeof worker.postMessage !== "function" || typeof MessageChannel !== "function") return Promise.resolve(null);
    return new Promise(function (resolve) {
      var channel = new MessageChannel();
      var timeout = window.setTimeout(function () { channel.port1.close(); resolve(null); }, 1000);
      channel.port1.onmessage = function (event) {
        window.clearTimeout(timeout);
        channel.port1.close();
        var data = event.data || {};
        resolve(data.type === "reader-refresh-status" ? data : null);
      };
      worker.postMessage({ type: "reader-refresh-status" }, [channel.port2]);
    });
  }

  async function refreshSavedReader() {
    if (refreshing) return;
    if (!navigator.onLine) {
      guidance.hidden = false;
      guidance.textContent = "Reconnect before refreshing the saved reader.";
      return;
    }
    refreshing = true;
    refreshReader.disabled = true;
    setHealthStatus("checking", "REFRESHING");
    try {
      var worker = await serviceWorkerStatus();
      await requestReaderRefresh(worker.controller || (worker.registration && worker.registration.active));
      await checkHealth();
    } catch (error) {
      setHealthStatus("partial", "REFRESH FAILED");
      summary.textContent = "The saved reader could not be refreshed.";
      summary.hidden = false;
      guidance.hidden = false;
      guidance.textContent = error && error.message ? error.message : String(error);
    } finally {
      refreshing = false;
      refreshReader.disabled = false;
      updateReport();
    }
  }

  // Plain-text copy of everything shown, for pasting into a thread or an agent
  // (same idea as the Report box on /account/sign-in/).
  function buildReport() {
    var lines = ["Offline reading check, " + new Date().toISOString(), ""];
    lines.push("Status: " + status.textContent);
    if (!summary.hidden && summary.textContent) lines.push("Summary: " + summary.textContent);
    if (!guidance.hidden && guidance.textContent) lines.push("Guidance: " + guidance.textContent);
    lines.push("User-Agent: " + navigator.userAgent);
    Array.from(root.querySelectorAll("article")).forEach(function (card) {
      var heading = card.querySelector("h2");
      var rows = card.querySelectorAll("tbody tr");
      if (card.hidden || !heading || !rows.length) return;
      lines.push("", heading.textContent + ":");
      Array.from(rows).forEach(function (row) {
        var name = row.querySelector("th");
        var cell = row.querySelector("td");
        var source = cell && cell.querySelector(".codebase-source");
        var value = cell ? Array.from(cell.childNodes).filter(function (node) { return node !== source; }).map(function (node) { return node.textContent; }).join("") : "";
        lines.push("[" + (row.getAttribute("data-state") || "?") + "] " + (name ? name.textContent : "") + ": " + value + (source ? "  (" + source.textContent + ")" : ""));
      });
    });
    return lines.join("\n");
  }

  function updateReport() {
    if (reportNode) reportNode.value = buildReport();
  }

  if (copyReport) copyReport.addEventListener("click", function () {
    var done = function () { copyReport.textContent = "Copied"; window.setTimeout(function () { copyReport.textContent = "Copy"; }, 2000); };
    var fallback = function () { reportNode.focus(); reportNode.select(); try { document.execCommand("copy"); done(); } catch (error) {} };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(reportNode.value).then(done, fallback);
    else fallback();
  });

  recheck.addEventListener("click", checkHealth);
  refreshReader.addEventListener("click", refreshSavedReader);
  checkHealth();
  if ("serviceWorker" in navigator) navigator.serviceWorker.addEventListener("controllerchange", checkHealth);
})();
