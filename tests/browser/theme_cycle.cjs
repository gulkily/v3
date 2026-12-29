const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/theme_toggle.js', 'utf8');

function setup(systemDark, storedTheme, names = ['auto', 'light', 'dark', 'word97'], menuless = null) {
  function element(attributes = {}) {
    return {
      attributes, handlers: {}, hidden: true,
      getAttribute(name) { return this.attributes[name] ?? null; },
      setAttribute(name, value) { this.attributes[name] = value; },
      removeAttribute(name) { delete this.attributes[name]; },
      addEventListener(name, handler) { this.handlers[name] = handler; },
      focus() {}, querySelector() { return null; }
    };
  }
  const root = element();
  const outside = element();
  const cycle = element();
  const toggle = element();
  const options = names.map(name => element({ 'data-theme-option': name }));
  const popover = element();
  popover.querySelectorAll = () => options;
  const menu = element();
  // No palette pickers in these menus.
  menu.querySelectorAll = () => [];
  menu.querySelector = selector => ({
    "[data-action='theme-cycle']": cycle,
    "[data-action='theme-toggle']": toggle,
    '#theme-menu-popover': popover
  })[selector];
  let saved = storedTheme;
  const window = {
      forumBrowserRuntime: { themeStorageKey: 'theme' },
      matchMedia: () => ({ matches: systemDark, addEventListener() {} }),
      setTimeout() {}
  };
  if (menuless) window.forumThemeNames = menuless;
  vm.runInNewContext(source, {
    window,
    document: {
      documentElement: root,
      querySelector: () => menuless ? null : menu,
      getElementById: () => null,
      activeElement: null,
      addEventListener(name, handler) {
        if (name === 'DOMContentLoaded') handler();
        else root.handlers['document:' + name] = handler;
      }
    },
    localStorage: { getItem: () => saved, setItem(key, value) { saved = value; } }
  });
  menu.contains = target => target === toggle || options.indexOf(target) !== -1;
  return { root, cycle, toggle, popover, menu, outside, options, window, saved: () => saved };
}

for (const systemDark of [false, true]) {
  const app = setup(systemDark, 'auto');
  const expected = systemDark ? 'light' : 'dark';
  assert.match(app.cycle.getAttribute('aria-label'), new RegExp('switch to ' + expected));
  app.cycle.handlers.click();
  assert.equal(app.root.getAttribute('data-resolved-theme'), expected);
  assert.equal(app.saved(), expected);
  assert.equal(app.options.find(option => option.getAttribute('data-theme-option') === expected).getAttribute('aria-checked'), 'true');
}

const wrap = setup(false, 'word97');
wrap.cycle.handlers.click();
assert.equal(wrap.saved(), 'auto');
assert.equal(wrap.root.getAttribute('data-resolved-theme'), 'light');
// Selecting a mode explicitly remains possible even when its appearance matches.
wrap.options[1].handlers.click();
assert.equal(wrap.saved(), 'light');
wrap.options[0].handlers.click();
assert.equal(wrap.saved(), 'auto');

const equivalent = setup(false, 'light', ['auto', 'light']);
equivalent.cycle.handlers.click();
assert.equal(equivalent.saved(), 'light');
// Choosing a theme leaves the menu open so the next one is a click away;
// Escape, the theme button and a click outside still close it.
const browse = setup(false, 'light');
browse.toggle.handlers.click();
assert.equal(browse.popover.hidden, false);
browse.options[2].handlers.click();
assert.equal(browse.saved(), 'dark');
assert.equal(browse.popover.hidden, false, 'menu stays open after choosing a theme');
assert.equal(browse.toggle.getAttribute('aria-expanded'), 'true');
browse.options[3].handlers.click();
assert.equal(browse.saved(), 'word97');
assert.equal(browse.popover.hidden, false);
browse.menu.handlers.keydown({ key: 'Escape', preventDefault() {} });
assert.equal(browse.popover.hidden, true, 'Escape closes the menu');
browse.toggle.handlers.click();
browse.toggle.handlers.click();
assert.equal(browse.popover.hidden, true, 'the theme button closes the menu');
browse.toggle.handlers.click();
browse.root.handlers['document:click']({ target: browse.outside });
assert.equal(browse.popover.hidden, true, 'a click outside closes the menu');
browse.toggle.handlers.click();
browse.root.handlers['document:click']({ target: browse.options[1] });
assert.equal(browse.popover.hidden, false, 'a click inside the menu keeps it open');
// Without the header menu, Preferences and /themes (forumSelectTheme) and a
// theme's Exit (forumExitTheme) still change and save the theme.
const bare = setup(false, 'word97', [], ['light', 'dark', 'word97']);
assert.equal(bare.root.getAttribute('data-resolved-theme'), 'word97');
bare.window.forumSelectTheme('dark');
assert.equal(bare.saved(), 'dark');
assert.equal(bare.root.getAttribute('data-theme'), 'dark');
bare.window.forumSelectTheme('auto');
assert.equal(bare.saved(), 'auto');
assert.equal(bare.root.getAttribute('data-theme'), null);
bare.window.forumSelectTheme('unlisted');
assert.equal(bare.saved(), 'auto');
bare.window.forumExitTheme('light');
assert.equal(bare.saved(), 'light');
console.log('PASS theme cycle appearance, labels, persistence, wraparound, explicit selection and menu staying open');
