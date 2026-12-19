(function () {
  function bindInlineComposer(composer, stateKey) {
    const form = composer.querySelector('[data-compose-form]');
    const body = form && form.querySelector('textarea[name="body"]');
    if (!body) return;
    let engaged = false;

    function sync() {
      const editing = composer.contains(document.activeElement);
      if (editing) engaged = true;
      // An open "Choose a name" field (compose_choose_name.js) keeps it open too: on iOS a tap on its
      // Save takes focus away, and collapsing then would move Save before the tap lands.
      const attached = form.__imagePickerOpen || window.ForumImageUpload?.has(form) || window.ForumAudioUpload?.has(form)
        || form.querySelector('[data-compose-choose-name]');
      const warning = composer.querySelector('[data-kind="error"], [data-role="compose-field-normalization-status"]:not([hidden])');
      composer.dataset[stateKey] = editing || ((stateKey !== 'inlineThreadExpanded' || engaged) && body.value.trim() !== "") || attached || warning ? '1' : '0';
    }

    // The browser focuses the actual editor directly. Never transfer focus or
    // scroll the container while the software keyboard is opening.
    if (composer.hasAttribute('data-inline-reply-compose')) {
      document.querySelectorAll('[data-inline-reply-link]').forEach(function (link) {
        link.addEventListener('click', function (event) {
          if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
              event.shiftKey || event.altKey || link.hasAttribute('download') ||
              (link.target && link.target !== '_self')) return;
          event.preventDefault();
          // A Reply link explicitly navigates to this editor; let native focus
          // reveal it once rather than adding another scrolling animation.
          body.dispatchEvent(new Event('compose-editing-intent', {bubbles: true}));
          body.focus();
        });
      });
    }
    // Focus leaves the editor when a pointer is pressed elsewhere. Collapsing then would
    // move the page under the held pointer, so the release lands on something else and
    // the click is lost. Wait for the click, then collapse without moving what was clicked.
    let pressed = null;
    let collapseAfterPress = false;
    let spacer = null;
    function dropSpacer() {
      if (spacer) { spacer.remove(); spacer = null; }
    }
    function settle() {
      const anchor = pressed && pressed.isConnected ? pressed : null;
      pressed = null;
      if (!collapseAfterPress) return;
      collapseAfterPress = false;
      const before = anchor ? anchor.getBoundingClientRect().top : 0;
      const height = composer.getBoundingClientRect().height;
      const root = document.documentElement;
      const nearBottom = window.scrollY + window.innerHeight >= root.scrollHeight - height;
      sync();
      const lost = height - composer.getBoundingClientRect().height;
      if (lost < 1) return;
      // At the end of the page the shorter document would pull the scroll position up;
      // hold its height until the space scrolls out of view or the editor is used again.
      if (nearBottom) {
        dropSpacer();
        spacer = document.createElement('div');
        spacer.setAttribute('aria-hidden', 'true');
        spacer.style.height = lost + 'px';
        // After the composer's card, not inside it, so the space reads as page background.
        (composer.closest('[data-compose-root]') || composer).after(spacer);
      }
      if (anchor) {
        const moved = anchor.getBoundingClientRect().top - before;
        if (Math.abs(moved) >= 1) window.scrollBy(0, moved);
      }
    }
    document.addEventListener('pointerdown', function (event) {
      pressed = composer.contains(event.target) ? null : event.target;
    }, true);
    function release() {
      if (pressed) window.setTimeout(settle, 0);
    }
    window.addEventListener('pointerup', release, true);
    window.addEventListener('pointercancel', release, true);
    window.addEventListener('blur', release);
    window.addEventListener('scroll', function () {
      if (spacer && spacer.getBoundingClientRect().top >= window.innerHeight) dropSpacer();
    }, {passive: true});
    composer.addEventListener('focusin', function () {
      collapseAfterPress = false;
      dropSpacer();
      sync();
    });
    composer.addEventListener('focusout', function () {
      window.setTimeout(function () {
        if (pressed) collapseAfterPress = true;
        else sync();
      }, 0);
    });
    composer.addEventListener('input', sync);
    composer.addEventListener('change', sync);
    new MutationObserver(sync).observe(composer, {subtree: true, attributes: true, attributeFilter: ['hidden', 'data-kind']});
    window.addEventListener('pageshow', sync);
    sync();
  }

  function bindAll(scope) {
    scope.querySelectorAll("[data-inline-thread-compose]").forEach(function (node) { bindInlineComposer(node, "inlineThreadExpanded"); });
    scope.querySelectorAll("[data-inline-reply-compose]").forEach(function (node) { bindInlineComposer(node, "inlineReplyExpanded"); });
  }

  // The offline reader adds its composers after drawing the page.
  window.ForumInlineComposer = { bind: bindAll };
  document.addEventListener("DOMContentLoaded", function () { bindAll(document); });
})();
