(function () {
  "use strict";
  // Next page ahead (FORUM_NEXT_PAGE_PREFETCH_ENABLED): once the page is idle, fetch the page
  // its marked Next link opens, so the click is answered without waiting on the server.
  // The offline helper (service_worker.js) keeps the answer for the navigation; without a
  // worker, a prefetch hint asks the browser to (Safari ignores the hint). Offline or with
  // Save-Data on, nothing is fetched.
  //
  // The Tools page does the same for the pages its buttons open beside it, when there is room
  // for the pane: the worker fetches those marked data-prefetch-ahead one at a time, lowest
  // number first, and keeps each for two minutes. Coming back to the buttons asks again for
  // the ones used or expired. The other buttons open pages that are never kept (no-store);
  // resting the pointer on one starts its request before the click.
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

  var TOOLS = ".tool-launcher-button[href]";
  var AHEAD = "data-prefetch-ahead";
  var TOOLS_KEEP_MS = 2 * 60 * 1000;
  var REST_MS = 60;

  function toolsWorker() {
    var beside = window.forumOpenBeside;
    if (!beside || !beside.hasRoom || !beside.hasRoom() || !navigator.onLine) return null;
    if (navigator.connection && navigator.connection.saveData) return null;
    return navigator.serviceWorker && navigator.serviceWorker.controller;
  }

  function startTools() {
    var links = Array.prototype.slice.call(document.querySelectorAll(TOOLS + "[" + AHEAD + "]"));
    var worker = links.length ? toolsWorker() : null;
    if (!worker) return;
    links.sort(function (a, b) { return a.getAttribute(AHEAD) - b.getAttribute(AHEAD); });
    worker.postMessage({ type: "prefetch-pages", urls: links.map(function (link) { return link.href; }), keepMs: TOOLS_KEEP_MS });
  }

  function watchTools() {
    var launcher = document.querySelector(".tool-launcher");
    if (!launcher) return;
    var resting = null;
    launcher.addEventListener("pointerenter", startTools);
    launcher.addEventListener("pointerover", function (event) {
      var link = event.target.closest(TOOLS);
      window.clearTimeout(resting);
      if (!link) return;
      resting = window.setTimeout(function () {
        var worker = toolsWorker();
        if (!worker) return;
        // The button in hand goes ahead of the list.
        worker.postMessage(link.hasAttribute(AHEAD)
          ? { type: "prefetch-page", url: link.href, keepMs: TOOLS_KEEP_MS }
          : { type: "early-fetch", url: link.href });
      }, REST_MS);
    });
    // Once pressed, the click itself opens the page; a request after it would be a second one.
    ["pointerleave", "pointerdown"].forEach(function (name) {
      launcher.addEventListener(name, function () { window.clearTimeout(resting); });
    });
  }

  function begin() {
    start();
    startTools();
  }

  function later() {
    if (typeof window.requestIdleCallback === "function") window.requestIdleCallback(begin, { timeout: 2000 });
    else window.setTimeout(begin, 500);
  }

  watchTools();

  later();
  // Back from the back/forward cache: the kept page was taken by the first click, so ask again.
  window.addEventListener("pageshow", function (event) { if (event.persisted) later(); });
})();
