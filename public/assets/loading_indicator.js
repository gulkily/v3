// Loading label (FORUM_LOADING_INDICATOR_ENABLED), after Pollyanna's "Meditate..." indicator.
// Arriving: layout.php draws "Meditate…" at first paint; on load it reads "Ready.", dims in steps
// and goes. Leaving: a click or form that loads another page shows "Meditate…" at once. It goes
// when Back restores the page, and after 20 s, since a download or a stopped load never leaves.
// Scripts that send a form themselves call show() when the send starts and hide() if it fails.
(function () {
  "use strict";
  if (document.documentElement.hasAttribute("data-open-beside-framed")) return;
  var LIMIT_MS = 20000;
  // Pollyanna's steps: milliseconds after "Ready." and the opacity from then on.
  var FADE = [[500, 0.9], [2000, 0.7], [3000, 0.6], [4000, 0.5]];
  var GONE_MS = 5000;
  var timers = [];
  var leaving = false;

  // Both are divs: themes restyle every paragraph (Zalgo moves them).
  // The label is hidden from screen readers, which hear a tap's "Meditate…" from this instead.
  var spoken = document.createElement("div");
  spoken.className = "visually-hidden";
  spoken.setAttribute("role", "status");
  document.body.appendChild(spoken);

  function find() { return document.querySelector(".loading-indicator"); }
  function later(work, ms) { timers.push(setTimeout(work, ms)); }
  function stopTimers() { timers.forEach(clearTimeout); timers = []; }

  function hide() {
    stopTimers();
    leaving = false;
    spoken.textContent = "";
    var label = find();
    if (label) label.parentNode.removeChild(label);
  }

  function show() {
    stopTimers();
    leaving = true;
    var label = find();
    if (!label) {
      label = document.createElement("div");
      label.className = "loading-indicator";
      label.setAttribute("aria-hidden", "true");
      document.body.appendChild(label);
    }
    label.setAttribute("data-taken", "");
    label.removeAttribute("data-ready");
    label.style.opacity = "";
    label.textContent = spoken.textContent = "Meditate…";
    later(hide, LIMIT_MS);
  }

  function ready() {
    var label = find();
    // A tap before the page finished loading keeps its "Meditate…".
    if (!label || leaving) return;
    label.setAttribute("data-taken", "");
    label.setAttribute("data-ready", "");
    label.textContent = "Ready.";
    FADE.forEach(function (step) { later(function () { label.style.opacity = step[1]; }, step[0]); });
    later(hide, GONE_MS);
  }

  if (document.readyState === "complete") ready();
  else window.addEventListener("load", ready);

  // On window and loaded late, so scripts that handle a click themselves (preventDefault) run first.
  function leave(event) {
    if (window.ForumRequest && window.ForumRequest.leavesPage(event)) show();
  }
  window.addEventListener("click", leave);
  window.addEventListener("submit", leave);
  window.addEventListener("pageshow", function (event) { if (event.persisted) hide(); });

  window.forumLoadingIndicator = { show: show, hide: hide };
})();
