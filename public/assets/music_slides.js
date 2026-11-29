// Music slides (/music/slides/): Previous, Next, the tiles, the arrow keys and a
// sideways swipe change the slide in place, without a page load, keep the
// address and Back in step, and start the new slide's track. Without this
// script every one of them is a link and nothing starts on its own.
(function () {
  const root = document.querySelector("[data-music-slides]");
  if (!root || !window.fetch || !window.DOMParser || !history.pushState) return;
  const cache = new Map();

  const sameOrigin = (href) => {
    try { return new URL(href, location.href).origin === location.origin; } catch (_) { return false; }
  };
  const stepHref = (step) => root.querySelector('[data-music-slides-step="' + step + '"]')?.getAttribute("href") || null;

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
    for (const step of ["previous", "next"]) {
      const href = stepHref(step);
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

  function swap(section, focusStep, play) {
    closePlayers();
    root.replaceChildren(...[...section.childNodes].map((node) => document.importNode(node, true)));
    if (root.getBoundingClientRect().top < 0) root.scrollIntoView({ block: "start" });
    if (focusStep) root.querySelector('[data-music-slides-step="' + focusStep + '"]')?.focus({ preventScroll: true });
    if (play) start();
    prefetchNeighbours();
  }

  async function go(href, { push = true, focusStep = null, play = true } = {}) {
    if (!href || !sameOrigin(href)) return;
    let section;
    try {
      section = await load(href);
    } catch (_) {
      // The slide could not be fetched in place: follow the link instead.
      location.href = href;
      return;
    }
    if (push) history.pushState({ musicSlide: href }, "", href);
    swap(section, focusStep, play);
  }

  root.addEventListener("click", (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target instanceof Element ? event.target.closest("a[data-music-slides-step], .music-slides__tiles a") : null;
    if (!link || !root.contains(link)) return;
    event.preventDefault();
    go(link.getAttribute("href"), { focusStep: link.getAttribute("data-music-slides-step") });
  });

  document.addEventListener("keydown", (event) => {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const target = event.target;
    if (target instanceof Element && target.closest("input, textarea, select, [contenteditable]")) return;
    const step = event.key === "ArrowRight" ? "next" : event.key === "ArrowLeft" ? "previous" : null;
    const href = step && stepHref(step);
    if (!href) return;
    event.preventDefault();
    go(href);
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
    go(stepHref(dx < 0 ? "next" : "previous"));
  });

  history.replaceState({ musicSlide: location.href }, "", location.href);
  window.addEventListener("popstate", (event) => {
    // Back and Forward show the slide without starting it: no tap went with them.
    if (event.state && event.state.musicSlide) go(event.state.musicSlide, { push: false, play: false });
  });

  prefetchNeighbours();
})();
