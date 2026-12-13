# Activity "Load more" keeps the list position — quickfix

Cycle: `v3/activity_load_more_position`; Mode: quickfix (plan, changes and done report in one commit); Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./activity_load_more_position_debug_log.md)
Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/activity_load_more_position.md)
Extended estimates: disabled (single work unit)

**Cycle estimate: 0.10**

Status: locally complete; next permitted action: push, open the PR. Maintainer acceptance pending.

Original request (2026-12-12): "when i click "load more", it scrolls to the bottom of the list, rather than adding to it but keeping the position. this was true for threads and commits, i don't know about other views"

Authorization: maintainer in session, after the forte_slim one-shot; a small fix through a PR. Exclusions: no change to paging, page size or the button's place in the list.

Pre-code check: one JavaScript file plus a browser test; no server, schema or template change; no new state. Fits quickfix.

## Plan

Outcome and work type: application change. Forte Activity's "Load more" adds rows below and leaves the list where it was, in every folder (all, threads, commits, and the other kinds share one handler).

Cause, reproduced before the change: on zenmemes.com (desktop) the top row went from row 9 to row 106; on a local site with 300 activity items, from row 13 to 113 (desktop) and row 4 to 103 (phone). New rows are inserted above the "Load more" button, which sits inside the scrolling list. Chromium's scroll anchoring kept the button on screen, so the list scrolled to the end of the new rows.

Approach: before inserting the page, note the first row showing and its position on screen; after the rows are in and the folder is re-filtered, scroll it back to that position. Adjust the list pane first and the page for whatever remains, since the phone layout can scroll the page instead of the pane.

Reuse decisions: the existing load-more handler in `paned_activity_reader.js`; no new component. The messages list (`private_message_list.js`) appends to a separate container and was not changed.

Completion conditions: clicking "Load more" in any Activity folder leaves the top row in place, at desktop and phone widths, with the list pane or the page scrolling.

Concepts touched: none.

Verification plan: new `tests/browser/forte_activity_load_more_position.mjs` (fails on the old code), the existing `forte_activity_parity.mjs`, a local site with 300 items in Chromium at 1280 and 390 px, and `./v3 test --smoke`.

Starting revision and branch: `cd70586` on `main`; branch `load-more-keep-position`.
Planning commit: none by design (quickfix).

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Done report

Dated execution history:
- 2026-12-12: added `rememberListPlace()` and `restoreListPlace()` to `paned_activity_reader.js`, called around the load-more merge.
- 2026-12-12: added `tests/browser/forte_activity_load_more_position.mjs` (40 rows, list pane or page scrolling, 1280 and 390 px).

Outcome: delivered as planned. With the fix, on the local 300-item site the top row stayed put through two clicks in the Threads folder and in All, at both widths. Not checked on zenmemes.com with the fix: the site stopped answering the test browser through this environment's proxy.

Verification:
- `node tests/browser/forte_activity_load_more_position.mjs`: passes; with the old reader it fails (top row 29 became 129).
- `node tests/browser/forte_activity_parity.mjs`: passes.
- `./v3 test --smoke`: 524 run, 524 passed (no PHP changed).
- Full suite not run.

Final review: one JavaScript function pair and one call site; the new browser test; this record, debug log, ledger and plans index. No server, template, CSS or schema change.

Debug: log written at `activity_load_more_position_debug_log.md`.
