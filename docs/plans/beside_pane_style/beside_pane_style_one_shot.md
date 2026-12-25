# The beside pane looks like the page — one-shot

Cycle: `v3/beside_pane_style`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](beside_pane_style_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/beside_pane_style`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/beside_pane_style.md))

**Cycle estimate: 0.12** (retrospective 0.15)

Storage changes: none.

Status: technically complete on its branch. Next action: maintainer merges, deploys and tries it.

## Request and authorization

Original request, 2026-12-24 local (maintainer, Claude chat, with a screenshot of Tools and the pane in Gloss): "talk to me about how we can make this screenshot look more coherent, including the beside pane being styled the same as the other side, and also building the basic browser toolbar for the beside pane". Claude proposed four styling changes, then a toolbar as a second one-shot. Maintainer: "if i can get the address with one click, that's ok, if it is obvious how. yes, please start now."

This cycle is the styling. The toolbar follows as `v3/beside_toolbar`.

## Outcome

- The pane has no frame of its own. The main page's background shows through, and its cards have the same width, edges and top line as the left column's.
- The bar over the pane is a card like the others.
- The pane's scrollbar is thin, in the theme's colours, in the gutter outside the cards.
- On Tools, the button whose page is open beside is marked.

Excluded: toolbar buttons and history; hiding a page's own heading (on threads the bar cuts long titles short).

## Approach and reuse

- `.card` on the bar, so each theme's own card rules style it. No new colours.
- The framed-page rule in `templates/layout.php`, applied before paint: transparent page, no side inset beyond the gutter, thin scrollbar.
- `open-beside.css` and `room()`/`place()` in `open_beside.js`.

Risk: a theme whose framed page is unreadable on the main page's background. Both use the same theme; every theme is screenshotted.

Concepts touched: [open beside](../../concepts/open_beside.md), updated.

## Verification plan

- `open_beside.mjs` (with every-theme screenshots), `beside_stack.mjs`, `open_beside_offline.mjs`, `tools_beside_fast.mjs`; new checks for aligned edges and the marked button.
- Smoke set.

Starting revision and branch: `14635d032`, `fix/beside_pane_style`.

## Study history

- 2026-12-25T03:49Z intake: projection **0.12**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).
- 2026-12-25T04:08Z closeout: retrospective **0.15**, scope unchanged. Maintainer fit and acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Result

Planning commit: `3503ffa0c`. Implementation commit: the one that contains this section.

Delivered as planned, plus:

- Bubblegum and Spearmint draw a strip across the top of a card; the bar's row sits below it. Bubblegum's Tools buttons have their own mark.
- Forte and Browser check have their own window and layout, so the pane keeps their frame to the column. They keep their own look.
- Reset all in Preferences closes the pane first. An open stack could save itself just after the reset and come back; the new layout made that old race easier to hit.

Checks, all in Chromium (Firefox not run):
- `open_beside.mjs` with new checks (first line and edges within 1px, background shows through, open tool marked, Forte as wide as the column). It failed once in nine runs, at "reload: the main column did not move", and not in seven runs of `main`. Not explained; the change does not touch the main column.
- `beside_stack.mjs`, `open_beside_offline.mjs`, `tools_beside_fast.mjs`, `preferences.mjs`: passed.
- Screenshots of Tools with the pane in Gloss, Gloss Dark, Light, Dark, Word97, Chicago, Midnight, Bubblegum, Sticker, Spearmint, Arena, Console, Vapor, Ochre, Engagify, LCD, Underground and Thermal.
- `./v3 test --smoke PreferencesPageTest`: 532 run, 532 passed. The full suite was not run.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
