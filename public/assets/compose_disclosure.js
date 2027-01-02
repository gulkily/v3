(function () {
  var selector = 'details[data-compose-disclosure]';

  function value(form, name) {
    var field = form.elements ? form.elements[name] : null;
    return field && typeof field.value === 'string' ? field.value.trim() : '';
  }

  function summaryText(form, kind) {
    var parts = [];
    if (kind === 'tags') {
      // "general art" reads as "#general #art", matching the server-rendered summary.
      parts = [value(form, 'board_tags').split(/[\s,]+/).filter(function (tag) { return tag !== ''; })
        .map(function (tag) { return '#' + tag.replace(/^#+/, ''); }).join(' ')];
    } else if (kind === 'event') {
      var date = value(form, 'event_date');
      var endDate = value(form, 'event_end_date');
      var time = value(form, 'event_time');
      var endTime = value(form, 'event_end_time');
      parts = [date !== '' && endDate !== '' ? date + ' \u2013 ' + endDate : date, time !== '' && endTime !== '' ? time + '\u2013' + endTime : time, value(form, 'event_location')];
    } else if (kind === 'photo') {
      parts = Array.prototype.map.call(form.querySelectorAll('[data-photo-detail]:checked'), function (box) { return box.getAttribute('data-label'); });
    } else if (kind === 'invite') {
      // Matches the server-rendered summary in templates/pages/invites.php.
      var people = Number(value(form, 'max_redemptions'));
      parts = [Number.isInteger(people) && people > 1 ? 'Up to ' + people + ' people' : ''];
    } else if (kind === 'options') {
      var markdown = form.querySelector('[data-role="markdown-toggle"]');
      var theme = form.querySelector('[data-role="thread-theme-choice"]');
      parts = [markdown && markdown.checked ? 'Formatted text' : '', theme && theme.value !== '' && theme.selectedIndex >= 0 ? theme.options[theme.selectedIndex].text : ''];
    }
    return parts.filter(function (part) { return part !== ''; }).join(' · ');
  }

  function refreshSummary(details) {
    var form = details.closest('form');
    var node = details.querySelector('[data-role="compose-disclosure-summary"]');
    if (form && node) {
      node.textContent = summaryText(form, details.getAttribute('data-compose-disclosure'));
    }
  }

  function openIfWarning(details) {
    var warnings = details.querySelectorAll('[data-role="compose-field-normalization-status"]');
    for (var i = 0; i < warnings.length; i += 1) {
      if (!warnings[i].hidden) {
        details.open = true;
        return;
      }
    }
  }

  function refreshAll(root) {
    Array.prototype.forEach.call(root.querySelectorAll(selector), function (details) {
      refreshSummary(details);
      openIfWarning(details);
    });
  }

  function init(details) {
    if (details.__composeDisclosureReady) {
      return;
    }
    details.__composeDisclosureReady = true;
    if (typeof MutationObserver === 'function') {
      new MutationObserver(function () { openIfWarning(details); })
        .observe(details, { subtree: true, attributes: true, attributeFilter: ['hidden'] });
    }
    details.addEventListener('input', function () { refreshSummary(details); });
    details.addEventListener('change', function () { refreshSummary(details); });
    // Opening Tags by hand puts the cursor in its box. It opens here rather than
    // on toggle so the focus stays inside the tap and iOS raises the keyboard.
    var summary = details.querySelector('summary');
    var tagsField = details.getAttribute('data-compose-disclosure') === 'tags'
      ? details.querySelector('input[name="board_tags"]')
      : null;
    if (summary && tagsField) {
      summary.addEventListener('click', function (event) {
        if (details.open) {
          return;
        }
        event.preventDefault();
        details.open = true;
        tagsField.focus();
      });
    }
    // The Markdown box can tick itself as the body is typed (markdown_detect.js).
    var form = details.closest('form');
    if (form && details.getAttribute('data-compose-disclosure') === 'options') {
      form.addEventListener('input', function () { refreshSummary(details); });
    }
    openIfWarning(details);
  }

  var menuSelector = 'details.compose-action-menu';

  function closeMenus(except) {
    Array.prototype.forEach.call(document.querySelectorAll(menuSelector + '[open]'), function (menu) {
      if (menu !== except) {
        menu.open = false;
      }
    });
  }

  // Fixed bars (the phone tab bar, a fixed status bar) cover the bottom of the
  // screen; the menu must stay above them. The tab bar slides away while
  // scrolling (tab_bar_scroll.js) and comes back, so its full height is kept
  // clear whether or not it is showing right now.
  function visibleBottom() {
    var bottom = window.innerHeight;
    Array.prototype.forEach.call(document.querySelectorAll('.site-header-actions, .site-status-bar'), function (bar) {
      var style = getComputedStyle(bar);
      if (style.position !== 'fixed' || style.display === 'none' || style.bottom !== '0px') return;
      bottom = Math.min(bottom, window.innerHeight - bar.offsetHeight);
    });
    return bottom;
  }

  // The menu opens upward, or downward when there is no room above (the New post
  // page on a phone). When it fits on screen neither way it becomes a sheet
  // pinned above the tab bar, so it never runs under the bar or grows the page,
  // and a reason opened inside it can't make the page jump. Once a sheet, it
  // stays one until closed.
  function placeMenu(menu) {
    var list = menu.querySelector('.compose-action-menu-list');
    if (!list) return;
    var sheet = menu.classList.contains('compose-action-menu--sheet');
    if (!menu.open || menu.closest('.reply-panel-active')) {
      menu.classList.remove('compose-action-menu--below', 'compose-action-menu--sheet');
      menu.style.removeProperty('--compose-menu-sheet-bottom');
      return;
    }
    var bottom = visibleBottom();
    if (!sheet) {
      var toggle = menu.querySelector('summary').getBoundingClientRect();
      var height = list.getBoundingClientRect().height;
      var gap = 8;
      var fitsAbove = toggle.top - height - gap >= 0 && toggle.top - height + window.scrollY >= 0;
      var fitsBelow = toggle.bottom + height + gap <= bottom;
      menu.classList.toggle('compose-action-menu--below', !fitsAbove && fitsBelow);
      sheet = !fitsAbove && !fitsBelow;
    }
    if (sheet) {
      menu.classList.remove('compose-action-menu--below');
      menu.classList.add('compose-action-menu--sheet');
      menu.style.setProperty('--compose-menu-sheet-bottom', (window.innerHeight - bottom + 8) + 'px');
      // A transformed ancestor would pin the sheet to it rather than the screen;
      // then fall back to opening downward.
      var rect = list.getBoundingClientRect();
      if (rect.bottom > bottom + 1 || rect.top < -1) {
        menu.classList.remove('compose-action-menu--sheet');
        menu.classList.add('compose-action-menu--below');
      }
    }
  }

  function startMenus() {
    // Capture: toggle does not bubble.
    document.addEventListener('toggle', function (event) {
      var menu = event.target && event.target.closest ? event.target.closest(menuSelector) : null;
      if (menu) {
        placeMenu(menu);
      }
    }, true);
    window.addEventListener('resize', function () {
      Array.prototype.forEach.call(document.querySelectorAll(menuSelector + '[open]'), placeMenu);
    });
    document.addEventListener('click', function (event) {
      var target = event.target;
      var menu = target && target.closest ? target.closest(menuSelector) : null;
      if (menu && target.closest('.compose-action-menu-list button')) {
        window.setTimeout(function () { menu.open = false; }, 0);
      }
      closeMenus(menu);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') {
        return;
      }
      var menu = document.querySelector(menuSelector + '[open]');
      if (menu) {
        menu.open = false;
        var toggle = menu.querySelector('summary');
        if (toggle) {
          toggle.focus();
        }
      }
    });
  }

  function start() {
    Array.prototype.forEach.call(document.querySelectorAll(selector), init);
    startMenus();
    document.addEventListener('click', function (event) {
      var target = event.target;
      if (target && target.closest && target.closest('[data-action="clear-compose-fields"]')) {
        var form = target.closest('form');
        if (form) {
          window.setTimeout(function () { refreshAll(form); }, 0);
        }
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
