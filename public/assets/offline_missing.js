// Not-on-device page (instant_taps): name the address that was asked for, and open it as soon as
// the connection returns. The page is served by the service worker at that address, so a reload
// asks the network again.
// Still loading (owa_launch_bound): the worker serves the same page with its slow card showing
// when an address hasn't arrived within its limit, and holds the answer still on the way; the
// page asks the worker for it and reloads into it once it lands.
(function () {
  "use strict";
  var root = document.querySelector("[data-offline-missing]");
  if (!root) return;
  var slowCard = root.querySelector('[data-offline-missing-state="slow"]');
  var slow = Boolean(slowCard && !slowCard.hidden);
  if (location.pathname.indexOf("/offline/missing") !== 0) {
    var here = decodeURI(location.pathname + location.search);
    root.querySelectorAll('[data-role="offline-missing-address"]').forEach(function (address) {
      address.textContent = here;
    });
  }
  var retrying = false;
  function retry() {
    if (retrying) return;
    retrying = true;
    root.querySelectorAll('[data-role="offline-missing-retry"]').forEach(function (note) {
      note.textContent = "Opening…";
    });
    location.reload();
  }
  // Chromium can fire "online" while navigator.onLine still says offline; a reload then would
  // cancel whatever the reader opens next, so only a real connection retries.
  window.addEventListener("online", function () { if (navigator.onLine !== false) retry(); });
  root.querySelectorAll('[data-action="offline-missing-retry"]').forEach(function (button) {
    button.addEventListener("click", retry);
  });

  if (!slow) return;
  // With nothing held (the worker restarted, or no worker), ask the network again after a while.
  var RETRY_WITHOUT_ANSWER_MS = 15000;
  var worker = navigator.serviceWorker && navigator.serviceWorker.controller;
  if (!worker || typeof MessageChannel !== "function") {
    setTimeout(retry, RETRY_WITHOUT_ANSWER_MS);
    return;
  }
  var channel = new MessageChannel();
  channel.port1.onmessage = function (event) {
    var status = event.data && event.data.status;
    if (status === "ready" || status === "failed") retry();
    else setTimeout(retry, RETRY_WITHOUT_ANSWER_MS);
  };
  worker.postMessage({ type: "late-page-wait", url: location.href }, [channel.port2]);
})();
