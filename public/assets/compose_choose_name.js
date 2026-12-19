(function () {
  "use strict";

  // "Choose a name" under a composer (and in the image and audio notes) opens a Name field in
  // place of the guest line, so a guest names their key without leaving the page or the draft.
  // Save signs the name with saveRegisteredName (browser_signing.js), the same call Account,
  // pledges and invitations use. Nothing typed, or Escape: back to "Posting as guest", nothing sent.
  // Without script the link still goes to Account (/account/key/#choose-name).
  // Cycle: docs/plans/choose_name_inline/.

  var SAVE_TIMEOUT_MS = 30000;
  var STEP = "compose choose name (saveRegisteredName)";

  function enabled() {
    return document.body && document.body.getAttribute("data-compose-choose-name-state") !== "0";
  }

  function noteOf(form) {
    return form ? form.querySelector(".compose-guest-note, .compose-named-note") : null;
  }

  // Back to the post: the cursor goes to the end of the body, without scrolling. The board's quick
  // composer and the inline reply box stay open only while focus is inside them (inline_reply_form.js),
  // and the field that had focus is gone (choose_name_keep_focus).
  function focusBody(form) {
    var body = form && form.querySelector("textarea[name=\"body\"]");
    if (!body) return;
    try { body.focus({ preventScroll: true }); } catch (error) { body.focus(); }
    var end = body.value.length;
    try { body.setSelectionRange(end, end); } catch (error) {}
  }

  function close(form) {
    var box = form && form.querySelector("[data-compose-choose-name]");
    if (box) {
      if (window.ForumFailureDetails) window.ForumFailureDetails.clear(box.querySelector("[data-role=\"choose-name-status\"]"));
      box.remove();
    }
    var note = noteOf(form);
    if (note) note.hidden = false;
    focusBody(form);
  }

  function showNamed(form, username) {
    close(form);
    var note = noteOf(form);
    if (!note) return;
    var name = document.createElement("b");
    name.textContent = username;
    note.replaceChildren("Posting as ", name);
    // Its own class: the head script hides the guest line for named browsers, but this one stays
    // to confirm the name, and still folds with a collapsed quick composer like the other rows.
    note.className = "meta compose-named-note";
    note.hidden = false;
  }

  function withTimeout(promise) {
    var timer = null;
    return Promise.race([
      promise,
      new Promise(function (resolve, reject) {
        timer = window.setTimeout(function () {
          reject(new Error("Timed out after " + SAVE_TIMEOUT_MS / 1000 + " s waiting for the name to save."));
        }, SAVE_TIMEOUT_MS);
      }),
    ]).finally(function () { window.clearTimeout(timer); });
  }

  function save(form, box) {
    var input = box.querySelector("input");
    var button = box.querySelector("button");
    var status = box.querySelector("[data-role=\"choose-name-status\"]");
    if (button.disabled) return;
    var chosen = input.value.trim();
    if (chosen === "") {
      close(form);
      return;
    }
    var identity = window.__forumBrowserIdentity;
    var startedAt = performance.now();
    status.hidden = true;
    if (window.ForumFailureDetails) window.ForumFailureDetails.clear(status);
    button.disabled = true;
    input.readOnly = true;
    button.textContent = "Saving…";
    withTimeout(Promise.resolve().then(function () {
      if (!identity || typeof identity.saveRegisteredName !== "function") throw new Error("Browser signing is not loaded on this page.");
      return identity.saveRegisteredName(chosen, null, null);
    })).then(function (username) {
      document.documentElement.setAttribute("data-viewer-named", "");
      showNamed(form, username || chosen);
    }, function (error) {
      button.disabled = false;
      input.readOnly = false;
      button.textContent = "Save";
      // A name the rules don't allow is the person's to fix; anything else is a failure to retry.
      status.textContent = error && /^Enter a username/.test(error.message || "") ? "Name not allowed." : "Not saved. Try again.";
      status.hidden = false;
      if (window.ForumFailureDetails) {
        window.ForumFailureDetails.show(status, error, { step: STEP, waited: Math.round(performance.now() - startedAt) + " ms" });
      }
      input.focus();
    });
  }

  function open(form) {
    if (!form || !enabled()) return false;
    var existing = form.querySelector("[data-compose-choose-name]");
    if (existing) {
      existing.querySelector("input").focus();
      return true;
    }
    var note = noteOf(form);
    var box = document.createElement("div");
    box.className = "compose-choose-name";
    box.setAttribute("data-compose-choose-name", "");
    var label = document.createElement("label");
    label.textContent = "Name";
    // No name attribute: the field is never part of the post or the saved draft.
    var input = document.createElement("input");
    input.type = "text";
    input.autocomplete = "username";
    input.setAttribute("autocapitalize", "none");
    input.spellcheck = false;
    input.maxLength = 80;
    input.placeholder = "Pick a name";
    var row = document.createElement("div");
    row.className = "compose-choose-name__row";
    var button = document.createElement("button");
    button.type = "button";
    button.textContent = "Save";
    var status = document.createElement("p");
    status.className = "meta compose-choose-name__status";
    status.setAttribute("data-role", "choose-name-status");
    status.setAttribute("role", "alert");
    status.hidden = true;
    label.append(input);
    row.append(label, button);
    box.append(row, status);
    input.addEventListener("keydown", function (event) {
      if (event.key === "Enter") {
        // Enter saves the name; it must not submit the post.
        event.preventDefault();
        save(form, box);
      } else if (event.key === "Escape") {
        event.preventDefault();
        close(form);
      }
    });
    button.addEventListener("click", function () { save(form, box); });
    if (note) {
      note.hidden = true;
      note.after(box);
    } else {
      form.append(box);
    }
    input.focus();
    return true;
  }

  document.addEventListener("click", function (event) {
    var link = event.target instanceof Element ? event.target.closest("[data-action=\"compose-choose-name\"]") : null;
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (!open(link.closest("form"))) return;
    event.preventDefault();
    // From the image or audio note in the ··· menu: close the menu so the field is in view.
    for (var details = link.closest("details"); details; details = details.parentElement && details.parentElement.closest("details")) {
      details.open = false;
    }
  });

  window.ForumComposeChooseName = { open: open, enabled: enabled };
})();
