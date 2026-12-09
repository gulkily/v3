<!doctype html>
<html lang="en" data-default-theme="<?= $e($defaultTheme) ?>" data-auto-light-theme="<?= $e($autoThemes['light']) ?>" data-auto-dark-theme="<?= $e($autoThemes['dark']) ?>"<?php if ($pageTheme !== null): ?> data-page-theme="<?= $e($pageTheme) ?>" data-page-path="<?= $e($pagePath) ?>"<?php endif; ?> data-theme-hint-cookie="<?= $e($themeHintCookieName) ?>" data-approved-members-only="<?= $approvedMembersOnlyEnabled ? '1' : '0' ?>" data-fast-navigation="<?= ($fastNavigationScriptPath ?? null) !== null ? '1' : '0' ?>" data-nav-cached-copy="<?= ($navCachedCopyEnabled ?? false) ? '1' : '0' ?>"<?php if ($owaInstantLaunchEnabled ?? false): ?> data-owa-instant-launch="1"<?php endif; ?><?php if (($navSlotCount ?? 0) > 0 && ($navSlotDefaults ?? []) !== []): ?> data-nav-slots="<?= $e(implode(' ', $navSlotDefaults)) ?>"<?php endif; ?><?php if ($usageReportsEnabled ?? false): ?><?php if (($usagePageKind ?? null) !== null): ?> data-usage-page="<?= $e($usagePageKind) ?>"<?php endif; ?> data-usage-words="<?= $e($usagePageWords) ?>"<?php endif; ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
  <title><?= $e($title) ?></title>
<?php if ($owaResumeEnabled ?? false): ?>
  <script>
    // Installed app (owa_resume): a fresh launch at / returns to the page left in the last 6 hours.
    (function () {
      var key = <?= json_encode($browserRuntime['resumeStorageKey'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
      var standalone = window.navigator.standalone === true
        || (typeof window.matchMedia === 'function' && window.matchMedia('(display-mode: standalone)').matches);
      if (!standalone) return;
      try {
        var launch = sessionStorage.getItem(key) === null;
        sessionStorage.setItem(key, '1');
        var saved = JSON.parse(localStorage.getItem(key) || 'null');
        var age = saved ? Date.now() - Number(saved.at) : NaN;
        if (launch && location.pathname === '/' && location.search === '' && location.hash === ''
          && saved && typeof saved.address === 'string' && /^\/(?!\/)/.test(saved.address) && saved.address !== '/'
          && age >= 0 && age < 6 * 3600 * 1000) {
          sessionStorage.setItem(key + '-scroll', String(Number(saved.y) || 0));
          location.replace(saved.address);
          return;
        }
        var scroll = sessionStorage.getItem(key + '-scroll');
        if (scroll !== null) {
          sessionStorage.removeItem(key + '-scroll');
          window.addEventListener('load', function () { window.scrollTo(0, Number(scroll) || 0); });
        }
      } catch (error) {
        return;
      }
      function remember() {
        try {
          localStorage.setItem(key, JSON.stringify({ address: location.pathname + location.search + location.hash, y: Math.round(window.scrollY), at: Date.now() }));
        } catch (error) {}
      }
      window.addEventListener('pagehide', remember);
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') remember();
      });
    })();
  </script>
<?php endif; ?>
<?php if ($owaInstantLaunchEnabled ?? false): ?>
  <script>
    // Installed app opens instantly (owa_instant_launch): pages may be kept copies, so in the
    // installed app they behave as navbar copies (notice instead of reload).
    (function () {
      if (window.navigator.standalone === true
        || (typeof window.matchMedia === 'function' && window.matchMedia('(display-mode: standalone)').matches)) {
        document.documentElement.setAttribute('data-nav-cached-copy', '1');
      }
    })();
  </script>
<?php endif; ?>
  <meta name="apple-mobile-web-app-title" content="<?= $e($appName) ?>">
  <link id="theme-stylesheet" rel="stylesheet" href="<?= $e($initialThemeStylesheetPath) ?>" fetchpriority="high">
<?php if (($layerStylesheetPath ?? null) !== null): ?>
  <script>
    // Capture initial CSS failure even before deferred scripts or the body exist.
    (function () {
      var load = window.forumLayerLoad = { state: 'pending', started: Date.now() };
      load.fail = function (name, message) {
        if (load.state !== 'pending') return;
        load.state = 'failed';
        var link = document.getElementById('layer-stylesheet');
        load.error = { name: name, message: message, waited: Date.now() - load.started, at: new Date(), href: link ? link.href : '', trigger: 'page load' };
        clearTimeout(load.timer);
        var fallback = document.createElement('style');
        fallback.id = 'layer-fallback';
        fallback.textContent = <?= json_encode(\ForumRewrite\View\LayerSetting::stylesheet(\ForumRewrite\View\LayerSetting::defaults()), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
        document.head.appendChild(fallback);
        if (link) link.remove();
        if (load.onFailure) load.onFailure(load.error);
      };
      load.start = function () {
        clearTimeout(load.timer); load.state = 'pending'; load.started = Date.now();
        load.timer = setTimeout(function () { load.fail('Timeout', 'No answer after 10 s'); }, 10000);
      };
      load.start();
      load.loaded = function () { if (load.state === 'pending') { load.state = 'loaded'; clearTimeout(load.timer); } };
    })();
  </script>
  <link id="layer-stylesheet" rel="stylesheet" href="<?= $e($layerStylesheetPath) ?>" fetchpriority="high" onload="window.forumLayerLoad.loaded()" onerror="window.forumLayerLoad.fail('StylesheetError', 'Stylesheet error event; HTTP status unavailable')">
  <script>
    // Layered interface: reconcile the cookie and localStorage copies before paint (see layer_switch.js).
    (function () {
      try {
        var key = <?= json_encode($layerStorageKey, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
        var pattern = /^([01]\.[01])\.(\d{1,15})$/;
        var cookieMatch = document.cookie.match(/(?:^|;\s*)layer-hint=([^;]*)/);
        var cookie = cookieMatch && cookieMatch[1].match(pattern);
        var stored = (localStorage.getItem(key) || '').match(pattern);
        if (stored && (!cookie || Number(stored[2]) > Number(cookie[2]))) {
          document.cookie = 'layer-hint=' + stored[0] + '; Path=/; Max-Age=63072000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
          if (!cookie || cookie[1] !== stored[1]) {
            var link = document.getElementById('layer-stylesheet');
            if (link) { window.forumLayerLoad.start(); link.href = link.href.split('?')[0] + '?t=' + Date.now(); }
          }
        } else if (cookie && (!stored || Number(cookie[2]) > Number(stored[2]))) {
          localStorage.setItem(key, cookie[0]);
        }
      } catch (error) { /* storage blocked: the cookie alone still works */ }
    })();
    // Observe while the parser builds the page, before any advanced details can paint closed.
    (function () {
      var match = document.cookie.match(/(?:^|;\s*)layer-hint=([01])\.([01])\.\d{1,15}(?:;|$)/);
      var layer = window.forumLayer = { advanced: window.forumLayerLoad.state !== 'failed' && !!(match && match[2] === '1') };
      var states = new WeakMap();
      var selector = 'details[data-layer-expand]';
      layer.initialize = function (root) {
        var nodes = [];
        if (root.nodeType !== 1) return;
        if (root.matches('[data-layer-calendar]')) {
          var titles = false;
          try { titles = localStorage.getItem('calendar-titles') === 'on'; } catch (error) {}
          root.classList.toggle('calendar--titles', layer.advanced || titles);
        }
        if (root.matches(selector)) nodes.push(root);
        Array.prototype.push.apply(nodes, root.querySelectorAll(selector));
        nodes.forEach(function (node) {
          if (states.has(node)) return;
          var before = node.open;
          if (layer.advanced) node.open = true;
          states.set(node, { before: before, expected: node.open, manual: false });
        });
      };
      layer.setAdvanced = function (on) {
        if (layer.advanced === on) return;
        layer.advanced = on;
        document.querySelectorAll(selector).forEach(function (node) {
          var state = states.get(node);
          if (!state) { layer.initialize(node); return; }
          if (on) {
            state.before = node.open;
            state.manual = false;
            node.open = true;
          } else if (!state.manual) {
            node.open = state.before;
          }
          state.expected = node.open;
        });
        document.dispatchEvent(new CustomEvent('forum:layer-change', { detail: { advanced: on } }));
      };
      // Record actual summary interactions even if native toggle events are coalesced.
      document.addEventListener('click', function (event) {
        var summary = event.target instanceof Element && event.target.closest('summary');
        var node = summary && summary.parentElement;
        if (event.defaultPrevented || !node || !node.matches(selector)) return;
        var state = states.get(node);
        if (state) state.manual = true;
      });
      document.addEventListener('toggle', function (event) {
        var state = states.get(event.target);
        if (!state) return;
        if (event.target.open !== state.expected) state.manual = true;
        state.expected = event.target.open;
      }, true);
      new MutationObserver(function (records) {
        records.forEach(function (record) {
          record.addedNodes.forEach(function (node) { layer.initialize(node); });
        });
      }).observe(document.documentElement, { childList: true, subtree: true });
    })();
  </script>
<?php endif; ?>
  <script>
    // Scripts run in this browser: UI that only works with them (the pledge form) shows before paint.
    document.documentElement.setAttribute('data-script', '');
    (function () {
      var allowed = <?= json_encode($explicitThemeNames, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
      var themeStylesheetPaths = <?= json_encode($themeStylesheetPaths, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?>;
      window.forumThemeScriptPaths = <?= json_encode($themeScriptPaths, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR) ?>;
      var themeHintCookieName = <?= json_encode($themeHintCookieName, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
      var themeLegacyAliases = <?= json_encode($themeLegacyAliases, JSON_HEX_TAG | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR) ?>;
      var browserRuntime = <?= json_encode($browserRuntime, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?>;
      var themePalettes = <?= json_encode(array_map(static fn (array $entry): array => array_keys($entry['palettes']), $themePalettes), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
      try {
        // Same rule as member_approval.js: approval remembered for this identity.
        var memberFingerprint = (localStorage.getItem('forum_pki_fingerprint') || '').trim().toLowerCase();
        if (/^[a-f0-9]{40}$/.test(memberFingerprint)
          && localStorage.getItem('forum_pki_public_key') && localStorage.getItem('forum_pki_private_key')
          && localStorage.getItem('forum_pki_approved_fingerprint') === memberFingerprint) {
          document.documentElement.setAttribute('data-member', 'approved');
        }
        // A saved key, approved or not (Unread's link).
        if (/^[a-f0-9]{40}$/.test(memberFingerprint)
          && localStorage.getItem('forum_pki_public_key') && localStorage.getItem('forum_pki_private_key')) {
          document.documentElement.setAttribute('data-viewer-key', '');
        }
      } catch (error) {}
      try {
        // First-visit intro (board.php): hidden before paint for any browser with a
        // saved identity (same keys as above) or that chose to hide it.
        if ((/^[a-f0-9]{40}$/.test((localStorage.getItem('forum_pki_fingerprint') || '').trim().toLowerCase())
            && localStorage.getItem('forum_pki_public_key') && localStorage.getItem('forum_pki_private_key'))
          || localStorage.getItem('forum_visitor_intro_hidden') === '1') {
          document.documentElement.setAttribute('data-visitor', 'known');
        }
      } catch (error) {}
      try {
        // Named browser: a saved key with a name other than guest, or a chosen name still pending
        // (same keys as Account's guest naming). Hides the composer's "Posting as guest" line.
        var namedFingerprint = (localStorage.getItem('forum_pki_fingerprint') || '').trim().toLowerCase();
        if (localStorage.getItem('forum_pki_public_key') && localStorage.getItem('forum_pki_private_key')
          && ((localStorage.getItem('forum_pki_username') || 'guest').trim().toLowerCase() !== 'guest'
            || localStorage.getItem('forum_pending_profile_name:openpgp:' + namedFingerprint))) {
          document.documentElement.setAttribute('data-viewer-named', '');
        }
      } catch (error) {}
<?php if ($navigationSlot === 'app' && ($deployPromptScriptPath ?? null) !== null): ?>
      try {
        // Header Deploy now (deploy_prompt.js): a browser that deployed before and whose
        // last check found the site behind shows it before paint, without asking again.
        if (localStorage.getItem('forum_deploy_prompt') === '1' && localStorage.getItem('forum_deploy_prompt_behind')) {
          document.documentElement.setAttribute('data-deploy-behind', '');
        }
      } catch (error) {}
<?php endif; ?>
      try {
        // Zoom table text size per kind (ZoomTable, table_zoom.js), restored before paint.
        var tableZoomKeys = <?= json_encode(\ForumRewrite\View\ZoomTable::KINDS, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
        Object.keys(tableZoomKeys).forEach(function (kind) {
          var saved = localStorage.getItem(tableZoomKeys[kind]);
          var zoom = parseFloat(saved);
          if (saved === 'page') {
            document.documentElement.setAttribute('data-table-size-' + kind, 'page');
          } else if (zoom >= 0.5 && zoom <= 8) {
            document.documentElement.style.setProperty('--table-zoom-' + kind, String(zoom));
          }
        });
      } catch (error) {}
      try {
        // Gallery tile size (Smaller / Larger on the Gallery), restored before paint; same range as its script.
        var galleryZoom = parseFloat(localStorage.getItem('gallery-zoom'));
        if (galleryZoom >= 0.5 && galleryZoom <= 2) {
          document.documentElement.style.setProperty('--gallery-zoom', String(galleryZoom));
          // Far zoomed out, tiles show images only; same threshold as the gallery script.
          if (galleryZoom < 0.7) {
            document.documentElement.setAttribute('data-gallery-compact', '');
          }
        }
      } catch (error) {}
<?php if ($navSlotCount > 0): ?>
      try {
        // Phone tabs, earned by use in nav_slots.js and read here before paint. The
        // server already set the starting tabs; a saved choice replaces them.
        var navSlotCount = <?= (int) $navSlotCount ?>;
        var navSlotSections = <?= json_encode($navSlotSections, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
        var navSlotDefaults = <?= json_encode($navSlotDefaults ?? [], JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
        window.__forumNavSlots = { count: navSlotCount, sections: navSlotSections, defaults: navSlotDefaults };
        var navSlotState = JSON.parse(localStorage.getItem('forum_nav_slots') || 'null');
        if (navSlotState && typeof navSlotState === 'object') {
          var navSlots = Array.isArray(navSlotState.slots) ? navSlotState.slots : [];
          // Saved while Board and Calendar were fixed: they come first.
          if (navSlotState.v !== 2) navSlots = navSlotDefaults.concat(navSlots);
          var navMember = document.documentElement.getAttribute('data-member') === 'approved';
          var navKey = document.documentElement.hasAttribute('data-viewer-key');
          navSlots = navSlots.filter(function (section, index, all) {
            return all.indexOf(section) === index && navSlotSections.indexOf(section) !== -1
              && (section === 'messages' ? navMember : section !== 'inbox' || navKey);
          }).slice(0, navSlotCount);
          if (navSlots.length) document.documentElement.setAttribute('data-nav-slots', navSlots.join(' '));
          else document.documentElement.removeAttribute('data-nav-slots');
        }
      } catch (error) {}
<?php endif; ?>
      // Each palette theme's saved colour, or its first palette.
      Object.keys(themePalettes).forEach(function (paletteTheme) {
        var choices = themePalettes[paletteTheme];
        var palette = choices[0];
        try {
          var savedPalette = localStorage.getItem(browserRuntime.themeStorageKey + '-' + paletteTheme + '-palette');
          if (choices.indexOf(savedPalette) !== -1) palette = savedPalette;
        } catch (error) {}
        document.documentElement.setAttribute('data-' + paletteTheme + '-palette', palette);
      });
      var theme = null;
      window.forumBrowserRuntime = browserRuntime;

      function cookieValue(name) {
        var prefix = name + '=';
        var entries = document.cookie ? document.cookie.split(';') : [];
        for (var index = 0; index < entries.length; index++) {
          var entry = entries[index].trim();
          if (entry.indexOf(prefix) === 0) {
            return decodeURIComponent(entry.slice(prefix.length));
          }
        }
        return null;
      }

      function updateThemeHint(resolvedTheme) {
        if (cookieValue(themeHintCookieName) === resolvedTheme) {
          return;
        }
        document.cookie = themeHintCookieName + '=' + encodeURIComponent(resolvedTheme)
          + '; Path=/; Max-Age=31536000; SameSite=Lax'
          + (location.protocol === 'https:' ? '; Secure' : '');
      }

      try {
        theme = localStorage.getItem(browserRuntime.themeStorageKey);
<?php if ($browserRuntime['namespace'] === 'zenmemes'): ?>
        // ZenMemes' theme key from before namespaced keys.
        if (theme === null && browserRuntime.themeStorageKey !== 'zenmemes-theme') {
          theme = localStorage.getItem('zenmemes-theme');
          if (theme !== null) {
            localStorage.setItem(browserRuntime.themeStorageKey, theme);
          }
        }
<?php endif; ?>
      } catch (error) {
      }

      if (theme !== null && Object.prototype.hasOwnProperty.call(themeLegacyAliases, theme)) {
        theme = themeLegacyAliases[theme];
        try {
          localStorage.setItem(browserRuntime.themeStorageKey, theme);
        } catch (error) {
        }
      }
      window.forumThemeLegacyAliases = themeLegacyAliases;

      if (allowed.indexOf(theme) === -1) {
        theme = document.documentElement.getAttribute('data-default-theme');
      }

      // A page theme shows on its own page unless this browser left it there.
      var pageTheme = document.documentElement.getAttribute('data-page-theme');
      if (pageTheme && allowed.indexOf(pageTheme) !== -1) {
        var pageThemeExited = false;
        try {
          pageThemeExited = localStorage.getItem(browserRuntime.themeStorageKey + '-page-exit:'
            + document.documentElement.getAttribute('data-page-path')) === '1';
        } catch (error) {
        }
        if (!pageThemeExited) theme = pageTheme;
      }

      if (allowed.indexOf(theme) !== -1) {
        document.documentElement.setAttribute('data-theme', theme);
      }

      var resolvedTheme = allowed.indexOf(theme) !== -1
        ? theme
        : document.documentElement.getAttribute(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
          ? 'data-auto-dark-theme' : 'data-auto-light-theme');
      var themeStylesheet = document.getElementById('theme-stylesheet');
      if (themeStylesheet && themeStylesheetPaths[resolvedTheme]) {
        themeStylesheet.setAttribute('href', themeStylesheetPaths[resolvedTheme]);
        themeStylesheet.setAttribute('data-theme-name', resolvedTheme);
      }
      document.documentElement.setAttribute('data-resolved-theme', resolvedTheme);
      // Auto showing a site's own pair (Gloss / Gloss Dark) needs that theme's attribute.
      if (resolvedTheme !== theme && resolvedTheme !== 'light' && resolvedTheme !== 'dark') {
        document.documentElement.setAttribute('data-theme', resolvedTheme);
      }
      window.forumThemeStylesheetPaths = themeStylesheetPaths;
      window.forumUpdateThemeHint = updateThemeHint;
      updateThemeHint(resolvedTheme);

<?php if ($showThreadDensityToggle): ?>
      try {
        var densityStorageKey = browserRuntime.threadDensityStorageKey;
        var densityParam = new URLSearchParams(location.search).get('density');
        var density;
        if (densityParam === 'compact' || densityParam === 'comfortable') {
          density = densityParam;
          localStorage.setItem(densityStorageKey, density);
        } else {
          density = localStorage.getItem(densityStorageKey);
        }
        if (density === 'compact') {
          document.documentElement.setAttribute('data-thread-density', 'compact');
        }
      } catch (error) {
      }
<?php endif; ?>
<?php if ($showReadingMargins ?? false): ?>
      try {
        // Reading margins (reading_margins.js): the chosen column's edges, restored before paint.
        var readingMargins = (localStorage.getItem(browserRuntime.readingMarginsStorageKey) || '').split(' ');
        // Stops are numbered as in partials/reading_margins.php (-8 to 13; 0 and
        // 5 are the normal column, which is never stored). The pair is stored in
        // click order (older first); the column runs from the smaller to the larger.
        var readingMarginStop = function (value) { return /^-?\d+$/.test(value) && value >= -8 && value <= 13; };
        if (readingMargins.length === 2 && readingMargins[0] !== readingMargins[1]
          && readingMarginStop(readingMargins[0]) && readingMarginStop(readingMargins[1])
          && [readingMargins[0], readingMargins[1]].sort().join(' ') !== '0 5') {
          document.documentElement.setAttribute('data-reading-margins', readingMargins.join(' '));
          document.documentElement.style.setProperty('--reading-left', Math.min(readingMargins[0], readingMargins[1]));
          document.documentElement.style.setProperty('--reading-right', Math.max(readingMargins[0], readingMargins[1]));
        }
      } catch (error) {
      }
<?php endif; ?>
<?php if ($openBesideEnabled ?? false): ?>
      try {
        // Open beside (open_beside.js): a page shown in the pane's frame has no
        // site header, ruler, status bar or offline mode bar, from the first frame. Only the
        // pane's own frame name counts, so other frames (the tour) keep theirs.
        // The mode itself is restored before paint too, so the ruler's Beside
        // toggle is drawn pressed from the first frame.
        if (localStorage.getItem(browserRuntime.openBesideStorageKey) === 'on') {
          document.documentElement.setAttribute('data-open-beside', 'on');
        }
        if (window.name === 'forum-open-beside' && window.parent !== window && window.parent.location.origin === location.origin) {
          document.documentElement.setAttribute('data-open-beside-framed', '');
          var framedStyle = document.createElement('style');
          framedStyle.textContent = ':root[data-open-beside-framed] .site-header,:root[data-open-beside-framed] .shell-sky,'
            + ':root[data-open-beside-framed] .reading-margins,:root[data-open-beside-framed] .site-status-bar,'
            + ':root[data-open-beside-framed] .app-version-banner,:root[data-open-beside-framed] .offline-mode-bar{display:none!important}';
          document.head.appendChild(framedStyle);
        }
      } catch (error) {
      }
<?php endif; ?>
<?php if ($draggableWindowsEnabled ?? false): ?>
      try {
        // Window controls (theme-bubblegum.js) are on unless this browser turned them off in Preferences.
        if (localStorage.getItem(browserRuntime.windowControlsStorageKey) !== 'off') {
          document.documentElement.setAttribute('data-window-controls', 'on');
          // Posts collapsed in this browser show collapsed from the first frame. The rules
          // match theme-bubblegum.css's [data-window-collapsed]; the script removes this
          // style once it has marked the posts itself.
          var collapsedPosts = (localStorage.getItem(browserRuntime.collapsedWindowsStorageKey) || '').split(' ')
            .filter(function (id) { return /^[A-Za-z0-9_.:-]+$/.test(id); });
          if (collapsedPosts.length > 0) {
            var collapsedCards = collapsedPosts.map(function (id) {
              return ':root[data-theme="bubblegum"][data-window-controls] .card[data-post-id="' + id + '"]';
            });
            var collapsedStyle = document.createElement('style');
            collapsedStyle.id = 'window-controls-collapsed';
            collapsedStyle.textContent = collapsedCards.join(',') + '{padding-top:1.5rem;padding-bottom:0;min-height:0}'
              + collapsedCards.map(function (card) { return card + '>:not([data-window-titlebar]):not([data-visitor-intro-hide])'; }).join(',') + '{display:none!important}';
            document.head.appendChild(collapsedStyle);
          }
        }
      } catch (error) {
      }
<?php endif; ?>
    })();
  </script>
<?php if ($appVersionNotificationEnabled): ?>
  <meta name="app-version" content="<?= $e($appVersion) ?>">
<?php if (($navCachedCopyScriptPath ?? null) !== null): ?>
  <meta name="page-version" content="<?= $e($pageVersion) ?>">
<?php endif; ?>
  <meta name="app-version-endpoint" content="<?= $e($versionEndpoint) ?>">
<?php if ($versionStorageKey !== 'forum_pending_app_version'): ?>
  <meta name="app-version-storage-key" content="<?= $e($versionStorageKey) ?>">
<?php endif; ?>
<?php endif; ?>
  <link rel="icon" href="<?= $e($faviconPath) ?>" sizes="32x32">
<?php if (($touchIconPath ?? null) !== null): ?>
  <link rel="apple-touch-icon" href="<?= $e($touchIconPath) ?>">
<?php endif; ?>
<?php /* Private sites too: without it an installed iPhone app covers only the folder it was
   added from and opens every other link in an in-app browser. It holds no member content. */ ?>
  <link rel="manifest" href="<?= $e($manifestPath) ?>">
<?php foreach (($launchImages ?? []) as $launchImage): ?>
  <link rel="apple-touch-startup-image" media="<?= $e($launchImage['media']) ?>" href="<?= $e($launchImage['href']) ?>">
<?php endforeach; ?>
  <link rel="alternate" type="text/plain" href="/llms.txt" title="Agent guide">
  <script>
    window.__forumAssetPaths = <?= json_encode($browserRuntimeAssetPaths, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?>;
    window.forumBrowserIdentityOptions = {
      automaticGuestKeypairEnabled: <?= $automaticGuestKeypairEnabled ? 'true' : 'false' ?>,
      usernameChangesEnabled: <?= ($usernameChangesEnabled ?? false) ? 'true' : 'false' ?>
    };
  </script>
  <style data-role="critical-css"><?= $criticalCss ?></style>
  <link rel="preload" href="<?= $e($siteCssPath) ?>" as="style" fetchpriority="high">
  <link rel="stylesheet" href="<?= $e($siteCssPath) ?>" media="print" onload="this.media='all'">
  <noscript><link rel="stylesheet" href="<?= $e($siteCssPath) ?>"></noscript>
  <link rel="stylesheet" href="<?= $e($navIconsCssPath) ?>">
<?php foreach ($pageStylesheetPaths as $pageStylesheetPath): ?>
  <link rel="stylesheet" href="<?= $e($pageStylesheetPath) ?>">
<?php endforeach; ?>
  <script src="<?= $e($themeToggleScriptPath) ?>" defer></script>
<?php if (($layerSwitchScriptPath ?? null) !== null): ?>
  <script src="<?= $e($layerSwitchScriptPath) ?>" defer></script>
<?php endif; ?>
  <script src="<?= $e($memberApprovalScriptPath) ?>" defer></script>
<?php if ($pendingUserSummaryScriptPath !== null): ?>
  <script src="<?= $e($pendingUserSummaryScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($showThreadDensityToggle): ?>
  <script src="<?= $e($threadDensityToggleScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($showReadingMargins ?? false): ?>
  <script src="<?= $e($readingMarginsScriptPath) ?>" defer></script>
<?php endif; ?>
<?php /* Visit history before open beside, which tells it what each pane load is. */ ?>
<?php if (($visitHistoryScriptPath ?? null) !== null): ?>
  <script src="<?= $e($visitHistoryScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($openBesideEnabled ?? false): ?>
  <link rel="stylesheet" href="<?= $e($openBesideCssPath) ?>">
  <script src="<?= $e($openBesideScriptPath) ?>" defer></script>
<?php endif; ?>
<?php foreach ($scriptPaths as $scriptPath): ?>
  <script src="<?= $e($scriptPath) ?>" defer></script>
<?php endforeach; ?>
  <script src="<?= $e($composeDraftClearScriptPath) ?>" defer></script>
  <script src="<?= $e($replyViewportScriptPath) ?>" defer></script>
  <script src="<?= $e($composeDisclosureScriptPath) ?>" defer></script>
<?php if (($eventWhenScriptPath ?? null) !== null): ?>
  <script src="<?= $e($eventWhenScriptPath) ?>" defer></script>
<?php endif; ?>
  <script src="<?= $e($markdownDetectScriptPath) ?>" defer></script>
<?php if (($hashtagTagsScriptPath ?? null) !== null): ?>
  <script src="<?= $e($hashtagTagsScriptPath) ?>" defer></script>
<?php endif; ?>
  <script src="<?= $e($tableZoomScriptPath) ?>" defer></script>
  <script src="<?= $e($inviteNavigationScriptPath) ?>" defer></script>
<?php if (($inboxUnreadScriptPath ?? null) !== null): ?>
  <script src="<?= $e($inboxUnreadScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($navigationSlot === 'app' && ($operatorStatusScriptPath ?? null) !== null): ?>
  <script src="<?= $e($operatorStatusScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($navigationSlot === 'app' && ($deployPromptScriptPath ?? null) !== null): ?>
  <script src="<?= $e($deployPromptScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if (($keyBootstrapScriptPath ?? null) !== null): ?>
  <script src="<?= $e($keyBootstrapScriptPath) ?>" data-identity-scripts="<?= $e(implode(' ', $keyBootstrapIdentityScriptPaths ?? [])) ?>" defer></script>
<?php endif; ?>
<?php if (($deployCelebrateScriptPath ?? null) !== null): ?>
  <script src="<?= $e($deployCelebrateScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($navigationSlot === 'app'): ?>
  <script src="<?= $e($accountMenuScriptPath) ?>" defer></script>
  <script src="<?= $e($tabBarScrollScriptPath) ?>" defer></script>
  <script src="<?= $e($navSlotsScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($usageReportsEnabled ?? false): ?>
  <script src="<?= $e($usageLogScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if (($fastNavigationScriptPath ?? null) !== null): ?>
  <script src="<?= $e($fastNavigationScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if (($navCachedCopyScriptPath ?? null) !== null): ?>
  <script src="<?= $e($navCachedCopyScriptPath) ?>" defer></script>
<?php endif; ?>
<?php if ($appVersionNotificationEnabled): ?>
  <script src="<?= $e($versionCheckScriptPath) ?>" defer></script>
<?php endif; ?>
<?php /* After the version checker, which reads its __v reload token first. */ ?>
  <script src="<?= $e($urlHintsScriptPath) ?>" defer></script>
<?php /* Private sites too: notifications and members' offline reading need the worker. */ ?>
  <script src="<?= $e($pwaRegistrationScriptPath) ?>" defer></script>
</head>
<body data-backup-state="<?= ($textBackupEnabled ?? true) ? '1' : '0' ?><?= ($imageBackupEnabled ?? true) ? '1' : '0' ?>" data-image-content-state="<?= ($imageContentEnabled ?? false) ? '1' : '0' ?>" data-audio-content-state="<?= ($audioContentEnabled ?? false) ? '1' : '0' ?>"<?= $publicAuthenticationResume ? ' data-private-site-auth-state data-public-auth-resume="true" data-authenticated-identity-id=""' : '' ?>>
<?php if ($appVersionNotificationEnabled): ?>
  <div class="app-version-banner<?= \ForumRewrite\View\LayerSetting::cls('advanced') ?>" data-role="app-version-banner" hidden>
    <div class="app-version-banner__inner">
      <span class="app-version-banner__text">A new version is available.</span>
      <button type="button" class="app-version-banner__reload" data-action="reload-for-new-version">Reload</button>
    </div>
  </div>
<?php endif; ?>
  <!-- route-source: <?= $e($routeSource) ?> -->
  <div class="shell"<?= $navigationSlot === 'app' ? ' data-shell="app"' : '' ?><?= ($tabBarHidden ?? false) ? ' data-tabbar-page="none"' : '' ?>>
<?php if ($navigationSlot === 'app'): ?>
    <div class="shell-sky" aria-hidden="true"></div>
<?= $indent($partial('partials/app_header.php'), 2) ?>
<?php else: ?>
    <header class="site-header">
      <p class="eyebrow"><?= $e($siteName) ?></p>
      <div class="site-header-actions">
<?= $indent($partial('partials/nav.php'), 4) ?>
<?php if ($showThreadDensityToggle): ?>
<?= $indent($partial('partials/thread_density_toggle.php'), 4) ?>
<?php endif; ?>
<?php if ($themeMenuEnabled ?? true): ?>
<?= $indent($partial('partials/theme_menu.php'), 4) ?>
<?php endif; ?>
      </div>
    </header>
<?php endif; ?>
<?php if ($showReadingMargins ?? false): ?>
<?= $indent($partial('partials/reading_margins.php'), 2) ?>
<?php endif; ?>
    <main class="main">
<?= $indent($content, 3) ?>
    </main>
<?php if (($layerSwitchHref ?? null) !== null): ?>
    <aside class="card layer-failure" data-layer-failure data-app-version="<?= $e($appVersion) ?>" hidden role="alert">
      <p>Couldn't change the view. Retry or reload the page.</p>
      <button type="button" data-layer-retry>Retry</button>
      <a href="<?= $e($layerReloadHref) ?>" data-layer-reload>Reload</a>
      <details><summary>Details</summary>
        <pre data-layer-error-text></pre>
        <button type="button" data-layer-copy>Copy</button>
        <p data-layer-copy-status hidden></p>
      </details>
    </aside>
<?php endif; ?>
<?php if (($footerLinks ?? []) !== []): ?>
    <footer class="site-footer">
<?php foreach ($footerLinks as $footerLink): ?>
      <a class="nav-link<?= $footerLink['section'] === $activeSection ? ' is-active' : '' ?>" href="<?= $e($footerLink['href']) ?>"<?= $footerLink['section'] === $activeSection ? ' aria-current="page"' : '' ?>><?= $e($footerLink['label']) ?></a>
<?php endforeach; ?>
    </footer>
<?php endif; ?>
<?php if (($layerSwitchHref ?? null) !== null): ?>
    <a class="layer-pi" href="<?= $e($layerSwitchHref) ?>" aria-label="Switch advanced view" data-layer-switch data-layer-storage-key="<?= $e($layerStorageKey) ?>">π</a>
<?php endif; ?>
    <footer class="site-status-bar" aria-hidden="true">
      <span class="site-status-bar__panel">Page 1</span>
      <span class="site-status-bar__panel">Sec 1</span>
      <span class="site-status-bar__panel">1/1</span>
      <span class="site-status-bar__panel site-status-bar__panel--wide">At 1&quot;&nbsp;&nbsp;Ln 1&nbsp;&nbsp;Col 1</span>
      <span class="site-status-bar__panel site-status-bar__panel--dim">REC</span>
      <span class="site-status-bar__panel site-status-bar__panel--dim">TRK</span>
      <span class="site-status-bar__panel site-status-bar__panel--dim">EXT</span>
      <span class="site-status-bar__panel site-status-bar__panel--dim">OVR</span>
    </footer>
  </div>
</body>
</html>
