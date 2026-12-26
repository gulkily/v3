(function () {
  "use strict";
  var runtime = window.forumBrowserRuntime || null;
  if (!runtime || !runtime.offlineDiagnosticKey) return;
  var diagnosticKey = runtime.offlineDiagnosticKey;

  function saveRegistrationError(error) {
    try {
      window.localStorage.setItem(diagnosticKey, JSON.stringify({
        at: new Date().toISOString(),
        name: error && error.name ? String(error.name) : "Error",
        message: error && error.message ? String(error.message) : String(error || "Unknown registration error")
      }));
    } catch (ignored) {}
  }

  function clearRegistrationError() {
    try { window.localStorage.removeItem(diagnosticKey); } catch (ignored) {}
  }

  // instant_taps diagnostics, shown on the Offline Reading page (/offline/). Both stay on this device.
  var namespace = runtime.namespace || "forum";
  var TAP_TIMES_KEY = namespace + "-tap-times";
  var WORKER_SEEN_KEY = namespace + "-offline-worker-seen";
  var WORKER_MISSING_KEY = namespace + "-offline-worker-missing";

  function readList(key) {
    try { var list = JSON.parse(window.localStorage.getItem(key) || "[]"); return Array.isArray(list) ? list : []; } catch (ignored) { return []; }
  }
  function pushList(key, item, limit) {
    try { window.localStorage.setItem(key, JSON.stringify(readList(key).concat([item]).slice(-limit))); } catch (ignored) {}
  }

  // Tap-to-page: from the start of this page's navigation to its first contentful paint, or to
  // DOMContentLoaded where the browser has no paint timing. "device" when the worker answered
  // without a download (a kept copy), else "network".
  function recordTapTime() {
    if (!window.performance || typeof performance.getEntriesByType !== "function") return;
    var entry = performance.getEntriesByType("navigation")[0];
    if (!entry) return;
    var paint = performance.getEntriesByType("paint").filter(function (item) { return item.name === "first-contentful-paint"; })[0];
    var ms = paint ? paint.startTime : entry.domContentLoadedEventEnd;
    if (!(ms > 0)) return;
    pushList(TAP_TIMES_KEY, {
      at: new Date().toISOString(),
      path: location.pathname + location.search,
      ms: Math.round(ms),
      measure: paint ? "first paint" : "page ready",
      from: entry.workerStart > 0 && entry.transferSize === 0 ? "device" : "network"
    }, 10);
  }
  window.addEventListener("load", function () { window.setTimeout(recordTapTime, 0); });

  // Launch log (owa_never_blank): the first page of each launch of the installed app, with what
  // answered it and when the headers, the whole page and the first paint arrived. The last 20 stay
  // on this device; the Offline Reading page shows them to operators. A launch is the first page
  // load in a tab session, so a resume or a Still loading reload is the same launch.
  var LAUNCHES_KEY = namespace + "-launches";
  var LAUNCH_SESSION_KEY = namespace + "-launch-recorded";
  function launchAnswer(entry) {
    if (!navigator.serviceWorker || !navigator.serviceWorker.controller) return "no worker";
    if (document.querySelector("[data-offline-reader]")) return "offline reader";
    var slow = document.querySelector('[data-offline-missing-state="slow"]');
    if (slow && !slow.hidden) return "Still loading";
    if (document.querySelector("[data-offline-missing]")) return "not on this device";
    return entry && entry.workerStart > 0 && entry.transferSize === 0 ? "kept copy" : "network";
  }
  function recordLaunch() {
    var standalone = window.navigator.standalone === true
      || (typeof window.matchMedia === "function" && window.matchMedia("(display-mode: standalone)").matches);
    if (!standalone || !window.performance || typeof performance.getEntriesByType !== "function") return;
    // Resume is still asking whether to hand over to the page left (layout.php): log that page.
    if (window.forumResumePending === true) { window.setTimeout(recordLaunch, 100); return; }
    try {
      if (window.sessionStorage.getItem(LAUNCH_SESSION_KEY) !== null) return;
      window.sessionStorage.setItem(LAUNCH_SESSION_KEY, "1");
    } catch (ignored) { return; }
    var entry = performance.getEntriesByType("navigation")[0] || null;
    var paint = performance.getEntriesByType("paint").filter(function (item) { return item.name === "first-contentful-paint"; })[0];
    var round = function (value) { return value > 0 ? Math.round(value) : 0; };
    pushList(LAUNCHES_KEY, {
      at: new Date().toISOString(),
      path: location.pathname + location.search,
      answer: launchAnswer(entry),
      headersMs: entry ? round(entry.responseStart) : null,
      pageMs: entry ? round(entry.responseEnd) : null,
      paintMs: paint ? round(paint.startTime) : (entry ? round(entry.domContentLoadedEventEnd) : null),
      measure: paint ? "first paint" : "page ready",
      online: navigator.onLine !== false
    }, 20);
  }
  window.addEventListener("load", function () { window.setTimeout(recordLaunch, 0); });

  // Persistent storage (owa_install_fix): ask the browser not to clear the installed app's
  // saved pages and reader. Only in the installed app, once a worker runs: in a browser tab,
  // Firefox would show a prompt. Offline Reading shows whether storage is persistent.
  function requestPersistentStorage() {
    var standalone = window.navigator.standalone === true
      || (typeof window.matchMedia === "function" && window.matchMedia("(display-mode: standalone)").matches);
    if (!standalone || !navigator.storage || typeof navigator.storage.persist !== "function") return;
    navigator.storage.persisted().then(function (persisted) {
      return persisted ? true : navigator.storage.persist();
    }).catch(function () {});
  }

  // A launch with no controlling worker after one had controlled a page here: Safari may have
  // removed the worker. The first load after installing is uncontrolled by design and is not counted.
  function recordWorkerPresence() {
    if (!navigator.serviceWorker) return;
    var seen = false;
    try { seen = window.localStorage.getItem(WORKER_SEEN_KEY) === "1"; } catch (ignored) {}
    if (navigator.serviceWorker.controller) {
      try { window.localStorage.setItem(WORKER_SEEN_KEY, "1"); } catch (ignored) {}
    } else if (seen) {
      pushList(WORKER_MISSING_KEY, { at: new Date().toISOString(), path: location.pathname + location.search, online: navigator.onLine }, 5);
    }
  }
  recordWorkerPresence();

  // Sign-out (browser_signing.js): on a private site, the members' offline copies leave this
  // device with the session. A public site keeps its public reader copy, but the kept page
  // copies go, because the installed app keeps private pages such as Messages (owa_never_blank).
  window.forumDropPrivateOfflineCopies = function () {
    if (!window.caches || !runtime.offlineCachePrefix) return Promise.resolve([]);
    if (document.documentElement.getAttribute("data-approved-members-only") !== "1") {
      var copies = runtime.offlineCachePrefix + "nav-copy";
      return window.caches.delete(copies).then(function (removed) { return removed ? [copies] : []; });
    }
    return window.caches.keys().then(function (names) {
      var owned = names.filter(function (name) { return name.indexOf(runtime.offlineCachePrefix) === 0; });
      return Promise.all(owned.map(function (name) { return window.caches.delete(name); })).then(function () { return owned; });
    });
  };
  if (!navigator.serviceWorker) {
    console.warn("[offline reading] registration unavailable", {
      pageUrl: window.location.href,
      secureContext: window.isSecureContext,
      serviceWorkerApi: false
    });
    return;
  }
  // Fast navigation: the layout says whether page requests may start while the worker
  // wakes up ("1" on, "0" off). Pages without the attribute leave the setting alone.
  function applyNavigationPreload() {
    var wanted = document.documentElement.getAttribute("data-fast-navigation");
    if (wanted !== "1" && wanted !== "0") return;
    // Not in the installed app that opens instantly: the device answers there before the network,
    // and WebKit never finishes a preload whose page was already answered. Still loading and the
    // refresh behind a kept copy would then wait for it forever.
    var standalone = window.navigator.standalone === true
      || (typeof window.matchMedia === "function" && window.matchMedia("(display-mode: standalone)").matches);
    if (standalone && document.documentElement.getAttribute("data-owa-instant-launch") === "1") wanted = "0";
    navigator.serviceWorker.ready.then(function (registration) {
      var preload = registration.navigationPreload;
      if (!preload) return;
      return wanted === "1" ? preload.enable() : preload.disable();
    }).catch(function () {});
  }

  // Navbar pages from last copy: with the flag off, drop any copies kept while it was on.
  function dropNavCopiesWhenOff() {
    if (document.documentElement.getAttribute("data-nav-cached-copy") !== "0" || !window.caches || !runtime.offlineCachePrefix) return;
    // Installed app opens instantly keeps its copies in the same cache.
    if (document.documentElement.getAttribute("data-owa-instant-launch") === "1") return;
    window.caches.delete(runtime.offlineCachePrefix + "nav-copy").catch(function () {});
  }

  // Toys (toy_packs): on a site with toys, ask the worker to save them once the page is idle. On
  // the Toys page or a toy's own page it looks at once; elsewhere at most every few minutes. A
  // device that still holds toys asks too, so they go when the site no longer has any.
  function keepToysWhenIdle(registration) {
    if (!navigator.onLine || !registration.active || !window.caches || !runtime.offlineCachePrefix) return;
    var onToys = Boolean(document.querySelector(".toys-page, [data-toy-page]"));
    var ask = function () { registration.active.postMessage({ type: "keep-toys", force: onToys }); };
    var idle = window.requestIdleCallback || function (callback) { return window.setTimeout(callback, 1500); };
    if (onToys || document.querySelector('.site-header a[href="/toys/"]')) { idle(ask, { timeout: 5000 }); return; }
    window.caches.has(runtime.offlineCachePrefix + "toys").then(function (held) { if (held) idle(ask, { timeout: 5000 }); }).catch(function () {});
  }

  // Notification taps: when the worker can't move an open window itself, it asks the page.
  navigator.serviceWorker.addEventListener("message", function (event) {
    var data = event.data;
    if (!data || data.type !== "open-url" || typeof data.url !== "string" || data.url.charAt(0) !== "/" || data.url.charAt(1) === "/") return;
    var target;
    try { target = new URL(data.url, window.location.origin); } catch (error) { return; }
    if (target.origin !== window.location.origin || target.href === window.location.href) return;
    window.location.assign(target.href);
  });
  if (typeof navigator.serviceWorker.startMessages === "function") navigator.serviceWorker.startMessages();

  window.addEventListener("load", function () {
    applyNavigationPreload();
    dropNavCopiesWhenOff();
    navigator.serviceWorker.getRegistrations().then(function (registrations) {
      return Promise.all(registrations.map(function (registration) {
        return registration.scope === window.location.origin + "/offline/"
          ? registration.unregister()
          : false;
      }));
    }).then(function () {
      return navigator.serviceWorker.register("/service_worker.js", { scope: "/" });
    })
      .then(function (registration) {
        if (!navigator.onLine) return registration;
        return registration.update().then(function () { return registration; });
      })
      // A first visit has no active worker until its quick install finishes.
      .then(function () { return navigator.serviceWorker.ready; })
      .then(function (registration) {
        clearRegistrationError();
        requestPersistentStorage();
        if (navigator.onLine && registration.active && !registration.installing && !registration.waiting) {
          registration.active.postMessage({ type: "refresh-offline-reader" });
        }
        keepToysWhenIdle(registration);
      })
      .catch(function (error) {
        saveRegistrationError(error);
      });
  });
})();
