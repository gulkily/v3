# Theme menu stays open — one-shot

Cycle: `v3/theme_menu_stays_open`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](theme_menu_stays_open_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/theme_menu_stays_open`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/theme_menu_stays_open.md))

**Cycle estimate: 0.03** (retrospective 0.04)

Storage changes: none.

Status: implemented; next permitted action: maintainer review.

## Request and authorization

Original request, 2026-12-24 (maintainer): "feature request: when the theme selector is open, it should remain open when i switch themes, so that i can quickly cycle and select them" (https://zenmemes.com/threads/thread-20261224063919-3739eeec). Feedback: PF-20261224-F08.

Authorization: the maintainer's scheduled daily task picks one unclaimed, one-shot eligible backlog item and carries it to an open PR. Covers the branch, PR and claim post; not merge or deploy. Claimed in https://zenmemes.com/threads/thread-20261224074816-f4b5a730.

Why one-shot: one behavior in one script, with the outcome stated by the maintainer; no design choice is left open.

## Outcome

Choosing a theme in the header theme menu applies it and leaves the menu open, with focus on the chosen option, so the next click or Enter tries the next theme. Escape (focus back on the theme button), the theme button and a click outside the menu still close it. The cycle button, the /themes catalog and a theme's Exit control are unchanged.

## Approach and risks

- `selectTheme()` in `public/assets/theme_toggle.js` calls `applySelection(theme)` and then `closeMenu(true)`; drop the close. Themes already apply in place without a reload.
- Risk: a theme whose script rearranges the header (Bubblegum Float, Word97) could leave an open menu in an odd place. Checked by switching through those themes in a browser with the menu open.
- Risk: palette pickers (LCD, Gloss) close the theme menu when they open and close themselves when their theme is left; unchanged.

Reuse decisions: the existing menu, `applySelection`, `closeMenu` and the existing `theme_cycle.cjs` stub harness (run by `ThemeToggleScriptTest`). No new markup, CSS or component.

## Completion conditions

- With the menu open, clicking two themes in a row applies each and the menu stays open (`aria-expanded="true"`).
- Escape, the theme button and an outside click close it.

## Verification plan

Extend `tests/browser/theme_cycle.cjs` (fails before, passes after); `./v3 test --smoke ThemeToggleScriptTest`; a real-browser pass on a local server clicking through several themes, including Word97 and Bubblegum, at desktop and phone widths. Full suite not run.

Starting revision and branch: `fix/theme-menu-stays-open` from `origin/main` `83e60af`.

## Dated execution history

- 2026-12-24: `selectTheme()` no longer closes the menu. `theme_cycle.cjs` checks that two choices in a row leave it open and that Escape, the theme button and an outside click close it; it failed with "menu stays open after choosing a theme" before the change and passes after.
- 2026-12-24: shared consumers. Three Playwright scripts click the theme button before every choice, which now closes an open menu: `lcd_palettes.mjs`, `media_embed_browser.mjs` and `invite_signing_readiness.mjs` open it only when `aria-expanded` isn't `true`. No other script or page drives the menu (`grep theme-toggle tests/`); `gloss_palettes.mjs` clicks options directly.

## Outcome

Delivered in the branch. Not yet seen on zenmemes.com.

## Verification

- `node tests/browser/theme_cycle.cjs` and the other three theme stub scripts pass; `./v3 test --smoke ThemeToggleScriptTest`: 533 run, 533 passed. Full suite not run.
- Real browser (Chromium, the `bookmarklet_browser.php` fixture, a scratch script kept outside the repository): at 1280 and 375 wide, clicking each of the 22 themes in turn left the menu open and visible with no page errors, and Escape closed it. Screenshots of Word 97 (desktop) and Bubblegum (phone) with the menu open looked right: the check mark moves, the menu stays where it was.
- Not verified: `lcd_palettes.mjs`, `media_embed_browser.mjs` and `invite_signing_readiness.mjs` fail in this workspace on `origin/main` too, before reaching the theme steps (a missing thread link in the fixture, a 30 s wait, an invisible destination checkbox), so their edited theme steps did not run. Left alone as outside this item.

## Final review

Diff limited to `theme_toggle.js`, four browser scripts, this record, the debug log, the plans index, the ledger, the feedback item and the generated feedback index.

Commit/merge/publication status: completion commit on `fix/theme-menu-stays-open`; not merged or deployed.

## Study history

- 2026-12-24 UTC, intake: **0.03** whole cycle. Exposure: `theme_toggle.js` and its test harness were read before the estimate. Claude, single exposed rater.
- 2026-12-24 UTC, execution entry: **0.03** reaffirmed.
- 2026-12-24 UTC, closeout: retrospective scope assessment **0.04** (three browser scripts needed the same change). Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-24 UTC · Model: claude-opus-5-5*
