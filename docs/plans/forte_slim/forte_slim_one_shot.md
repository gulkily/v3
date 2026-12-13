# Forte board on large sites — one-shot

Cycle: `v3/forte_slim`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Predecessor: [Forte board memory-safe thread loading](../forte_board_memory_safe_thread_loading/).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/forte_slim.md)

Extended estimates: enabled (no real alternatives or work units here, so no unit estimates)

**Cycle estimate: 0.30 (intake; scored after inspecting the Forte board code and timing qdb.us, so not fully prospective)**

Status: implemented and verified locally; PR pending; next action: maintainer review, merge, deploy to qdb.us, and re-timing qdb.us `/forte`.

## Original request

2026-12-11, in chat: "forte is very slow on qdb.us, reasons why?" After the diagnosis: "do you think we can do all the fixes in one cycle?" Claude proposed a server-side slimming cycle now and a separate device-first cycle for the list later. The maintainer replied: "please go ahead".

Feedback items: none match (searched `docs/feedback/items/` for Forte with slow, load, performance; PF-20261030-B20 is the Activity page and is done).

## Authorization

The maintainer authorized the server-side slimming cycle carried through to an open PR. Excluded: pagination, a device-side thread list, virtual scrolling, any read-model schema change, changes to other board pages, merge and deployment.

## Outcome and work type

Application change. `/forte` on a site with about 15,000 threads (qdb.us) answers much faster and sends a smaller page, with the same three panes, folder counts, sorting and selection.

Measured before the change:

- qdb.us `/forte`: 23–42 s to first byte, 12.9 MB of HTML (1.2 MB gzipped), 14,903 list rows.
- Local benchmark, fixture plus 15,000 synthetic threads: 6.2–8.5 s per render, 13.1 MB.
- `TagGrouping::byTag()` alone on 15,000 rows: 1.65 s.

## Storage changes

none

## Approach and risks

1. Fix `TagGrouping::byTag()`. It checks each thread against `array_column()` of the whole group, so the cost grows with the square of the group size. Track seen thread IDs per tag instead. Forte is its only caller.
2. Stop loading root post bodies for the Forte list. `ThreadRepository::fetchThreads()` selects `posts.body` for every thread, but the list only uses `subject` and `body_preview`. Add a list variant of the board query without the body. Forte loads the selected thread's full row with `ThreadRepository::byId()`, which already exists.
3. Trim each list row. The JavaScript sort reads five `data-paned-sort-*` attributes that repeat the visible cells. Read the cells instead, keep everything else, and drop the row's extra whitespace.

Risks:

- Sort order could change. Impact: rows sort differently after a click. Early validation: a node test of the sort on rows without the attributes. Mitigation: read the same values from the cells (`<time datetime>` for date).
- The selected thread could lose its body. Impact: an empty content pane. Early validation: the existing smoke tests for selected Forte pages. Mitigation: fetch the selected row with `byId()`.
- Other callers of `fetchThreads()` (qdb home, board pages, API, agent check-in) must keep the body. Mitigation: leave `fetchThreads()` unchanged and add a separate list method.

## Reuse decisions

- Reuse `ThreadRepository::boardRowsSql()` and `iterateThreads()` by giving them a without-body option, rather than writing a second query.
- Reuse `ThreadRepository::byId()` for the selected thread.
- Keep `paned_board_thread_list.php`, `paned_folder_tree.php` and `paned_board_reader.js`; no new component. `paned_users_reader.js` keeps its own sort attributes (out of scope).

## Completion conditions

- Normal entry: open `/forte`, `/forte?selected=<id>` and `/forte?tag=<tag>`; click a column header to sort.
- End-to-end result: the same rows, counts, selection and sort order as before, faster and smaller.
- Recovery: unchanged; a missing selected thread still shows "No thread selected".
- Release condition: smoke and Forte tests pass, the local benchmark shows the gain, and after deployment qdb.us `/forte` is re-timed.

## Concepts touched

[Tag browsing](../../concepts/tag_browsing.md) and [thread title](../../concepts/thread_title.md): used unchanged.

## Verification and recovery plan

- `./v3 test --smoke ForteBoardReaderTest` plus the Forte `LocalAppSmokeTest` cases and a new `TagGrouping` test.
- A node test that sorts rows by each column with the attributes removed.
- Re-run the local 15,000-thread benchmark and compare.
- Not checkable here: qdb.us after deployment (needs the maintainer's deploy). Full suite not run.

Starting revision and branch: `c3e9a0b` on `main`; branch `forte-slim`.

Planning commit: `0362cd8`.

## Execution history

- 2026-12-11: Plan written after the diagnosis and the baseline benchmark; no implementation edits yet.
- 2026-12-11: `TagGrouping::byTag()` tracks seen thread IDs per tag. Output is unchanged; `TagsIndexMemoryTest`, which compares against it, still passes.
- 2026-12-11: Added `ThreadRepository::fetchListThreads()`; `iterateThreads()` and `boardRowsSql()` take a without-body option. `fetchThreads()` and its other callers are unchanged. Forte loads the selected thread with `byId()`.
- 2026-12-11: List rows are one line each without `data-paned-sort-*`. `paned_board_reader.js` reads sort values from the cells, once per sort rather than per comparison.
- 2026-12-11: Discovery. Which change did the work, measured on the local 15,000-thread benchmark: with only `byTag()` fixed, a render took 0.72 s (from 8.5 s). In place, with full thread rows, `byTag()` was about 7 s of the 8.5 s, far more than the 1.65 s it took on bare rows. Slimmer rows took it to 0.54 s and 13.1 MB to 7.95 MB. Leaving out bodies changed little here, because the synthetic quotes are short; it matters for memory on real data.
- 2026-12-11: Correction. A first version moved sorted rows through a `DocumentFragment`. In Chromium that made each sort click 2.5–5 s against 1–2 s before. Profiling showed the fragment move took about 3.5 s for 15,000 rows, against 0.4 s for moving rows in place. Reverted to moving rows in place; sort timing is back to the old level.

## Outcome

Delivered as planned. Measured locally with the test fixture plus 15,000 synthetic threads:

| | Before | After |
| --- | --- | --- |
| `/forte` server response | 4.7 s, 13.7 MB | 0.49 s, 8.3 MB |
| Benchmark render (`Application`, best of 2) | 6.2–8.5 s, 13.1 MB | 0.54–0.59 s, 7.95 MB |
| Chromium page load, desktop / phone | 6.2 s / 10.2 s | 1.9 s / 2.3 s |
| Sort click, desktop | 1.0–2.2 s | 1.0–2.2 s |

The sort click is still 1–2 s on 15,000 rows. Almost all of that is the browser laying out the moved rows, which only a device-side list with virtual scrolling fixes (the next cycle). qdb.us's home page (4 s) uses `fetchThreads()` and was out of scope.

## Verification

- Passed: `./v3 test --smoke ForteBoardReaderTest` (smoke set plus Forte board tests, 529 passed), including three new tests: folder counts stay linear on 20,000 threads, list rows leave out bodies but otherwise match, and the sort reads values from cells.
- Passed: `./v3 test --smoke` with the Forte `LocalAppSmokeTest` cases (tag browsing, initial page omits unselected content, memory limit with a large thread, detail API, reply likes, private routes), `TagsIndexMemoryTest` and `BoardListingQueryTest` (534 passed), before the final sort change. The final change touches only browser code, so those PHP tests do not cover it; the browser checks below do.
- Passed: Chromium, desktop 1280×800 and phone 390×844, 15,000 threads. Each column sorts in the right order, selecting a row loads its body, no page errors, and screenshots match the old code.
- Not run: the full suite.
- After deployment (maintainer, 2026-12-13): qdb.us `/forte` answered in 2.37 s to first byte with 7.9 MB (7,924,359 bytes), down from 23–42 s and 12.9 MB.

## Final review

The diff touches only the Forte board's query use, folder grouping, row template, client sort and tests. `fetchThreads()` and the users reader's sort attributes are unchanged. Storage changes: none. No new component.

Commit/merge/publication status: planning commit `0362cd8`, completion commit `29e1394` on branch `forte-slim`; merged as PR #649 and deployed to qdb.us.

## After deployment

2026-12-13, maintainer on qdb.us: `/forte` now answers in 2.37 s and sends 7.9 MB. In the browser the board still takes a few seconds, and the third pane (the selected thread) shows only once the whole page has loaded, so it sits at two panes for a while. The content pane comes after the 15,000 list rows in the HTML, so the browser can't draw it until the list has arrived. Both go to the next cycle, which moves the Forte board onto device-side lists (cycle `forte_device_list`).

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
