(function () {
  'use strict';
  // /tools/preferences/: saves changes made on the page. preferences.php shows
  // the saved values (window.forumPreferences.render) before first paint; each
  // change here writes the same key the feature's own script reads, then shows
  // the new values. Identity keys, drafts, the outbox and message caches are
  // never touched.
  var prefs = window.forumPreferences;
  var page = document.querySelector('[data-preferences]');
  if (!prefs || !page) return;
  var keys = prefs.keys;
  var root = document.documentElement;

  function remove(key) {
    try { if (key) localStorage.removeItem(key); } catch (error) {}
  }

  var resets = {
    'reading-margins': function () {
      if (typeof window.forumResetReadingMargins === 'function') {
        window.forumResetReadingMargins();
      } else {
        remove(keys.margins);
        root.removeAttribute('data-reading-margins');
        root.style.removeProperty('--reading-left');
        root.style.removeProperty('--reading-right');
      }
    },
    'table-size': function () {
      keys.tableSizes.forEach(remove);
    },
    'gallery-size': function () {
      remove(keys.gallerySize);
      root.style.removeProperty('--gallery-zoom');
    },
    'page-themes': function () {
      prefs.pageExits().forEach(remove);
    },
    'welcome-note': function () {
      remove(keys.welcome);
    }
  };

  // Everything this page lists, plus each theme's colour choice; the usage log
  // keeps its entries (Clear on the Usage log page removes them). The page
  // reloads so every setting shows its default from first paint.
  function resetAll() {
    var themeKey = keys.themeKey;
    // Closed first: an open pane saves itself a moment after it changes, which could land after the removal.
    if (window.forumOpenBeside) window.forumOpenBeside.set(false);
    prefs.storedKeys().forEach(function (key) {
      if (!key || !themeKey) return;
      if (key === themeKey || key.indexOf(keys.pageExitPrefix) === 0
        || (key.indexOf(themeKey + '-') === 0 && key.slice(-keys.paletteSuffix.length) === keys.paletteSuffix)) {
        remove(key);
      }
    });
    [keys.density, keys.margins, keys.windowControls, keys.collapsedWindows, keys.openBeside, keys.openBesidePane,
      keys.openBesidePane ? keys.openBesidePane + '-scroll' : '', keys.openBesideStack, keys.weekStart, keys.messageTimes, keys.gallerySize, keys.welcome].forEach(remove);
    keys.tableSizes.forEach(remove);
    window.location.reload();
  }

  page.addEventListener('change', function (event) {
    var control = event.target;
    var name = control.getAttribute && control.getAttribute('data-preference');
    if (name === 'theme' && typeof window.forumSelectTheme === 'function') {
      window.forumSelectTheme(control.value);
    } else if (name === 'thread-view') {
      try { localStorage.setItem(keys.density, control.value); } catch (error) {}
      if (control.value === 'compact') root.setAttribute('data-thread-density', 'compact');
      else root.removeAttribute('data-thread-density');
    } else if (name === 'window-controls') {
      // Bubblegum's window controls (theme-bubblegum.js) read the same key and
      // attribute as layout.php's head script; restart applies the change now.
      try {
        if (control.value === 'off') localStorage.setItem(keys.windowControls, 'off');
        else localStorage.removeItem(keys.windowControls);
      } catch (error) {}
      if (control.value === 'off') root.removeAttribute('data-window-controls');
      else root.setAttribute('data-window-controls', 'on');
      if (window.forumWindowControls) window.forumWindowControls.restart();
    } else if (name === 'week-start') {
      // The calendar page reads this before paint (calendar.php). The day is kept even
      // when it is the site's own, so it holds if the site's default changes.
      try { localStorage.setItem(keys.weekStart, control.value); } catch (error) {}
    } else if (name === 'message-times') {
      // Message times (dm_timestamps): the same key and root attribute as layout.php's head
      // script and the clock button in a conversation. On tap is the absence of a saved value.
      try {
        if (control.value === 'tap') localStorage.removeItem(keys.messageTimes);
        else localStorage.setItem(keys.messageTimes, control.value);
      } catch (error) {}
      root.setAttribute('data-message-times', control.value);
    } else if (name === 'open-beside') {
      // open_beside.js owns the mode: the same key and attribute as the ruler's
      // Beside toggle, and turning it off closes the pane. Without that script
      // (a page inside the pane), only the saved choice changes.
      if (window.forumOpenBeside) {
        window.forumOpenBeside.set(control.value === 'on');
      } else {
        try {
          if (control.value === 'on') localStorage.setItem(keys.openBeside, 'on');
          else localStorage.removeItem(keys.openBeside);
        } catch (error) {}
      }
    }
  });

  // A theme chosen in the header's theme menu shows in the Theme row too.
  if (window.MutationObserver) {
    new MutationObserver(function () { prefs.render(); })
      .observe(root, { attributes: true, attributeFilter: ['data-resolved-theme'] });
  }

  page.addEventListener('click', function (event) {
    var button = event.target.closest && event.target.closest('[data-preference-reset]');
    if (!button) return;
    var name = button.getAttribute('data-preference-reset');
    if (name === 'all') {
      resetAll();
      return;
    }
    if (resets[name]) resets[name]();
    prefs.render();
  });

  // Message times can also change from the clock button in a conversation open in another tab.
  window.addEventListener('storage', function (event) {
    if (keys.messageTimes && (event.key === null || event.key === keys.messageTimes)) prefs.render();
  });
})();
