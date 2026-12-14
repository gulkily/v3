(function () {
  "use strict";
  // Next page ahead (FORUM_NEXT_PAGE_PREFETCH_ENABLED): once the page is idle, fetch the page
  // its marked Next link opens, so the click is answered without waiting on the server.
  // The offline helper (service_worker.js) keeps the answer for the navigation; without a
  // worker, a prefetch hint asks the browser to (Safari ignores the hint). Offline or with
  // Save-Data on, nothing is fetched.
  var NEXT = 'a[rel="next"][data-prefetch-next][href]';

  function nextHref() {
    var link = document.querySelector(NEXT);
    if (!link) return null;
    var url;
    try { url = new URL(link.href, location.href); } catch (error) { return null; }
    if (url.origin !== location.origin) return null;
    url.hash = "";
    return url.href === location.href.split("#")[0] ? null : url.href;
  }

  function start() {
    var href = nextHref();
    if (!href || !navigator.onLine) return;
    if (navigator.connection && navigator.connection.saveData) return;
    var worker = navigator.serviceWorker && navigator.serviceWorker.controller;
    if (worker) {
      worker.postMessage({ type: "prefetch-page", url: href });
      return;
    }
    if (document.querySelector('link[rel="prefetch"][href="' + CSS.escape(href) + '"]')) return;
    var hint = document.createElement("link");
    hint.rel = "prefetch";
    hint.href = href;
    document.head.appendChild(hint);
  }

  function later() {
    if (typeof window.requestIdleCallback === "function") window.requestIdleCallback(start, { timeout: 2000 });
    else window.setTimeout(start, 500);
  }

  later();
  // Back from the back/forward cache: the kept page was taken by the first click, so ask again.
  window.addEventListener("pageshow", function (event) { if (event.persisted) later(); });
})();
