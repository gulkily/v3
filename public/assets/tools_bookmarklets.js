(function () {
  // Each bookmarklet's source is its own file in public/bookmarklets/
  // (docs/concepts/bookmarklets.md). The server packs it onto one line with the
  // default origin; this page swaps in its own origin. The copied form is that
  // plain line (it also works pasted into qutebrowser's `:jseval`, where
  // "javascript:" parses as a label); the link percent-encodes it.
  var DEFAULT_ORIGIN_LINE = 'var ORIGIN = "https://zenmemes.com";';

  function withOrigin(script, baseOrigin) {
    var at = script.indexOf(DEFAULT_ORIGIN_LINE);
    if (at < 0 || script.indexOf(DEFAULT_ORIGIN_LINE, at + 1) >= 0) {
      throw new Error("Bookmarklet script has no single ORIGIN setting");
    }
    return script.slice(0, at) + "var ORIGIN = " + JSON.stringify(baseOrigin) + ";" + script.slice(at + DEFAULT_ORIGIN_LINE.length);
  }

  // The server host leads the address as a comment (javascript:/*example.com*/...)
  // so a bookmark editor that shows only the first few characters shows where
  // the bookmarklet posts. It stays unencoded in the link so it reads as typed.
  // Same rule as Bookmarklets::hostPrefix() on the server.
  function hostPrefix(baseOrigin) {
    var host = "";
    try {
      host = new URL(baseOrigin).host;
    } catch (error) {
      host = String(baseOrigin).replace(/^[a-z]+:\/\//i, "");
    }
    host = host.replace(/[^A-Za-z0-9.:\-\[\]]/g, "");
    return host ? "/*" + host + "*/" : "";
  }

  async function copySource(source) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      try {
        await navigator.clipboard.writeText(source);
        return;
      } catch (error) {
        // Older browsers and restricted contexts may still allow a user-initiated copy.
      }
    }
    var field = document.createElement("textarea");
    field.value = source;
    field.readOnly = true;
    field.tabIndex = -1;
    field.setAttribute("aria-hidden", "true");
    field.style.cssText = "position:fixed;left:-9999px;top:0;opacity:0";
    document.body.appendChild(field);
    try {
      field.select();
      if (!document.execCommand || !document.execCommand("copy")) {
        throw new Error("Copy unavailable");
      }
    } finally {
      field.remove();
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    var baseOrigin = window.location.origin;

    document.querySelectorAll("[data-bookmarklet='pending']").forEach(function (link) {
      var script = withOrigin(link.getAttribute("data-bookmarklet-script") || "", baseOrigin);
      link.setAttribute("href", "javascript:" + hostPrefix(baseOrigin) + encodeURIComponent(script));
      var item = link.closest(".tool-launcher-item");
      var button = item.querySelector("[data-bookmarklet-copy]");
      var feedback = item.querySelector("[data-bookmarklet-feedback]");
      var copyText = "javascript:" + hostPrefix(baseOrigin) + script;
      var feedbackTimer;
      button.disabled = false;
      button.addEventListener("click", async function () {
        clearTimeout(feedbackTimer);
        feedback.textContent = "";
        button.disabled = true;
        try {
          await copySource(copyText);
          feedback.textContent = "Copied";
        } catch (error) {
          feedback.textContent = "Copy failed. Try again.";
        } finally {
          button.disabled = false;
          button.focus({ preventScroll: true });
          feedbackTimer = setTimeout(function () { feedback.textContent = ""; }, 4000);
        }
      });
    });
  });
})();
