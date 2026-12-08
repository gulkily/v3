/*
 * Clip, +URL and Rip: start a new thread from the page you're on.
 * KIND "clip" sends the selected text plus the page title and address,
 * "url" the page address, "selection" the selected text only.
 * Source of the bookmarklets on Tools -> Bookmarklets (docs/concepts/bookmarklets.md).
 */
(function () {
  var ORIGIN = "https://zenmemes.com";
  var MODE = "same-window";
  var KIND = "clip";

  function composeUrl(baseOrigin, kind) {
    var selection = "";
    if (window.getSelection) {
      selection = window.getSelection().toString().trim();
    }
    var title = document.title || "";
    var currentUrl = window.location.href || "";
    var subject = title;
    var body = "";

    if (kind === "url") {
      body = currentUrl;
    } else if (kind === "selection") {
      body = selection;
    } else {
      body = selection;
      if (title) {
        body += (body ? "\n\n" : "") + title;
      }
      if (currentUrl) {
        body += (body ? "\n" : "") + currentUrl;
      }
    }

    return (
      baseOrigin +
      "/compose/thread?board_tags=general&subject=" +
      encodeURIComponent(subject) +
      "&body=" +
      encodeURIComponent(body)
    );
  }

  var u = composeUrl(ORIGIN, KIND);
  if (!u) return;
  if (MODE === "new-window") {
    window.open(u, "_blank", "noopener");
  } else {
    window.location = u;
  }
})();
