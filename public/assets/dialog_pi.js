// Per-dialog π (templates/partials/dialog_pi.php). CSS alone shows and hides a dialog's advanced
// parts, so the π works without scripts. This script adds what CSS can't:
// - every π starts off on each page load, including Back/Forward cache restores;
// - turning a π on opens its dialog's public-information disclosures (details[data-layer-expand]),
//   and turning it off closes the ones it opened unless the visitor toggled them meanwhile;
// - a `forum:pi-change` event on the dialog, for page scripts (the calendar's titles).
(function () {
  'use strict';
  var selector = 'details[data-layer-expand]';
  var opened = new WeakMap();

  function apply(box) {
    var scope = box.parentElement;
    if (!scope) return;
    var on = box.checked;
    if (on) scope.setAttribute('data-pi-open', '');
    else scope.removeAttribute('data-pi-open');
    Array.prototype.forEach.call(scope.querySelectorAll(selector), function (node) {
      if (on) {
        opened.set(node, { before: node.open, expected: true, manual: false });
        node.open = true;
      } else {
        var state = opened.get(node);
        if (state && !state.manual) node.open = state.before;
        opened.delete(node);
      }
    });
    scope.dispatchEvent(new CustomEvent('forum:pi-change', { bubbles: true, detail: { open: on } }));
  }

  document.addEventListener('change', function (event) {
    var box = event.target;
    if (box instanceof Element && box.matches('[data-dialog-pi]')) apply(box);
  });
  // A disclosure the visitor opens or closes by hand stays as they left it when the π goes off.
  document.addEventListener('toggle', function (event) {
    var state = opened.get(event.target);
    if (!state) return;
    if (event.target.open !== state.expected) state.manual = true;
    state.expected = event.target.open;
  }, true);

  function reset() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-dialog-pi]'), function (box) {
      if (box.checked) {
        box.checked = false;
        apply(box);
      }
    });
  }
  // pageshow runs on a normal load and when the page comes back from the Back/Forward cache.
  window.addEventListener('pageshow', reset);
  reset();
})();
