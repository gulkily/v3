// Layered interface (LayerSetting.php): switch layers without a reload, and keep every tab in step.
//
// The setting lives in two places on purpose:
// - the layer-hint cookie, so the server answers /layer.css and the page starts in the right
//   layer before it paints, and so the π works as a plain link without JavaScript;
// - localStorage, which lasts longer in some browsers and lets other open tabs follow within
//   about a second through the storage event.
// Both copies carry the time they were set ("<beginner>.<advanced>.<ms>"). The head script in
// layout.php reconciles them before paint: the newer copy wins and the other is rewritten.
(function () {
  var pi = document.querySelector("[data-layer-switch]");
  var key = pi && pi.getAttribute("data-layer-storage-key");
  if (!pi || !key) return;
  var pattern = /^([01])\.([01])\.(\d{1,15})$/;

  function readCookie() {
    var match = document.cookie.match(/(?:^|;\s*)layer-hint=([^;]*)/);
    var parts = match && match[1].match(pattern);
    return parts ? { beginner: parts[1] === "1", advanced: parts[2] === "1" } : { beginner: true, advanced: false };
  }

  // Load the new rules first, then drop the old sheet, so nothing flashes unstyled.
  function refresh() {
    var current = document.getElementById("layer-stylesheet");
    if (!current) return;
    var next = current.cloneNode();
    next.href = current.href.split("?")[0] + "?t=" + Date.now();
    next.addEventListener("load", function () {
      current.remove();
      if (window.forumLayer) window.forumLayer.setAdvanced(readCookie().advanced);
    }, { once: true });
    next.addEventListener("error", function () { next.remove(); }, { once: true });
    current.removeAttribute("id");
    next.id = "layer-stylesheet";
    current.after(next);
  }

  function write(setting) {
    var value = (setting.beginner ? "1" : "0") + "." + (setting.advanced ? "1" : "0") + "." + Date.now();
    document.cookie = "layer-hint=" + value + "; Path=/; Max-Age=63072000; SameSite=Lax"
      + (location.protocol === "https:" ? "; Secure" : "");
    try { localStorage.setItem(key, value); } catch (error) { /* the cookie still carries it */ }
    refresh();
  }

  function plainClick(event) {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
  }

  pi.addEventListener("click", function (event) {
    if (!plainClick(event)) return;
    event.preventDefault();
    var setting = readCookie();
    setting.advanced = !setting.advanced;
    write(setting);
  });

  // "I already know this stuff" and similar: <a data-layer-beginner="0" href="/layer?beginner=0&return=...">
  document.addEventListener("click", function (event) {
    var target = event.target instanceof Element ? event.target.closest("[data-layer-beginner]") : null;
    if (!target || !plainClick(event)) return;
    event.preventDefault();
    var setting = readCookie();
    setting.beginner = target.getAttribute("data-layer-beginner") === "1";
    write(setting);
  });

  // Another tab switched: the shared cookie already holds the new setting.
  window.addEventListener("storage", function (event) {
    if (event.key === key || event.key === null) refresh();
  });
})();
