(function () {
  "use strict";
  // All/Liked and sort switch in the page (instant_taps): a click on a view or sort link of
  // the board reads that address's kept copy from this device and swaps the list in place,
  // with the address and Back kept in step. No copy, or anything unexpected: the link
  // navigates as usual. Without JavaScript the links are plain links.
  var runtime = window.forumBrowserRuntime;
  if (!runtime || !runtime.offlineCachePrefix || !window.caches || !window.history || !window.history.pushState || typeof DOMParser !== "function") return;
  if (document.documentElement.getAttribute("data-nav-cached-copy") !== "1") return;
  var CACHE = runtime.offlineCachePrefix + "nav-copy";
  var LINKS = '[data-nav-key="all"][href], [data-nav-key="liked"][href], [data-nav-key="newest"][href], [data-nav-key="oldest"][href], [data-nav-key="top"][href]';
  var LIST = "section.board-list, section.thread-list";
  var COMPOSER = "[data-compose-root]";

  function plain(event) {
    return !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) && (event.button === undefined || event.button === 0);
  }

  function keptPage(href) {
    return window.caches.has(CACHE).then(function (has) {
      if (!has) return null;
      return window.caches.open(CACHE).then(function (cache) { return cache.match(href); });
    }).then(function (response) { return response ? response.text() : null; });
  }

  // Swap the list section; the composer on screen stays, with whatever is typed in it.
  function swap(html) {
    var next = new DOMParser().parseFromString(html, "text/html");
    var incoming = next.querySelector(LIST);
    var current = document.querySelector(LIST);
    if (!incoming || !current || incoming.tagName !== current.tagName || incoming.className !== current.className) return false;
    var fresh = document.importNode(incoming, true);
    var keep = current.querySelector(COMPOSER);
    var slot = fresh.querySelector(COMPOSER);
    if (keep && slot) slot.parentNode.replaceChild(keep, slot);
    current.parentNode.replaceChild(fresh, current);
    if (next.title) document.title = next.title;
    document.dispatchEvent(new CustomEvent("forum:board-view-swapped", { detail: { url: location.href } }));
    return true;
  }

  function show(href, push) {
    return keptPage(href).then(function (html) {
      if (html === null) return false;
      if (push) {
        if (!history.state || !history.state.boardViewSwitch) history.replaceState({ boardViewSwitch: true }, "", location.href);
        history.pushState({ boardViewSwitch: true }, "", href);
      }
      return swap(html);
    });
  }

  document.addEventListener("click", function (event) {
    if (event.defaultPrevented || !plain(event)) return;
    var link = event.target instanceof Element ? event.target.closest(LINKS) : null;
    if (!link || (link.target && link.target !== "_self")) return;
    var url;
    try { url = new URL(link.href, location.href); } catch (error) { return; }
    if (url.origin !== location.origin || url.pathname !== location.pathname || !document.querySelector(LIST)) return;
    event.preventDefault();
    var href = url.href.split("#")[0];
    var menu = link.closest("details[open]");
    if (menu) menu.removeAttribute("open");
    var leave = function () {
      if (window.forumLoadingIndicator) window.forumLoadingIndicator.show();
      location.assign(href);
    };
    show(href, true).then(function (swapped) {
      if (!swapped) leave();
    }, leave);
  });

  window.addEventListener("popstate", function (event) {
    if (!event.state || !event.state.boardViewSwitch) return;
    var href = location.href.split("#")[0];
    show(href, false).then(function (swapped) {
      if (!swapped) location.reload();
    }, function () { location.reload(); });
  });
})();
