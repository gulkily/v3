> **Feature plan:** [Step 1](./forte_device_list_step1_solution_assessment.md) · [Step 2](./forte_device_list_step2_feature_description.md) · [Step 3](./forte_device_list_step3_development_plan.md) · [Step 4](./forte_device_list_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/forte_device_list; ledger [`docs/plans/effort_ledger/forte_device_list.md`](../effort_ledger/forte_device_list.md); standing P2 enrollment
Extended estimates: enabled
Branch: `forte-device-list`, fast-forwarded from `e6fe7de` to `34059bc` (Approved Step 3)
Planning history: Step 1 approved `e6fe7de`; Step 2 approved `230c863`; Step 3 approved `34059bc`. Contents checked.
Status: Stages 1–7 done; Stage 8 in progress: in-repo part done, PR #662 open, deploy and replay pending

**Cycle estimate: 1.10** (Step 4 entry: Step 3 projection reaffirmed, unchanged)

# Step 4: Implementation Summary — Forte board list on the device

Storage changes: none.

Stage estimates below are copied from Step 3 (rater Claude, 2026-12-13, R1, exposed). Copying is not a new rating.

## Stage 1 - iPhone memory probe

**Original estimate: 0.10**

- Changes:
  - None in the repository. The probe is a private page, kept outside the repository ("Forte memory probe", published 2026-12-13).
  - It builds 14,903 rows of made-up data with 22 tag sets as JSON text (2.01 MB, against 1.9 MB measured on qdb.us). It parses the text into columns and draws a windowed list.
  - "Run the test" sorts five times and scrolls to the end. A tab-load counter in session storage shows whether Safari reloaded the page.
- Verification:
  - Headless Chromium, 390 px wide: passed. Parse 81 ms; sorts 5–9 ms; 16 rows drawn; heap 13 MB; no script errors.
  - Ilya's iPhone (iOS 18.7, Safari 26.5), 2026-12-13: passed. Reloads mid-test 0; run 2.7 s; parse 24 ms; sorts 4/3/5/24/8 ms; 9 rows drawn; heap not reported by Safari.
  - An earlier run on probe version 1 scrolled one screenful at a time and took several minutes on the phone's small list strip. The tab held the data throughout without reloading.
- Notes:
  - "Add another copy" adds a further 14,903 rows, to show how much headroom the iPhone has.
  - Safari doesn't report heap size, so the mid-test reload counter is the pass signal there.
  - Probe fixes during the run (versions 2–4): count only reloads during a test, jump through the list in 60 steps, and show the result above the readout where the phone shows it.
  - The "Add another copy" headroom check was not run.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.10** (three probe fixes, offset by no repository changes)

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - List data endpoint

**Original estimate: 0.15**

- Changes:
  - New `src/ForumRewrite/Http/ForteThreadList.php`: compact rows (id, title, author, date, replies, score, tags), the one list sort, and the endpoint body. Titles use the same expression as `TemplateRenderer`'s `threadTitle`; tags follow the row template's rule.
  - The sort compares strings byte by byte after lower-casing and numbers by value. Ties keep list order, and a descending sort reverses the ascending one, as `applySort` did. Strings no longer compare as numbers ("9" now sorts after "10"), which the browser can't copy.
  - `score` is now a server sort column too; before, only the browser sorted by score.
  - `ForteBoardController`: `board()` sorts through `ForteThreadList`; new `threadList()`; the old private `resolveSort`/`sortValue` are gone.
  - `RouteServices::sendRevalidatedJson()`: ETag over the body, `Cache-Control: private, no-cache`, `Vary: Cookie`, 304 on a match. It mirrors `sendFeed`.
  - `/api/forte_thread_list` routed in `Application.php` and listed in `ApiRouteCatalog.php`.
- Verification:
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest ApiRouteCatalogTest LocalAppSmokeTest::testForteThreadDetailApiRendersOneRequestedThread LocalAppSmokeTest::testForteInitialPageOmitsUnselectedThreadContent`: 529 run, 529 passed (smoke set included). Full suite not run.
  - New `ForteThreadListTest`: sort ties and direction, text comparison, sort resolution, shared tag sets, endpoint order equal to the `/forte` page, and 304 on a matching ETag.
  - Size at qdb.us scale (14,903 synthetic rows): 2.22 MB JSON, 0.46 MB gzipped; subject sort 27 ms in PHP. Real titles measured 0.66 MB gzipped in Step 1.
  - Members-only access: inspected, not tested. `membersOnlyRequestAllowed` denies every path not on its list to unapproved viewers, and the endpoint isn't on it, the same as `/api/forte_thread_detail`. Step 3 planned a guest test; it was dropped as duplicating that gate's own tests.
- Notes:
  - The payload is JSON, like the other Forte APIs. It is a wire format, not a record, so the `Key: value` rule doesn't apply.
  - The browser sort (Stage 6) compares UTF-16 strings; it differs from PHP's byte order only for characters beyond U+FFFF against U+E000–U+FFFF. Accepted.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - Server window and pane order

**Original estimate: 0.15**

- Changes:
  - `ForteBoardController::board()` passes a window of `WINDOW_ROWS` (100) rows of the current folder, in the current sort. A deep-linked `?selected=` thread sits mid-window (`windowStart()`).
  - Folder counts and the status line still count every thread: `forte_board.php` takes `totalThreadCount` and `folderThreadCount` instead of counting the rows it renders.
  - `paned_board_thread_list.php`: the list body records `data-paned-list-size` (rows in the folder) and `data-paned-list-start`.
  - `paned_board_reader.js`: while the page holds only a window, folder, sort and Back changes load the page for the new state (`listIsPartial()`). This interim step goes away in Stage 6. Boards of 100 threads or fewer behave as before.
  - Pane order: not changed (see Notes).
- Verification:
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest`: 538 run, 538 passed (smoke set included). Full suite not run.
  - New `ForteThreadListTest::testBoardPageCarriesAWindowAroundTheSelectionAndCountsEveryThread` (250 extra threads): first 100 rows in list order; total counts; a date-sorted deep link to row 201 gives rows 151–250 with it selected; the `#quotes` folder gives its 83 rows and "Showing 83 of N".
  - Screenshots: not taken; the layout is unchanged. Stage 6 checks first paint in the browser.
- Notes:
  - **In-scope refinement, recorded:** Step 3 planned to put the content pane ahead of the list in the HTML. With 100 rows, the list is now about 15 KB, so the content pane already arrives with it, and the two-pane wait came from 15,000 rows ahead of it. Keeping the HTML order keeps Tab and screen-reader order (folders, list, content). The outcome, three panes at once, is unchanged; Stage 6 verifies it.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.10** (smaller: no pane reordering or theme screenshots)

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - Links without scripts

**Original estimate: 0.15**

- Changes:
  - `paned_board_thread_list.php`: each row is a link to its `?selected=` address, keeping folder and sort. Sort headers are links to the other direction, or to the column's first direction. A windowed list ends with "Showing 1–100 of N · All threads", linking to `/threads/` or the folder's `/tags/<tag>/` page.
  - `paned_folder_tree.php`: folders are links that keep the sort.
  - `ForteThreadList::boardUrl()` and `sortHeaderUrl()` build these addresses in the reader's own parameter order (`urlForState`).
  - `paned_board_reader.js`: a plain click on a row, folder or sort header is handled in place, as before. A modified or middle click follows the link. While the list is windowed, folder and sort clicks follow their links.
  - `paned_toolbar.php`: New, Reply, Prev, Next, Refresh and the zoom buttons are `requires-script`.
  - `forte.css`: link rows and folders read as list items. Selected rows keep their colours despite `.paned-window a { color: inherit }`. The sort-button rule now matches links too.
  - `site.css`: the `scripting: none` rule uses `!important`. Without it, Forte's toolbar buttons and the like button (`.reaction-like`) stayed visible.
- Verification:
  - `node tests/browser/nojs_basic_access.mjs` (Chromium 1243, scripts off): passed, with a new Forte journey. Sort by Subject, open `#general`, open a thread through its row; content pane shows the body; no visible script-only buttons.
  - Scripted check, 151 threads, scripts on, 1280 and 390 px wide: a row click selects in place and loads the content pane; the selected row is white on navy; the closing line reads "Showing 1–100 of 151"; a sort click on the windowed list loads the sorted page. No script errors. Screenshot reviewed.
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest` plus the eight Forte `LocalAppSmokeTest` methods: 538 run, 538 passed. The window test now checks sort, folder and closing-line links. Full suite not run.
- Notes:
  - **Pre-existing failures fixed** (both failed at `f4cf867` before this stage's changes, so fixed as part of the work):
    - `nojs_basic_access.mjs` clicked the post menu's Reply link, which the basic layer hides (`LayerSetting` advanced). The step now opens the link's address.
    - The thread page's Like button showed without scripts; `.reaction-like` set `display: inline-flex` over the `scripting: none` rule. Fixed by the `!important` above.
  - Row links keep the folder and sort the page loaded with. Stage 6 draws rows from data and gives them current addresses.
  - `tests/ForteBoardReaderTest.php`: mock click events gained `preventDefault`.
  - Local setup only: `node_modules/playwright-core` linked to the workspace's global copy (ignored by Git).
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.20** (two pre-existing no-JS failures found and fixed)

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 5 - Forte row render definition

**Original estimate: 0.15**

- Changes:
  - New `templates/definitions/forte_row.html`, compiled by `./v3 render-definitions` into `templates/partials/forte_row.php` and `forumRender.definitions.forte_row`. It draws from a compact row (`ForteThreadList::rows`) plus `href`, `tagList`, `selected` and `tabStop`, so no value is a server piece.
  - New twinned helper `relativeTime`: `$relativeTimestamp` in PHP (`renderRelativeTimestampHtml`), `relativeTimestamp` in `public/assets/render/helpers.js`. Registered in `HelperRegistry`.
  - `paned_board_thread_list.php` renders each row through the definition. `ForteBoardController` passes the window as compact rows (`listRows`); the template's own title, author and tag closures are gone.
  - `AGENTS.md`: `forte_row` added to the list of compiled rows.
- Verification:
  - `./v3 render-definitions --check`: passed.
  - `V3_UPDATE_RENDER_GOLDEN=1 ./v3 test --smoke RenderDefinitionsGoldenTest`, then `./v3 test --smoke RenderDefinitionsParityTest RenderDefinitionsGoldenTest RenderDefinitionCompilerTest`: 524 run, 524 passed (smoke set included). Full suite not run.
  - Four new saved rows reviewed by eye: plain, selected tab stop, escaping (title, author, id, tags, an unreadable date), no tags and no date.
  - Parity probes for `relativeTime` at 18 ages and inputs, from 0 seconds to 400 days, across each unit boundary, plus empty and unreadable dates: PHP and browser output identical.
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest`: 538 run, 538 passed; the page's rows are unchanged.
- Notes:
  - Dates in saved rows are older than a week, so the saved HTML doesn't change with the clock.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 6 - Windowed list from the data

**Original estimate: 0.25**

- Changes:
  - `paned_board_reader.js`, new "whole list on the device" section. When the page holds only a window, the reader fetches `/api/forte_thread_list` with `cache: "no-cache"`, so the browser revalidates. The fetch has a 20-second timeout. The reader checks the format, then keeps the list as columns.
  - Drawing: rows go in a `paned-list-rows` holder (`role="none"`) inside the list body. The holder's padding stands for the rows not drawn. Padding on the list body itself stretched the pane, because padding can't shrink. Only the rows near the screen plus 20 above and below are drawn, through `forumRender.definitions.forte_row`, with current folder and sort in each row's link.
  - The visible part is measured against the viewport, so the same code works when the list scrolls in its pane (desktop) and with the page (phone). Any scroll redraws once per frame. A `ResizeObserver` re-measures the row height after zoom or resize.
  - Sorting (`deviceSort`) follows `ForteThreadList::sort`: lower-cased text or numbers, ties in list order, descending as the reverse. Folders (`deviceSelectFolder`) filter by the shared tag sets; the status line counts from the data.
  - Takeover: the first row on screen keeps its exact position, and the closing line hides. Relative dates use the list response's `Date` header as the clock, so they match the server's.
  - Failure: the closing line says the list didn't load (or "Couldn't reach the server" for a network failure) and that the rows above still work. It offers Retry, with a closed Details disclosure from `ForumFailureDetails` (step, status, error, time waited).
  - `ForteBoardController`: the page loads `render/helpers.js` and `render/definitions.js` before the reader.
  - Boards that fit in the page keep today's in-page code path.
  - New `tests/Support/forte_list_fixture.php`: writes N thread records and rebuilds (15,000 in under 3 s). New `tests/browser/forte_device_list.mjs`.
- Verification:
  - `node tests/browser/forte_device_list.mjs` (15,000 threads, Chromium 1243): passed.
    - The page carries 100 rows in 81 KB.
    - At 1280 and 390 px, with the list held back and then released, the first ten rows keep their exact positions.
    - Subject sort: 5–7 ms at 1280 px, 8–12 ms at 390 px, from click to the next frame. 60 and 38 rows drawn.
    - The `#best` folder gives 300 rows and "Showing 300 of 15001 threads". Scrolling to the end draws the last row of the sort.
    - A 500 on the list leaves the page rows working: a row opens its thread. The closing line shows Retry and Details naming `forte thread list` and status 500; Retry then takes over.
    - A second visit sends `If-None-Match` and transfers no list body (304).
  - `./v3 test --smoke ForteThreadListTest ForteBoardReaderTest`: 538 run, 538 passed. Full suite not run.
- Notes:
  - Under Playwright routing the browser cache is off, so the 304 check runs in a context without routes. Chromium reports the revalidated response as 200; the check counts transferred body bytes instead.
  - Keyboard, Previous/Next, deep links and screen-reader positions on the windowed list are Stage 7.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.30** (the padding/pane interaction and phone page scrolling took a second design pass)

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 7 - Keyboard, selection and history parity

**Original estimate: 0.20**

- Changes:
  - `paned_board_reader.js`, on the device list:
    - Up and Down move through the whole folder and draw ahead of focus.
    - Previous/Next follow the whole folder.
    - A `?selected=` deep link, or Back, brings the thread's row on screen and selects it.
    - Preloading picks the four nearest neighbours either side, drawn or not.
  - `forte_row.html`: optional `position` and `setSize` give `aria-posinset`/`aria-setsize`, so screen readers hear "9,001 of 15,001". The browser and the server window both send them. New saved row `forte_row_positioned`.
  - New thread and reply: after posting, the page loads again, which revalidates the list; no extra request is needed. PF-20261212-B08 (the stall before that load) is unchanged.
- Verification:
  - `node tests/browser/forte_device_list.mjs`, parity part (15,000 threads), passed in Chromium 1243 and Firefox (Playwright 1543, `FORTE_BROWSER=firefox`):
    - Deep link to row 9,001: selected, on screen, position 9001 of 15001, content loaded.
    - 80 ArrowDown presses past the drawn window: focus, selection, address and position follow. Five ArrowUp: focus and content follow.
    - Next, Next, Prev move along the whole list.
    - Sort by Score, open `#irc`, Back twice: sort, folder and selection restored at each step.
  - The rest of the check (takeover, sort timing, folders, failure, 304) passed again in Chromium. It runs only in Chromium.
  - `forte_activity_parity.mjs`, `forte_activity_load_more_position.mjs`, `nojs_basic_access.mjs`, `board_compose_focus.mjs`: passed.
  - `V3_UPDATE_RENDER_GOLDEN=1 ./v3 test --smoke RenderDefinitionsGoldenTest RenderDefinitionsParityTest ForteThreadListTest ForteBoardReaderTest`: 538 run, 538 passed; only the new saved row was written. `./v3 render-definitions --check` passed. Full suite not run.
- Notes:
  - **Pre-existing failure fixed:** `board_compose_focus.mjs` failed at the cycle's base (`34059bc`, checked in a separate worktree). Add location's "why unavailable" help (`.post-location-why`) added a third summary to the composer. The check now leaves that control's help out of its count.
  - Firefox came from a Playwright download into the session scratch area, not the repository.
- Estimate details: original scope as Step 3; no revision.

**Retrospective stage work: 0.20**

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 8 - Deploy and replay on Ilya's devices

**Original estimate: 0.10**

- Changes (in-repo part):
  - `docs/concepts/render_definitions.md`: Forte's `forte_row` drawn from compact list data.
  - `docs/concepts/no_script_presentation.md`: Forte's links, and the `!important` rule.
  - `docs/plans/device_first_checklist.md`: a related-work line. Forte reads `/api/forte_thread_list`, not the snapshot, and can switch once `background_sync` keeps whole lists.
- Verification:
  - Local links in the three changed docs resolve: passed.
  - Pending, after Ilya merges and deploys:
    - On qdb.us: `/forte` HTML under 300 KB; list data under 0.75 MB gzipped; a repeat visit transfers under 5 KB for the list; three panes paint together; first-byte time recorded separately.
    - Ilya's desktop Firefox: open Forte from the navbar, sort twice, open a folder, scroll to the end.
    - Ilya's iPhone: the same, with no reload.
- Notes:
  - Stage 8 and the cycle stay open until those checks come back. Local Chromium and Firefox results do not stand in for them.
- Estimate details: original scope as Step 3; no revision. Retrospective: pending.

*— Claude · 2026-12-13 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
