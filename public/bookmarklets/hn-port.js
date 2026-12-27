/*
 * Port HN and Port HN top: read a Hacker News item page (a story, a comment's
 * own page, or the comment holding the selection, with its replies) into a port
 * file and send it to /port (docs/concepts/ported_thread.md).
 * KIND: "all" for every comment; "top" for the top-level comments and the first
 * two replies to each, in Hacker News's order (one each when two don't fit).
 * Source of the bookmarklets on Tools -> Bookmarklets (docs/concepts/bookmarklets.md).
 */
(function () {
  var ORIGIN = "https://zenmemes.com";
  var MODE = "same-window";
  var KIND = "all";

  function hnPortSubmit(baseOrigin, mode, kind) {
    function fail(message) { alert(message); }
    if (location.hostname !== "news.ycombinator.com" || location.pathname !== "/item") {
      fail("Open a Hacker News thread first, then tap this bookmarklet.");
      return;
    }
    function textOf(el) {
      var out = "";
      (function walk(n) {
        if (n.nodeType === 3) { out += n.nodeValue; return; }
        if (n.nodeType !== 1) return;
        var tag = n.tagName;
        if (tag === "P") out += "\n\n";
        if (tag === "BR") { out += "\n"; return; }
        if (tag === "A" && n.getAttribute("href")) {
          var href = n.href, shown = n.textContent;
          out += href.indexOf(shown.replace(/\.\.\.$/, "")) === 0 || shown === "" ? href : shown + " (" + href + ")";
          return;
        }
        if (tag === "DIV" && /(^| )reply( |$)/.test(n.className)) return;
        for (var c = n.firstChild; c; c = c.nextSibling) walk(c);
        if (tag === "PRE") out += "\n";
      })(el);
      return out.replace(/ /g, " ").replace(/[ \t]+\n/g, "\n").replace(/\n{3,}/g, "\n\n").trim();
    }
    function itemOf(row) {
      var head = row.querySelector(".subline, span.comhead:not(.sitebit)") || (row.nextElementSibling && row.nextElementSibling.querySelector(".subline"));
      var user = head && head.querySelector('a[href^="user?id="]');
      var age = head && head.querySelector(".age");
      var when = age ? String(age.getAttribute("title") || "").split(" ")[0] : "";
      return {
        id: row.id,
        author: user ? user.textContent.trim() : "[deleted]",
        createdAt: /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(when) ? when + "Z" : when
      };
    }
    function indentOf(row) { return +row.querySelector("td.ind").getAttribute("indent"); }
    /* Deleted, or flagged with its text hidden. */
    function isGone(row) {
      var body = row.querySelector(".commtext");
      return !body || itemOf(row).author === "[deleted]" || /^\[(deleted|flagged|dead)\]$/.test(textOf(body));
    }
    /* A comment that is gone stays only when a reply to it is kept. */
    function topOf(all, base, most) {
      var kept = [], top = null, replies = 0;
      for (var i = 0; i < all.length; i++) {
        var depth = indentOf(all[i]) - base;
        if (depth === 0) {
          top = all[i];
          replies = 0;
          if (!isGone(top)) { kept.push(top); top = null; }
        } else if (depth === 1 && replies < most && !isGone(all[i])) {
          if (top) { kept.push(top); top = null; }
          kept.push(all[i]);
          replies++;
        }
      }
      return kept;
    }
    function block(fields, text) {
      var out = "%%\n";
      for (var i = 0; i < fields.length; i++) {
        if (fields[i][1] !== "" && fields[i][1] !== null) out += fields[i][0] + ": " + String(fields[i][1]).replace(/\s+/g, " ") + "\n";
      }
      return out + "\n" + text.replace(/^%/gm, "%%") + "\n";
    }

    var fat = document.querySelector("table.fatitem tr.athing");
    if (!fat) { fail("No Hacker News item found on this page."); return; }
    var isStory = /(^| )submission( |$)/.test(fat.className);
    var titleLink = document.querySelector("table.fatitem .titleline > a");
    var onStory = document.querySelector("table.fatitem .onstory a");
    var threadTitle = isStory ? (titleLink ? titleLink.textContent : "") : (onStory ? onStory.getAttribute("title") || onStory.textContent : "");
    var storyId = isStory ? fat.id : (onStory ? (onStory.getAttribute("href").match(/id=(\d+)/) || [])[1] : fat.id);

    var storyStats = isStory && fat.nextElementSibling && fat.nextElementSibling.querySelector(".subline");
    var rows = [].slice.call(document.querySelectorAll("table.comment-tree tr.athing.comtr"));
    var root = null;
    var sel = window.getSelection ? window.getSelection() : null;
    if (sel && sel.rangeCount && sel.toString().trim() !== "") {
      var node = sel.getRangeAt(0).commonAncestorContainer;
      if (node.nodeType !== 1) node = node.parentNode;
      var chosen = node && node.closest ? node.closest("tr.athing.comtr") : null;
      if (chosen) {
        var start = rows.indexOf(chosen), depth = indentOf(chosen), end = start + 1;
        while (end < rows.length && indentOf(rows[end]) > depth) end++;
        root = chosen;
        rows = rows.slice(start + 1, end);
        isStory = false;
      }
    }

    var rootItem = itemOf(root || fat);
    var rootText = root ? textOf(root.querySelector(".commtext") || root) : textOf(document.querySelector("table.fatitem " + (isStory ? ".toptext" : ".commtext")) || document.createElement("div"));
    var text = "Port-Format: hn-v1\nThread-Title: " + threadTitle.replace(/\s+/g, " ").trim()
      + "\nThread-Link: https://news.ycombinator.com/item?id=" + storyId + "\n";
    if (storyStats) {
      var score = storyStats.querySelector(".score");
      var points = score && score.textContent.trim().match(/^(\d+) points?$/);
      if (points) text += "Points: " + points[1] + "\n";
      var links = storyStats.querySelectorAll('a[href="item?id=' + storyId + '"]');
      for (var i = 0; i < links.length; i++) {
        var label = links[i].textContent.trim();
        var count = label.match(/^(\d+)\s+comments?$/);
        if (count || label === "discuss") {
          text += "Comment-Count: " + (count ? count[1] : "0") + "\n";
          break;
        }
      }
    }
    text += block([["Item", rootItem.id], ["Author", rootItem.author], ["Created-At", rootItem.createdAt],
      ["Title", isStory ? threadTitle : ""], ["Link", isStory && titleLink && /^https?:/.test(titleLink.href) && titleLink.href.indexOf("https://news.ycombinator.com/item?id=") !== 0 ? titleLink.href : ""]], rootText);

    var stack = [rootItem.id], base = rows.length ? indentOf(rows[0]) : 0;
    if (kind === "top") {
      var every = rows;
      rows = topOf(every, base, 2);
      if (rows.length > 500) rows = topOf(every, base, 1);
    }
    if (rows.length > 500) { fail("This thread has " + rows.length + " comments; ports take up to 500. " + (kind === "top" ? "Select" : "Use Port HN top, or select") + " text in one comment to port it and its replies."); return; }
    for (var r = 0; r < rows.length; r++) {
      var d = indentOf(rows[r]) - base;
      if (d < 0 || d > stack.length - 1) { fail("Couldn't read how comment " + rows[r].id + " is nested. Nothing was sent."); return; }
      stack.length = d + 1;
      var item = itemOf(rows[r]);
      var body = rows[r].querySelector(".commtext");
      text += block([["Item", item.id], ["Parent", stack[d]], ["Author", item.author], ["Created-At", item.createdAt || rootItem.createdAt]], body ? textOf(body) : "[deleted]");
      stack.push(item.id);
    }

    var form = document.createElement("form");
    form.method = "post";
    form.action = baseOrigin + "/port";
    form.acceptCharset = "UTF-8";
    if (mode === "new-window") form.target = "_blank";
    var field = document.createElement("textarea");
    field.name = "port";
    field.value = text;
    form.appendChild(field);
    form.style.display = "none";
    document.body.appendChild(form);
    form.submit();
  }
  hnPortSubmit(ORIGIN, MODE, KIND);
})();
