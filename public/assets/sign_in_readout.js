(function () {
  "use strict";
  // Sign-in check (/account/sign-in/). Several places answer "who is this browser, and is
  // it approved?". This page reads the browser's side, asks the server for its side
  // (/api/sign_in_readout, Key: value text), compares them and says in plain words where
  // they disagree. It reads only; nothing here signs in, signs out or changes a key.
  var root = document.querySelector("[data-sign-in-readout]");
  if (!root) return;
  var statusNode = root.querySelector('[data-role="readout-status"]');
  var findingsNode = root.querySelector('[data-role="readout-findings"]');
  var browserRows = root.querySelector('[data-role="readout-browser"]');
  var serverRows = root.querySelector('[data-role="readout-server"]');
  var reportNode = root.querySelector('[data-role="readout-report"]');
  var copyButton = root.querySelector('[data-action="copy-readout"]');
  var recheckButton = root.querySelector('[data-action="recheck-readout"]');
  var TIMEOUT_MS = 10000;
  // What the server saw on the request that fetched this page, before any script ran. Other
  // scripts on the page may sign in again, so this is the state as found.
  var asFoundNode = root.querySelector('[data-role="readout-as-found"]');
  var asFoundText = asFoundNode ? asFoundNode.textContent.replace(/&amp;/g, "&").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#039;/g, "'") : "";

  function stored(key) {
    try { return (window.localStorage.getItem(key) || "").trim(); } catch (error) { return ""; }
  }

  function storageWorks() {
    try {
      window.localStorage.setItem("forum_sign_in_readout_probe", "1");
      window.localStorage.removeItem("forum_sign_in_readout_probe");
      return true;
    } catch (error) { return false; }
  }

  function short(fingerprint) {
    return fingerprint ? fingerprint.slice(0, 8) + "…" + fingerprint.slice(-4) : "";
  }

  // Each step that can stall names itself when it times out.
  function withTimeout(promise, step) {
    return new Promise(function (resolve, reject) {
      var timer = window.setTimeout(function () { reject(new Error(step + " timed out after " + TIMEOUT_MS / 1000 + " s")); }, TIMEOUT_MS);
      promise.then(function (value) { window.clearTimeout(timer); resolve(value); },
        function (error) { window.clearTimeout(timer); reject(error); });
    });
  }

  function parseKeyValue(text) {
    var facts = {};
    var order = [];
    String(text).split("\n").forEach(function (line) {
      var at = line.indexOf(": ");
      if (at < 1) return;
      facts[line.slice(0, at)] = line.slice(at + 2);
      order.push(line.slice(0, at));
    });
    return { facts: facts, order: order };
  }

  function browserFacts() {
    var fingerprint = stored("forum_pki_fingerprint").toLowerCase();
    var hasKey = /^[a-f0-9]{40}$/.test(fingerprint) && stored("forum_pki_public_key") !== "" && stored("forum_pki_private_key") !== "";
    var standalone = navigator.standalone === true
      || (typeof window.matchMedia === "function" && window.matchMedia("(display-mode: standalone)").matches);
    var facts = {
      "Address": window.location.origin,
      "Storage": storageWorks() ? "works" : "blocked",
      "Cookies": navigator.cookieEnabled ? "on" : "off",
      "Browser-Key": hasKey ? fingerprint : (fingerprint ? "incomplete (" + fingerprint + ")" : "none"),
      "Registered-Key": stored("forum_pki_published_fingerprint").toLowerCase() || "none",
      "Remembered-Approval": stored("forum_pki_approved_fingerprint").toLowerCase() || "none",
      "Installed-App": standalone ? "yes" : "no",
      "Offline-Helper": navigator.serviceWorker && navigator.serviceWorker.controller ? "running" : "not running",
    };
    return { facts: facts, key: hasKey ? fingerprint : "" };
  }

  // Saved page copies and how long the browser promises to keep storage. Either can be unavailable.
  function slowBrowserFacts(facts) {
    var jobs = [];
    if (window.caches && typeof window.caches.keys === "function") {
      jobs.push(window.caches.keys().then(function (names) {
        return Promise.all(names.map(function (name) {
          return window.caches.open(name).then(function (cache) { return cache.keys(); }).then(function (keys) { return keys.length; });
        })).then(function (counts) {
          var total = counts.reduce(function (sum, count) { return sum + count; }, 0);
          var navCopy = names.filter(function (name) { return /nav-copy$/.test(name); }).length > 0;
          facts["Saved-Copies"] = total + " in " + names.length + " stores" + (navCopy ? "; navbar pages open from the last copy" : "");
        });
      }).catch(function (error) { facts["Saved-Copies"] = "could not read (" + error.message + ")"; }));
    } else {
      facts["Saved-Copies"] = "not supported";
    }
    if (navigator.storage && typeof navigator.storage.persisted === "function") {
      jobs.push(navigator.storage.persisted().then(function (persisted) {
        facts["Storage-Kept"] = persisted ? "yes" : "the browser may clear it";
      }).catch(function () {}));
    }
    return withTimeout(Promise.all(jobs), "Reading saved copies").catch(function (error) { facts["Saved-Copies"] = error.message; });
  }

  function fetchText(url, step) {
    return withTimeout(fetch(url, { credentials: "same-origin", cache: "no-store" }), step).then(function (response) {
      if (!response.ok) throw new Error(step + " failed: HTTP " + response.status);
      return response.text();
    });
  }

  // Plain-words findings. kind: "problem" needs attention, "note" explains.
  function compare(browser, key, server, bootstrap, asFound) {
    var findings = [];
    function add(kind, text) { findings.push({ kind: kind, text: text }); }
    if (browser["Storage"] !== "works") add("problem", "This browser blocks storage, so it cannot keep a key. Private windows often do this.");
    if (browser["Cookies"] !== "on") add("problem", "Cookies are off, so the site cannot keep you signed in.");
    if (/^incomplete/.test(browser["Browser-Key"])) add("problem", "The stored key is incomplete. Restore a saved copy on Account.");
    if (!server) return findings;

    if (asFound) {
      var was = asFound["Session"] || "none";
      var age = Date.parse(server["Server-Time"] || "") - Date.parse(asFound["Server-Time"] || "");
      if (age > 120000) {
        add("note", "This page is a saved copy from " + asFound["Server-Time"] + ". Its opening state is that old.");
      } else if (was !== "signed in" && server["Session"] === "signed in") {
        add("problem", "This page opened with no session (" + was + "). The page then signed in by itself. The session had dropped.");
      } else if (was === "signed in" && asFound["Session-Key"] !== server["Session-Key"]) {
        add("problem", "This page opened signed in as key " + short(asFound["Session-Key"] || "") + " and is now signed in as " + (short(server["Session-Key"] || "") || "nobody") + ".");
      }
    }

    var session = server["Session"] || "none";
    var sessionKey = server["Session-Key"] || "";
    var approved = server["Session-Approved"] === "yes";
    var remembered = browser["Remembered-Approval"] !== "none" && browser["Remembered-Approval"] === key;

    if (/^absent for/.test(server["Session-Cookie"] || "")) {
      add("note", "You have a session on the " + (server["Scheme"] === "https" ? "http" : "https") + " address, and none on this one. Each address keeps its own.");
    }
    if (/^not recognised/.test(session)) {
      add("problem", "The browser sent a session cookie the site does not recognise. It expired or the site's session store was reset.");
    }
    if (session === "signed in" && key && sessionKey !== key) {
      add("problem", "You are signed in as key " + short(sessionKey) + ", but this browser holds key " + short(key) + ". Posts are signed by the browser's key.");
    }
    if (session === "signed in" && !key) {
      var why = bootstrap && bootstrap.status === "eligible"
        ? (bootstrap.device_match ? "The site can give this browser a new approved key on the next page load." : "The site sees a different browser than the one that signed in, so a new key will wait for approval.")
        : (bootstrap && bootstrap.reason === "used" ? "This session already made one new key and cannot make another."
          : bootstrap && bootstrap.reason === "http" ? "A new key can be made only on the https address."
          : bootstrap && bootstrap.reason === "not_member" ? "The signed-in key is not approved, so it cannot vouch for a new one."
          : "");
      add("problem", "You are signed in, but this browser's key is gone. Its storage was cleared. " + why);
    }
    if (session !== "signed in" && key) {
      add(browser["Registered-Key"] === key ? "problem" : "note", browser["Registered-Key"] === key
        ? "This browser has a registered key but no session. A page load should sign it in. If this stays, signing in is failing."
        : "This browser has a key the site has not seen yet. It registers on your first post or Like.");
    }
    if (session === "signed in" && server["Session-Profile"]) {
      add("problem", "The session names a key the site has no profile for. The site may be rebuilding its index.");
    }
    if (session === "signed in" && !approved && !server["Session-Profile"]) {
      var keys = /^(\d+) \((\d+) approved\)/.exec(server["Session-Username-Keys"] || "");
      add("problem", "This key is waiting for approval." + (keys && Number(keys[2]) > 0
        ? " " + keys[2] + " other " + (keys[2] === "1" ? "key" : "keys") + " named " + server["Session-Username"] + " " + (keys[2] === "1" ? "is" : "are") + " approved. Approval is per key."
        : ""));
    }
    if (server["Session-Retired"] === "yes") add("problem", "The signed-in key was replaced and is set to retire.");
    if (remembered && !(session === "signed in" && sessionKey === key && approved)) {
      add("problem", "This browser remembers being approved, but the site does not confirm it now. Member links show and member pages refuse.");
    }
    if (!remembered && session === "signed in" && sessionKey === key && approved) {
      add("note", "The site says approved, but this browser has not recorded it yet. Member links can stay hidden for a while.");
    }
    var hintKey = server["Hint-Key"] || "";
    if (/^[a-f0-9]{40}$/.test(hintKey) && session !== "signed in" && server["Pages-Use-Hint"] !== "no") {
      add(key && hintKey !== key ? "problem" : "note", "With no session, pages describe you from the name “" + server["Hint"] + "”, which points at key " + short(hintKey)
        + " (" + (server["Hint-Approved"] === "yes" ? "approved" : "not approved") + ")" + (key && hintKey !== key ? ", not this browser's key " + short(key) + "." : "."));
    } else if (/^[a-f0-9]{40}$/.test(hintKey) && sessionKey && hintKey !== sessionKey) {
      add("note", "The name “" + server["Hint"] + "” points at key " + short(hintKey) + ", another key of that name. Pages use your session, not the name.");
    }
    if (server["Session-Device"] && server["Request-Device"] && server["Session-Device"] !== "not recorded" && server["Session-Device"] !== server["Request-Device"]) {
      add("note", "The site recorded this session from “" + server["Session-Device"] + "” and now sees “" + server["Request-Device"] + "”. A lost key would wait for approval.");
    }
    var loopback = /^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i.test(server["Host"] || "") || /\.(localhost|test)(:\d+)?$/i.test(server["Host"] || "");
    if (!loopback && (server["Scheme"] === "http" || /^www\./i.test(server["Host"] || ""))) {
      add("note", "You are on " + browser["Address"] + ". The http, https and www addresses each keep their own key and session.");
    }
    return findings;
  }

  function fillRows(node, facts, order) {
    node.textContent = "";
    order.forEach(function (name) {
      var row = document.createElement("tr");
      var heading = document.createElement("th");
      heading.setAttribute("scope", "row");
      heading.textContent = name.replace(/-/g, " ");
      var value = document.createElement("td");
      value.textContent = facts[name];
      row.appendChild(heading);
      row.appendChild(value);
      node.appendChild(row);
    });
  }

  function report(browser, serverText, findings, failure, opened) {
    var lines = ["Sign-in check, " + new Date().toISOString(), ""];
    lines.push(findings.length ? "Findings:" : "Findings: none");
    findings.forEach(function (finding) { lines.push("- [" + finding.kind + "] " + finding.text); });
    lines.push("", "This browser:");
    Object.keys(browser).forEach(function (name) { lines.push(name + ": " + browser[name]); });
    lines.push("User-Agent: " + navigator.userAgent);
    lines.push("", "This site:");
    lines.push(failure ? "Failed: " + failure : serverText.trim());
    if (opened && opened.trim() !== serverText.trim()) lines.push("", "This site, when the page opened:", opened.trim());
    return lines.join("\n");
  }

  var checking = false;
  function check() {
    if (checking) return;
    checking = true;
    statusNode.setAttribute("data-status", "checking");
    statusNode.textContent = "CHECKING";
    var local = browserFacts();
    var serverText = "";
    var server = null;
    var bootstrap = null;
    var failure = "";
    Promise.all([
      slowBrowserFacts(local.facts),
      fetchText(root.getAttribute("data-readout-url"), "Asking the site").then(function (text) {
        serverText = text;
        server = parseKeyValue(text);
      }).catch(function (error) { failure = error.message; }),
      fetchText(root.getAttribute("data-bootstrap-url"), "Asking about a lost key").then(function (text) {
        try { bootstrap = JSON.parse(text); } catch (error) { bootstrap = null; }
      }).catch(function () {}),
    ]).then(function () {
      var findings = compare(local.facts, local.key, server ? server.facts : null, bootstrap, asFoundText ? parseKeyValue(asFoundText).facts : null);
      if (failure) findings.unshift({ kind: "problem", text: "The site did not answer, so only this browser's side is shown. " + failure + ". Check again, or open /api/sign_in_readout directly." });
      fillRows(browserRows, local.facts, Object.keys(local.facts));
      if (server) fillRows(serverRows, server.facts, server.order);
      else fillRows(serverRows, { "Failed": failure }, ["Failed"]);
      findingsNode.textContent = "";
      findings.forEach(function (finding) {
        var item = document.createElement("li");
        item.setAttribute("data-kind", finding.kind);
        item.textContent = finding.text;
        findingsNode.appendChild(item);
      });
      var problems = findings.filter(function (finding) { return finding.kind === "problem"; }).length;
      statusNode.setAttribute("data-status", failure ? "not-ready" : problems ? "partial" : "ok");
      statusNode.textContent = failure ? "NO ANSWER" : problems ? problems + (problems === 1 ? " PROBLEM" : " PROBLEMS") : "ALL AGREE";
      reportNode.value = report(local.facts, serverText, findings, failure, asFoundText);
      checking = false;
    });
  }

  copyButton.addEventListener("click", function () {
    var done = function () { copyButton.textContent = "Copied"; window.setTimeout(function () { copyButton.textContent = "Copy"; }, 2000); };
    var fallback = function () { reportNode.focus(); reportNode.select(); try { document.execCommand("copy"); done(); } catch (error) {} };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(reportNode.value).then(done, fallback);
    else fallback();
  });
  recheckButton.addEventListener("click", check);
  // Another script on the page may sign in after the first check; show the result.
  window.addEventListener("forum:authenticated-in-place", check);
  window.addEventListener("pageshow", function (event) { if (event.persisted) check(); });
  check();
})();
