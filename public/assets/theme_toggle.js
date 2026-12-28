(function () {
  var runtime = window.forumBrowserRuntime || null;
  var storageKey = runtime && runtime.themeStorageKey;
  if (!storageKey) return;

  // Theme scripts: a theme with a script (ThemeRegistry 'script') ships
  // /assets/theme-<name>.js, which calls forumThemeScripts.register(name,
  // { start: fn, stop: fn }). Only the active theme's script is started; stop
  // must remove everything start added, including timers.
  var themeScripts = (function () {
    var paths = window.forumThemeScriptPaths || {};
    var hooks = {};
    var requested = {};
    var active = null;
    var wanted = null;

    function run(name, phase) {
      try {
        if (hooks[name] && typeof hooks[name][phase] === "function") hooks[name][phase]();
      } catch (error) {
        if (window.console) window.console.error(error);
      }
    }

    function startWanted() {
      if (!wanted || active === wanted || !hooks[wanted]) return;
      if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", startWanted, { once: true });
        return;
      }
      active = wanted;
      run(active, "start");
    }

    return {
      register: function (name, themeHooks) {
        hooks[name] = themeHooks || {};
        startWanted();
      },
      activate: function (name) {
        wanted = Object.prototype.hasOwnProperty.call(paths, name) ? name : null;
        if (active && active !== wanted) {
          var previous = active;
          active = null;
          run(previous, "stop");
        }
        if (!wanted) return;
        if (!hooks[wanted] && !requested[wanted]) {
          requested[wanted] = true;
          var script = document.createElement("script");
          script.src = paths[wanted];
          script.async = true;
          script.addEventListener("error", function () { delete requested[script.getAttribute("data-theme-name")]; });
          script.setAttribute("data-theme-name", wanted);
          document.head.appendChild(script);
        }
        startWanted();
      },
      active: function () { return active; }
    };
  })();
  window.forumThemeScripts = themeScripts;
  themeScripts.activate(document.documentElement.getAttribute("data-resolved-theme"));

  // The theme Auto/System shows for the device's light or dark setting
  // (the site profile's autoThemes; Light and Dark by default).
  function systemTheme() {
    var dark = window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches;
    return document.documentElement.getAttribute(dark ? "data-auto-dark-theme" : "data-auto-light-theme")
      || (dark ? "dark" : "light");
  }

  document.addEventListener("DOMContentLoaded", function () {
    var menu = document.querySelector("[data-role='theme-menu']");
    var cycleButton = menu ? menu.querySelector("[data-action='theme-cycle']") : null;
    var button = menu ? menu.querySelector("[data-action='theme-toggle']") : null;
    var popover = menu ? menu.querySelector("#theme-menu-popover") : null;
    var options = popover
      ? Array.prototype.slice.call(popover.querySelectorAll("[data-theme-option]"))
      : [];
    // The cycle follows the theme list; in columns the menu's order follows
    // the grid, so data-theme-order carries the list position.
    var themes = options.map(function (option, index) {
      var order = option.getAttribute("data-theme-order");
      return { name: option.getAttribute("data-theme-option"), order: order === null ? index : Number(order) };
    }).sort(function (a, b) {
      return a.order - b.order;
    }).map(function (entry) {
      return entry.name;
    });
    // Without the header menu (a site setting or the Theme menu flag), Preferences,
    // /themes and a theme's Exit still change the theme, from the page's own list.
    var hasMenu = Boolean(menu && cycleButton && button && popover && options.length);
    if (!hasMenu) themes = ["auto"].concat(window.forumThemeNames || []);
    // Themes the cycle button passes over; they stay in the menu.
    var cycleSkips = options.filter(function (option) {
      return option.getAttribute("data-theme-cycle") === "skip";
    }).map(function (option) {
      return option.getAttribute("data-theme-option");
    });
    var labels = {};
    options.forEach(function (option) {
      var labelElement = option.querySelector(".theme-menu__label");
      labels[option.getAttribute("data-theme-option")] = labelElement
        ? labelElement.textContent
        : option.getAttribute("data-theme-option");
    });
    var mediaQuery = window.matchMedia
      ? window.matchMedia("(prefers-color-scheme: dark)")
      : null;
    var themeStylesheet = document.getElementById("theme-stylesheet");
    var themeStylesheetPaths = window.forumThemeStylesheetPaths || {};
    var themeLoadStates = {};
    var pendingSelection = null;

    function isExplicitTheme(theme) {
      return theme !== "auto" && themes.indexOf(theme) !== -1;
    }

    function defaultTheme() {
      var attr = document.documentElement.getAttribute("data-default-theme");
      return attr && themes.indexOf(attr) !== -1 ? attr : "auto";
    }

    // Page theme: the theme a page shows by default (site profile), until this
    // browser leaves it on that page with Exit or a menu choice.
    var pageTheme = document.documentElement.getAttribute("data-page-theme");
    var pageExitKey = storageKey + "-page-exit:" + document.documentElement.getAttribute("data-page-path");
    var pageThemeActive = false;
    if (pageTheme && themes.indexOf(pageTheme) !== -1) {
      try {
        pageThemeActive = localStorage.getItem(pageExitKey) !== "1";
      } catch (error) {
        pageThemeActive = true;
      }
    }

    function leavePageTheme() {
      pageThemeActive = false;
      try {
        localStorage.setItem(pageExitKey, "1");
      } catch (error) {
      }
    }

    function readSavedTheme() {
      try {
        var storedTheme = localStorage.getItem(storageKey);
        var aliases = window.forumThemeLegacyAliases || {};
        if (Object.prototype.hasOwnProperty.call(aliases, storedTheme)) storedTheme = aliases[storedTheme];
        return themes.indexOf(storedTheme) === -1 ? defaultTheme() : storedTheme;
      } catch (error) {
        return defaultTheme();
      }
    }

    function readStoredTheme() {
      return pageThemeActive ? pageTheme : readSavedTheme();
    }

    function applyTheme(theme) {
      if (isExplicitTheme(theme)) {
        document.documentElement.setAttribute("data-theme", theme);
        return;
      }

      // Auto showing a site's own pair (Gloss / Gloss Dark) needs that
      // theme's attribute; plain Light and Dark follow the device in CSS.
      var shown = systemTheme();
      if (shown !== "light" && shown !== "dark") {
        document.documentElement.setAttribute("data-theme", shown);
        return;
      }

      document.documentElement.removeAttribute("data-theme");
    }

    function resolvedTheme(theme) {
      return isExplicitTheme(theme) ? theme : systemTheme();
    }

    function syncResolvedTheme(theme) {
      var resolved = resolvedTheme(theme);
      var stylesheetPath = themeStylesheetPaths[resolved];

      if (themeStylesheet && themeStylesheet.getAttribute("href") === stylesheetPath) {
        themeStylesheet.setAttribute("data-theme-name", resolved);
      }

      document.documentElement.setAttribute("data-resolved-theme", resolved);
      themeScripts.activate(resolved);
      if (typeof window.forumUpdateThemeHint === "function") {
        window.forumUpdateThemeHint(resolved);
      }
    }

    function hasThemeStyles(link) {
      try {
        // A failed initial request can leave a non-null, unreadable sheet.
        return Boolean(link.sheet && link.sheet.cssRules.length);
      } catch (error) {
        return false;
      }
    }

    // Load states are keyed by path: themes that share a stylesheet load it once.
    function ensureThemeStylesheet(theme, highPriority) {
      var path = themeStylesheetPaths[theme];
      if (!path) {
        return { ready: true, promise: Promise.resolve(true) };
      }
      if (themeLoadStates[path]) {
        if (highPriority) {
          themeLoadStates[path].link.setAttribute("fetchpriority", "high");
        }
        return themeLoadStates[path];
      }

      var link = themeStylesheet && themeStylesheet.getAttribute("href") === path && hasThemeStyles(themeStylesheet)
        ? themeStylesheet
        : document.createElement("link");
      if (link !== themeStylesheet) {
        link.setAttribute("rel", "stylesheet");
        link.setAttribute("href", path);
        link.setAttribute("data-theme-name", theme);
        document.head.appendChild(link);
      }
      link.setAttribute("fetchpriority", highPriority ? "high" : "low");

      var state = { link: link, ready: hasThemeStyles(link), promise: null };
      state.promise = state.ready
        ? Promise.resolve(true)
        : new Promise(function (resolve) {
            link.addEventListener("load", function () {
              state.ready = true;
              resolve(true);
            }, { once: true });
            link.addEventListener("error", function () {
              // Keep the current theme usable and let the next selection retry.
              delete themeLoadStates[path];
              link.remove();
              resolve(false);
            }, { once: true });
          });
      themeLoadStates[path] = state;
      return state;
    }

    function warmAlternateThemes() {
      var activeTheme = resolvedTheme(currentTheme);
      themes.forEach(function (theme) {
        var resolved = resolvedTheme(theme);
        if (resolved !== activeTheme) {
          ensureThemeStylesheet(resolved, false);
        }
      });
    }

    function scheduleThemeWarmup() {
      if (typeof window.requestIdleCallback === "function") {
        window.requestIdleCallback(warmAlternateThemes, { timeout: 1000 });
        return;
      }
      window.setTimeout(warmAlternateThemes, 0);
    }

    function nextTheme(currentTheme) {
      var currentIndex = themes.indexOf(currentTheme);
      if (currentIndex === -1) {
        return themes[0];
      }

      var currentResolvedTheme = resolvedTheme(currentTheme);
      for (var offset = 1; offset < themes.length; offset += 1) {
        var candidate = themes[(currentIndex + offset) % themes.length];
        if (cycleSkips.indexOf(candidate) === -1 && resolvedTheme(candidate) !== currentResolvedTheme) {
          return candidate;
        }
      }
      return currentTheme;
    }

    function nextAppearance(theme) {
      var index = paletteNames.indexOf(lcdControl.value());
      // A site whose cycle leaves LCD out goes straight to its own themes.
      if (theme === 'lcd' && cycleSkips.indexOf('lcd') === -1 && index >= 0 && index + 1 < paletteNames.length) {
        return { theme: theme, palette: paletteNames[index + 1] };
      }
      var next = nextTheme(theme);
      return { theme: next, palette: next === 'lcd' ? paletteNames[0] : null };
    }

    function appearanceLabel(theme, selectedPalette) {
      var option = paletteOptions[paletteNames.indexOf(selectedPalette)];
      return labels[theme] + (theme === 'lcd' && option ? ' ' + option.textContent.trim() : '');
    }

    function syncButton(theme) {
      if (!hasMenu) return;
      var next = nextAppearance(theme);
      var currentLabel = appearanceLabel(theme, lcdControl.value());
      var nextLabel = appearanceLabel(next.theme, next.palette);

      cycleButton.setAttribute("data-theme", resolvedTheme(theme));
      cycleButton.setAttribute("data-theme-mode", theme);
      cycleButton.setAttribute(
        "aria-label",
        "Theme: " + currentLabel + ". Activate to switch to " + nextLabel + "."
      );
      cycleButton.setAttribute(
        "title",
        "Theme: " + currentLabel + ". Click to switch to " + nextLabel + "."
      );
    }

    function syncOptions(theme) {
      options.forEach(function (option) {
        var isCurrent = option.getAttribute("data-theme-option") === theme;
        option.setAttribute("aria-checked", isCurrent ? "true" : "false");
      });
    }

    function openMenu() {
      closePalette(false);
      popover.hidden = false;
      button.setAttribute("aria-expanded", "true");
      var checkedOption = options.filter(function (option) {
        return option.getAttribute("aria-checked") === "true";
      })[0];
      (checkedOption || options[0]).focus();
    }

    function closeMenu(refocus) {
      popover.hidden = true;
      button.setAttribute("aria-expanded", "false");
      if (refocus) {
        button.focus();
      }
    }

    if (!hasMenu && !window.forumThemeNames) return;

    function createPaletteControl(paletteTheme, themeLabel) {
      var paletteControl = hasMenu && menu.querySelector('[data-role="' + paletteTheme + '-palette"]');
      var paletteButton = paletteControl && paletteControl.querySelector('[data-action="' + paletteTheme + '-palette-toggle"]');
      var palettePopover = paletteControl && paletteControl.querySelector('[role="menu"]');
      var paletteOptions = paletteControl ? Array.prototype.slice.call(paletteControl.querySelectorAll('[data-' + paletteTheme + '-palette-option]')) : [];
      var paletteNames = paletteOptions.map(function (option) { return option.getAttribute('data-' + paletteTheme + '-palette-option'); });
      var palette = document.documentElement.getAttribute('data-' + paletteTheme + '-palette') || paletteNames[0] || 'green';

      function setPalette(value) {
        palette = value;
        document.documentElement.setAttribute('data-' + paletteTheme + '-palette', palette);
        try { localStorage.setItem(storageKey + '-' + paletteTheme + '-palette', palette); } catch (error) {}
      }

      function closePalette(refocus) {
        if (!palettePopover) return;
        palettePopover.hidden = true;
        paletteButton.setAttribute('aria-expanded', 'false');
        if (refocus) paletteButton.focus();
      }

      function syncPalette() {
        if (!paletteControl) return;
        if (currentTheme !== paletteTheme) {
          var hadFocus = paletteControl.contains(document.activeElement);
          closePalette(false);
          if (hadFocus) cycleButton.focus();
        }
        var selected = paletteOptions.filter(function (option) {
          var checked = option.getAttribute('data-' + paletteTheme + '-palette-option') === palette;
          option.setAttribute('aria-checked', String(checked));
          return checked;
        })[0];
        if (selected) paletteButton.setAttribute('aria-label', 'Choose ' + themeLabel + ' palette: ' + selected.textContent.trim());
      }

      if (paletteButton) {
        paletteButton.addEventListener('click', function () {
          if (!palettePopover.hidden) { closePalette(false); return; }
          closeMenu(false);
          palettePopover.hidden = false;
          paletteButton.setAttribute('aria-expanded', 'true');
          (paletteOptions.filter(function (option) { return option.getAttribute('aria-checked') === 'true'; })[0] || paletteOptions[0]).focus();
        });
        paletteOptions.forEach(function (option) {
          option.addEventListener('click', function () {
            setPalette(option.getAttribute('data-' + paletteTheme + '-palette-option'));
            syncButton(currentTheme);
            syncPalette();
            closePalette(true);
          });
        });
        paletteControl.addEventListener('keydown', function (event) {
          if (palettePopover.hidden) return;
          event.stopPropagation();
          if (event.key === 'Escape') { event.preventDefault(); closePalette(true); return; }
          var index = paletteOptions.indexOf(document.activeElement);
          if (event.key === 'Tab') { closePalette(true); return; }
          if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
          event.preventDefault();
          index = event.key === 'Home' ? 0 : event.key === 'End' ? paletteOptions.length - 1
            : (index + (event.key === 'ArrowUp' ? -1 : 1) + paletteOptions.length) % paletteOptions.length;
          paletteOptions[index].focus();
        });
        paletteControl.addEventListener('focusout', function (event) {
          if (!paletteControl.contains(event.relatedTarget)) closePalette(false);
        });
        document.addEventListener('click', function (event) {
          if (!paletteControl.contains(event.target)) closePalette(false);
        });
      }

      return { close: closePalette, sync: syncPalette, set: setPalette, names: paletteNames, options: paletteOptions, value: function () { return palette; } };
    }
    // One colour picker per palette theme the menu renders (ThemeRegistry 'palettes').
    var paletteControls = Array.prototype.map.call(hasMenu ? menu.querySelectorAll('[data-role$="-palette"]') : [], function (control) {
      var name = control.getAttribute('data-role').replace(/-palette$/, '');
      var paletteControl = createPaletteControl(name, control.getAttribute('data-palette-label') || name);
      paletteControl.theme = name;
      return paletteControl;
    });
    // LCD's palettes are also stops on the cycle button.
    var lcdControl = paletteControls.filter(function (control) { return control.theme === 'lcd'; })[0] || createPaletteControl('lcd', 'LCD');
    var paletteNames = lcdControl.names;
    var paletteOptions = lcdControl.options;
    function closePalette(refocus) { paletteControls.forEach(function (control) { control.close(refocus); }); }
    function syncPalette() { paletteControls.forEach(function (control) { control.sync(); }); }

    var currentTheme = readStoredTheme();

    applyTheme(currentTheme);
    syncResolvedTheme(currentTheme);
    ensureThemeStylesheet(resolvedTheme(currentTheme), true);
    syncButton(currentTheme);
    syncOptions(currentTheme);
    syncPalette();
    if (hasMenu) scheduleThemeWarmup();

    function applySelection(theme, selectedPalette) {
      var selection = { theme: theme, palette: selectedPalette };
      pendingSelection = selection;
      var state = ensureThemeStylesheet(resolvedTheme(theme), true);
      if (!state.ready) {
        document.documentElement.setAttribute("data-theme-loading", "true");
        state.promise.then(function (ready) {
          if (pendingSelection !== selection) {
            return;
          }
          document.documentElement.removeAttribute("data-theme-loading");
          if (ready) commitSelection(theme, selectedPalette);
        });
        return;
      }

      commitSelection(theme, selectedPalette);
    }

    function commitSelection(theme, selectedPalette) {
      document.documentElement.removeAttribute("data-theme-loading");
      // Any change on a page theme's page leaves the page theme.
      if (pageThemeActive && theme !== pageTheme) leavePageTheme();
      currentTheme = theme;
      if (selectedPalette) lcdControl.set(selectedPalette);
      applyTheme(currentTheme);
      syncResolvedTheme(currentTheme);
      syncButton(currentTheme);
      syncOptions(currentTheme);
      syncPalette();

      try {
        localStorage.setItem(storageKey, currentTheme);
      } catch (error) {
      }
    }

    // The menu stays open so the next theme is one click away; Escape, the
    // theme button or a click outside closes it.
    function selectTheme(theme) {
      applySelection(theme);
    }

    // Leaving a theme from inside it (a theme script's Exit control) works
    // like choosing the target theme in the menu: it is saved, and on a page
    // theme's page the exit is remembered. Without a usable target, Exit
    // falls back to the site default.
    window.forumExitTheme = function (target) {
      var next = themes.indexOf(target) !== -1 && target !== currentTheme ? target : null;
      if (!next) next = defaultTheme() !== currentTheme ? defaultTheme() : "auto";
      applySelection(next);
    };

    // Choosing a theme from outside the menu (the /themes catalog).
    window.forumSelectTheme = function (theme) {
      if (themes.indexOf(theme) !== -1) applySelection(theme);
    };

    if (mediaQuery && typeof mediaQuery.addEventListener === "function") {
      mediaQuery.addEventListener("change", function () {
        if (currentTheme === "auto") {
          ensureThemeStylesheet(resolvedTheme(currentTheme), false);
          applyTheme(currentTheme);
          syncResolvedTheme(currentTheme);
          syncButton(currentTheme);
        }
      });
    }

    // The rest is the menu's own controls.
    if (!hasMenu) return;

    cycleButton.addEventListener("click", function () {
      var next = nextAppearance(currentTheme);
      applySelection(next.theme, next.palette);
    });

    button.addEventListener("click", function () {
      if (popover.hidden) {
        openMenu();
      } else {
        closeMenu(false);
      }
    });

    options.forEach(function (option) {
      option.addEventListener("click", function () {
        selectTheme(option.getAttribute("data-theme-option"));
      });
    });

    document.addEventListener("click", function (event) {
      if (!popover.hidden && !menu.contains(event.target)) {
        closeMenu(false);
      }
    });

    menu.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && !popover.hidden) {
        event.preventDefault();
        closeMenu(true);
        return;
      }

      if (popover.hidden) {
        return;
      }

      var focused = options.indexOf(document.activeElement) === -1 ? null : document.activeElement;
      var column = focused ? focused.getAttribute("data-theme-column") : null;

      // In columns, Left and Right move to the other theme on the same row.
      if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
        if (!column || column === "both") return;
        var row = focused.getAttribute("data-theme-row");
        var across = options.filter(function (option) {
          return option !== focused && option.getAttribute("data-theme-row") === row;
        })[0];
        event.preventDefault();
        if (across) across.focus();
        return;
      }

      if (event.key !== "ArrowDown" && event.key !== "ArrowUp") {
        return;
      }

      event.preventDefault();
      // In columns, Up and Down stay in the focused column (Auto is in both).
      var candidates = column && column !== "both"
        ? options.filter(function (option) {
            var optionColumn = option.getAttribute("data-theme-column");
            return optionColumn === column || optionColumn === "both";
          })
        : options;
      var focusedIndex = candidates.indexOf(focused);
      var step = event.key === "ArrowDown" ? 1 : -1;
      var nextIndex = focusedIndex === -1
        ? 0
        : (focusedIndex + step + candidates.length) % candidates.length;
      candidates[nextIndex].focus();
    });
  });
})();
