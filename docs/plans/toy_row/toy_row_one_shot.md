# A tidier row on the Toys page

Cycle: `v3/toy_row`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_row.md)

Extended estimates: disabled

**Cycle estimate: 0.20**

Status: built and verified on `feat/toy-row`; next: the maintainer's word on merge and deploy.

Storage changes: none.

## Original request

2026-12-28, with a screenshot of the Model Train Set row: "please mockup a better design for this. including update button being too prominent, make it a small link."

After the mockup, and an explanation that checking for new versions would be a second one-shot: "yes, please" to starting the row as a one-shot in this repository, with a PR.

Feedback items: none matches (searched `docs/feedback/items/` for toys; F01 and F02 of 2026-12-26 and F08 of 2026-12-27 are other changes).

## Authorization

The request above: build the row and open a PR. Merge and deploy are the maintainer's.

## Outcome

- Top of a row: icon, name, description, and one button, Open.
- Under a line: Keep offline with the size beside it and "Saved"; then, small, the licence, Discuss (or Start its thread, operators only) and Update (operators only).
- Update is a small underlined link in every theme. It works as before.
- What Update answers, and any Details, appear under the row, so no control moves.

Not included: showing Update only when a newer version exists. That is the next cycle, `toy_update_check`; the maintainer said on 2026-12-28 he is fine with building the check.

## Approach and reuse

| File | Change |
| --- | --- |
| `templates/pages/toys.php` | The new row. Keeps `tool-launcher-item` and `tool-launcher-button`, so every theme styles Open as it styles a tool, and every `data-toy…` hook the worker and scripts read |
| `public/assets/toys.css` | The layout. Update drops the theme's button look with `!important`, as `account.css` and `open-beside.css` already do. `.link-button` (`tool-details.css`) is not loaded here and themes outrank it |
| `public/assets/toys.js` | Finds the status line in the row, not beside the button |
| `src/ForumRewrite/Http/ToysPageController.php` | Size and licences as two values |
| `public/assets/offline_health.js` | Added while building, see below |

## Risks

- **Themes outrank a plain rule for `button`.** Check Update's computed style in every theme.
- **The worker rewrites the page by pattern.** Attribute order stays; its test covers it.
- **Long licence lists on a phone.** They wrap.

## Verification plan

`ToysPageTest`, `ToyThreadTest`, `ToyPackTest`, the smoke set. `tests/browser/toy_update.mjs` and `toys.mjs`. Every theme at 375 and 1280 px, as an operator: Update has no box, nothing overflows, Open is at least 44 px high. Screenshots: visitor, operator, failed update, failed save. Pending: production.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (wording only).

## Execution history

Planning commit: `fdb5fae`.

- **Found while building:** Offline Reading named each toy by the first link in its row, which now says "Open". `tests/browser/toys.mjs` caught it (it passes on `9a17013`). It reads the heading now, or the link in a list saved before this change.
- **Corrections after the first screenshots:** on a phone Update could fall on a line of its own and the name wrapped; Sticker drew an outline around Update; Discuss and Update had different colours in some themes. All fixed.

## Verification

- `./v3 test --smoke ToysPageTest ToyThreadTest ToyPackTest OfflineNavigationWorkerTest`: 574 passed. The full suite was not run.
- `tests/browser/toy_update.mjs` with the real train set, in Chrome: passed. It now also checks every theme on offer at 375 and 1280 px: Update has no box, shadow or outline, is underlined and matches the link beside it; Open is at least 44 px high; nothing overflows.
- `tests/browser/toys.mjs` in Chrome: passed.
- Looked at: every theme at both widths as an operator, and at 375 px an update that worked and one that failed.
- Not checked: production, WebKit and Firefox, a real phone, the row as a visitor by eye (the check confirms a visitor sees no Update), and a failed save by eye (its message and Details are checked).
- In the monospace themes on a phone, the licence takes its own line above the links.

## Outcome

Delivered as planned, plus the Offline Reading correction. Follow-up: `toy_update_check`, which shows Update only when there is a newer version.

## Study history

2026-12-28: intake and plan handoff **0.20**, scope v1, starting revision `9a17013`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-28: closeout **0.20**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
