# Browser toolbar for the beside pane — one-shot

Cycle: `v3/beside_toolbar`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](beside_toolbar_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/beside_toolbar`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/beside_toolbar.md))

**Cycle estimate: 0.15** (retrospective 0.15)

Storage changes: none.

Status: technically complete on its branch. Next action: maintainer merges, deploys and tries it.

## Request and authorization

Second half of the 2026-12-24 request recorded in [the pane's styling](../beside_pane_style/beside_pane_style_one_shot.md): "also building the basic browser toolbar for the beside pane". Claude proposed back, forward, reload, the title, open alone and close, with no address bar. Maintainer: "if i can get the address with one click, that's ok, if it is obvious how. yes, please start now."

## Outcome

The bar over each page in the pane: Back, Forward, Reload, the title, **Copy link**, Open alone, Close.

- Back and Forward move through the pages this pane has shown, a second tool opened from Tools included. They are dimmed when there is nowhere to go.
- Copy link copies the full address and says "Copied". Without clipboard access it shows the address, selected.

Excluded: an address field; keeping the back list after the main page changes.

## Approach and reuse

- The pane keeps its own list of addresses. The browser's history is shared by the page and its frames, so `history.back()` could move the main page. Moves use `location.replace`, which adds no Back step.
- Visit history already has "a pane shown again" (`restore`); a move through the list uses it, so it adds no visit.
- Same bar, actions and status line in `open_beside.js`; copying follows `file_windows.js`. Icons are drawn in the button's ink, so they need no per-theme set.

Risk: the browser's own Back moves the pane's frame too. Such a load is recognised (`back_forward`) and moves within the list instead of adding to it.

Concepts touched: [open beside](../../concepts/open_beside.md), updated.

## Verification plan

- `open_beside.mjs`: back, forward, reload, a new page after going back, copy and its fallback, no Back step in the main page.
- `beside_stack.mjs`, `visit_history.mjs`, `open_beside_offline.mjs`; every theme screenshotted; the narrowest pane.
- Smoke set.

Starting revision and branch: `ad3976799` (`fix/beside_pane_style`), `feat/beside_toolbar`.

## Study history

- 2026-12-25T04:09Z intake: projection **0.15**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).
- 2026-12-25T04:17Z closeout: retrospective **0.15**, scope unchanged. Maintainer fit and acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Result

Planning commit: `aac5a1c2e`. Implementation commit: `dc5ef1a20`. This record followed in its own commit.

Delivered as planned.

Limits:
- The back list starts over when the main page changes or reloads.
- In Engagify the pane covers part of the ruler: the theme adds its banners after the pane is placed. Seen in the screenshots, not changed here.

Checks, all in Chromium (Firefox not run):
- `open_beside.mjs` with new checks: Back, Forward, Reload, a new page after going back, the browser's own Back, no added Back step, Copy link and its fallback.
- `visit_history.mjs` with a new check that toolbar moves add no visit; `beside_stack.mjs`, `open_beside_offline.mjs`, `tools_beside_fast.mjs`: passed.
- Screenshots in the 21 themes ZenMemes offers in the test, and at the narrowest pane.
- `./v3 test --smoke PreferencesPageTest`: 532 run, 532 passed. The full suite was not run.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
