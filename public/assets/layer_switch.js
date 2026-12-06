// LayerSetting owns the two independent switches. The head bootstrap initializes public
// disclosures before paint. Cookie and localStorage share a timestamp; newest wins on arrival.
(function () {
  'use strict';
  var pi = document.querySelector('[data-layer-switch]');
  var key = pi && pi.getAttribute('data-layer-storage-key');
  if (!pi || !key) return;
  var layer = window.forumLayer;
  var initial = window.forumLayerLoad;
  var failure = document.querySelector('[data-layer-failure]');
  var text = failure.querySelector('[data-layer-error-text]');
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
    var raw = (setting.beginner ? '1' : '0') + '.' + (setting.advanced ? '1' : '0') + '.' + at;
    document.cookie = 'layer-hint=' + raw + '; Path=/; Max-Age=63072000; SameSite=Lax'
      + (location.protocol === 'https:' ? '; Secure' : '');
    try { localStorage.setItem(key, raw); } catch (error) { /* cookie remains usable */ }
    return raw;
  }
  function report(error, wanted) {
    retry = wanted;
    failure.hidden = false;
    failure.querySelector('details').open = false;
    var version = document.querySelector('meta[name="app-version"]');
    text.textContent = [
      'Step: layer stylesheet',
      'Error: ' + error.name + ': ' + error.message,
      'Waited: ' + error.waited + ' ms',
      'Requested view: beginner ' + (wanted.beginner ? 'on' : 'off') + ', advanced ' + (wanted.advanced ? 'on' : 'off'),
      'Online: ' + navigator.onLine,
      'Version: ' + (version ? version.content : 'unavailable'),
      'Authentication: not required for this public view preference',
      'Display: ' + (navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches ? 'installed app' : 'browser tab'),
      'Browser: ' + navigator.userAgent
    ].join('\n');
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
      report({ name: name, message: message, waited: Date.now() - begun }, wanted);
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
      layer.setAdvanced(wanted.advanced);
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
      report({ name: 'CookieError', message: 'Browser did not retain the view cookie', waited: 0 }, setting);
      return;
    }
    refresh(raw, true);
  }
  function plainClick(event) {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
  }
  pi.addEventListener('click', function (event) {
    if (!plainClick(event)) return;
    event.preventDefault();
    var setting = decode(value());
    setting.advanced = !setting.advanced;
    write(setting);
  });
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
    layer.setAdvanced(false);
    report(error, decode(value()));
  };
  if (initial.state === 'failed') initial.onFailure(initial.error);
})();
