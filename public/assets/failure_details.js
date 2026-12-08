(function () {
  "use strict";

  // The project's failure pattern (CONTRIBUTING: "Error messages and diagnostics"): a short
  // message with a next step stays in the page's own status line; this adds the closed Details
  // disclosure with a Copy button after it. Details hold public facts only: never keys, cookies
  // or message text. Fields come from the caller, then error.details, then the page context.
  function text(error, fields) {
    const all = Object.assign({}, fields || {}, (error && error.details) || {}, {
      page: location.pathname, online: navigator.onLine, browser: navigator.userAgent, at: new Date().toISOString(),
    });
    if (error && !(error.details && error.details.error)) all.error = (error.name || "Error") + ": " + error.message;
    return Object.keys(all).filter(function (key) {
      return all[key] !== null && all[key] !== undefined && all[key] !== "";
    }).map(function (key) {
      return key + ": " + (Array.isArray(all[key]) ? all[key].join(", ") : all[key]);
    }).join("\n");
  }

  const shown = new WeakMap();

  function clear(anchor) {
    const node = anchor && shown.get(anchor);
    if (node) node.remove();
    if (anchor) shown.delete(anchor);
  }

  // Places Details right after `anchor`, replacing any it showed before. Returns the node.
  function show(anchor, error, fields, className) {
    if (!anchor) return null;
    clear(anchor);
    const body = text(error, fields);
    const node = document.createElement("details");
    node.className = className || "failure-details";
    node.dataset.failureDetails = "";
    const summary = document.createElement("summary");
    summary.textContent = "Details";
    const pre = document.createElement("pre");
    pre.textContent = body;
    const copy = document.createElement("button");
    copy.type = "button";
    copy.textContent = "Copy";
    copy.addEventListener("click", function () {
      (navigator.clipboard ? navigator.clipboard.writeText(body) : Promise.reject(new Error("Clipboard unavailable"))).then(function () {
        copy.textContent = "Copied";
        window.setTimeout(function () { copy.textContent = "Copy"; }, 1500);
      }, function () { copy.textContent = "Select the text to copy"; });
    });
    node.append(summary, pre, copy);
    anchor.after(node);
    shown.set(anchor, node);
    return node;
  }

  window.ForumFailureDetails = { show: show, clear: clear, text: text };
})();
