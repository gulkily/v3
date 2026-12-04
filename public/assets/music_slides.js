// Music slides (/tracks/slides/): Previous, Next, the tiles, the arrow keys and a
// sideways swipe change the slide in place, without a page load, keep the
// address and Back in step, and start the new slide's track. Without this
// script every one of them is a link and nothing starts on its own.
//
// With the Music queue on, the page also checks every 10 seconds for tracks
// shared, or marked #playnext, since it opened. Each goes into "Up next":
// Next plays those first, then resumes the queue where it was.
(function () {
  const root = document.querySelector("[data-music-slides]");
  if (!root || !window.fetch || !window.DOMParser || !history.pushState) return;
  const cache = new Map();
  const upNext = [];                // {id, href} inserted after the current slide, in order added
  const insertedPlayed = new Set(); // ids played from Up next: the queue skips them when it reaches them
  const shown = [];                 // addresses shown before the current one, for Previous
  const additions = new Set();      // id|kind|time of every addition already taken
  let resumeHref = null;            // the queue's own next slide, saved when the first insert plays
  let lastFailure = null;

  const sameOrigin = (href) => {
    try { return new URL(href, location.href).origin === location.origin; } catch (_) { return false; }
  };
  const idOf = (href) => decodeURIComponent((new URL(href, location.href).pathname.match(/^\/tracks\/slides\/([^/]+)$/) || [])[1] || "");
  const currentId = () => (root.querySelector(".music-slide")?.id || "").replace(/^post-/, "");
  const stepHref = (step) => root.querySelector('a[data-music-slides-step="' + step + '"]')?.getAttribute("href") || null;

  // Each slide's markup is the server's own page: fetch it once and keep its slides section.
  function load(href) {
    if (!cache.has(href)) {
      const request = fetch(href, { credentials: "same-origin", signal: AbortSignal.timeout(8000) })
        .then((response) => {
          if (!response.ok) throw new Error("HTTP " + response.status);
          return response.text();
        })
        .then((html) => {
          const section = new DOMParser().parseFromString(html, "text/html").querySelector("[data-music-slides]");
          if (!section) throw new Error("No slide in the page");
          return section;
        });
      request.catch(() => cache.delete(href));
      cache.set(href, request);
    }
    return cache.get(href);
  }

  function prefetchNeighbours() {
    for (const href of [stepHref("previous"), stepHref("next"), upNext[0]?.href, resumeHref]) {
      if (href) load(href).catch(() => {});
    }
  }

  // Closing the current player first stops its sound: a removed frame can keep playing briefly.
  function closePlayers() {
    for (const details of root.querySelectorAll("details[data-media-embed-card][open]")) details.open = false;
  }

  // Opening the player as if tapped makes media_embed_inline_player.js ask the provider
  // to start (YouTube and TikTok autoplay=1, SoundCloud auto_play=true). Browsers allow
  // sound only shortly after a tap or key press, so this runs in the same move, from the
  // prefetched slide. Spotify and Bandcamp have no such request; their player opens ready.
  function start() {
    const details = root.querySelector(".music-slide details[data-media-embed-card]");
    if (!details || details.open) return;
    details.dataset.tapped = "1";
    details.open = true;
  }

  // The player is the page's purpose: on arrival it is open and loaded, without the
  // start request, so the provider's own play button is one click away.
  function show() {
    const details = root.querySelector(".music-slide details[data-media-embed-card]");
    if (details && !details.open) details.open = true;
  }

  // Up next and the check notice sit outside the slide's own markup, so each swap redraws them.
  async function drawQueue() {
    const titles = await Promise.all(upNext.map((item) => load(item.href)
      .then((section) => section.querySelector(".music-slide__title")?.textContent.trim() || item.id)
      .catch(() => item.id)));
    root.querySelector("[data-music-queue-upnext]")?.remove();
    if (titles.length === 0) return;
    const line = document.createElement("p");
    line.className = "music-slides__upnext";
    line.setAttribute("data-music-queue-upnext", "");
    const label = document.createElement("strong");
    label.textContent = "Up next";
    line.append(label);
    for (const title of titles) {
      const name = document.createElement("span");
      name.textContent = title;
      line.append(" ", name);
    }
    root.querySelector(".music-slides__bar")?.after(line);
  }

  function drawNotice() {
    root.querySelector("[data-music-queue-notice]")?.remove();
    if (lastFailure === null) return;
    const notice = document.createElement("div");
    notice.className = "music-slides__notice";
    notice.setAttribute("role", "status");
    notice.setAttribute("data-music-queue-notice", "");
    const message = document.createElement("p");
    message.textContent = "New tracks aren't arriving. Still trying.";
    const details = document.createElement("details");
    const summary = document.createElement("summary");
    summary.textContent = "Details";
    const pre = document.createElement("pre");
    pre.textContent = lastFailure;
    details.append(summary, pre);
    notice.append(message, details);
    root.querySelector(".music-slides__bar")?.after(notice);
  }

  function swap(section, focusStep, play) {
    closePlayers();
    root.replaceChildren(...[...section.childNodes].map((node) => document.importNode(node, true)));
    if (root.getBoundingClientRect().top < 0) root.scrollIntoView({ block: "start" });
    if (focusStep) root.querySelector('[data-music-slides-step="' + focusStep + '"]')?.focus({ preventScroll: true });
    if (play) start(); else show();
    drawNotice();
    drawQueue();
    prefetchNeighbours();
  }

  async function go(href, { push = true, focusStep = null, play = true, remember = true } = {}) {
    if (!href || !sameOrigin(href)) return;
    let section;
    try {
      section = await load(href);
    } catch (_) {
      // The slide could not be fetched in place: follow the link instead.
      location.href = href;
      return;
    }
    if (remember) shown.push(location.pathname);
    if (push) history.pushState({ musicSlide: href }, "", href);
    swap(section, focusStep, play);
  }

  // The queue's next slide from `href` on, skipping tracks already played from Up next.
  async function queueFrom(href) {
    for (let hops = 0; href && insertedPlayed.has(idOf(href)) && hops < 50; hops++) {
      try {
        href = (await load(href)).querySelector('a[data-music-slides-step="next"]')?.getAttribute("href") || null;
      } catch (_) {
        break;
      }
    }
    return href;
  }

  async function move(step, focusStep = null) {
    if (step === "previous") {
      const back = shown.pop() || stepHref("previous");
      if (back) go(back, { focusStep, remember: false });
      return;
    }
    if (upNext.length > 0) {
      const item = upNext.shift();
      if (resumeHref === null) resumeHref = stepHref("next") || "";
      insertedPlayed.add(item.id);
      go(item.href, { focusStep });
      return;
    }
    const href = await queueFrom(resumeHref !== null ? resumeHref : stepHref("next"));
    resumeHref = null;
    if (href) go(href, { focusStep });
  }

  root.addEventListener("click", (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const target = event.target instanceof Element ? event.target : null;
    const step = target?.closest("[data-music-slides-step]");
    if (step && root.contains(step)) {
      event.preventDefault();
      move(step.getAttribute("data-music-slides-step"), step.getAttribute("data-music-slides-step"));
      return;
    }
    const tile = target?.closest(".music-slides__tiles a");
    if (!tile || !root.contains(tile)) return;
    event.preventDefault();
    go(tile.getAttribute("href"));
  });

  document.addEventListener("keydown", (event) => {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const target = event.target;
    if (target instanceof Element && target.closest("input, textarea, select, [contenteditable]")) return;
    const step = event.key === "ArrowRight" ? "next" : event.key === "ArrowLeft" ? "previous" : null;
    if (!step) return;
    event.preventDefault();
    move(step);
  });

  // A swipe counts only when it is clearly sideways, so scrolling the page never changes the slide.
  let touch = null;
  root.addEventListener("touchstart", (event) => {
    touch = event.touches.length === 1 ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
  }, { passive: true });
  root.addEventListener("touchend", (event) => {
    if (!touch || event.changedTouches.length !== 1) return;
    const dx = event.changedTouches[0].clientX - touch.x;
    const dy = event.changedTouches[0].clientY - touch.y;
    touch = null;
    if (Math.abs(dx) < 60 || Math.abs(dx) < 2 * Math.abs(dy)) return;
    move(dx < 0 ? "next" : "previous");
  });

  history.replaceState({ musicSlide: location.href }, "", location.href);
  window.addEventListener("popstate", (event) => {
    // Back and Forward show the slide without starting it: no tap went with them.
    if (event.state && event.state.musicSlide) go(event.state.musicSlide, { push: false, play: false, remember: false });
  });

  // The Music queue: ask the server what was added since the page opened, by the server's clock.
  const source = root.getAttribute("data-music-queue-src");
  const openedAt = root.getAttribute("data-music-queue-opened-at");
  if (source && openedAt) {
    let after = openedAt;
    let failures = 0;
    const check = async () => {
      const startedAt = Date.now();
      try {
        const response = await fetch(source + "?after=" + encodeURIComponent(after), { credentials: "same-origin", cache: "no-store", signal: AbortSignal.timeout(8000) });
        const text = await response.text();
        if (!response.ok) throw new Error("HTTP " + response.status + ": " + text.trim().slice(0, 200));
        const blocks = text.split(/\n\s*\n/).map((block) => Object.fromEntries(block.split("\n")
          .map((line) => line.match(/^([A-Za-z-]+): (.*)$/)).filter(Boolean).map((m) => [m[1], m[2]])));
        const head = blocks.shift() || {};
        // The server reaches back two minutes each time; never before the page opened.
        if (head["Next-After"]) after = head["Next-After"] < openedAt ? openedAt : head["Next-After"];
        let changed = false;
        for (const item of blocks) {
          const id = item["Thread-ID"];
          const href = item["Href"];
          const key = id + "|" + item["Kind"] + "|" + item["Added-At"];
          if (!id || !href || !sameOrigin(href) || additions.has(key)) continue;
          additions.add(key);
          if (id === currentId() || upNext.some((queued) => queued.id === id)) continue;
          upNext.push({ id, href });
          load(href).catch(() => {});
          changed = true;
        }
        failures = 0;
        if (lastFailure !== null) { lastFailure = null; drawNotice(); }
        if (changed) drawQueue();
      } catch (error) {
        failures += 1;
        // One miss can be a blip; two in a row are worth showing.
        if (failures >= 2) {
          lastFailure = "Step: music queue check\nError: " + (error && error.name ? error.name + ": " : "") + (error && error.message ? error.message : String(error))
            + "\nWaited: " + (Date.now() - startedAt) + " ms\nAfter: " + after + "\nOnline: " + navigator.onLine;
          drawNotice();
        }
      }
      setTimeout(check, 10000);
    };
    setTimeout(check, 10000);
  }

  // Once the page has loaded, so the player script (loaded alongside this one) hears the open.
  if (document.readyState === "complete") show();
  else window.addEventListener("load", show, { once: true });
  prefetchNeighbours();
})();
