/*
 * Tweet: start a new thread from the tweet on screen on x.com (the selected
 * text, or the tweet's own text), with its author and link.
 * Source of the bookmarklets on Tools -> Bookmarklets (docs/concepts/bookmarklets.md).
 */
(function () {
  var ORIGIN = "https://zenmemes.com";
  var MODE = "same-window";

  function tweetComposeUrl(baseOrigin, kind) {
    function textOf(el) {
      if (!el) return "";
      var out = "";
      (function walk(n) {
        if (n.nodeType === 3) { out += n.nodeValue; return; }
        if (n.nodeType !== 1) return;
        if (n.tagName === "IMG") { out += n.getAttribute("alt") || ""; return; }
        if (n.tagName === "BR") { out += "\n"; return; }
        for (var c = n.firstChild; c; c = c.nextSibling) walk(c);
      })(el);
      return out.replace(/…$/, "").trim();
    }

    var arts = [].slice.call(document.querySelectorAll('article[data-testid="tweet"]'));
    var sel = window.getSelection ? window.getSelection() : null;
    var selText = sel ? sel.toString().trim() : "";
    var art = null;

    if (sel && sel.rangeCount) {
      var node = sel.getRangeAt(0).commonAncestorContainer;
      if (node.nodeType !== 1) node = node.parentNode;
      art = node && node.closest ? node.closest('article[data-testid="tweet"]') : null;
    }
    var m = location.pathname.match(/\/status\/(\d+)/);
    if (!art && m) {
      art = arts.filter(function (a) {
        return [].some.call(a.querySelectorAll('a[href*="/status/"]'), function (l) {
          return l.querySelector("time") && l.getAttribute("href").indexOf("/status/" + m[1]) > -1;
        });
      })[0] || null;
    }
    if (!art) {
      art = arts.filter(function (a) { return a.getBoundingClientRect().bottom > 60; })[0] || arts[0];
    }
    if (!art) {
      alert("No tweet found on this page.");
      return null;
    }

    var text = selText || textOf(art.querySelector('[data-testid="tweetText"]'));
    var nameEl = art.querySelector('[data-testid="User-Name"]');
    var bits = nameEl ? nameEl.innerText.split("\n") : [];
    var name = bits[0] || "";
    var handle = (bits.filter(function (b) { return b.charAt(0) === "@"; })[0]) || "";
    var link = [].filter.call(art.querySelectorAll('a[href*="/status/"]'), function (l) {
      return l.querySelector("time");
    })[0];
    var url = link ? link.href.split("?")[0] : location.href.split("?")[0];

    var first = text.split("\n")[0];
    var subject = (handle ? handle + ": " : "") + (first.length > 90 ? first.slice(0, 87) + "..." : first);
    var body = text + "\n\n— " + name + (handle ? " (" + handle + ")" : "") + "\n" + url;

    return (
      baseOrigin +
      "/compose/thread?board_tags=general&subject=" +
      encodeURIComponent(subject) +
      "&body=" +
      encodeURIComponent(body)
    );
  }

  var u = tweetComposeUrl(ORIGIN);
  if (!u) return;
  if (MODE === "new-window") {
    window.open(u, "_blank", "noopener");
  } else {
    window.location = u;
  }
})();
