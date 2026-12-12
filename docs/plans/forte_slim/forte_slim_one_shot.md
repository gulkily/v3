# Forte board on large sites — one-shot

Cycle: `v3/forte_slim`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Predecessor: [Forte board memory-safe thread loading](../forte_board_memory_safe_thread_loading/).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/forte_slim.md)

Extended estimates: enabled (no real alternatives or work units here, so no unit estimates)

**Cycle estimate: 0.30 (intake; scored after inspecting the Forte board code and timing qdb.us, so not fully prospective)**

Status: plan written; next permitted action: planning commit, then implementation.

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

Planning commit: pending.

## Execution history

- 2026-12-11: Plan written after the diagnosis and the baseline benchmark; no implementation edits yet.

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
