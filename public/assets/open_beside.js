(function () {
  // Open beside (FORUM_OPEN_BESIDE_ENABLED): with the mode on, a plain click on
  // a link in the page's content opens that page in one pane to the right of
  // the content column, when there is room for it. The pane is a frame named
  // forum-open-beside under a bar with Back, Forward, Reload, the page's title,
  // Copy link, Open alone and Close;
  // layout.php hides the site header, ruler and status bar in a page shown
  // there. Focus stays on the clicked link; the opening is announced. The pane's
  // page and scroll position are saved, so the pane is back on the next main
  // page; it hides while the window has no room and reloads when the theme
  // changes. The mode is switched with the Beside toggle on the
  // reading-margins ruler (reading_margins.php); layout.php restores it before
  // paint as data-open-beside="on". Links inside [data-open-beside-default]
  // (the Tools page) open in the pane with the mode off too; that pane belongs
  // to its page and is not saved for the next one.
  //
  // Beside stack (FORUM_BESIDE_STACK_ENABLED, data-beside-stack on <html>):
  // with the mode on, each opened page is added at the bottom of the pane,
  // under the pages already there, and a list (LISTS below) opens in the main
  // page instead, from either column. Without the flag the pane holds one page.
  var root = document.documentElement;
  // A page inside the pane never opens a pane of its own. Its links load in
  // the pane, except links to other sites, which take the whole tab: most
  // sites refuse to be shown in a frame.
  if (root.hasAttribute("data-open-beside-framed")) {
    window.addEventListener("click", function (event) {
      if (event.defaultPrevented) return;
      // In a stack, the main page decides where the link goes.
      try {
        var beside = window.parent.forumOpenBeside;
        if (beside && beside.takeFramed(event, window)) return;
      } catch (error) {
      }
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      var link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
      if (!link || link.hasAttribute("download") || link.getAttribute("target")) return;
      var url;
      try {
        url = new URL(link.href, location.href);
      } catch (error) {
        return;
      }
      if (url.origin === location.origin || (url.protocol !== "http:" && url.protocol !== "https:")) return;
      event.preventDefault();
      window.top.location.href = url.href;
    });
    // A click on a field gives it focus even when the click also had to move
    // focus into this frame. Firefox under test automation stops at the frame
    // when something in the main page was focused, and the main page's
    // clicked link always is.
    window.addEventListener("click", function (event) {
      var field = event.target && event.target.closest ? event.target.closest("textarea, input, select, [contenteditable='true']") : null;
      if (field && !field.disabled && document.activeElement !== field && typeof field.focus === "function") {
        field.focus();
      }
    });
    return;
  }

  var runtime = window.forumBrowserRuntime || {};
  var modeKey = runtime.openBesideStorageKey;
  var paneKey = runtime.openBesidePaneStorageKey;
  var FRAME_NAME = "forum-open-beside";
  var GUTTER = 16;
  var pane = null;
  // The pages in the pane, top to bottom: { el, title, alone, note, frame,
  // waiting, address, height, titleWatch, announce, restoreScroll, visits }.
  var items = [];
  var status = null;
  // Set by Open alone.
  var leaving = false;
  var scrollKey = paneKey ? paneKey + "-scroll" : null;
  var stackKey = runtime.openBesideStackStorageKey;
  // Loads the pages of a restored stack as they come near the visible part.
  var nearby = null;

  // Pages that list things. In a stack they open in the main page; every
  // other page (a thread, a post, a profile, a tool, a document) is added to
  // the pane.
  var LISTS = /^\/(?:(?:threads|agent|messages|lobby|backlog|tools)?\/?|(?:recent|activity|tags|search|users|gallery|calendar|unread|forte|music|tracks|guestbook)(?:\/.*)?)$/;
  // Pages shown at their full height, so the column has one scrollbar. The
  // others are as tall as the column: some of them fill the window by design.
  var FULL_HEIGHT = /^\/(?:threads|posts|profiles|user)\/[^/]+\/?$/;
  // Pages that draw their own window instead of the site's layout, so they don't
  // inset themselves in the pane; their frame is as wide as the column.
  var OWN_WINDOW = /^\/(?:forte|diagnostics)(?:\/|$)/;
  // Files a browser saves instead of showing.
  var FILES = /^\/downloads\/|\.(?:ics|zip|gz|tar|sqlite3)$/;

  // Visit history (visit_history.js, when its flag is on) is told what each
  // pane load is, so a restored pane is not a new visit and Open alone moves
  // the tab to the pane's visit.
  function tellHistory(name, detail) {
    var visits = window.forumVisitHistory;
    if (visits && typeof visits[name] === "function") visits[name](detail);
  }

  function read(key) {
    try {
      return key ? localStorage.getItem(key) : null;
    } catch (error) {
      return null;
    }
  }

  // A saved page is used only if it is a path on this site.
  function sitePath(value) {
    return typeof value === "string" && /^\/(?!\/)/.test(value) ? value : null;
  }

  function modeOn() {
    return root.getAttribute("data-open-beside") === "on";
  }

  function store(key, value) {
    try {
      if (!key) return;
      if (value === null) {
        localStorage.removeItem(key);
      } else {
        localStorage.setItem(key, value);
      }
    } catch (error) {
    }
  }

  function stacking() {
    return modeOn() && root.hasAttribute("data-beside-stack");
  }

  // The pane is kept for the next page only while the mode is on.
  function storePane(key, value) {
    if (value === null || modeOn()) store(key, value);
  }

  // Where a pane fits: from the content column's right edge to the window's,
  // no wider than the site's normal column, and at least 20rem (the width every
  // page is built to fit). Returns null when there is no room.
  function room() {
    var main = document.querySelector(".main");
    var shell = document.querySelector(".shell");
    if (!main || !shell || !window.matchMedia("(min-width: 640px)").matches) return null;
    var left = main.getBoundingClientRect().right + GUTTER;
    var space = root.clientWidth - left - GUTTER;
    var smallest = 20 * parseFloat(getComputedStyle(root).fontSize);
    if (space < smallest) return null;
    var ruler = document.querySelector("[data-role='reading-margins']");
    var rulerBottom = ruler ? ruler.getBoundingClientRect().bottom : 0;
    var inset = getComputedStyle(shell);
    var column = shell.getBoundingClientRect().width - parseFloat(inset.paddingLeft) - parseFloat(inset.paddingRight);
    // The first card of the column, so both columns start on one line.
    var card = main.querySelector(".card");
    var mainTop = main.getBoundingClientRect().top;
    var cardTop = card ? card.getBoundingClientRect().top : mainTop;
    var firstLine = cardTop - mainTop < 3 * GUTTER ? cardTop : mainTop;
    return {
      left: Math.round(left),
      width: Math.round(Math.min(space, Math.max(smallest, column))),
      // Level with the column's first card, and below the ruler while it is on
      // screen, so its stops and the toggle stay usable.
      top: Math.round(Math.max(GUTTER / 2, rulerBottom + 4, firstLine)),
    };
  }

  function place() {
    if (!pane) return;
    var fit = room();
    pane.hidden = fit === null;
    if (fit === null) return;
    pane.style.left = fit.left + "px";
    pane.style.width = fit.width + "px";
    pane.style.top = fit.top + "px";
    items.forEach(size);
  }

  var placing = false;
  function placeSoon() {
    if (placing) return;
    placing = true;
    requestAnimationFrame(function () {
      placing = false;
      if (pane) {
        place();
      } else {
        restore();
      }
    });
  }

  function build() {
    pane = document.createElement("aside");
    pane.className = "open-beside";
    pane.setAttribute("data-open-beside-pane", "");
    pane.setAttribute("aria-label", "Beside");
    pane.classList.toggle("open-beside--stack", stacking());
    pane.addEventListener("scroll", saveStackSoon, { passive: true });
    document.body.appendChild(pane);
    if (!status) {
      status = document.createElement("p");
      status.className = "visually-hidden";
      status.setAttribute("role", "status");
      status.setAttribute("data-open-beside-status", "");
      document.body.appendChild(status);
    }
    place();
  }

  // A button of the bar: an icon in the button's own ink, named by its tooltip
  // and label; with words, the words are the name.
  function tool(item, tag, label, icon, words) {
    var node = document.createElement(tag);
    if (tag === "button") node.type = "button";
    node.className = "open-beside__action";
    node.title = label;
    var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("aria-hidden", "true");
    var path = document.createElementNS("http://www.w3.org/2000/svg", "path");
    path.setAttribute("d", icon);
    svg.appendChild(path);
    node.appendChild(svg);
    if (words) {
      var text = document.createElement("span");
      text.textContent = words;
      node.appendChild(text);
    } else {
      node.setAttribute("aria-label", label);
    }
    item.bar.appendChild(node);
    return node;
  }

  // The pages this pane has shown, for Back and Forward. The browser's own
  // history is shared with the main page, so it can't be used for this. A load
  // that is a move (by the bar, or by the browser's Back) moves along the
  // list; any other new address drops what was ahead and is added.
  function keepTrail(item, address, moved) {
    var here = item.trail[item.at];
    if (item.moving || here === undefined || pageOf(here) === pageOf(address)) {
      if (here === undefined) item.at = 0;
      item.trail[item.at] = address;
    } else if (moved && [item.at - 1, item.at + 1].some(function (at) {
      if (item.trail[at] === undefined || pageOf(item.trail[at]) !== pageOf(address)) return false;
      item.at = at;
      return true;
    })) {
      item.trail[item.at] = address;
    } else {
      item.trail = item.trail.slice(0, item.at + 1).concat(address);
      item.at = item.trail.length - 1;
    }
    item.moving = false;
    showMoves(item);
  }

  // Not `disabled`: a button pressed by keyboard keeps the focus at the end of the list.
  function showMoves(item) {
    item.back.setAttribute("aria-disabled", item.at > 0 ? "false" : "true");
    item.forward.setAttribute("aria-disabled", item.at < item.trail.length - 1 ? "false" : "true");
  }

  function move(item, by) {
    if (!item.frame || item.trail[item.at + by] === undefined) return;
    item.at += by;
    go(item, item.trail[item.at]);
  }

  // Shows a page this pane has shown before: no Back step, no new visit.
  function go(item, address) {
    item.moving = true;
    item.announce = true;
    showMoves(item);
    if (stacking()) item.frame.setAttribute("data-beside-visit", "restore");
    else tellHistory("paneLoading", "restore");
    item.frame.contentWindow.location.replace(address);
  }

  function reload(item) {
    if (!item.frame) return;
    var url = item.trail[item.at] || item.address;
    if (item.el.classList.contains("open-beside--failed")) {
      go(item, url);
      return;
    }
    item.frame.contentWindow.location.reload();
  }

  // The full address, copied; where the browser refuses (a plain http site),
  // it is shown in the title's place, selected, ready to copy by hand.
  function copyLink(item) {
    var link = new URL(item.address, location.href).href;
    var words = item.copy.querySelector("span");
    var done = navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(link) : Promise.reject(new Error("no clipboard"));
    done.then(function () {
      words.textContent = "Copied";
      status.textContent = "Link copied";
      window.clearTimeout(item.copied);
      item.copied = window.setTimeout(function () { words.textContent = "Copy link"; }, 1500);
    }, function () {
      if (item.link) return;
      item.link = document.createElement("input");
      item.link.className = "open-beside__link";
      item.link.readOnly = true;
      item.link.value = link;
      item.link.setAttribute("aria-label", "Link to this page");
      item.link.addEventListener("blur", function () { hideLink(item); });
      item.title.hidden = true;
      item.title.before(item.link);
      item.link.focus();
      item.link.select();
    });
  }

  function hideLink(item) {
    var link = item.link;
    if (!link) return;
    item.link = null;
    link.remove();
    item.title.hidden = false;
  }

  // One page in the pane: its bar (moves, the page's title, Open alone, which makes
  // it the main page, and Close), its frame, and a note shown in place of a
  // page that could not be loaded.
  function addItem(address) {
    var item = { address: address, height: 0, frame: null, waiting: null, titleWatch: null, sizeWatch: null, announce: false, restoreScroll: null, seen: null, trail: [], at: 0, moving: false, link: null };
    item.el = document.createElement("section");
    item.el.className = "open-beside__item";
    item.el.setAttribute("data-open-beside-item", "");
    var bar = document.createElement("div");
    bar.className = "card open-beside__bar";
    item.bar = bar;
    item.back = tool(item, "button", "Back", "M19 12H5M11 6l-6 6 6 6");
    item.back.addEventListener("click", function () { move(item, -1); });
    item.forward = tool(item, "button", "Forward", "M5 12h14M13 6l6 6-6 6");
    item.forward.addEventListener("click", function () { move(item, 1); });
    item.again = tool(item, "button", "Reload", "M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7");
    item.again.addEventListener("click", function () { reload(item); });
    showMoves(item);
    item.title = document.createElement("span");
    item.title.className = "open-beside__title";
    bar.appendChild(item.title);
    item.copy = tool(item, "button", "Copy this page's address", "M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1.2 1.2M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1.2-1.2", "Copy link");
    item.copy.setAttribute("data-open-beside-copy", "");
    item.copy.addEventListener("click", function () { copyLink(item); });
    item.alone = tool(item, "a", "Open alone", "M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7");
    item.alone.setAttribute("data-open-beside-alone", "");
    item.alone.href = address;
    item.alone.addEventListener("click", function (event) {
      if (stacking()) {
        // A new tab or window leaves the stack as it is.
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        saveStack(item);
      } else {
        store(paneKey, null);
        store(scrollKey, null);
      }
      // The main page is about to become this page; a load still on its way
      // must not save the pane again.
      leaving = true;
      tellHistory("paneAlone", item.frame);
    });
    item.closer = tool(item, "button", "Close", "M6 6l12 12M18 6L6 18");
    item.closer.setAttribute("data-open-beside-close", "");
    item.closer.addEventListener("click", function () { closeItem(item); });
    item.note = document.createElement("p");
    item.note.className = "open-beside__note";
    item.note.hidden = true;
    item.note.textContent = "This page could not be loaded. If you are offline, it has no offline copy.";
    item.el.appendChild(bar);
    item.el.appendChild(item.note);
    pane.appendChild(item.el);
    items.push(item);
    return item;
  }

  // Starts loading a page. kind: "open" for a reader's click, "restore" for a
  // page the last main page left open. from: the stacked frame it was clicked in.
  function load(item, address, kind, from) {
    hideLink(item);
    item.moving = false;
    item.alone.href = address;
    markSource();
    var fresh = !item.frame;
    if (fresh) {
      item.frame = document.createElement("iframe");
      item.frame.className = "open-beside__frame";
      item.frame.name = FRAME_NAME;
      item.frame.title = "Page opened beside";
      item.frame.addEventListener("load", function () { loaded(item); });
    }
    if (stacking()) {
      item.frame.setAttribute("data-beside-visit", kind);
      var parent = from && from.getAttribute("data-beside-visit-id");
      if (parent) item.frame.setAttribute("data-beside-visit-parent", parent);
    } else {
      item.frame.removeAttribute("data-beside-visit");
      tellHistory("paneLoading", kind);
    }
    item.el.classList.toggle("open-beside__item--own-window", OWN_WINDOW.test(pathOf(address)));
    // The address is set before the frame joins the page, so opening a page
    // adds no Back step.
    item.frame.src = address;
    if (!fresh) return;
    if (item.waiting) {
      item.el.replaceChild(item.frame, item.waiting);
      item.waiting = null;
    } else {
      item.el.appendChild(item.frame);
    }
    size(item);
  }

  // In a stack each frame has a height of its own: the page's full height for
  // FULL_HEIGHT pages, the column's for the rest.
  function size(item) {
    var box = item.frame || item.waiting;
    if (!box || !pane) return;
    if (!pane.classList.contains("open-beside--stack")) {
      box.style.height = "";
      return;
    }
    if (pane.hidden) return;
    var column = Math.max(0, pane.clientHeight - item.bar.offsetHeight);
    var height = column;
    if (item.waiting) {
      height = item.height || column;
    } else if (FULL_HEIGHT.test(pathOf(item.address))) {
      // Until the page is in, the height it had last time.
      height = item.height || column;
      try {
        var page = item.frame.contentDocument.documentElement;
        if (page.hasAttribute("data-beside-full-height")) height = Math.ceil(page.getBoundingClientRect().height);
      } catch (error) {
      }
      item.height = height;
    } else {
      item.height = 0;
    }
    if (box.style.height !== height + "px") box.style.height = height + "px";
  }

  // Lets a page be as short as its content, and follows it as it changes.
  function fullHeight(item) {
    if (item.sizeWatch) item.sizeWatch.disconnect();
    item.sizeWatch = null;
    if (!stacking() || !FULL_HEIGHT.test(pathOf(item.address))) return;
    var page = item.frame.contentDocument;
    if (!page.documentElement.hasAttribute("data-beside-full-height")) {
      var style = page.createElement("style");
      style.textContent = ":root[data-beside-full-height],:root[data-beside-full-height] body,:root[data-beside-full-height] .shell"
        + "{height:auto!important;min-height:0!important}";
      page.head.appendChild(style);
      page.documentElement.setAttribute("data-beside-full-height", "");
    }
    if (window.ResizeObserver) {
      item.sizeWatch = new ResizeObserver(function () { size(item); });
      item.sizeWatch.observe(page.documentElement);
    }
  }

  function pathOf(address) {
    return String(address || "").split(/[?#]/)[0];
  }

  function pageOf(address) {
    return String(address || "").split("#")[0];
  }

  // Tools marks the button whose page is open beside it.
  function markSource() {
    Array.prototype.forEach.call(document.querySelectorAll("[data-open-beside-default] .tool-launcher-button[href]"), function (link) {
      var shown = !!pane && items.some(function (item) { return pathOf(item.address) === link.pathname; });
      if (shown) link.setAttribute("aria-current", "true");
      else link.removeAttribute("aria-current");
    });
  }

  function isList(address) {
    return LISTS.test(pathOf(address));
  }

  // The page changed: by a click here, a link followed inside it, or a form
  // posted there. The bar and the saved address follow it.
  function showTitle(item, name, address) {
    item.name = name || address || "";
    item.title.textContent = item.name;
    if (item.frame) item.frame.title = name ? "Beside: " + name : "Page opened beside";
  }

  function loaded(item) {
    var frame = item.frame;
    if (!frame || leaving || items.indexOf(item) === -1) return;
    var address = null;
    var name = "";
    var readable = true;
    var moved = false;
    try {
      var at = frame.contentWindow.location;
      if (at.href === "about:blank") return;
      address = at.pathname + at.search + at.hash;
      name = frame.contentDocument.title || "";
      var entry = frame.contentWindow.performance.getEntriesByType("navigation")[0];
      moved = !!entry && entry.type === "back_forward";
      // The worker's not-on-device page (instant_taps) is the same failure as the browser's error page.
      if (frame.contentDocument.querySelector("[data-offline-missing]")) readable = false;
    } catch (error) {
      // The browser's own error page: the load failed. Offline, that is a page
      // with no offline copy.
      readable = false;
    }
    item.el.classList.toggle("open-beside--failed", !readable);
    item.note.hidden = readable;
    if (!readable) {
      showTitle(item, "Not available", null);
      if (item.announce) {
        item.announce = false;
        status.textContent = item.note.textContent;
      }
      return;
    }
    item.el.classList.toggle("open-beside__item--own-window", !frame.contentDocument.documentElement.hasAttribute("data-open-beside-framed"));
    showTitle(item, name, address);
    // A page may name itself after it loads (the offline reader does, once it
    // has drawn the thread); the bar follows.
    if (item.titleWatch) item.titleWatch.disconnect();
    try {
      var shown = frame.contentDocument;
      var head = shown.querySelector("head");
      if (head && window.MutationObserver) {
        item.titleWatch = new MutationObserver(function () {
          if (item.frame && item.frame.contentDocument === shown) showTitle(item, shown.title || "", address);
        });
        item.titleWatch.observe(head, { childList: true, subtree: true, characterData: true });
      }
    } catch (error) {
    }
    item.address = address;
    item.alone.href = address;
    keepTrail(item, address, moved);
    markSource();
    if (stacking()) {
      fullHeight(item);
      size(item);
      // A page of the stack that moved on (the next page of a long thread, a
      // reply just posted) or was opened at a spot shows its start or the spot.
      // A page brought back, or reloaded for a new theme, stays put.
      if (item.seen !== null && item.seen !== address) showSpot(item, true);
      else if (item.announce) showSpot(item, false);
      item.seen = address;
      saveStack();
    } else {
      storePane(paneKey, address);
      // Back where the reader was, when this is the page the last main page left open.
      if (item.restoreScroll && item.restoreScroll.address === address) {
        frame.contentWindow.scrollTo(0, item.restoreScroll.y);
      }
      item.restoreScroll = null;
      try {
        frame.contentWindow.addEventListener("scroll", saveScroll, { passive: true });
      } catch (error) {
      }
    }
    if (item.announce) {
      item.announce = false;
      status.textContent = "Opened beside: " + (name || address || "page");
    }
  }

  // Scrolls the column to the spot an address names (#…) in a full-height
  // page; the frame itself has nothing to scroll. With no spot, to the page's
  // start if asked.
  function showSpot(item, orStart) {
    var spot = item.address.indexOf("#") === -1 ? "" : item.address.slice(item.address.indexOf("#") + 1);
    if (spot !== "" && item.frame.contentDocument.documentElement.hasAttribute("data-beside-full-height")) {
      try {
        var node = item.frame.contentDocument.getElementById(decodeURIComponent(spot));
        if (node) {
          scrollPane(item.el.offsetTop + node.getBoundingClientRect().top);
          return;
        }
      } catch (error) {
      }
    }
    if (orStart) scrollPane(item.el.offsetTop);
  }

  // Glides, or jumps for a reader who asked for less motion.
  function scrollPane(top) {
    var still = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    pane.scrollTo({ top: top, behavior: still ? "auto" : "smooth" });
  }

  // The stack is saved in this browser as its pages, with the title and height
  // each had, so a restored stack keeps its place before its pages are in.
  var lastSaved = null;
  function saveStack(without) {
    if (!pane || leaving || !stacking()) return;
    var kept = items.filter(function (item) { return item !== without; });
    lastSaved = kept.length === 0 ? null : JSON.stringify({
      top: pane.hidden ? paneTop : Math.round(pane.scrollTop),
      pages: kept.map(function (item) { return { address: item.address, title: item.name || "", height: item.height }; }),
    });
    store(stackKey, lastSaved);
  }

  var paneTop = 0;
  var savingStack = false;
  function saveStackSoon() {
    if (!pane || pane.hidden) return;
    paneTop = Math.round(pane.scrollTop);
    if (savingStack) return;
    savingStack = true;
    setTimeout(function () {
      savingStack = false;
      saveStack();
    }, 150);
  }

  function savedStack() {
    try {
      var saved = JSON.parse(read(stackKey) || "null");
      var pages = saved && Array.isArray(saved.pages) ? saved.pages.filter(function (page) { return page && sitePath(page.address) !== null; }) : [];
      return { top: Number(saved && saved.top) || 0, pages: pages };
    } catch (error) {
      return { top: 0, pages: [] };
    }
  }

  function restoreStack() {
    var saved = savedStack();
    // The one page kept from before the stack was turned on.
    var single = sitePath(read(paneKey));
    if (saved.pages.length === 0 && single !== null) saved.pages.push({ address: single });
    if (saved.pages.length === 0 || room() === null) return;
    build();
    if (window.IntersectionObserver) {
      nearby = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          items.forEach(function (item) { if (item.el === entry.target) wake(item); });
        });
      }, { root: pane, rootMargin: "100% 0px" });
    }
    saved.pages.forEach(function (page) {
      var item = addItem(page.address);
      item.height = Math.max(0, Number(page.height) || 0);
      item.waiting = document.createElement("div");
      item.waiting.className = "open-beside__waiting";
      item.el.appendChild(item.waiting);
      showTitle(item, typeof page.title === "string" ? page.title : "", page.address);
      size(item);
    });
    pane.scrollTop = saved.top;
    lastSaved = read(stackKey);
    items.slice().forEach(function (item) {
      if (nearby) nearby.observe(item.el);
      else wake(item);
    });
    store(paneKey, null);
    store(scrollKey, null);
  }

  function wake(item) {
    if (nearby) nearby.unobserve(item.el);
    if (item.waiting) load(item, item.address, "restore");
  }

  var savingScroll = false;
  function saveScroll() {
    if (savingScroll) return;
    savingScroll = true;
    setTimeout(function () {
      savingScroll = false;
      var frame = items.length ? items[0].frame : null;
      if (!frame || leaving || !modeOn() || stacking()) return;
      try {
        var at = frame.contentWindow.location;
        store(scrollKey, JSON.stringify({ address: at.pathname + at.search + at.hash, y: Math.round(frame.contentWindow.scrollY) }));
      } catch (error) {
      }
    }, 150);
  }

  // The pane the last main page left open comes back on this one, once there
  // is room for it.
  function restore() {
    if (pane || !modeOn()) return;
    if (stacking()) {
      restoreStack();
      return;
    }
    var saved = sitePath(read(paneKey));
    if (saved === null || room() === null) return;
    var restoreScroll = null;
    try {
      var scroll = JSON.parse(read(scrollKey) || "null");
      restoreScroll = scroll && scroll.address === saved && scroll.y > 0 ? scroll : null;
    } catch (error) {
    }
    build();
    var item = addItem(saved);
    item.restoreScroll = restoreScroll;
    load(item, saved, "restore");
  }

  // from: the stacked frame the link was clicked in, if any.
  function open(url, from) {
    if (room() === null) return false;
    if (stacking()) return openStacked(url, from);
    if (!pane) build();
    var item = items[0] || addItem(url);
    item.announce = true;
    item.el.classList.remove("open-beside--failed");
    item.note.hidden = true;
    item.restoreScroll = null;
    store(scrollKey, null);
    item.title.textContent = "";
    item.address = url;
    load(item, url, "open");
    storePane(paneKey, url);
    place();
    return true;
  }

  function openStacked(url, from) {
    // A pane that waited for room, or a page kept from the last main page.
    if (!pane) restore();
    if (!pane) build();
    var already = items.filter(function (item) { return pageOf(item.address) === pageOf(url); })[0];
    if (already) {
      if (url.indexOf("#") !== -1 && already.frame && already.seen !== null) {
        already.address = url;
        already.seen = url;
        showSpot(already, true);
      }
      else scrollPane(already.el.offsetTop);
      wake(already);
      status.textContent = "Already open beside: " + (already.name || already.address);
      return true;
    }
    var item = addItem(url);
    item.announce = true;
    load(item, url, "open", from);
    place();
    scrollPane(item.el.offsetTop);
    saveStack();
    return true;
  }

  function dropItem(item) {
    if (item.titleWatch) item.titleWatch.disconnect();
    if (item.sizeWatch) item.sizeWatch.disconnect();
    if (nearby) nearby.unobserve(item.el);
    item.el.remove();
    items.splice(items.indexOf(item), 1);
    markSource();
  }

  function closeItem(item) {
    if (items.length < 2) {
      close();
      return;
    }
    var at = items.indexOf(item);
    var focused = item.el.contains(document.activeElement);
    dropItem(item);
    // Keyboard readers stay in the stack: the page that took this one's place, or the last.
    if (focused) (items[at] || items[items.length - 1]).closer.focus({ preventScroll: true });
    saveStack();
  }

  // Takes the pane away without forgetting what was saved.
  function discard() {
    items.slice().forEach(dropItem);
    if (nearby) nearby.disconnect();
    nearby = null;
    if (pane) pane.remove();
    pane = null;
    if (status) status.textContent = "";
  }

  function close() {
    discard();
    lastSaved = null;
    store(paneKey, null);
    store(scrollKey, null);
    store(stackKey, null);
  }

  // A page of this site reached by a plain left click that asks for nothing
  // else (a new tab, a download, a spot on the page it is on).
  function linkAddress(event, link, at) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return null;
    if (!link || link.hasAttribute("download")) return null;
    var target = link.getAttribute("target");
    if (target && target !== "_self") return null;
    var url;
    try {
      url = new URL(link.href, at.href);
    } catch (error) {
      return null;
    }
    if (url.origin !== at.origin || (url.protocol !== "http:" && url.protocol !== "https:")) return null;
    if (url.pathname === at.pathname && url.search === at.search && url.hash !== "") return null;
    // In a stack, a page's own next and previous pages stay in their place.
    if (stacking() && (url.pathname === at.pathname || FILES.test(url.pathname))) return null;
    return url.pathname + url.search + url.hash;
  }

  // A link in the main page the pane may take: one in the page's content.
  function paneAddress(event) {
    var link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
    if (!link || !link.closest(".main") || link.closest("[data-open-beside-pane]")) return null;
    return linkAddress(event, link, location);
  }

  // On window, so every page script listening on the document has had its say
  // first: a link another script already handles (an inline reply form, say)
  // arrives here with its default prevented and is left alone.
  window.addEventListener("click", function (event) {
    if (event.defaultPrevented) return;
    take(event);
  });

  // Opens the clicked link in the pane if the mode is on (or the link is inside
  // [data-open-beside-default]), the link is one the pane may take and there is
  // room; says whether it did. A script that handles a link itself
  // (the offline reader's thread titles) calls this first, through window.forumOpenBeside.take, and stands aside on true.
  function take(event) {
    if (!modeOn() && !(event.target && event.target.closest && event.target.closest("[data-open-beside-default]"))) return false;
    var address = paneAddress(event);
    // In a stack, a list is left to load as the main page; the stack comes back on it.
    if (address === null || (stacking() && isList(address)) || !open(address)) return false;
    event.preventDefault();
    return true;
  }

  // A link clicked in a stacked page: a list becomes the main page, anything
  // else is added to the stack. Says whether it took the click; without a
  // stack it never does, and the link loads in its own frame.
  function takeFramed(event, frameWindow) {
    if (!pane || !stacking()) return false;
    var link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
    var address = linkAddress(event, link, frameWindow.location);
    if (address === null) return false;
    if (isList(address)) {
      saveStack();
      event.preventDefault();
      location.href = address;
      return true;
    }
    if (!open(address, frameWindow.frameElement)) return false;
    event.preventDefault();
    return true;
  }

  function setMode(on) {
    if (on) {
      root.setAttribute("data-open-beside", "on");
      // A pane already open (from the Tools page) is kept from here on.
      if (items.length && stacking()) {
        pane.classList.add("open-beside--stack");
        items.forEach(function (item) {
          if (item.frame) item.frame.setAttribute("data-beside-visit", "");
          size(item);
        });
        saveStack();
      } else if (items.length && items[0].address) {
        store(paneKey, items[0].address);
      }
    } else {
      root.removeAttribute("data-open-beside");
      close();
    }
    store(modeKey, on ? "on" : null);
    Array.prototype.forEach.call(document.querySelectorAll("[data-open-beside-toggle]"), function (toggle) {
      toggle.setAttribute("aria-pressed", on ? "true" : "false");
    });
    // The Preferences page shows the same choice in its own row.
    if (window.forumPreferences && typeof window.forumPreferences.render === "function") {
      window.forumPreferences.render();
    }
  }

  // Preferences (preferences.js) switches the mode through here.
  window.forumOpenBeside = { set: setMode, take: take, takeFramed: takeFramed, hasRoom: function () { return room() !== null; } };

  document.addEventListener("click", function (event) {
    var toggle = event.target && event.target.closest ? event.target.closest("[data-open-beside-toggle]") : null;
    if (toggle) setMode(!modeOn());
  });

  // The pane follows the main page's theme: a page reads its theme when it loads.
  if (window.MutationObserver) {
    var shownTheme = root.getAttribute("data-theme");
    new MutationObserver(function () {
      // The theme script may set the same theme again; only a real change counts.
      var theme = root.getAttribute("data-theme");
      if (theme === shownTheme) return;
      shownTheme = theme;
      items.forEach(function (item) {
        if (!item.frame) return;
        try {
          // A page still on its way in picks the theme up by itself.
          if (item.frame.contentWindow.location.href !== "about:blank") item.frame.contentWindow.location.reload();
        } catch (error) {
        }
      });
    }).observe(root, { attributes: true, attributeFilter: ["data-theme"] });
  }

  restore();
  // Back can bring this page out of the browser's page cache with the stack it
  // had then; pages opened since are in the saved one.
  window.addEventListener("pageshow", function (event) {
    leaving = false;
    if (!event.persisted || !stacking() || read(stackKey) === lastSaved) return;
    discard();
    restore();
  });
  window.addEventListener("resize", placeSoon);
  window.addEventListener("scroll", placeSoon, { passive: true });
  if (window.ResizeObserver) {
    var main = document.querySelector(".main");
    if (main) new ResizeObserver(placeSoon).observe(main);
  }
})();
