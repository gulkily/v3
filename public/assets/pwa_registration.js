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
        if (navigator.onLine && registration.active && !registration.installing && !registration.waiting) {
          registration.active.postMessage({ type: "refresh-offline-reader" });
        }
      })
      .catch(function (error) {
        saveRegistrationError(error);
      });
  });
})();
