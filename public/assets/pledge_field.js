// The pledge amount on a campaign's reply form. The amount lives in the reply body as a
// first line "pledge: 300", so signed, unsigned, Outbox and offline sending all carry it
// with no change. This script keeps that line and the amount field in step, both ways.
// Without JavaScript the server writes the line from the field instead.
// A field with data-pledge-presets="1,3,5" gets a button per amount; pressing one fills the field.
// A browser without a username types one in the form's Username field; posting claims it first
// (saveRegisteredName, which makes a key if there is none), then sends the pledge under it.
(function () {
  "use strict";

  var LINE = /^\s*pledge:\s*(.*?)\s*$/i;

  function parts(form) {
    return {
      amount: form.querySelector('[data-role="pledge-amount"]'),
      body: form.querySelector('textarea[name="body"]'),
    };
  }

  function lineIndex(lines) {
    for (var i = 0; i < lines.length; i += 1) {
      if (!/^\s*>/.test(lines[i]) && LINE.test(lines[i])) return i;
    }
    return -1;
  }

  // Amount field -> body: write, change or remove the line.
  function writeLine(form) {
    var p = parts(form);
    if (!p.amount || !p.body) return;
    var amount = p.amount.value.replace(/\s+/g, " ").trim();
    var lines = p.body.value.split("\n");
    var at = lineIndex(lines);
    if (amount === "") {
      if (at < 0) return;
      lines.splice(at, 1);
      if (at === 0 && lines.length > 0 && lines[0].trim() === "") lines.splice(0, 1);
    } else if (at >= 0) {
      lines[at] = "pledge: " + amount;
    } else {
      var note = p.body.value.replace(/^\s+/, "");
      lines = ["pledge: " + amount].concat(note === "" ? [] : ["", note]);
    }
    var next = lines.join("\n");
    if (next === p.body.value) return;
    p.body.value = next;
    // Drafts and the composer's own checks listen for input on the body.
    p.body.dispatchEvent(new Event("input", { bubbles: true }));
  }

  // Body -> amount field: a typed, restored or cleared line shows in the field.
  function readLine(form) {
    var p = parts(form);
    if (!p.amount || !p.body || document.activeElement === p.amount) return;
    var lines = p.body.value.split("\n");
    var at = lineIndex(lines);
    var amount = at < 0 ? "" : LINE.exec(lines[at])[1];
    if (p.amount.value.trim() !== amount) p.amount.value = amount;
  }

  // Preset buttons after the field's label: each fills the field as typing would.
  function drawPresets(form, amount) {
    var list = (amount.getAttribute("data-pledge-presets") || "").split(",").filter(function (value) {
      return /^[1-9][0-9]*$/.test(value);
    });
    var label = amount.closest("label");
    if (list.length === 0 || !label || form.querySelector('[data-role="pledge-presets"]')) return;
    var unit = form.querySelector(".pledge-field__unit");
    var group = document.createElement("div");
    group.className = "pledge-presets";
    group.setAttribute("data-role", "pledge-presets");
    group.setAttribute("role", "group");
    group.setAttribute("aria-label", "Quick amounts");
    list.forEach(function (value) {
      var button = document.createElement("button");
      button.type = "button";
      button.className = "pledge-preset";
      button.textContent = value;
      button.setAttribute("aria-label", "Pledge " + value + (unit ? " " + unit.textContent : ""));
      button.addEventListener("click", function () {
        amount.value = value;
        amount.dispatchEvent(new Event("input", { bubbles: true }));
        group.querySelectorAll(".pledge-preset").forEach(function (other) {
          other.setAttribute("aria-pressed", other === button ? "true" : "false");
        });
      });
      button.setAttribute("aria-pressed", "false");
      group.appendChild(button);
    });
    amount.addEventListener("input", function () {
      group.querySelectorAll(".pledge-preset").forEach(function (button) {
        button.setAttribute("aria-pressed", button.textContent === amount.value.trim() ? "true" : "false");
      });
    });
    label.insertAdjacentElement("afterend", group);
  }

  function bind(form) {
    var p = parts(form);
    if (!p.amount || !p.body || form.dataset.pledgeFieldBound === "1") return;
    form.dataset.pledgeFieldBound = "1";
    drawPresets(form, p.amount);
    var writing = false;
    p.amount.addEventListener("input", function () {
      writing = true;
      writeLine(form);
      writing = false;
    });
    p.body.addEventListener("input", function () {
      if (!writing) readLine(form);
    });
    form.addEventListener("focusin", function () { readLine(form); });
    readLine(form);
    // A draft restored after this script ran shows up here.
    window.setTimeout(function () { readLine(form); }, 600);
  }

  // Same test as the head script's data-viewer-named: a saved key with a name other than
  // guest, or a chosen name still being saved.
  function viewerNamed() {
    try {
      var fingerprint = (localStorage.getItem("forum_pki_fingerprint") || "").trim().toLowerCase();
      return Boolean(localStorage.getItem("forum_pki_public_key") && localStorage.getItem("forum_pki_private_key")
        && ((localStorage.getItem("forum_pki_username") || "guest").trim().toLowerCase() !== "guest"
          || localStorage.getItem("forum_pending_profile_name:openpgp:" + fingerprint)));
    } catch (error) {
      return false;
    }
  }

  // A message under the Username field. A failure also gets a closed Details disclosure naming
  // the step, the error and the conditions, with Copy (CONTRIBUTING: error messages).
  function showStatus(form, message, details) {
    var node = form.querySelector('[data-role="pledge-username-status"]');
    var field = form.querySelector(".pledge-username");
    if (!node && field) {
      node = document.createElement("div");
      node.className = "meta pledge-username__status";
      node.setAttribute("data-role", "pledge-username-status");
      node.setAttribute("role", "alert");
      field.insertAdjacentElement("afterend", node);
    }
    if (!node) return;
    node.textContent = "";
    node.hidden = message === "";
    var text = document.createElement("p");
    text.textContent = message;
    node.appendChild(text);
    if (details) {
      var disclosure = document.createElement("details");
      var summary = document.createElement("summary");
      summary.textContent = "Details";
      var pre = document.createElement("pre");
      pre.textContent = details;
      var copy = document.createElement("button");
      copy.type = "button";
      copy.textContent = "Copy";
      copy.addEventListener("click", function () {
        if (navigator.clipboard) void navigator.clipboard.writeText(details).catch(function () {});
      });
      disclosure.appendChild(summary);
      disclosure.appendChild(pre);
      disclosure.appendChild(copy);
      node.appendChild(disclosure);
    }
  }

  var CLAIM_TIMEOUT_MS = 30000;

  function claimDetails(error, startedAt) {
    return [
      "Step: pledge username claim (saveRegisteredName)",
      "Error: " + (error && error.name ? error.name + ": " : "") + (error && error.message ? error.message : String(error)),
      error && error.technicalDetails ? "Technical: " + error.technicalDetails : "",
      "Waited: " + Math.round(performance.now() - startedAt) + " ms",
      "Online: " + (navigator.onLine === false ? "no" : "yes"),
      "Browser: " + navigator.userAgent,
    ].filter(Boolean).join("\n");
  }

  // Runs before the composer's own submit (capture on document): while the browser has no
  // username, hold the post, claim the typed one, then send the post again.
  var claiming = false;
  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute("data-pledge-form")) return;
    var submitter = event.submitter || null;
    if (submitter && submitter.getAttribute("data-action") === "submit-anonymous-compose") return;
    if (viewerNamed()) {
      document.documentElement.setAttribute("data-viewer-named", "");
      return;
    }
    var input = form.querySelector('[data-role="pledge-username"]');
    var identity = window.__forumBrowserIdentity;
    if (!input || !identity || typeof identity.saveRegisteredName !== "function") return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (claiming) return;
    var chosen = input.value.trim();
    if (chosen === "") {
      showStatus(form, "Type a username first.");
      input.focus();
      return;
    }
    claiming = true;
    showStatus(form, "");
    var startedAt = performance.now();
    var timer = null;
    Promise.race([
      Promise.resolve().then(function () { return identity.saveRegisteredName(chosen, null, null); }),
      new Promise(function (resolve, reject) {
        timer = window.setTimeout(function () {
          reject(new Error("Timed out after " + CLAIM_TIMEOUT_MS / 1000 + " s waiting for the username to save."));
        }, CLAIM_TIMEOUT_MS);
      }),
    ]).then(function () {
      window.clearTimeout(timer);
      claiming = false;
      document.documentElement.setAttribute("data-viewer-named", "");
      form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
    }, function (error) {
      window.clearTimeout(timer);
      claiming = false;
      // A username the rules don't allow is the person's to fix; anything else is a failure.
      if (error && /^Enter a username/.test(error.message || "")) {
        showStatus(form, error.message);
      } else {
        showStatus(form, "Couldn't save your username. Your pledge is still here; press Post pledge to try again.", claimDetails(error, startedAt));
      }
      input.focus();
    });
  }, true);

  function bindAll() {
    document.querySelectorAll("form[data-compose-form]").forEach(bind);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindAll);
  } else {
    bindAll();
  }
})();
