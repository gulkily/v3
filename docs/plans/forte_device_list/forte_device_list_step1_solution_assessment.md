> **Feature plan:** [Step 1](./forte_device_list_step1_solution_assessment.md) · [Step 2](./forte_device_list_step2_feature_description.md) · [Step 3](./forte_device_list_step3_development_plan.md) · [Step 4](./forte_device_list_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/forte_device_list; ledger `docs/plans/effort_ledger/forte_device_list.md` (written at approval); standing P2 enrollment
Extended estimates: enabled
Follows: [forte_slim](../forte_slim/forte_slim_one_shot.md); related epic: [device-first reading](../device_first_checklist.md)
Status: Step 1 written 2026-12-13; approved 2026-12-13 ("approved step 1"), Option A

**Cycle estimate: 1.00** (recommended Option A)

# Step 1: Solution Assessment — Forte board list on the device

## Original Query

From the forte_slim handoff: "The real fix for 15k rows is the next cycle we discussed: Forte's board list moves onto device-side lists, with the full thread list downloaded in the background and virtual scrolling. Sorting is still 1–2 s per click, all of it the browser laying out the rows, and only that change fixes it."

Ilya, 2026-12-13: "please write step 1 for this". Also: "testing on the frontend, the board view takes a few seconds to load, and the third pane does not appear until the page is loaded fully (it's just two panes for a bit)".

## Understood Intent

On qdb.us (14,903 threads), `/forte` should paint all three panes at once, and sorting, folders and selection should answer from data the device already holds. The device keeps the list for the next visit.

Problem: Forte sends every thread as an HTML row, so the page is 7.9 MB, the third pane waits for all of it, and each sort re-lays out 15,000 rows.

## What we found

Read at `main` `ade2808`, after forte_slim (#649).

- qdb.us after deployment: 2.37 s to first byte, 7.9 MB (Ilya, 2026-12-13).
- The content pane comes after the list in `forte_board.php`, so it can't paint until all 15,000 rows have arrived. That is the two-pane wait.
- The whole list as compact data (id, title, author, date, replies, score, tags) is 1.9 MB, or 0.66 MB gzipped, for qdb.us. There are 22 distinct tag sets.
- Local, 15,000 threads, Chromium: a sort click takes 1.2–1.6 s. Adding `content-visibility: auto` to rows cut that to 0.4–0.7 s, but page load went from 1.9 s to 3.1 s.
- The offline snapshot holds the 200 newest threads (`PublicOfflineSnapshotBuilder::DEFAULT_THREAD_LIMIT`), not a whole list.
- Render definitions (PR #628, merged) compile one row definition into PHP and JavaScript. A Forte row could be one.
- Selection already loads thread bodies with `/api/forte_thread_detail`.

## Concepts touched

[Render definitions](../../concepts/render_definitions.md) (used unchanged, A and B); [tag browsing](../../concepts/tag_browsing.md) (used unchanged); *device lists* (proposed by device_lists; A and B give it a first user).

## Option A — List data endpoint, drawn on the device

**Estimate: 1.00**

Storage changes: none

The server renders the folders, the first 100 rows of the current folder and sort, and the content pane, with the content pane ahead of the list in the page. A new endpoint returns the whole list as compact data. The browser keeps it in HTTP cache with revalidation, so a later visit draws at once and then checks for changes. Forte draws only the rows in view from that data, using a render definition for the row. Sorting, folder switching and counts all work from the data.

- Pros: three panes on first paint; page about 100 rows; sorting at memory speed; works for every Forte site.
- Cons: a second list path beside the snapshot until the snapshot holds whole lists. Driver: windowed list with keyboard and selection parity. Uncertainty: iPhone memory with 15,000 rows.

## Option B — Whole list in the offline snapshot

**Estimate: 1.60**

Storage changes: snapshot file only (a list table of every thread; `snapshot_version` bump). Read model: none.

Like A, but the list comes from `snapshot.sqlite3` through `sql-wasm.js`. Forte queries the snapshot for sorts and folders, and works offline.

- Pros: one data source with the device-first epic; Forte offline.
- Cons: waits on snapshot download and updates (epic item 3, `background_sync`); the WebAssembly reader loads before the first sort. Driver: snapshot builder changes. Uncertainty: snapshot size on qdb.us.

## Option C — Same HTML, cheaper for the browser

**Estimate: 0.25**

Storage changes: none

Move the content pane ahead of the list in the page, and mark rows with `content-visibility: auto` so the browser skips rows out of view.

- Pros: small; fixes the two-pane wait; sorting about twice as fast.
- Cons: still 7.9 MB per visit; load measured slower; nothing kept on the device.

## Recommendation

Option A. It ships on its own, fixes both reports, and keeps the list on the device. C's pane reordering is part of it, so C isn't needed separately. Once `background_sync` keeps a whole-list snapshot, Forte can switch its data source to the snapshot (B) without changing how it draws. At 1.00 it fits one cycle; if Step 2 grows past that, split the windowed list (A1) from the endpoint and caching (A2).

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
