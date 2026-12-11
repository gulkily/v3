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

  // What browsers (Safari, Chrome, Firefox, older Safari, the fetch polyfill) say when a fetch got
  // no answer. Matched whole, so a server's own message is never rewritten.
  const unreachable = /^(Load failed|Failed to fetch|NetworkError when attempting to fetch resource\.?|Network error attempting to fetch resource\.?|The network connection was lost\.?|The Internet connection appears to be offline\.?|Network request failed)$/i;

  const tooSlow = "The server took too long to answer.";

  // Plain words for a request that got no answer ("" for any other error). Pass fromFetch when
  // the error can only have come from fetch itself, so an unfamiliar browser message still counts.
  function network(error, fromFetch) {
    for (let current = error, depth = 0; current && depth < 5; current = current.cause, depth += 1) {
      if (current.name === "AbortError" || current.name === "TimeoutError") return tooSlow;
      if (unreachable.test(String(current.message || "").trim())) return "Couldn't reach the server.";
    }
    return error && fromFetch ? "Couldn't reach the server." : "";
  }

  // The status-line message: plain words and a next step for a network failure, otherwise the
  // error's own message (or the fallback).
  function message(error, fallback) {
    const problem = network(error);
    if (problem) return problem + (problem === tooSlow ? " Try again." : " Check your connection and try again.");
    return (error && error.message) || fallback || "Something went wrong. Try again.";
  }

  const watching = new WeakMap();

  // After a status line set from message(): for a network failure, the browser's own words go in
  // Details after `node`, and go away once the node's text changes or it is hidden.
  function networkDetails(node, error, fields) {
    if (!node) return null;
    if (watching.has(node)) watching.get(node).disconnect();
    watching.delete(node);
    clear(node);
    if (!network(error)) return null;
    const details = show(node, error, fields);
    if (typeof MutationObserver === "function") {
      const observer = new MutationObserver(function () {
        observer.disconnect();
        watching.delete(node);
        clear(node);
      });
      observer.observe(node, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ["hidden"] });
      watching.set(node, observer);
    }
    return details;
  }

  window.ForumFailureDetails = { show: show, clear: clear, text: text, network: network, message: message, networkDetails: networkDetails };
})();
