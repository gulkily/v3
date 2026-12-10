// Not-on-device page (instant_taps): name the address that was asked for, and open it as soon as
// the connection returns. The page is served by the service worker at that address, so a reload
// asks the network again.
(function () {
  "use strict";
  var root = document.querySelector("[data-offline-missing]");
  if (!root) return;
  var address = root.querySelector('[data-role="offline-missing-address"]');
  if (address && location.pathname.indexOf("/offline/missing") !== 0) {
    address.textContent = decodeURI(location.pathname + location.search);
  }
  var retrying = false;
  function retry() {
    if (retrying) return;
    retrying = true;
    var note = root.querySelector('[data-role="offline-missing-retry"]');
    if (note) note.textContent = "Opening…";
    location.reload();
  }
  window.addEventListener("online", retry);
  var button = root.querySelector('[data-action="offline-missing-retry"]');
  if (button) button.addEventListener("click", retry);
})();
