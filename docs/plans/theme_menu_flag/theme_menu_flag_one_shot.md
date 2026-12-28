# Theme menu flag

Cycle: `v3/theme_menu_flag`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/theme_menu_flag.md)

Extended estimates: disabled

**Cycle estimate: 0.12**

Status: planned; next: implement on `feat/theme-menu-flag`.

Storage changes: none

## Original request

2026-12-28, the maintainer: "feature request for v3/zenmemes: make the theme selector in the navbar a feature flag (so that we can get rid of it for ie6 testing, it a good portion of the issues) (user can still select theme from preferences if they really want to)"

Feedback items: no matching item found. Related: [basic-first checklist](../basic_first_checklist.md), item 3 (`basic_first_menus`).

## Authorization

The request above: a one-shot with an open PR. Merge, deploy and turning the flag off stay with the maintainer.

Why one-shot: one switch with a stated outcome and no approach to choose.

## Outcome

`FORUM_THEME_MENU_ENABLED`, "Theme menu in the header", in the Forum experience group. On by default, changeable from the site. Off, no page contains the theme menu's markup (cycle button, theme list, colour pickers). Tools > Preferences and `/themes/` still choose a theme, and the saved theme still shows everywhere.

Not included: moving colour palettes (LCD, Gloss) to Preferences. Any other IE6 work.

## Approach and reuse

- The header already leaves the menu out when `$themeMenuEnabled` is false (`templates/partials/app_header.php`, `templates/layout.php`), added for JetLAG's `themeMenu => false`. `TemplateRenderer` sets it from the site profile **and** the flag. A site whose profile turns the menu off keeps it off.
- `public/assets/theme_toggle.js` reads its list of themes from the menu's buttons and returns when there is no menu, before it defines `forumSelectTheme` and `forumExitTheme`. Without the menu, Preferences, `/themes/` and Engagify's Exit do nothing. Without a menu it will take the list from the head script (`allowed` in `templates/layout.php`, exposed as `window.forumThemeNames`) and skip only the menu's own controls. This also repairs those three on JetLAG.
- Without a menu, the script does not preload every other theme's stylesheet; nothing there switches quickly.

## Risks

- **Choosing a theme breaks with the menu off.** Real before this change; covered by a stub test and a real browser pass.
- **Normal sites change.** The menu path keeps its code; existing theme script tests must pass unchanged.
- **Saved static pages keep the menu** until rendered again, as with other layout flags.

## Verification plan

Flag registry and order tests; header with the flag on and off; `theme_cycle.cjs` extended for a page without a menu; Preferences and `/themes/` in Chromium with the flag off, desktop and phone width; smoke set. IE6 itself is the maintainer's check.

Concepts touched: [site profile](../../concepts/site_profile.md) (checked; updated if it describes the menu).

Starting revision: `1439f84`

## Study history

2026-12-28 UTC: intake and execution entry **0.12**. Single exposed Claude rater; pristine intake missing, the code was read first.

*— Claude Opus 5.6 · 2026-12-28 UTC*
