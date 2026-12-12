// Post location (docs/concepts/post_location.md): "Add location" in the composer's ··· menu asks
// this device where it is and writes a Post-Location line into the body, where the writer can
// see, edit or delete it before posting. Nothing else changes: the line is ordinary signed text.
(function () {
  'use strict';
  var LINE = /^Post-Location:.*$/m;

  function status(form, text, error) {
    var node = form.querySelector('.post-location-status');
    if (!node) return;
    node.hidden = text === '';
    node.textContent = text;
    node.dataset.error = String(Boolean(error));
  }

  function format(degrees) { return (Math.round(degrees * 100000) / 100000).toFixed(5); }

  function writeLine(body, line) {
    var text = body.value;
    body.value = LINE.test(text) ? text.replace(LINE, line) : (text.replace(/\s+$/, '') + (text.trim() === '' ? '' : '\n\n') + line);
    // Draft saving, the expanded-composer state and the tags line all listen for input.
    body.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function failure(error) {
    if (!window.isSecureContext) return 'Location needs a secure (https) page.';
    if (error && error.code === 1) return 'Location permission is off for this site. Allow it in your browser settings, then try again.';
    if (error && error.code === 3) return 'Finding your location took too long. Try again, ideally outdoors or with Wi-Fi on.';
    return 'Couldn’t find your location. Try again, or type a Post-Location line yourself.';
  }

  function bind(form) {
    var button = form.querySelector('.post-location-add');
    var body = form.querySelector('textarea[name="body"]');
    if (!button || !body || form.__postLocationBound) return;
    form.__postLocationBound = true;
    // Browsers keep navigator.geolocation on http pages but refuse it, so say so
    // up front, in the same (i) reason as Attach image and Attach audio.
    var reason = !window.isSecureContext ? 'Adding a location needs the https:// address of this site.'
      : !('geolocation' in navigator) ? 'This browser can’t share its location.' : '';
    var why = form.querySelector('.post-location-why');
    if (why) {
      why.hidden = reason === '';
      why.querySelector('[data-role="post-location-why"]').textContent = reason;
    }
    if (reason) return;
    button.disabled = false;
    button.addEventListener('click', function () {
      var menu = button.closest('details');
      if (menu) menu.open = false;
      button.disabled = true;
      status(form, 'Finding your location…', false);
      navigator.geolocation.getCurrentPosition(function (position) {
        button.disabled = false;
        writeLine(body, 'Post-Location: ' + format(position.coords.latitude) + ' ' + format(position.coords.longitude));
        status(form, 'Location added to the end of your post. Delete that line to remove it.', false);
      }, function (error) {
        button.disabled = false;
        status(form, failure(error), true);
      }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    });
    form.addEventListener('reset', function () { status(form, '', false); });
  }

  function bindAll() { document.querySelectorAll('form').forEach(function (form) { if (form.querySelector('.post-location-add')) bind(form); }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindAll); else bindAll();
  // Composers added later (inline replies) bind when first used.
  document.addEventListener('focusin', function (event) {
    var form = event.target && event.target.closest ? event.target.closest('form') : null;
    if (form && form.querySelector('.post-location-add')) bind(form);
  });
})();
