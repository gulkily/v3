(function () {
  "use strict";
  // Page timing (FORUM_PAGE_TIMING_ENABLED). When a dialog's π turns on, the dialog gets one
  // .layer-advanced line about this page load, so the π hides it again (site.css):
  //   first byte: how long the browser waited, and where the page came from;
  //   server: the Server-Timing header's total and its larger steps;
  //   outside PHP: first byte minus the server total (network and the host before PHP);
  //   ready: when the page finished parsing.
  // Nothing is shown or sent otherwise.
  function source(entry) {
    if (entry.workerStart > 0) return "service worker";
    if (entry.transferSize === 0 && entry.decodedBodySize > 0) return "browser cache";
    return "network";
  }

  function describe() {
    var entry = performance.getEntriesByType ? performance.getEntriesByType("navigation")[0] : null;
    if (!entry) return "Page timing: not available in this browser.";
    var wait = Math.round(entry.responseStart - entry.requestStart);
    var parts = ["first byte " + wait + " ms (" + source(entry) + ")"];
    var total = null;
    var steps = [];
    (entry.serverTiming || []).forEach(function (timing) {
      if (timing.name === "total") total = timing.duration;
      else if (timing.duration >= 1) steps.push(timing.name + " " + Math.round(timing.duration));
    });
    if (total === null) {
      parts.push("no server timing");
    } else {
      parts.push("server " + Math.round(total) + " ms" + (steps.length ? " (" + steps.join(", ") + ")" : ""));
      if (wait > 0) parts.push("outside PHP " + Math.max(0, Math.round(wait - total)) + " ms");
    }
    if (entry.domContentLoadedEventEnd > 0) parts.push("ready " + Math.round(entry.domContentLoadedEventEnd) + " ms");
    return "Page timing: " + parts.join(" · ");
  }

  document.addEventListener("forum:pi-change", function (event) {
    var scope = event.target;
    if (!event.detail || !event.detail.open || !(scope instanceof Element) || !scope.hasAttribute("data-pi-scope")) return;
    var line = scope.querySelector(":scope > .page-timing");
    if (!line) {
      line = document.createElement("p");
      line.className = "layer-advanced meta page-timing";
      scope.appendChild(line);
    }
    line.textContent = describe();
  });
})();
