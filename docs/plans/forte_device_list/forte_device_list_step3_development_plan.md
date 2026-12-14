> **Feature plan:** [Step 1](./forte_device_list_step1_solution_assessment.md) · [Step 2](./forte_device_list_step2_feature_description.md) · [Step 3](./forte_device_list_step3_development_plan.md) · [Step 4](./forte_device_list_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/forte_device_list; ledger [`docs/plans/effort_ledger/forte_device_list.md`](../effort_ledger/forte_device_list.md); standing P2 enrollment
Extended estimates: enabled
Follows: [forte_slim](../forte_slim/forte_slim_one_shot.md); related epic: [device-first reading](../device_first_checklist.md)
Branch: `forte-device-list`, from `e6fe7de`; Step 2 approved at `230c863`
Status: Step 3 written 2026-12-13; approved 2026-12-13 ("approved step 3")

**Cycle estimate: 1.10**

# Step 3: Development Plan — Forte board list on the device

Storage changes: none. The read model, snapshot and schema version stay as they are.

Feedback: none matches. Related: PF-20261212-B08 (Forte stalls after Post, then reloads `/forte`). A smaller page makes that reload cheaper, but this cycle doesn't close the item.

## Completion Contract

- Entry: the navbar Forte link on qdb.us, or a deep link with `?tag=`, `?selected=` or a sort.
- Outcome: folders, 100 rows and the content pane paint together. Sort and folder clicks answer from the list data on the device. Keyboard, selection and history behave as before.
- Without scripts: rows, folders and sort headers are links; one line links to `/threads/` for the rest.
- Recovery: a failed or slow list request leaves the 100 server rows working. A short message offers Retry, with a closed Details disclosure naming the step, error and timeout.
- Deployment: merge, deploy to qdb.us, measure page size, repeat transfer and sort time there.
- Release: Ilya's desktop Firefox check and iPhone replay pass (Stage 8). Local Chromium evidence alone does not release it.

## Key Risks

- **High risk:** iPhone memory with 15,000 rows. Impact: Safari reloads the tab. Early validation: Stage 1's probe on Ilya's iPhone, before Stage 6. Mitigation: compact column data, shared tag sets, about 60 drawn rows; if the probe fails, stop and revisit Step 2.
- **High risk:** windowed rows break keyboard or screen-reader use. Impact: lost parity. Validation: Stage 7's browser check on a 15,000-row fixture. Mitigation: focus moves only between drawn rows, and drawing follows focus; each row states its position and the list size.
- Server window and device order disagree. Impact: a jump at takeover. Validation: Stage 2's parity test. Mitigation: one sort routine on the server feeds both the window and the endpoint; the browser's sort keys come from the same values.
- Stale HTTP cache. Impact: a new thread missing from the list. Mitigation: `Cache-Control: no-cache` with an ETag, so every visit asks the server; a write in Forte asks again.

## Concepts touched

[Render definitions](../../concepts/render_definitions.md) (gains `forte_row`); [no-script presentation](../../concepts/no_script_presentation.md) (Forte joins it); [tag browsing](../../concepts/tag_browsing.md) (used unchanged); *device lists* (still proposed by device_lists; not written here).

## Stage 1 — iPhone memory probe

**Estimate: 0.10**

- Goal: show that an iPhone holds 15,000 rows of list data and a windowed list without reloading.
- Dependencies: none.
- Expected changes: none in the repository. A throwaway page holds synthetic data shaped like qdb.us: 14,903 rows and 22 tag sets. It draws a window of rows, sorts on tap and scrolls end to end. It is published as a private page for Ilya to open.
- Verification approach: Ilya opens it on his iPhone, sorts five times and scrolls to the end, then reports whether the tab reloaded. Desktop Safari Web Inspector reports heap size when available.
- Estimate details: driver: Ilya's time on the device; uncertainty: synthetic titles may be shorter than real ones.
- Risks or open questions:
  - Impact: a pass with synthetic data may not hold with real titles.
  - Early warning / validation: compare the synthetic size with the 1.9 MB measured.
  - Mitigation: pad titles to the measured size.
- Canonical components/API contracts touched: none.

## Stage 2 — List data endpoint

**Estimate: 0.15**

- Goal: `/api/forte_thread_list` returns every thread as compact column data, in the default order, with revalidation.
- Dependencies: none.
- Expected changes: a `threadList()` method in `ForteBoardController.php` that reuses `fetchListThreads`, `applySort` and the title and author rules. The payload holds parallel columns (id, title, author, date, replies, score, tag set index) and a table of tag sets. It is JSON, like other Forte APIs; it is a wire format, not a record. Revalidation uses `HtmlResponseCache::etag` and `requestMatches` with `Cache-Control: no-cache`. Register the route in `Application.php` and `ApiRouteCatalog.php`.
- Verification approach: a new `ForteThreadListApiTest`: shape, row count, order matches `applySort`, 304 on a matching ETag, retracted titles hidden. Payload size on a 15,000-thread fixture.
- Estimate details: driver: keeping one sort routine; uncertainty: low.
- Risks or open questions:
  - Impact: members-only sites would leak titles.
  - Early warning / validation: the test runs as a guest on a closed site.
  - Mitigation: the same access check as `/forte`.
- Canonical components/API contracts touched: `ForteBoardController.php`, `ThreadRepository::fetchListThreads`, `HtmlResponseCache`, `ApiRouteCatalog.php`, `RouteServices::sendJson`.

## Stage 3 — Server window and pane order

**Estimate: 0.15**

- Goal: the page carries 100 rows, and the content pane comes before the list in the HTML.
- Dependencies: Stage 2 (shared sort).
- Expected changes: `board()` passes a 100-row window of the current folder and sort: the first 100, or 100 around `?selected=`. Folder counts and the status line still count every thread. `forte_board.php` places the content pane first; `forte.css` keeps today's visual order on desktop and phone. The list body records the full list size and the window's start.
- Verification approach: `ForteBoardReaderTest` cases for the window, a deep link at row 9,000 and counts. Screenshots of desktop and phone in Word97 and a dark theme match before and after.
- Estimate details: driver: visual order on both layouts; uncertainty: low.
- Risks or open questions:
  - Impact: a selected thread outside the window today would vanish.
  - Early warning / validation: the deep-link test.
  - Mitigation: centre the window on it.
- Canonical components/API contracts touched: `ForteBoardController::board`, `resolveSelection`, `forte_board.php`, `paned_board_thread_list.php`, `forte.css`.

## Stage 4 — Links without scripts

**Estimate: 0.15**

- Goal: a visitor without scripts opens threads, switches folders, sorts and reaches older threads.
- Dependencies: Stage 3.
- Expected changes: rows link to `?selected=`, folders to `?tag=`, sort headers to `?sort=&dir=`, keeping the other parameters. `paned_board_reader.js` intercepts these clicks as it handles the elements today. Below the window, one line reads "100 of 14,903 · All threads" and links to `/threads/` (or the tag page). Script-only toolbar controls get the `requires-script` treatment.
- Verification approach: `tests/browser/nojs_basic_access.mjs` gains a Forte journey; existing Forte browser checks still pass with scripts.
- Estimate details: driver: keeping roles and focus on links; uncertainty: low.
- Risks or open questions:
  - Impact: links inside `role="option"` confuse screen readers.
  - Early warning / validation: check the accessibility tree in the browser test.
  - Mitigation: the row itself is the link, with the option role kept.
- Canonical components/API contracts touched: `paned_board_thread_list.php`, `paned_folder_tree.php`, `paned_toolbar.php`, `site.css` `scripting: none` block.

## Stage 5 — Forte row render definition

**Estimate: 0.15**

- Goal: one definition draws a Forte row on the server and in the browser.
- Dependencies: Stage 4 (final row markup).
- Expected changes: `templates/definitions/forte_row.html`, compiled by `./v3 render-definitions`, used by `paned_board_thread_list.php`. The relative date needs a twin: `relativeTimestamp` in `TemplateRenderer.php` and `helpers.js`. Titles come from the list data.
- Verification approach: `RenderDefinitionsGoldenTest` with reviewed saved HTML, `RenderDefinitionsParityTest`, `./v3 render-definitions --check`.
- Estimate details: driver: the date twin matching to the word; uncertainty: time zones.
- Risks or open questions:
  - Impact: dates differ between server and browser.
  - Early warning / validation: parity test at fixed clock values.
  - Mitigation: both use the same reference time passed in.
- Canonical components/API contracts touched: render definitions compiler, `helpers.js`, `TemplateRenderer.php`.

## Stage 6 — Windowed list from the data

**Estimate: 0.25**

- Goal: Forte takes over the 100 rows, then sorts, filters and counts from the data, drawing only rows in view.
- Dependencies: Stages 1 (passed), 2, 5.
- Expected changes: `paned_board_reader.js` fetches the list with a timeout and keeps it as columns. It draws rows with the compiled `forte_row` into a spacer the full list's height. Sorting and folders work from the columns. Takeover keeps the scroll position and selection, so nothing moves. On failure, it shows the error message with Retry and Details.
- Verification approach: a browser check on a 15,000-row fixture: sort click under 100 ms, DOM rows under 100, no layout shift at takeover, failure path with a blocked request. `ForteBoardReaderTest` updated where it read rows.
- Estimate details: driver: row height on themes and zoom; uncertainty: phone zoom changing row height.
- Risks or open questions:
  - Impact: wrong row height leaves gaps.
  - Early warning / validation: measure a drawn row; recheck on zoom change.
  - Mitigation: one measured height per theme and zoom.
- Canonical components/API contracts touched: `paned_board_reader.js`, compiled `definitions.js`, failure details pattern from `CONTRIBUTING.md`.

## Stage 7 — Keyboard, selection and history parity

**Estimate: 0.20**

- Goal: everything that worked on 15,000 HTML rows works on the windowed list.
- Dependencies: Stage 6.
- Expected changes: Up and Down move through the data and draw ahead of focus. Click selection, Previous/Next, `?selected=`/`?tag=`/sort history and Back work from the data. Rows carry their position and the list size. New thread and reply ask for the list again.
- Verification approach: extend the browser check: arrow from row 1 to 200, Previous/Next across the window edge, Back after sort and folder, deep link at row 9,000, screen-reader names. Existing `board_compose_focus.mjs` passes.
- Estimate details: driver: focus across redraws; uncertainty: Firefox focus differences.
- Risks or open questions:
  - Impact: focus lost when a row is redrawn.
  - Early warning / validation: run the check in Firefox and Chromium.
  - Mitigation: redraw keeps the focused row's element.
- Canonical components/API contracts touched: `paned_board_reader.js` selection, `paneCache`, `urlForState`.

## Stage 8 — Deploy and replay on Ilya's devices

**Estimate: 0.10**

- Goal: show the outcome on qdb.us, where it was reported.
- Dependencies: Stages 1–7; PR merged and deployed by Ilya.
- Expected changes: concept updates for render definitions and no-script presentation; a line in the device-first checklist. Measurements in the Step 4 summary.
- Verification approach: on qdb.us, HTML size under 300 KB, list data under 0.75 MB gzipped, repeat transfer under 5 KB, three panes together. Ilya replays on desktop Firefox and on his iPhone: open Forte, sort twice, scroll to the end, no reload.
- Estimate details: driver: waiting on deploy; uncertainty: production server time.
- Risks or open questions:
  - Impact: first byte stays slow because the server still sorts every thread.
  - Early warning / validation: record first-byte time separately.
  - Mitigation: report it; server time is out of scope.
- Canonical components/API contracts touched: concept files, `device_first_checklist.md`.

## Effort snapshot

Study `railspike-effort`, cycle `v3/forte_device_list`, checkpoint Step 3 handoff, 2026-12-13 UTC, rater Claude (single, exposed to Steps 1–2). Scope v2 from `e6fe7de`; reference R1. **1.10**, up from 1.05: the date twin and the no-JS sort links are new understanding. Stage estimates are judged separately and not summed. Eight stages is the limit; split point if needed: Stages 1–5 (endpoint, window, links, definition) and 6–8 (windowed list).

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
