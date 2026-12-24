(function () {
  // Open beside (FORUM_OPEN_BESIDE_ENABLED): with the mode on, a plain click on
  // a link in the page's content opens that page in one pane to the right of
  // the content column, when there is room for it. The pane is a frame named
  // forum-open-beside under a bar with the page's title, Open alone and Close;
  // layout.php hides the site header, ruler and status bar in a page shown
  // there. Focus stays on the clicked link; the opening is announced. The pane's
  // page and scroll position are saved, so the pane is back on the next main
  // page; it hides while the window has no room and reloads when the theme
  // changes. The mode is switched with the Beside toggle on the
  // reading-margins ruler (reading_margins.php); layout.php restores it before
  // paint as data-open-beside="on". Links inside [data-open-beside-default]
  // (the Tools page) open in the pane with the mode off too; that pane belongs
  // to its page and is not saved for the next one.
  var root = document.documentElement;
  // A page inside the pane never opens a pane of its own. Its links load in
  // the pane, except links to other sites, which take the whole tab: most
  // sites refuse to be shown in a frame.
  if (root.hasAttribute("data-open-beside-framed")) {
    window.addEventListener("click", function (event) {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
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
  var frame = null;
  var title = null;
  var alone = null;
  var note = null;
  var titleWatch = null;
  var status = null;
  // Set when a click opens a page, so the next load is announced once.
  var announceNext = false;
  // A pane restored from the last page: where its page was scrolled to.
  var restoreScroll = null;
  // Set by Open alone.
  var leaving = false;
  var scrollKey = paneKey ? paneKey + "-scroll" : null;

  // Visit history (visit_history.js, when its flag is on) is told what each
  // pane load is, so a restored pane is not a new visit and Open alone moves
  // the tab to the pane's visit.
  function tellHistory(name, kind) {
    var visits = window.forumVisitHistory;
    if (visits && typeof visits[name] === "function") visits[name](kind);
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

  // The pane is kept for the next page only while the mode is on.
  function storePane(key, value) {
    if (value === null || modeOn()) store(key, value);
  }

  // Where a pane fits: from the content column's right edge to the window's,
  // no wider than the site's normal page, and at least 20rem (the width every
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
    return {
      left: Math.round(left),
      width: Math.round(Math.min(space, Math.max(smallest, shell.getBoundingClientRect().width))),
      // Below the ruler while it is on screen, so its stops and the toggle stay usable.
      top: Math.round(Math.max(GUTTER / 2, rulerBottom + 4)),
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
    // The bar: the page's title, Open alone (the pane's page becomes the main
    // page) and Close.
    var bar = document.createElement("div");
    bar.className = "open-beside__bar";
    title = document.createElement("span");
    title.className = "open-beside__title";
    alone = document.createElement("a");
    alone.className = "open-beside__action";
    alone.setAttribute("data-open-beside-alone", "");
    alone.textContent = "Open alone";
    alone.addEventListener("click", function () {
      // The main page is about to become this page; a load still on its way
      // must not save the pane again.
      leaving = true;
      tellHistory("paneAlone");
      store(paneKey, null);
      store(scrollKey, null);
    });
    var closer = document.createElement("button");
    closer.type = "button";
    closer.className = "open-beside__action";
    closer.setAttribute("data-open-beside-close", "");
    closer.textContent = "Close";
    closer.addEventListener("click", close);
    bar.appendChild(title);
    bar.appendChild(alone);
    bar.appendChild(closer);
    frame = document.createElement("iframe");
    frame.className = "open-beside__frame";
    frame.name = FRAME_NAME;
    frame.title = "Page opened beside";
    frame.addEventListener("load", loaded);
    // Shown in place of the page when it could not be loaded.
    note = document.createElement("p");
    note.className = "open-beside__note";
    note.hidden = true;
    note.textContent = "This page could not be loaded. If you are offline, it has no offline copy.";
    pane.appendChild(bar);
    pane.appendChild(note);
    pane.appendChild(frame);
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

  // The pane's page changed: by a click here, a link followed inside the pane,
  // or a form posted there. The bar and the saved address follow it.
  function showTitle(name, address) {
    title.textContent = name || address || "";
    frame.title = name ? "Beside: " + name : "Page opened beside";
  }

  function loaded() {
    if (!frame || leaving) return;
    var address = null;
    var name = "";
    var readable = true;
    try {
      var at = frame.contentWindow.location;
      if (at.href === "about:blank") return;
      address = at.pathname + at.search + at.hash;
      name = frame.contentDocument.title || "";
      // The worker's not-on-device page (instant_taps) is the same failure as the browser's error page.
      if (frame.contentDocument.querySelector("[data-offline-missing]")) readable = false;
    } catch (error) {
      // The browser's own error page: the load failed. Offline, that is a page
      // with no offline copy.
      readable = false;
    }
    pane.classList.toggle("open-beside--failed", !readable);
    note.hidden = readable;
    if (!readable) {
      showTitle("Not available", null);
      if (announceNext) {
        announceNext = false;
        status.textContent = note.textContent;
      }
      return;
    }
    showTitle(name, address);
    // A page may name itself after it loads (the offline reader does, once it
    // has drawn the thread); the bar follows.
    if (titleWatch) titleWatch.disconnect();
    try {
      var shown = frame.contentDocument;
      var head = shown.querySelector("head");
      if (head && window.MutationObserver) {
        titleWatch = new MutationObserver(function () {
          if (frame && frame.contentDocument === shown) showTitle(shown.title || "", address);
        });
        titleWatch.observe(head, { childList: true, subtree: true, characterData: true });
      }
    } catch (error) {
    }
    if (address !== null) {
      alone.href = address;
      storePane(paneKey, address);
      // Back where the reader was, when this is the page the last main page left open.
      if (restoreScroll && restoreScroll.address === address) {
        frame.contentWindow.scrollTo(0, restoreScroll.y);
      }
      restoreScroll = null;
      try {
        frame.contentWindow.addEventListener("scroll", saveScroll, { passive: true });
      } catch (error) {
      }
    }
    if (announceNext) {
      announceNext = false;
      status.textContent = "Opened beside: " + (name || address || "page");
    }
  }

  var savingScroll = false;
  function saveScroll() {
    if (savingScroll) return;
    savingScroll = true;
    setTimeout(function () {
      savingScroll = false;
      if (!frame || leaving || !modeOn()) return;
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
    var saved = sitePath(read(paneKey));
    if (saved === null || room() === null) return;
    try {
      var scroll = JSON.parse(read(scrollKey) || "null");
      restoreScroll = scroll && scroll.address === saved && scroll.y > 0 ? scroll : null;
    } catch (error) {
      restoreScroll = null;
    }
    build();
    alone.href = saved;
    tellHistory("paneLoading", "restore");
    frame.src = saved;
  }

  function open(url) {
    if (room() === null) return false;
    if (!pane) build();
    announceNext = true;
    pane.classList.remove("open-beside--failed");
    note.hidden = true;
    restoreScroll = null;
    store(scrollKey, null);
    title.textContent = "";
    alone.href = url;
    tellHistory("paneLoading", "open");
    frame.src = url;
    storePane(paneKey, url);
    place();
    return true;
  }

  function close() {
    if (pane) pane.remove();
    if (titleWatch) titleWatch.disconnect();
    titleWatch = null;
    pane = null;
    frame = null;
    title = null;
    alone = null;
    note = null;
    if (status) status.textContent = "";
    store(paneKey, null);
    store(scrollKey, null);
  }

  // A link the pane may take: a page of this site, reached by a plain left
  // click, that asks for nothing else (a new tab, a download, a spot on this
  // page).
  function paneAddress(event) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return null;
    var link = event.target && event.target.closest ? event.target.closest("a[href]") : null;
    if (!link || !link.closest(".main") || link.closest("[data-open-beside-pane]")) return null;
    if (link.hasAttribute("download")) return null;
    var target = link.getAttribute("target");
    if (target && target !== "_self") return null;
    var url;
    try {
      url = new URL(link.href, location.href);
    } catch (error) {
      return null;
    }
    if (url.origin !== location.origin || (url.protocol !== "http:" && url.protocol !== "https:")) return null;
    if (url.pathname === location.pathname && url.search === location.search && url.hash !== "") return null;
    return url.pathname + url.search + url.hash;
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
    if (address === null || !open(address)) return false;
    event.preventDefault();
    return true;
  }

  function setMode(on) {
    if (on) {
      root.setAttribute("data-open-beside", "on");
      // A pane already open (from the Tools page) is kept from here on.
      if (pane && alone.getAttribute("href")) store(paneKey, alone.getAttribute("href"));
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
  window.forumOpenBeside = { set: setMode, take: take };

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
      if (!frame) return;
      try {
        // A pane still on its way to its first page picks the theme up by itself.
        if (frame.contentWindow.location.href !== "about:blank") frame.contentWindow.location.reload();
      } catch (error) {
      }
    }).observe(root, { attributes: true, attributeFilter: ["data-theme"] });
  }

  restore();
  window.addEventListener("resize", placeSoon);
  window.addEventListener("scroll", placeSoon, { passive: true });
  if (window.ResizeObserver) {
    var main = document.querySelector(".main");
    if (main) new ResizeObserver(placeSoon).observe(main);
  }
})();
