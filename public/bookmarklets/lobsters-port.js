/*
 * Port Lobsters: reads a Lobsters story page (the whole thread, or the comment
 * holding the selection and its replies) into a port file and sends it to /port
 * (docs/concepts/ported_thread.md).
 * Source of the bookmarklets on Tools -> Bookmarklets (docs/concepts/bookmarklets.md).
 */
(function () {
  var ORIGIN = "https://zenmemes.com";
  var MODE = "same-window";

  function lobstersPortSubmit(baseOrigin, mode) {
    function fail(message) { alert(message); }
    var path = location.pathname.match(/^\/s\/([a-z0-9]+)(\/|$)/);
    if (location.hostname !== "lobste.rs" || !path) {
      fail("Open a Lobsters thread first, then tap this bookmarklet.");
      return;
    }
    var storyId = path[1];
    function textOf(el) {
      var out = "";
      function walk(n) {
        if (n.nodeType === 3) { out += n.nodeValue; return; }
        if (n.nodeType !== 1) return;
        var tag = n.tagName;
        if (tag === "BR") { out += "\n"; return; }
        if (tag === "A" && n.getAttribute("href")) {
          var href = n.href, shown = n.textContent;
          out += href.indexOf(shown.replace(/(\.\.\.|\u2026)$/, "")) === 0 || shown === "" ? href : shown + " (" + href + ")";
          return;
        }
        if (tag === "BLOCKQUOTE") {
          out += "\n\n" + textOf(n).replace(/^/gm, "> ") + "\n\n";
          return;
        }
        if (tag === "P" || tag === "PRE" || tag === "UL" || tag === "OL" || /^H[1-6]$/.test(tag)) out += "\n\n";
        if (tag === "LI") out += "\n- ";
        for (var c = n.firstChild; c; c = c.nextSibling) walk(c);
        if (tag === "PRE") out += "\n\n";
      }
      for (var k = el.firstChild; k; k = k.nextSibling) walk(k);
      return out.replace(/\u00a0/g, " ").replace(/[ \t]+\n/g, "\n").replace(/\n{3,}/g, "\n\n").trim();
    }
    function whenOf(scope) {
      var t = scope && scope.querySelector("time[data-at-unix]");
      var unix = t ? +t.getAttribute("data-at-unix") : NaN;
      return unix > 0 ? new Date(unix * 1000).toISOString().replace(/\.\d{3}Z$/, "Z") : "";
    }
    function authorOf(byline) {
      var links = byline ? byline.querySelectorAll('a[href^="/~"]') : [];
      for (var i = 0; i < links.length; i++) {
        var name = links[i].textContent.trim();
        if (/^[A-Za-z0-9_-]{1,40}$/.test(name)) return name;
      }
      return "[deleted]";
    }
    function block(fields, text) {
      var out = "%%\n";
      for (var i = 0; i < fields.length; i++) {
        if (fields[i][1] !== "" && fields[i][1] !== null) out += fields[i][0] + ": " + String(fields[i][1]).replace(/\s+/g, " ") + "\n";
      }
      return out + "\n" + text.replace(/^%/gm, "%%") + "\n";
    }
    function ownComment(li) {
      for (var c = li && li.firstElementChild; c; c = c.nextElementSibling) {
        if (c.tagName === "DIV" && /(^|\s)comment(\s|$)/.test(c.className) && c.getAttribute("data-shortid")) return c;
      }
      return null;
    }

    var story = document.querySelector('li.story[data-shortid="' + storyId + '"]');
    var tree = document.getElementById("comments-" + storyId);
    if (!story || !tree) { fail("No Lobsters story found on this page."); return; }
    var titleLink = story.querySelector("a.u-url");
    var threadTitle = titleLink ? titleLink.textContent.replace(/\s+/g, " ").trim() : "";
    var threadLink = "https://lobste.rs/s/" + storyId;
    var comments = [].slice.call(tree.querySelectorAll("div.comment[data-shortid]")).filter(function (c) {
      return /^[a-z0-9]+$/.test(c.getAttribute("data-shortid"));
    });
    var root = null;
    var sel = window.getSelection ? window.getSelection() : null;
    if (sel && sel.rangeCount && sel.toString().trim() !== "") {
      var node = sel.getRangeAt(0).commonAncestorContainer;
      if (node.nodeType !== 1) node = node.parentNode;
      var chosen = node && node.closest ? node.closest("div.comment[data-shortid]") : null;
      if (chosen && tree.contains(chosen)) {
        root = chosen;
        comments = comments.filter(function (c) { return c !== chosen && chosen.parentNode.contains(c); });
      }
    }
    if (comments.length > 500) { fail("This thread has " + comments.length + " comments; ports take up to 500. Select text in one comment to port it and its replies."); return; }

    var text = "Port-Format: lobsters-v1\nThread-Title: " + threadTitle + "\nThread-Link: " + threadLink + "\n";
    var score = story.querySelector(".voters .upvoter");
    if (score && /^\d+$/.test(score.textContent.trim())) text += "Points: " + score.textContent.trim() + "\n";
    var countLink = story.querySelector(".comments_label a");
    var count = countLink ? countLink.textContent.replace(/\s+/g, " ").trim().match(/^(\d+) comments?$|^no comments$/) : null;
    if (count) text += "Comment-Count: " + (count[1] || "0") + "\n";

    var rootId, rootWhen;
    if (root) {
      rootId = root.getAttribute("data-shortid");
      var rootBody = root.querySelector(".comment_text");
      text += block([["Item", rootId], ["Author", authorOf(root.querySelector(".byline"))], ["Created-At", rootWhen = whenOf(root.querySelector(".byline"))]],
        rootBody ? textOf(rootBody) : "[deleted]");
    } else {
      rootId = storyId;
      var storyText = document.getElementById("story_text") || story.querySelector(".story_text");
      var link = titleLink && /^https?:/.test(titleLink.href) && titleLink.href.indexOf(threadLink) !== 0 ? titleLink.href : "";
      text += block([["Item", storyId], ["Author", authorOf(story.querySelector(".byline"))], ["Created-At", rootWhen = whenOf(story.querySelector(".byline"))],
        ["Title", threadTitle], ["Link", link]], storyText ? textOf(storyText) : "");
    }

    var seen = {};
    seen[rootId] = true;
    for (var i = 0; i < comments.length; i++) {
      var c = comments[i], id = c.getAttribute("data-shortid");
      var outer = c.parentNode && c.parentNode.parentNode ? c.parentNode.parentNode.parentNode : null;
      var parentComment = ownComment(outer);
      var parent = parentComment ? parentComment.getAttribute("data-shortid") : rootId;
      if (!seen[parent]) { fail("Couldn't read how comment " + id + " is nested. Nothing was sent."); return; }
      var body = c.querySelector(".comment_text");
      var byline = c.querySelector(".byline");
      text += block([["Item", id], ["Parent", parent], ["Author", authorOf(byline)], ["Created-At", whenOf(byline) || rootWhen]], body ? textOf(body) || "[deleted]" : "[deleted]");
      seen[id] = true;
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
  lobstersPortSubmit(ORIGIN, MODE);
})();
