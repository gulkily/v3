// A toy's own page (/toys/<name>/): fetches the toy's document, which the worker answers from
// this device when it is saved, and runs it in the sandboxed frame. The frame's own requests
// never reach the worker, so the page hands the document over (docs/concepts/toy_pack.md).
(function () {
  "use strict";
  var root = document.querySelector("[data-toy-page]");
  if (!root) return;
  var frame = root.querySelector("[data-toy-frame]");
  var problem = root.querySelector("[data-toy-problem]");
  var message = root.querySelector("[data-toy-message]");
  var retry = root.querySelector("[data-toy-retry]");
  var address = root.getAttribute("data-toy-document");
  var LIMIT_MS = 60000;
  var loading = false;

  function fail(error, startedAt) {
    var offline = navigator.onLine === false;
    message.textContent = offline ? "Not saved on this device." : "This toy didn't load.";
    frame.hidden = true;
    problem.hidden = false;
    if (window.ForumFailureDetails) {
      window.ForumFailureDetails.show(message, error, { step: "toy document", address: address, waited: (Date.now() - startedAt) + " ms" });
    }
  }

  function play() {
    if (loading) return;
    loading = true;
    retry.disabled = true;
    var startedAt = Date.now();
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, LIMIT_MS);
    fetch(address, { credentials: "same-origin", signal: controller.signal }).then(function (response) {
      if (!response.ok) throw new Error("HTTP " + response.status);
      return response.text();
    }).then(function (html) {
      problem.hidden = true;
      frame.hidden = false;
      frame.srcdoc = html;
      root.setAttribute("data-toy-playing", "");
    }).catch(function (error) {
      fail(error, startedAt);
    }).then(function () {
      window.clearTimeout(timer);
      loading = false;
      retry.disabled = false;
    });
  }

  retry.addEventListener("click", play);
  window.addEventListener("online", function () { if (!problem.hidden) play(); });
  play();
})();
