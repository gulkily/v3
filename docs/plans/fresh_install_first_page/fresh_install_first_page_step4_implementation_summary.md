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
