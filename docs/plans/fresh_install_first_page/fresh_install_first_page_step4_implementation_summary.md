> **Feature plan:** [Step 1](./fresh_install_first_page_step1_solution_assessment.md) · [Step 2](./fresh_install_first_page_step2_feature_description.md) · [Step 3](./fresh_install_first_page_step3_development_plan.md) · [Step 4](./fresh_install_first_page_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./fresh_install_first_page_debug_log.md)

Effort study: `railspike-effort` / `v3/fresh_install_first_page`; host ledger [fresh_install_first_page.md](../effort_ledger/fresh_install_first_page.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Step 4 entry projection: **0.6**, Step 3 reaffirmed (2026-12-09). Planning gate: Steps 1–3 approved and committed (`82d5bdc`, `82c4c30d`, `6d826d21`); `origin/main` (`bafb0b6`) merged in `7795c885` with no conflicts in this cycle's files.

# Step 4: Implementation Summary — Fresh install first page

## Stage 1 - Fresh rule and routing

**Original estimate: 0.2**
**Retrospective stage work: 0.2**

- Changes:
  - New `src/ForumRewrite/Support/FreshLocalCopy.php`: `isFresh()` is true when `LastImportSummary::read()` is null and the read model has no thread besides `root-001`. Any read failure counts as not fresh.
  - `LocalDevelopmentImport::isEntry()` matches `/local/` only; new `isHome()` matches `/` with no query.
  - `Application`: on the loopback dev server, a GET or HEAD of `/` shows `renderGettingStarted()` with `Cache-Control: no-store, private` while fresh and `gettingStarted` is on. Otherwise it falls through to the board. It runs after `ensureReadModel()`.
  - `templates/pages/getting_started.php`: a `data-getting-started` marker on its section, for tests.
  - Tests: `FreshLocalCopyTest` (new). In `LocalDevelopmentImportTest`, every request for the development page and its token moved from `/` to `/local/`, and the new `testFreshCopyOpensOnTheWelcomeUntilAnImport` was added to `tests/smoke.txt`.
- Verification:
  - `php tests/run.php FreshLocalCopyTest`: passed (2). This covers seed only, empty, a preview report, a new thread, a finished import, a throwing connection and a missing table.
  - `php tests/run.php LocalDevelopmentImportTest`: passed (8). This covers the welcome at `/`, the board with a query, `/local/` keeping the import controls, a normal server, the `mitrapclub` profile (Getting started off), a preview report and a finished import.
- Notes:
  - A failed download writes no `report.json` (`ContentImportRunner` saves it only after the merge), so a failed import keeps the copy fresh, as planned.
  - The welcome's `/local/` link is Stage 2 work.
- Estimate details: original scope as planned; uncertainty (a failed import's report) resolved; no revisions.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - The welcome page

**Original estimate: 0.15**
**Retrospective stage work: 0.15**

- Changes:
  - `templates/pages/getting_started.php`: one line ("This v3 board is running. First steps:") and an ordered list: start a thread, import public content, pick a theme, read the documentation, go to the board. On the local server, the import step links to `/local/`. Elsewhere it links to the import card below, which keeps the `./v3 import-instance` lines. The last card is renamed "More to try".
  - `renderGettingStarted()` passes `localServer` (`LocalDevelopmentImport::enabled()`).
  - `templates/partials/getting_started_links.php`: an optional `compose` flag. The welcome leaves out the repeated "Start a thread" line; `/local/` is unchanged.
- Verification:
  - `php tests/run.php BoardListTest` plus the two local-page tests: passed (24). The deployed render has the steps, `#import` and the CLI lines, with no `/local/`. The local render has `/local/` and no CLI lines.
  - Browser check with `./v3 start 127.0.0.1:8123 --no-worker` on a fresh checkout and the Stage 2 files: Chromium at 390 and 1280 px in light and dark (Gloss and Gloss Dark): no sideways scroll. With JavaScript off and stylesheets blocked: no hidden elements, and the page reads in order (heading, line, five steps, More to try). `/` is sent `Cache-Control: no-store, private`.
- Notes:
  - The first browser run showed "Start a thread" twice; fixed with the `compose` flag. The welcome's search link went with it; Search stays in the nav.
  - No placeholder for item 2's operator button, as planned.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - Ways to /local/, and the docs

**Original estimate: 0.15**
**Retrospective stage work: 0.2**

- Changes:
  - Tools: a "Local development" item (`/local/`, tone `local`) in the Developer group (`ToolsPageSupport::registry()`). `TemplateRenderer` hides it unless `LocalDevelopmentImport::enabled()`, the same way flag-gated tools are hidden.
  - `scripts/dev_server.php`: the terminal header reads `<url>  |  dev /local/  |  <checkout>  |  req …`. Without the header, a second startup line prints `Local development page: <url>local/`.
  - `tests/browser/local_development.py` opens `/local/`.
  - User-facing messages and code comments now say "Local development page" instead of "local start page" (three "Press Connect …" errors, comments in seven PHP files, `import_control.js` and `import_run.php`).
  - Docs: new concept `fresh_install_welcome.md`. Corrected `local_development_import.md`, `local_development_server.md`, `zen_strip.md`, `instance_content_import.md` and `internal_task_queue.md`. Updated the README `./v3 start` paragraph and `docs/reference/v3_cli.md`.
- Verification:
  - `php tests/run.php LocalDevelopmentImportTest InstanceImportTaskTest ToolsRegistryTest DevServerStartTest BoardListTest::testStartPageOffersBrowsingAndImportChoices FreshLocalCopyTest`: passed (25). The fresh test now also asserts the Tools link on the local server and its absence on a normal server. `DevServerStartTest` asserts the startup line.
  - `php tests/run.php LocalAppSmokeTest::testApplicationRendersCoreRoutes ImportPageTest`: passed (8).
  - Link check on every changed concept entry: no missing targets. Search for "local start page" in src, tests, public, templates, concepts, reference and README: none left. Other browser tests (`local_message_pull.mjs`) already open `/local/`.
  - Header width: at 80 columns, `http://127.0.0.1:8000/  |  dev /local/  |  v3  |  req 0  5xx 0` is 62 characters. A long checkout name trims the request counts first, as before. A real-terminal check is in Stage 4.
  - `tests/browser/local_development.py`: syntax checked only. It is run in Stage 4 if `/usr/bin/google-chrome` is available.
- Notes:
  - The startup line used `dev /local/` in the header (short) and the full address in the line without the header.
  - The retrospective is above the original estimate because the "local start page" naming was spread across messages and comments.
- Estimate details: original scope as planned plus the naming sweep (same documentation goal); no scope change.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - Replay and close-out

**Original estimate: 0.15**
**Retrospective stage work: 0.1**

- Changes:
  - `tests/FreshLocalCopyTest.php`: the inserts name their column (`SqlInsertColumnsTest` caught the bare `INSERT INTO threads VALUES`).
  - Feedback item PF-20261130-F10: `Workflow: blocked`, `Evidence: locally-verified`, and a dated note. It stays blocked until merge and the maintainer's check.
  - The fresh install checklist (Resume here, item 1 status, reuse inventory), a cross-reference line in basic-first item 8, and the ledger closeout.
- Verification:
  - Passed: a fresh checkout of `4cc335f0` with `./v3 start 127.0.0.1:8124` in an 80-column terminal (`script`). The header reads `http://127.0.0.1:8124/  |  dev /local/  |  fresh2  |  req 0  5xx 0` (66 characters).
  - Passed: the Chromium replay (`replay.js`, scratch).
    - `/` shows the welcome, again once the service worker is ready.
    - The known-user habit: from `/`, Tools shows "Local development", which opens `/local/` with its import card.
    - A first thread posted through the ordinary form with JavaScript off lands on its thread page, and `/` is then the board with that thread.
    - With the service worker, `/` online is the board. Offline it is the Offline Reader, as before this cycle, never the welcome.
  - Passed: `python3 tests/browser/local_development.py`, a fresh checkout opening `/local/`. It covers every offered theme at 390/1280, JS on and off, failure, retry, the live steps, re-import and the imported thread.
  - Passed: `./v3 test` (smoke set), 508 passed. The first run failed `SqlInsertColumnsTest` on this cycle's own test; fixed and rerun. This was not a baseline failure.
  - Passed: final diff review against `origin/main` (33 files, +233/−55, outside plans). No duplication: the fresh rule is in one class, the Tools item reuses the hidden-tools path, and the welcome reuses the shared link partial. Scope matches Steps 2–3 plus the naming sweep.
  - Inapplicable: deployment. Deployed servers are unchanged except for the `/start/` text, which `BoardListTest` checks.
  - Not run: a real network import into a fresh checkout in this workspace. A finished import ending fresh mode is covered by `LocalDevelopmentImportTest`: a report file in the HTTP test, and a real local import in `local_development.py`.
  - **Pending:** Ilya's check on his laptop (fresh clone and his existing clone), the known-user acceptance condition.
- Notes:
  - Full suite not run, per the maintainer's standing preference (smoke set plus changed tests).
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Cycle retrospective

**Retrospective cycle assessment: 0.65** (projected 0.6 at Steps 1–4). The naming sweep in Stage 3 and the insert fix in Stage 4 added a little; nothing changed scope. Measured time: unknown. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Handoff

2026-12-10: merged `origin/main` at `756ed5a` (61 commits; no conflicts, four shared files auto-merged) in `1d094fa4a`. Passed afterwards: the 26 changed tests and `./v3 test` (508). Opened [PR #627](https://github.com/gulkily/v3/pull/627). Pending: the maintainer's review, his laptop check, and the comfortable-fit judgment.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
