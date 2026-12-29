/* Browser check (/diagnostics/): adds what this browser reports to the server's lines in the
   table and the report box, then a Copy button. DiagnosticsPage inlines this file after the box and
   diagnostics_basic.js, whose lines it replaces, so it runs before first paint and the page needs no
   second request. Written for old engines: no const, arrow functions, forEach, Object.assign or trailing commas. Each check runs on its own,
   so one that throws shows "error: ..." and the rest still appear. Public facts only: never
   keys, cookie values or anything stored. Same "key: value" lines as failure_details.js. */
(function () {
  if (!document.getElementById) return;
  var box = document.getElementById("diagnostics-report");
  if (!box) return;
  var page = document.getElementById("diagnostics");
  var themeKey = page ? page.getAttribute("data-theme-key") : "";
  var keys = [];
  var values = {};

  function put(key, value) {
    if (!values.hasOwnProperty(key)) keys[keys.length] = key;
    values[key] = value;
  }

  function errorText(error) {
    return "error: " + (error && error.name ? error.name : "Error") + ": " + (error && error.message ? error.message : String(error));
  }

  function check(key, read) {
    var value;
    try {
      value = read();
    } catch (error) {
      value = errorText(error);
    }
    if (value !== null && value !== undefined && value !== "") put(key, String(value));
  }

  function yesNo(value) {
    return value ? "yes" : "no";
  }

  function pad(number) {
    return (number < 10 ? "0" : "") + number;
  }

  function storage(name) {
    if (!(name in window)) return "missing";
    try {
      var store = window[name];
      store.setItem("v3-diagnostics-check", "1");
      store.removeItem("v3-diagnostics-check");
      return "works";
    } catch (error) {
      return "blocked (" + (error && error.name ? error.name : "Error") + ")";
    }
  }

  function supported(test) {
    try {
      return !!test();
    } catch (error) {
      return false;
    }
  }

  var lines = String(box.value).split(/\r?\n/);
  for (var i = 0; i < lines.length; i++) {
    var split = lines[i].indexOf(": ");
    // "full check: failed" is for browsers that never get here.
    if (split > 0 && lines[i].substring(0, split) !== "full check") put(lines[i].substring(0, split), lines[i].substring(split + 2));
  }

  put("javascript", "on");
  check("browser seen by script", function () {
    return navigator.userAgent === values.browser ? "" : navigator.userAgent;
  });
  check("language", function () {
    return navigator.languages && navigator.languages.join ? navigator.languages.join(", ") : (navigator.language || navigator.userLanguage);
  });
  check("time zone", function () {
    var offset = -new Date().getTimezoneOffset();
    var name = window.Intl && Intl.DateTimeFormat ? Intl.DateTimeFormat().resolvedOptions().timeZone : "";
    var utc = "UTC" + (offset < 0 ? "-" : "+") + pad(Math.floor(Math.abs(offset) / 60)) + ":" + pad(Math.abs(offset) % 60);
    return name ? name + " (" + utc + ")" : utc;
  });
  check("at", function () {
    var now = new Date();
    return now.toISOString ? now.toISOString() : now.toUTCString();
  });
  check("viewport", function () {
    var root = document.documentElement;
    return (window.innerWidth || root.clientWidth) + "x" + (window.innerHeight || root.clientHeight);
  });
  check("screen", function () {
    return window.screen ? screen.width + "x" + screen.height : "";
  });
  check("pixel ratio", function () {
    return window.devicePixelRatio || "";
  });
  check("color scheme", function () {
    if (!window.matchMedia) return "";
    return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
  });
  check("touch", function () {
    var points = navigator.maxTouchPoints || 0;
    return points > 0 ? "yes (" + points + " points)" : yesNo("ontouchstart" in window);
  });
  check("opened as", function () {
    var standalone = navigator.standalone === true
      || (!!window.matchMedia && window.matchMedia("(display-mode: standalone)").matches);
    return standalone ? "installed app" : "browser tab";
  });
  check("online", function () {
    return "onLine" in navigator ? yesNo(navigator.onLine) : "";
  });
  check("cookies enabled", function () {
    return "cookieEnabled" in navigator ? yesNo(navigator.cookieEnabled) : "";
  });
  check("local storage", function () {
    return storage("localStorage");
  });
  check("session storage", function () {
    return storage("sessionStorage");
  });
  check("theme", function () {
    if (!themeKey || storage("localStorage") !== "works") return "";
    return window.localStorage.getItem(themeKey) || "site default";
  });
  check("browser key", function () {
    if (storage("localStorage") !== "works") return "";
    return window.localStorage.getItem("forum_pki_fingerprint") ? "saved" : "none";
  });
  check("service worker", function () {
    if (!("serviceWorker" in navigator)) return location.protocol === "https:" ? "not supported" : "not available over http";
    return navigator.serviceWorker.controller ? "controls this page" : "supported, not controlling this page";
  });
  check("missing features", function () {
    var features = [
      ["querySelector", function () { return document.querySelector; }],
      ["addEventListener", function () { return window.addEventListener; }],
      ["JSON", function () { return window.JSON; }],
      ["Promise", function () { return window.Promise; }],
      ["fetch", function () { return window.fetch; }],
      ["async functions", function () { return new Function("return async function () {}")(); }],
      ["classList", function () { return document.documentElement.classList; }],
      ["CSS variables", function () { return window.CSS && CSS.supports && CSS.supports("--v3-check", "0"); }],
      ["CSS grid", function () { return window.CSS && CSS.supports && CSS.supports("display", "grid"); }],
      ["IndexedDB", function () { return window.indexedDB; }],
      ["Web Crypto", function () { return window.crypto && window.crypto.subtle; }],
      ["TextEncoder", function () { return window.TextEncoder; }],
      ["WebAssembly", function () { return window.WebAssembly; }],
      ["Clipboard", function () { return navigator.clipboard; }]
    ];
    var missing = [];
    for (var f = 0; f < features.length; f++) {
      if (!supported(features[f][1])) missing[missing.length] = features[f][0];
    }
    return missing.length ? missing.join(", ") : "none";
  });

  var text = [];
  for (var k = 0; k < keys.length; k++) text[text.length] = keys[k] + ": " + values[keys[k]];
  box.value = text.join("\n");
  box.rows = keys.length + 1;

  // Twin of DiagnosticsPage::flagged(); change both together.
  function flagged(key, value) {
    if (key === "missing features") return value !== "none";
    return /^(?:(?:off|no|missing|blocked|not supported|not available)\b|error:)/.test(value);
  }

  // The server drew the table from its own lines; redraw it with every line. DOM calls only,
  // because old Internet Explorer can't set a table's innerHTML.
  var table = document.getElementById("diagnostics-checks");
  if (table) {
    try {
      while (table.firstChild) table.removeChild(table.firstChild);
      for (var r = 0; r < keys.length; r++) {
        var tr = document.createElement("tr");
        var name = document.createElement("td");
        var td = document.createElement("td");
        var value = values[keys[r]];
        name.noWrap = true;
        name.appendChild(document.createTextNode(keys[r]));
        var cell = td;
        if (flagged(keys[r], value)) {
          cell = document.createElement("strong");
          td.appendChild(cell);
        }
        cell.appendChild(document.createTextNode(value));
        tr.appendChild(name);
        tr.appendChild(td);
        table.appendChild(tr);
      }
    } catch (ignored) {
      // The report box below still has every line.
    }
  }

  var copy = document.createElement("button");
  try {
    copy.type = "button";
  } catch (ignored) {
    // Old Internet Explorer sets a button's type only in markup; a lone button submits nothing here.
  }
  copy.appendChild(document.createTextNode("Copy"));
  function label(words) {
    copy.firstChild.nodeValue = words;
  }
  function selectCopy() {
    var done = false;
    try {
      box.focus();
      box.select();
      done = !!(document.execCommand && document.execCommand("copy"));
    } catch (ignored) {
      done = false;
    }
    label(done ? "Copied" : "Select the text to copy");
  }
  copy.onclick = function () {
    var report = box.value;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(report).then(function () { label("Copied"); }, selectCopy);
    } else if (window.clipboardData && window.clipboardData.setData) {
      label(window.clipboardData.setData("Text", report) ? "Copied" : "Select the text to copy");
    } else {
      selectCopy();
    }
    return false;
  };
  var row = document.createElement("div");
  row.appendChild(copy);
  box.parentNode.insertBefore(row, box.nextSibling);
  // From here on errors show as usual; diagnostics_basic.js held them back in case this file couldn't run.
  window.onerror = null;
})();
