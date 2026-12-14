> **Feature plan:** [Step 1](./forte_device_list_step1_solution_assessment.md) · [Step 2](./forte_device_list_step2_feature_description.md) · [Step 3](./forte_device_list_step3_development_plan.md) · [Step 4](./forte_device_list_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/forte_device_list; ledger [`docs/plans/effort_ledger/forte_device_list.md`](../effort_ledger/forte_device_list.md); standing P2 enrollment
Extended estimates: enabled
Follows: [forte_slim](../forte_slim/forte_slim_one_shot.md); related epic: [device-first reading](../device_first_checklist.md)
Branch: `forte-device-list`, from `e6fe7de` (Approved Step 1, Option A)
Status: Step 2 written 2026-12-13; approved 2026-12-13 ("approved step 2"); open question 1 left at its default (link to `/threads/`)

**Cycle estimate: 1.05**

# Step 2: Feature Description — Forte board list on the device

Storage changes: none

## Problem

On qdb.us (14,903 threads), `/forte` sends every thread as an HTML row: 7.9 MB, 2.37 s to first byte. The content pane waits for all of it, and each sort click re-lays out 15,000 rows (1.2–1.6 s).

## User stories

- As a reader on qdb.us, I want all three panes on first paint so that I can start reading at once.
- As a reader, I want sorting and folder switching to answer instantly so that the list feels local.
- As a keyboard user, I want the arrow keys, selection and screen-reader announcements to work as they do today.
- As a reader without scripts, I want to open threads, switch folders and reach older threads through ordinary links.
- As a returning reader, I want the list to come from my device and only check the server for changes.
- As Ilya on his iPhone, I want to scroll and sort all of qdb.us without the tab reloading.

## Core requirements

1. The server sends the folders with their counts, the content pane, and a window of 100 rows, in that order. The window is the first 100 rows of the current folder and sort, or the 100 rows around a deep-linked `?selected=` thread.
2. A new endpoint returns the whole list as compact data. The browser keeps it in HTTP cache and revalidates on every visit, so an unchanged list costs one small "not modified" reply.
3. Forte draws only the rows in view, from a new Forte row render definition. Sorting, folder switching and counts work from the data. Taking over the 100 server rows causes no visible change.
4. Parity with today: Up and Down keys in the list and folders, click and keyboard selection, `?selected=`/`?tag=`/sort addresses and history, Previous/Next, reply and new-thread compose. Rows announce their position in the whole list.
5. Without scripts, rows, folders and sort headers are ordinary links the server answers. Below the window, one line links to the basic board (`/threads/`), which already pages.

## Delivery scope

- Work type: application change.
- Out of scope: the offline snapshot (Option B), offline Forte, other Forte pages (Activity, Users), server time to first byte beyond what the smaller page gives.

## Completion boundary

- Entry: opening `/forte` on qdb.us, from the navbar or a deep link.
- Outcome: three panes on first paint; sort and folder clicks answer from the data.
- Recovery: if the list request fails or times out, the 100 server rows stay usable. A short message offers Retry, with a closed Details disclosure naming the step and error.
- Release: deployed to qdb.us and checked by Ilya on desktop and iPhone.

## Known user and environment

Ilya, on qdb.us: desktop browser (Firefox) and iPhone. Ordinary entry is the navbar Forte link. On the iPhone, the failure to handle is the tab reloading or freezing under memory pressure. If it happens, Ilya can still read the 100 server rows and use Retry. Evidence: his replay on the iPhone, opening Forte, sorting twice and scrolling to the end without a reload. Local Chromium measurements do not satisfy this.

## Risks

- **iPhone memory with 15,000 rows.** Impact: tab reloads. Validate first, with a throwaway page that loads the qdb.us list data on the iPhone. Mitigation: keep rows as compact records, draw about 60 elements, and share tag sets (22 on qdb.us).
- **Windowed list breaks keyboard or screen readers.** Impact: lost parity. Validate with the existing browser checks plus a 15,000-row fixture. Mitigation: focus moves to drawn rows only; each row carries its position and the list size.
- **Server window and device data disagree.** Impact: a visible jump on takeover. Mitigation: revalidate before takeover; the server and device sort by the same rules, checked by a parity test.
- **No-JS links change the markup scripts read.** Impact: broken click handling. Mitigation: scripts intercept the links; `tests/browser/nojs_basic_access.mjs` gains a Forte journey.

## Shared component inventory

- `ForteBoardController.php` (`resolveSelection`, `resolveSort`, `applySort`): reuse for the window and the endpoint, so both sort alike.
- `paned_board_thread_list.php` and `paned_board_reader.js`: extend; the row becomes a render definition in `templates/definitions/`, compiled by `./v3 render-definitions`.
- `paned_folder_tree.php`, `TagGrouping::byTag`: reuse for counts.
- `/api/forte_thread_detail`: reuse unchanged for selection.
- `HtmlResponseCache::requestMatches` (used by `AtomFeed.php`): reuse for revalidation.
- `ApiRouteCatalog.php`: register the new endpoint.
- `public/assets/site.css` `scripting: none` block: reuse for script-only controls.
- New: the list endpoint and the windowed drawing. Nothing existing draws part of a long list.

## Concepts touched

[Render definitions](../../concepts/render_definitions.md) (gains a Forte row); [tag browsing](../../concepts/tag_browsing.md) (used); [no-script presentation](../../concepts/no_script_presentation.md) (Forte joins it); *device lists* (proposed by device_lists; first user here).

## User flow

1. Ilya taps Forte. Folders, 100 rows and the newest thread's content paint together.
2. In the background, Forte revalidates the list data and takes over the rows.
3. He clicks the Score header. The list re-sorts at once and keeps his selection.
4. He picks a folder, arrows down, and opens a thread. The content pane loads it.
5. Tomorrow he returns. The list draws from his device after a "not modified" reply.

## Success criteria

- qdb.us `/forte` HTML is under 300 KB; the list data is under 0.75 MB gzipped, and a repeat visit transfers under 5 KB for it.
- All three panes paint together, before the list data arrives.
- A sort or folder click with 15,000 rows finishes in under 100 ms on desktop.
- Existing Forte browser checks pass; a new check covers 15,000 rows, keyboard and no-JS.
- Ilya's iPhone replay passes without a reload.

## Open question

1. No-JS beyond 100 rows: link to `/threads/` (default) or add Forte paging? Paging adds about 0.1.

## Effort snapshot

Study `railspike-effort`, cycle `v3/forte_device_list`, checkpoint Step 2 handoff, 2026-12-13 UTC, rater Claude (single, exposed to Step 1). Scope v2 from `e6fe7de`; reference R1. **1.05**, up from 1.00: no-JS links and the deep-link window are new understanding of Option A's parity, not new scope. At the limit; if Step 3 runs over, split the windowed list (A1) from the endpoint and caching (A2).

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
