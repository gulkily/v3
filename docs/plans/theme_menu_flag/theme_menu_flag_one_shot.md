# Theme menu flag

Cycle: `v3/theme_menu_flag`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/theme_menu_flag.md)

Extended estimates: disabled

**Cycle estimate: 0.12**

Status: built and verified locally on `feat/theme-menu-flag`; next: the maintainer's merge, then turn the flag off and check IE6.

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
- **Saved static pages keep the menu** after the switch. `FrontController` already re-renders pages whose recorded state disagrees with a flag; this flag joins that check.

## Verification plan

Flag registry and order tests; header with the flag on and off; `theme_cycle.cjs` extended for a page without a menu; Preferences and `/themes/` in Chromium with the flag off, desktop and phone width; smoke set. IE6 itself is the maintainer's check.

Concepts touched: [site profile](../../concepts/site_profile.md) (checked; updated if it describes the menu).

Starting revision: `1439f84`

## Execution history

2026-12-28: planning commit `aa35c51`. Built as planned, with one change to the plan: it first accepted stale saved pages; they are now re-rendered, because an old page would confuse the IE6 check. A page without the menu carries `data-theme-menu-state="0"`.

## Verification

- `./v3 test --smoke` with `ThemeToggleScriptTest`, `BoardListTest`, `SiteProfileRegistryTest`, `FeatureFlagEvaluatorTest`, `FeatureFlagsBehaviorTest`, `PreferencesPageTest`, `ThemeCatalogPageTest`, `ProfileThemePresentationTest`, `AppNavigationPlacementTest` and the new `LocalAppSmokeTest` case: 575 run, 573 passed. The two failures were mistakes in the new test lines; both classes passed when rerun (49 of 49). The full suite was not run.
- `theme_cycle.cjs` covers a page without the menu: choose, save, Auto, an unlisted name, and Exit.
- Chromium, 1280 and 375 wide, ZenMemes with the flag off and on, and JetLAG: choosing in Preferences applies, survives a reload and shows on the board; Use on `/themes/` works; `forumExitTheme` leaves Engagify; no page errors. On the old script, JetLAG's Preferences choice did not apply.
- Not checked: IE6, production, and turning the flag off through the Feature Flags page.

Limits: with the flag off, LCD and Gloss colours keep their saved value but can't be changed. The theme menu's CSS rules stay in the stylesheets.

Final review: diff read for scope and duplication; no schema change. Merge and deploy: not done.

Debug: [log](theme_menu_flag_debug_log.md)

## Study history

2026-12-28 UTC: intake and execution entry **0.12**. Single exposed Claude rater; pristine intake missing, the code was read first.

2026-12-28 UTC: closeout **0.12**, scope v1, unchanged. Maintainer judgment pending.

*— Claude Opus 5.6 · 2026-12-28 UTC*
