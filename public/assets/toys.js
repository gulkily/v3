// The Toys page (/toys/), for an operator: Update fetches the toy's newest version onto the server.
// Opening the page has the server look for newer versions, at most once an hour (a reload asks at once);
// what it found last time is already in the page, and this device remembers it too.
(function () {
  "use strict";
  var list = document.querySelector(".toys-page");
  if (!list || !window.fetch) return;
  // The server allows the fetch 60 seconds and finishes it even if this page goes away.
  var LIMIT_MS = 150000;
  var CHECK_LIMIT_MS = 60000;

  function ask(request, signal) {
    return fetch("/tools/deploy/", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-Requested-With": "ForumDeploy" },
      body: JSON.stringify(request),
      signal: signal,
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (!response.ok || data.status !== "ok") throw new Error(data.error || "HTTP " + response.status);
        return data.result || {};
      });
    });
  }

  // What this device remembers (operators only): which toys show Update, and the server's time for
  // that answer. A page from an older copy follows the memory; a newer page replaces it. So the
  // status is right at once from a saved copy, and the server is asked at most once an hour.
  var MEMORY = "forum_toys_update_status";
  var ASK_EVERY_MS = 3600000;
  var operator = document.documentElement.hasAttribute("data-operator");

  function recall() {
    try {
      var kept = JSON.parse(localStorage.getItem(MEMORY) || "null");
      return kept && typeof kept.at === "string" && Array.isArray(kept.waiting) && Array.isArray(kept.known) ? kept : null;
    } catch (error) { return null; }
  }
  function remember(memory) { try { localStorage.setItem(MEMORY, JSON.stringify(memory)); } catch (error) { /* asked again next time */ } }
  function rows() { return Array.prototype.slice.call(list.querySelectorAll("[data-toy]")).filter(function (row) { return row.querySelector(".toy-update"); }); }
  function slugOf(row) { return row.getAttribute("data-toy"); }

  // Runs as the script starts, before the page is painted.
  function settle() {
    var memory = recall();
    var at = list.getAttribute("data-toys-checked") || "";
    if (memory && memory.at >= at) {
      rows().forEach(function (row) {
        if (memory.known.indexOf(slugOf(row)) === -1) return;
        row.querySelector(".toy-update").toggleAttribute("data-toy-newest", memory.waiting.indexOf(slugOf(row)) === -1);
      });
      return memory;
    }
    memory = {
      at: at,
      known: rows().map(slugOf),
      waiting: rows().filter(function (row) { return !row.querySelector(".toy-update").hasAttribute("data-toy-newest"); }).map(slugOf),
      asked: memory ? memory.asked : 0,
    };
    if (at) remember(memory);
    return memory;
  }

  function reloaded() {
    try { return performance.getEntriesByType("navigation")[0].type === "reload"; } catch (error) { return false; }
  }

  // After paint it only ever adds Update: a row that shows it keeps it until the page is opened again.
  // A check that fails shows it everywhere, and pressing it says what is wrong.
  function check(fresh) {
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, CHECK_LIMIT_MS);
    function show(toys) {
      list.querySelectorAll("[data-toy-newest]").forEach(function (item) {
        if (!toys || toys.indexOf(item.closest("[data-toy]").getAttribute("data-toy")) !== -1) item.removeAttribute("data-toy-newest");
      });
    }
    ask(fresh ? { action: "toys_check", fresh: "1" } : { action: "toys_check" }, controller.signal).then(function (result) {
      show(result.toys);
      if (typeof result.checked_at === "string" && result.checked_at) remember({ at: result.checked_at, known: rows().map(slugOf), waiting: result.toys || [], asked: Date.now() });
    }, function () { show(null); }) // not remembered: the next opening asks again
      .then(function () { window.clearTimeout(timer); });
  }

  function update(button) {
    var status = button.closest("[data-toy]").querySelector("[data-toy-update-status]");
    var toy = button.getAttribute("data-toy-update");
    var startedAt = Date.now();
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, LIMIT_MS);
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(status);
    button.disabled = true;
    status.textContent = "Updating\u2026";
    ask({ action: "toys", toy: toy }, controller.signal).then(function (result) {
      if (result.outcome !== "updated" && result.outcome !== "up_to_date") throw new Error(result.message || result.outcome);
      status.textContent = result.outcome === "updated" ? "Updated" : "Up to date";
      // An older copy of this page must not show Update for it again.
      var memory = recall();
      if (memory) {
        memory.waiting = memory.waiting.filter(function (slug) { return slug !== toy; });
        if (memory.known.indexOf(toy) === -1) memory.known.push(toy);
        memory.asked = 0; // the pack's other toys changed too: the next opening asks
        remember(memory);
      }
      // This device saves the new version now, not at its next check.
      if (result.outcome === "updated" && navigator.serviceWorker && navigator.serviceWorker.controller) {
        navigator.serviceWorker.controller.postMessage({ type: "keep-toys", force: true });
      }
    }).catch(function (error) {
      status.textContent = "Couldn't update it. Try again.";
      if (window.ForumFailureDetails) {
        window.ForumFailureDetails.show(status, error, { step: "toy update", toy: toy, waited: (Date.now() - startedAt) + " ms" });
      }
    }).then(function () {
      window.clearTimeout(timer);
      button.disabled = false;
    });
  }

  list.addEventListener("click", function (event) {
    var button = event.target.closest("[data-toy-update]");
    if (button) update(button);
  });

  if (operator && list.querySelector("[data-toy-update]")) {
    var memory = settle();
    var fresh = reloaded();
    if (navigator.onLine !== false && (fresh || !memory.asked || Date.now() - memory.asked >= ASK_EVERY_MS || Date.now() < memory.asked)) check(fresh);
  }
})();

// The Toys page (/toys/): the "Keep offline" switches, and marks that follow while the worker
// saves toys. What is saved when the page opens is already in the page (withToyStates).
(function () {
  "use strict";
  var list = document.querySelector(".toys-page");
  if (!list || !navigator.serviceWorker) return;
  var LIMIT_MS = 90000;

  function show(states) {
    list.querySelectorAll("[data-toy]").forEach(function (item) {
      var state = states[item.getAttribute("data-toy")] || "missing";
      var input = item.querySelector("[data-toy-keep]");
      // A switch still waiting for its own answer, and a failure already named, stand.
      if (input.disabled || (state === "missing" && item.getAttribute("data-toy-state") === "failed")) return;
      item.setAttribute("data-toy-state", state);
      input.checked = state !== "off";
    });
  }

  navigator.serviceWorker.addEventListener("message", function (event) {
    if (event.data && event.data.type === "toy-states") show(event.data.states);
  });

  function switched(input) {
    var item = input.closest("[data-toy]");
    var note = item.querySelector(".toy-offline");
    var keep = input.checked;
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(note);
    input.disabled = true;
    item.setAttribute("data-toy-state", keep ? "missing" : "off");
    var channel = new MessageChannel();
    var timer = window.setTimeout(function () { finish({ error: "No answer after " + LIMIT_MS + " ms" }); }, LIMIT_MS);
    function finish(answer) {
      window.clearTimeout(timer);
      channel.port1.onmessage = null;
      input.disabled = false;
      if (answer.states) show(answer.states);
      if (answer.error && keep) item.setAttribute("data-toy-state", "failed");
      if (answer.error && window.ForumFailureDetails) {
        window.ForumFailureDetails.show(note, null, { step: "toy offline", toy: item.getAttribute("data-toy"), keep: keep ? "on" : "off", error: answer.error });
      }
    }
    channel.port1.onmessage = function (event) { finish(event.data); };
    navigator.serviceWorker.ready.then(function (registration) {
      registration.active.postMessage({ type: "toy-offline", slug: item.getAttribute("data-toy"), keep: keep }, [channel.port2]);
    });
  }

  list.addEventListener("change", function (event) {
    if (event.target.matches("[data-toy-keep]")) switched(event.target);
  });
})();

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
  // What the site gives this toy to read, when its pack asks and the site allows it: the replies of
  // one thread, as texts (window.toyData). The toy never waits long for it.
  var listAddress = root.getAttribute("data-toy-data");
  var LIST_LIMIT_MS = 3000;
  var loading = false;
  // One text per toy, kept in this browser for the toy to go on from (window.toyState). The site
  // never reads it. The size limit protects the storage the rest of the site shares.
  var STATE_MAX = 256 * 1024;
  var runtime = window.forumBrowserRuntime || {};
  var stateKey = (runtime.toyStateStoragePrefix || "forum-toy-") + address.replace(/^.*\/([a-z][a-z0-9-]*)-[0-9a-f]{12}\/.*$/, "$1");
  var unwritten = null;
  var writeTimer = 0;

  function writeState() {
    window.clearTimeout(writeTimer);
    writeTimer = 0;
    if (unwritten === null) return;
    try {
      if (unwritten === "") localStorage.removeItem(stateKey);
      else localStorage.setItem(stateKey, unwritten);
    } catch (error) { /* storage full or blocked: the toy starts from the beginning next time */ }
    unwritten = null;
  }

  // A value as script text. "<" is written as an escape, so no text can end the script.
  function literal(value) {
    return JSON.stringify(value).replace(/</g, "\\u003c").replace(/\u2028/g, "\\u2028").replace(/\u2029/g, "\\u2029");
  }

  // The list as the site writes it: a first line that names it, then one text per line, with a line
  // break inside a text written \n and a backslash \\. Anything else (a sign-in page, a wait page) is no list.
  function readList(text) {
    var lines = text.split("\n");
    if (lines.shift() !== "Toy-Data: 1") return null;
    if (lines[lines.length - 1] === "") lines.pop();
    return lines.map(function (line) {
      return line.replace(/\\([\\n])/g, function (match, what) { return what === "n" ? "\n" : "\\"; });
    });
  }

  // Never fails and never takes longer than LIST_LIMIT_MS: a toy with no list still plays.
  function fetchList() {
    if (!listAddress) return Promise.resolve(undefined);
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, LIST_LIMIT_MS);
    return fetch(listAddress, { credentials: "omit", signal: controller.signal }).then(function (response) {
      if (!response.ok) throw new Error("HTTP " + response.status);
      return response.text();
    }).then(readList).catch(function () { return null; }).then(function (list) {
      window.clearTimeout(timer);
      return list;
    });
  }

  // The toy's document with its kept text, and its list if it has one, in front of its own code;
  // the doctype stays first.
  function withState(html, list) {
    var state = null;
    try { state = unwritten === null ? localStorage.getItem(stateKey) : unwritten || null; } catch (error) {}
    var script = "<script>window.toyState=" + literal(state) + ";" + (list === undefined ? "" : "window.toyData=" + literal(list) + ";") + "<\/script>";
    var start = html.match(/^(?:\s|<!--[\s\S]*?-->)*<!doctype[^>]*>/i);
    var at = start ? start[0].length : 0;
    return html.slice(0, at) + script + html.slice(at);
  }

  window.addEventListener("message", function (event) {
    var data = event.data;
    if (event.source !== frame.contentWindow || !data || data.type !== "toy-state") return;
    if (typeof data.state !== "string" || data.state.length > STATE_MAX) return;
    unwritten = data.state;
    if (!writeTimer) writeTimer = window.setTimeout(writeState, 1000);
  });
  window.addEventListener("pagehide", writeState);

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
    var list = fetchList();
    fetch(address, { credentials: "same-origin", signal: controller.signal }).then(function (response) {
      if (!response.ok) throw new Error("HTTP " + response.status);
      return response.text();
    }).then(function (html) {
      return list.then(function (items) { return withState(html, items); });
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

// A toy's own page, for a toy with a thread: the panel for writing in it. It is the site's own reply
// form, outside the frame; opening it, posting and closing it never touch the toy.
// Post closes the panel at once. The text goes to the Outbox, which sends it from this page, and a
// short note by the buttons says it is on its way. A post with a picture can't go in the Outbox, so
// the composer sends it with the panel closed; if that fails the panel comes back with everything.
(function () {
  "use strict";
  var panel = document.querySelector("[data-toy-panel]");
  var toggle = document.querySelector("[data-toy-write]");
  if (!panel || !toggle) return;
  var form = panel.querySelector("form");
  var body = form.querySelector("textarea[name='body']");
  var status = panel.querySelector("[data-role='compose-identity-status']");
  var note = document.querySelector("[data-toy-sent]");
  var LIMIT_MS = 30000;
  var NOTE_MS = 4000;
  var ready = false;
  var preparing = null;
  var waiting = false;
  var passing = false; // our own submit of a post with a picture, for the composer to take
  var sending = false; // that post is with the composer, the panel closed
  var noteTimer = 0;

  // Signing loads when the panel opens. Without it the form would post by leaving the page.
  function prepare() {
    if (ready) return Promise.resolve();
    if (preparing) return preparing;
    var startedAt = Date.now();
    var timer = 0;
    preparing = Promise.race([
      window.ForumLazyComposeSigning.load(),
      new Promise(function (resolve, reject) {
        timer = window.setTimeout(function () { reject(new Error("No answer after " + LIMIT_MS + " ms")); }, LIMIT_MS);
      }),
    ]).then(function () {
      if (!window.ForumBrowserSigning || typeof window.ForumBrowserSigning.init !== "function") throw new Error("Signing did not start.");
      ready = true;
    }).catch(function (error) {
      error.waited = Date.now() - startedAt;
      throw error;
    }).finally(function () {
      window.clearTimeout(timer);
      preparing = null;
    });
    return preparing;
  }

  function clearProblem() {
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(status);
    status.hidden = true;
    status.textContent = "";
  }

  // The note by the buttons. One that names a problem stays until the panel is opened again.
  function say(text, link) {
    window.clearTimeout(noteTimer);
    note.replaceChildren(text);
    if (link) {
      var anchor = document.createElement("a");
      anchor.href = link.href;
      anchor.textContent = link.text;
      note.append(" ", anchor);
    }
    note.hidden = text === "";
    if (text !== "" && !link) noteTimer = window.setTimeout(function () { note.hidden = true; note.replaceChildren(); }, NOTE_MS);
  }

  function unsent(error, step) {
    status.hidden = false;
    status.textContent = "Couldn't post it. Your text is still here: try again.";
    if (window.ForumFailureDetails) window.ForumFailureDetails.show(status, error, { step: step, waited: (error.waited || 0) + " ms" });
  }

  function online() { return typeof navigator === "undefined" || navigator.onLine !== false; }

  // What became of a queued post. Still waiting, it is asked for again: a send already running when
  // it was queued does not take it.
  function follow(id, tries) {
    var outbox = window.forumOutboxCompose;
    return outbox.sendWaitingPosts().then(function () {
      return window.forumOutboxStorage.load(id).catch(function () { return null; });
    }).then(function (item) {
      if (!item || item.state === "accepted") return;
      if (item.state === "queued" && online() && tries < 3) return follow(id, tries + 1);
      if (item.state === "queued" || item.state === "waiting_for_connection" || item.state === "sending") {
        say("Saved. Not sent yet.");
        return;
      }
      say("Not sent.", { href: "/tools/outbox/", text: "Outbox" });
    });
  }

  // Text alone: into the Outbox, and the panel is gone in the same moment.
  function queue() {
    var outbox = window.forumOutboxCompose;
    var startedAt = Date.now();
    if (!outbox || !window.forumOutboxStorage) {
      unsent(new Error("The Outbox is unavailable on this page."), "toy panel Outbox");
      return;
    }
    var text = body.value;
    var saving = outbox.queueFromForm(form); // reads the form now; the rest can wait
    clearProblem();
    body.value = "";
    body.dispatchEvent(new Event("input", { bubbles: true }));
    show(false);
    say(online() ? "On its way" : "Saved. Not sent yet.");
    saving.then(function (item) {
      return follow(item.id, 0);
    }, function (error) {
      // Not saved: the text comes back, with the reason.
      error.waited = Date.now() - startedAt;
      say("");
      if (body.value === "") {
        body.value = text;
        body.dispatchEvent(new Event("input", { bubbles: true }));
      }
      show(true);
      unsent(error, "toy panel Outbox");
    });
  }

  // With a picture: the composer sends it, the panel closed. Its progress lines are not shown.
  function sendWithPicture(button) {
    waiting = true;
    sending = true;
    clearProblem();
    show(false);
    say("On its way");
    prepare().then(function () {
      // Not in the same turn as Post: a form inside its own submit event is not submitted again.
      return new Promise(function (resolve) { window.setTimeout(resolve, 0); });
    }).then(function () {
      waiting = false;
      passing = true;
      try { form.requestSubmit(button || undefined); } finally { passing = false; }
    }, function (error) {
      waiting = false;
      sending = false;
      say("");
      show(true);
      unsent(error, "toy panel signing");
    });
  }

  panel.addEventListener("submit", function (event) {
    if (passing) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (waiting || sending) return;
    if (pictureBox && (pictureBox.checked || attached())) {
      if (!attached()) return; // ticked, and the toy has not answered yet
      sendWithPicture(event.submitter);
      return;
    }
    if (body.value.trim() === "") { body.focus({ preventScroll: true }); return; }
    queue();
  }, true);

  form.addEventListener("forum-reply-posted", function (event) {
    event.preventDefault(); // stay: going to the post would end the toy
    picture = null; // the next tick asks for a new one
    sending = false;
  });

  // The composer says what went wrong in the panel's status line: the panel comes back to show it.
  new MutationObserver(function () {
    if (!sending || status.hidden || status.dataset.kind !== "error") return;
    sending = false;
    say("");
    show(true);
  }).observe(status, { attributes: true, childList: true });

  // A picture of the toy for the reply (docs/concepts/toy_pack.md, Pictures). The page can't read the
  // frame, so a toy that can give one says so ("toy-can"), and the page asks ("toy-picture") when the
  // panel opens: the picture is of that moment. It is taken only from this toy's frame, only as the
  // answer to the last ask, in time and within the size limit, and it reaches the reply only when the
  // person ticks the box. The site's own image attachment then redraws it before upload.
  var frame = document.querySelector("[data-toy-frame]");
  var pictureLabel = form.querySelector("[data-role='compose-picture']");
  var pictureBox = pictureLabel ? pictureLabel.querySelector("input") : null;
  var PICTURE_MAX = 4 * 1024 * 1024;
  var PICTURE_WAIT_MS = 5000; // a busy toy on a slow device takes seconds to read its own canvas
  var givesPictures = false;
  var asked = null;
  var picture = null;

  function attached() { return Boolean(window.ForumImageUpload && window.ForumImageUpload.has(form)); }

  // Shown to someone who may attach images here. Before that is checked, the browser's note of the
  // last name allowed decides, so the panel is final when it opens.
  function mayAttach() {
    if (form.__imageEligible === true) return true;
    if (form.__imageEligible === false && form.__imageReason !== "checking") return false;
    try { return Boolean(localStorage.getItem("forum_image_eligible_identity")); } catch (error) { return false; }
  }

  function showPicture() {
    if (!pictureLabel) return;
    pictureLabel.hidden = !(pictureBox.checked || (givesPictures && mayAttach()));
  }

  // While the page itself changes the attachment, the box is not made to follow it.
  var changing = false;
  function change(run) {
    changing = true;
    try { run(); } finally { changing = false; }
    showPicture();
  }

  function notePicture(text) {
    change(function () {
      form.__imageInputNotice = text;
      form.dispatchEvent(new CustomEvent("forum:image-state"));
    });
  }

  function askPicture() {
    if (!pictureLabel || !givesPictures || !frame.contentWindow) return;
    if (asked) window.clearTimeout(asked.timer);
    var id = String(Date.now()) + "-" + String(Math.random()).slice(2);
    asked = { id: id, timer: window.setTimeout(function () {
      asked = null;
      if (pictureBox.checked && !attached()) {
        pictureBox.checked = false;
        notePicture("The toy did not give a screenshot.");
        showPicture();
      }
    }, PICTURE_WAIT_MS) };
    frame.contentWindow.postMessage({ type: "toy-picture", id: id }, "*"); // the frame has no origin to name
  }

  function attachPicture() {
    if (!picture || !window.ForumImageUpload || attached()) return;
    change(function () { window.ForumImageUpload.select(form, picture); });
  }

  // JPEG or PNG by its first bytes; what the toy calls it is not asked.
  function pictureFile(bytes) {
    var head = new Uint8Array(bytes, 0, 4);
    var type = head[0] === 0xff && head[1] === 0xd8 ? "image/jpeg" : head[0] === 0x89 && head[1] === 0x50 && head[2] === 0x4e && head[3] === 0x47 ? "image/png" : "";
    return type ? new File([bytes], "screenshot." + (type === "image/jpeg" ? "jpg" : "png"), { type: type }) : null;
  }

  if (pictureLabel) {
    window.addEventListener("message", function (event) {
      var data = event.data;
      if (event.source !== frame.contentWindow || !data) return;
      if (data.type === "toy-can") {
        givesPictures = data.picture === true;
        showPicture();
        return;
      }
      if (data.type !== "toy-picture" || !asked || data.id !== asked.id) return;
      window.clearTimeout(asked.timer);
      asked = null;
      var file = data.bytes instanceof ArrayBuffer && data.bytes.byteLength > 4 && data.bytes.byteLength <= PICTURE_MAX ? pictureFile(data.bytes) : null;
      if (!file) {
        if (pictureBox.checked && !attached()) {
          pictureBox.checked = false;
          notePicture("The toy did not give a screenshot.");
          showPicture();
        }
        return;
      }
      picture = file;
      if (pictureBox.checked) attachPicture();
    });

    pictureBox.addEventListener("change", function () {
      if (!pictureBox.checked) {
        if (window.ForumImageUpload && !form.__imageBusy) window.ForumImageUpload.clear(form);
        return;
      }
      if (form.__imageInputNotice) notePicture(null);
      if (picture) attachPicture();
      else if (!asked) askPicture();
    });

    // Sent, or the form cleared: the box follows. Waiting for the toy, it stays.
    form.addEventListener("forum:image-state", function () {
      if (changing) return;
      if (!(asked && pictureBox.checked)) pictureBox.checked = attached();
      showPicture();
    });
  }

  function show(open) {
    panel.hidden = !open;
    toggle.setAttribute("aria-expanded", String(open));
    if (open) {
      // A new picture each time the panel opens, unless one is ticked: that one is never replaced unseen.
      if (pictureBox && !pictureBox.checked) { picture = null; askPicture(); }
      showPicture();
      if (!note.hidden && note.querySelector("a")) say("");
      body.focus({ preventScroll: true });
      prepare().catch(function () { /* said when Post is pressed */ });
    } else {
      toggle.focus({ preventScroll: true });
    }
  }

  toggle.addEventListener("click", function () { show(panel.hidden); });
  panel.querySelector("[data-toy-panel-close]").addEventListener("click", function () { show(false); });
  panel.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && !event.defaultPrevented) show(false);
  });
})();
