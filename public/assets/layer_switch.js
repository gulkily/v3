// LayerSetting owns the beginner switch ("I already know this stuff"). Advanced parts follow each
// dialog's own π (dialog_pi.js) and are never remembered, so this script always writes advanced off.
// Cookie and localStorage share a timestamp; newest wins on arrival.
(function () {
  'use strict';
  var failure = document.querySelector('[data-layer-failure]');
  var key = failure && failure.getAttribute('data-layer-storage-key');
  if (!failure || !key) return;
  var initial = window.forumLayerLoad;
  var text = failure.querySelector('[data-layer-error-text]');
  var message = failure.querySelector('[data-layer-message]');
  var pending = null;
  var retry = null;
  var pattern = /^([01])\.([01])\.(\d{1,15})$/;

  function value() {
    var match = document.cookie.match(/(?:^|;\s*)layer-hint=([^;]*)/);
    return match && pattern.test(match[1]) ? match[1] : '1.0.0';
  }
  function decode(raw) {
    var parts = raw.match(pattern);
    return { beginner: parts[1] === '1', advanced: parts[2] === '1' };
  }
  var applied = initial.state === 'failed' ? decode('1.0.0') : decode(value());
  var appliedValue = value();

  function publish(setting) {
    var at = Math.max(Date.now(), Number(value().split('.')[2]) + 1);
    var raw = (setting.beginner ? '1' : '0') + '.0.' + at;
    document.cookie = 'layer-hint=' + raw + '; Path=/; Max-Age=63072000; SameSite=Lax'
      + (location.protocol === 'https:' ? '; Secure' : '');
    try { localStorage.setItem(key, raw); } catch (error) { /* cookie remains usable */ }
    return raw;
  }
  var reports = 0;
  function view(setting) {
    return 'beginner ' + (setting.beginner ? 'on' : 'off') + ', advanced ' + (setting.advanced ? 'on' : 'off');
  }
  function localTime(at) {
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    var offset = -at.getTimezoneOffset();
    var sign = offset < 0 ? '-' : '+';
    offset = Math.abs(offset);
    return at.getFullYear() + '-' + pad(at.getMonth() + 1) + '-' + pad(at.getDate())
      + 'T' + pad(at.getHours()) + ':' + pad(at.getMinutes()) + ':' + pad(at.getSeconds())
      + sign + pad(Math.floor(offset / 60)) + ':' + pad(offset % 60);
  }
  // Resource Timing keeps what the error event hides: the status (where supported) and the size.
  function timing(href) {
    try {
      var entries = performance.getEntriesByName(href, 'resource');
      var entry = entries[entries.length - 1];
      if (!entry) return 'no entry';
      return 'status ' + (entry.responseStatus || 'not reported') + ', transfer ' + entry.transferSize
        + ' bytes, ' + Math.round(entry.duration) + ' ms';
    } catch (error) {
      return 'unavailable (' + error.name + ')';
    }
  }
  // A <link> error never says why; ask the same URL again to learn the HTTP status and type.
  function probe(href, done) {
    var finished = false;
    var controller = window.AbortController ? new AbortController() : null;
    var timer = setTimeout(function () {
      if (controller) controller.abort();
      finish('no answer after 5 s');
    }, 5000);
    function finish(result) {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      done(result);
    }
    if (!window.fetch) { finish('fetch unavailable'); return; }
    fetch(href, { cache: 'no-store', credentials: 'same-origin', signal: controller ? controller.signal : undefined })
      .then(function (response) {
        finish('HTTP ' + response.status + (response.statusText ? ' ' + response.statusText : '')
          + ', Content-Type ' + (response.headers.get('Content-Type') || 'none'));
      }, function (error) {
        finish(error.name + ': ' + error.message);
      });
  }
  // What happened, in plain words; the step and error are in Details.
  function summary(error) {
    if (error.trigger === 'page load') return "This view's styles didn't load, so the page shows the default view.";
    if (error.name === 'CookieError') return "This browser didn't save the new view, so the page kept the current one.";
    return "The new view's styles didn't load, so the page kept the current view.";
  }
  function report(error, wanted) {
    var id = ++reports;
    retry = wanted;
    message.textContent = summary(error) + ' Retry or reload the page.';
    failure.hidden = false;
    failure.querySelector('details').open = false;
    var meta = document.querySelector('meta[name="app-version"]');
    var version = failure.getAttribute('data-app-version') || (meta && meta.content) || 'unavailable';
    var worker = navigator.serviceWorker && navigator.serviceWorker.controller ? 'controls this page' : 'none';
    var lines = [
      'Step: layer stylesheet',
      'Error: ' + error.name + ': ' + error.message,
      'Waited: ' + error.waited + ' ms',
      'Time: ' + localTime(error.at || new Date()),
      'Page: ' + location.pathname,
      'Stylesheet: ' + (error.href || 'not requested'),
      'Trigger: ' + (error.trigger || 'unknown'),
      'Previous view: ' + (error.previous ? view(error.previous) : 'none'),
      'Requested view: ' + view(wanted)
    ];
    var probeLine = -1;
    if (error.href) {
      lines.push('Timing: ' + timing(error.href));
      probeLine = lines.length;
      lines.push('Probe: checking…');
    }
    lines.push(
      'Service worker: ' + worker,
      'Online (browser says): ' + navigator.onLine,
      'Version: ' + version,
      'Authentication: not required for this public view preference',
      'Display: ' + (navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches ? 'installed app' : 'browser tab'),
      'Browser: ' + navigator.userAgent
    );
    text.textContent = lines.join('\n');
    if (probeLine < 0) return;
    probe(error.href, function (result) {
      if (id !== reports) return; // A newer failure replaced this report.
      lines[probeLine] = 'Probe: ' + result;
      text.textContent = lines.join('\n');
    });
  }
  function refresh(raw, local) {
    if (pending) pending.cancel();
    var wanted = decode(raw);
    var current = document.getElementById('layer-stylesheet');
    var next = document.createElement('link');
    next.rel = 'stylesheet';
    // Keep old rules applied until both the new stylesheet and disclosure state are ready.
    next.media = 'not all';
    next.href = '/layer.css?t=' + Date.now();
    var begun = Date.now();
    var timer;
    var request = pending = { cancel: function () {
      clearTimeout(timer); next.remove();
      if (pending === request) pending = null;
    } };
    function failed(name, message) {
      if (pending !== request) return;
      request.cancel();
      if (value() !== raw) { refresh(value(), false); return; }
      if (local) appliedValue = publish(applied); // Only the owner may roll back its own failed request.
      report({
        name: name, message: message, waited: Date.now() - begun, at: new Date(), href: next.href,
        trigger: local ? "this tab's switch" : "another tab's change", previous: applied
      }, wanted);
    }
    next.addEventListener('load', function () {
      if (pending !== request) return;
      if (value() !== raw) { request.cancel(); refresh(value(), false); return; }
      clearTimeout(timer);
      pending = null;
      next.media = 'all';
      if (current) current.remove();
      next.id = 'layer-stylesheet';
      var fallback = document.getElementById('layer-fallback');
      if (fallback) fallback.remove();
      applied = wanted;
      appliedValue = raw;
      failure.hidden = true;
      retry = null;
    }, { once: true });
    next.addEventListener('error', function () {
      failed('StylesheetError', 'Stylesheet error event; HTTP status unavailable');
    }, { once: true });
    timer = setTimeout(function () { failed('Timeout', 'No answer after 10 s'); }, 10000);
    document.head.appendChild(next);
  }
  function write(setting) {
    var raw = publish(setting);
    if (value() !== raw) {
      report({ name: 'CookieError', message: 'Browser did not retain the view cookie', waited: 0, trigger: "this tab's switch", previous: applied }, setting);
      return;
    }
    refresh(raw, true);
  }
  function plainClick(event) {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
  }
  document.addEventListener('click', function (event) {
    var target = event.target instanceof Element ? event.target.closest('[data-layer-beginner]') : null;
    if (!target || !plainClick(event)) return;
    event.preventDefault();
    var setting = decode(value());
    setting.beginner = target.getAttribute('data-layer-beginner') === '1';
    write(setting);
  });
  window.addEventListener('storage', function (event) {
    if ((event.key === key || event.key === null) && value() !== appliedValue) refresh(value(), false);
  });
  failure.querySelector('[data-layer-retry]').addEventListener('click', function () {
    if (retry) write(retry);
  });
  // Nothing to undo: failed() already put the saved choice back, and the other failures never changed it.
  failure.querySelector('[data-layer-close]').addEventListener('click', function () {
    failure.hidden = true;
    retry = null;
  });
  failure.querySelector('[data-layer-reload]').addEventListener('click', function (event) {
    event.preventDefault(); location.reload();
  });
  failure.querySelector('[data-layer-copy]').addEventListener('click', function () {
    var status = failure.querySelector('[data-layer-copy-status]');
    var timer;
    var work = Promise.resolve().then(function () {
      if (!navigator.clipboard || !navigator.clipboard.writeText) throw new Error('Clipboard unavailable');
      return navigator.clipboard.writeText(text.textContent);
    });
    Promise.race([work, new Promise(function (_, reject) {
      timer = setTimeout(function () { reject(new Error('Clipboard timed out after 5 s')); }, 5000);
    })]).then(function () { status.hidden = true; }, function (error) {
      status.hidden = false;
      status.textContent = 'Select the details and copy them. ' + error.name + ': ' + error.message;
      var selection = window.getSelection();
      var range = document.createRange(); range.selectNodeContents(text);
      selection.removeAllRanges(); selection.addRange(range);
    }).finally(function () { clearTimeout(timer); });
  });
  initial.onFailure = function (error) {
    applied = decode('1.0.0');
    report(error, decode(value()));
  };
  if (initial.state === 'failed') initial.onFailure(initial.error);
})();
