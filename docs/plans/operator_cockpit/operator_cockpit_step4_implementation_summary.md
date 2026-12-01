> **Feature plan:** [Step 1](./operator_cockpit_step1_solution_assessment.md) · [Step 2](./operator_cockpit_step2_feature_description.md) · [Step 3](./operator_cockpit_step3_development_plan.md) · [Step 4](./operator_cockpit_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/operator_cockpit`; host ledger [operator_cockpit.md](../effort_ledger/operator_cockpit.md). Standing P2 enrollment.

Extended estimates: enabled. Original stage-work values are copied from the approved Step 3 plan by the same rater; copying is not a new rating.

**Cycle estimate: 0.80** (Step 4 entry, Step 3 projection reaffirmed)

Planning gate: Step 1 `a159b346`, Step 2 `44176de3`, Step 3 `cdd4d619`, all on `feature/operator_cockpit`, verified before Stage 1.

Full test suite: not run (maintainer runs it). Each stage lists the smoke set plus the tests for what changed.

## Stage 1 - Check contract, two Site checks and the text address

**Original estimate: 0.15**

- Changes:
  - New flag `FORUM_OPERATOR_COCKPIT_ENABLED` (Operator cockpit, Experience group, off by default) in `FeatureFlagRegistry.php`.
  - New `src/ForumRewrite/Cockpit/`: `StatusResult` (module, area, level, value, reason, source, detail), the `StatusCheck` interface, `StatusBoard` (fixed order, per-check error catch and 250 ms limit, `top()`, `toText()`), `StatusBoardFactory` (the ten modules), `OperatorSnapshot` (one `OperatorStatusCollector::collect()` per run), `RebuildCheck`, `WorkerCheck` and `NoSourceCheck`.
  - Eight modules return "no source yet" until Stages 3 and 4. Backup says why: archives are built on download and nothing records the last backup.
  - `/tools/status.txt` in `Application.php`: a `top=` and `top_count=` line, then one `key=value` block per module; `no-store`; 404 while the flag is off. Added to the application routes list.
- Verification:
  - `./v3 test --smoke OperatorCockpitTest FeatureFlagEvaluatorTest`: 503 run, 503 passed.
  - `OperatorCockpitTest` covers the Rebuild and Worker level rules, a throwing check and a slow check failing alone, the text format, and the route following the flag with no absolute path in the output.
  - `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags` needed the new flag added to its expected list; it failed only because of this stage's change.
- Notes:
  - The Key Risk "a slow check breaks Tools" is resolved for errors; a slow check is measured and marked, not stopped, as planned.
  - Rebuild's source is `/api/read_model_status`, which already exposes the same fields.
- Estimate details: original scope as in Step 3; uncertainty low; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 2 - Annunciator on /tools/

**Original estimate: 0.15**

- Changes:
  - New partial `templates/partials/annunciator.php`, included from `templates/pages/tools.php` above the launcher only while the flag is on. Two labelled rows, Site and Community, in fixed order. Each module shows an inline stroke icon, name, value, what it watches, a pill for warning, caution or to do, the reason when lit, and its source as code. A failed check opens a native `<details>` with the error.
  - `ToolsPageController` takes an optional closure for the results; `Application` passes the board only while the flag is on.
  - `src/ForumRewrite/Cockpit/StatusModules.php` holds each module's label, description and icon.
  - Styles in `public/assets/tools.css`. Pills use each theme's `--status-error`, `--status-warning` and `--active-bg`/`--active-ink`, so contrast follows the theme instead of fixed colours as Step 3 said.
  - Shortened the Rebuild and Worker sources and the Backup reason after the first screenshot showed them wrapping badly.
- Verification:
  - `./v3 test --smoke OperatorCockpitTest ToolsRegistryTest`: 506 run, 506 passed. New test checks the flag gate, order before the launcher, all ten modules in order, both row labels and no absolute path.
  - Screenshots of `/tools/` with a seeded zenmemes fixture in Gloss and Gloss Dark at 1280×900 and 390×844: no horizontal overflow, no page errors. Rows read clearly; the launcher now needs scrolling on desktop, as Step 3 expected.
  - Without JavaScript: the partial is plain server HTML with `<details>`; no script is involved.
  - Pending: lit pills are not visible in the fixture yet (no module is lit). Checked in Stage 4 when real counts can light modules.
- Notes:
  - `docs/concepts/tools_launcher.md` still states the old 720 px fit; updated in Stage 7 with the concept entries.
- Estimate details: original scope as in Step 3; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 3 - Deploy and Tests checks

**Original estimate: 0.10**

- Changes:
  - `DeployCheck` reads `AppUpdate::inspect()`, which reads local Git state only. `check()` with a maximum age was not used: when the last fetch is old it fetches, which Step 2 rules out. To do when behind `origin/main` as of the last fetch, with the newest incoming subject; "not checked" when there is no fetch yet; "no source yet" outside a Git checkout.
  - `TestsCheck` reads `test_run_results` in `state/test_run_history.sqlite` (or `FORUM_TEST_HISTORY_DB_PATH`), the store `tests/run.php` writes. Warning while any test's latest result is a failure, naming up to three; "no source yet" when the file is missing or empty, as on a production host.
  - `StatusBoardFactory::create()` now takes the project root.
- Verification:
  - `./v3 test OperatorCockpitTest`: 8 run, 8 passed. The Deploy test builds a real origin and clone, adds a commit upstream, and shows the check stays "current" until a fetch, then reads "1 commit ready". The Tests test covers no file, all passing and one failing.
  - `./v3 test --smoke OperatorCockpitTest`: 506 run, 506 passed.
  - Whole board on this clone: 75 ms, Deploy the largest share. Prod timing is Stage 7.
- Notes:
  - Step 3's open question resolved: no accessor was needed in `AppUpdate`; `inspect()` already never fetches.
- Estimate details: original scope as in Step 3; no revision.

**Retrospective stage work: 0.10**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 4 - Community checks

**Original estimate: 0.15**

- Changes:
  - `CommunityRules` holds the five level rules as plain functions of each source's numbers: Keys to do when keys wait; Reports "off" while usage reports are off, to do when reports arrived in the last day; Staged to do while posts are staged; Fastmod "off" while fast scoring is off, caution above 200 pending (`FASTMOD_BACKLOG_LIMIT`); Traffic shows visits and high-traffic mode and never lights.
  - `ClosureCheck` wraps a rule; `Application::operatorCommunityChecks()` wires each to its existing source: `ProfileRepository::pendingDirectoryProfiles()` (the User Access pending list), `UsageReportStore::reports()`, `StagedSubmissionStore`, `SqliteFastScoreStore::actionableWorkCountsByOrigin()`, `visitorStatisticsHourlySummary(1)` and `RouteServices::highTrafficStatus()`. A store file that doesn't exist yet is never created; it reads as empty.
  - New `StagedSubmissionStore::forInstance()`; `LocalWriteService::stagedSubmissions()` now calls it, so the staged-posts folder is computed in one place.
  - Annunciator polish from screenshots: a lit module's name no longer squeezes beside its pill (head row wraps); "no source yet" modules hide their source line; Tests shows its last run as `2026-12-01 01:00`.
- Verification:
  - `./v3 test --smoke OperatorCockpitTest StagedSubmissionStoreTest StagedPageTest`: 511 run, 511 passed. New test covers every Community rule and its thresholds.
  - Manual `/tools/status.txt` on a fresh install first showed Reports, Fastmod and Traffic as "check failed" ("Using $this when not in object context" from a static closure). The other modules still rendered, which confirms the Stage 1 isolation. Fixed, and the route test now asserts no `level=failed` on a fresh install. Whole board: about 100 ms on this clone.
  - Screenshots with a fake failing test history in Gloss, Gloss Dark and Word97 at desktop and phone width: the Warning pill reads clearly in all three; no overflow, no page errors. Caution and To do pills use the same pattern with theme tokens; not lit in the fixture, so not seen yet. Stage 6 or prod will show them.
- Notes:
  - Fastmod's queue shape was the uncertainty; `actionableWorkCountsByOrigin()` already gives pending, running and failed by origin, so no new query was needed.
- Estimate details: original scope as in Step 3; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 5 - Status history file

**Original estimate: 0.10**

- Changes:
  - New `StatusHistory` appends one `Key: value` block per level change to `state/logs/status_history.txt` (`Changed-At`, `Module`, `Old-Level`, `New-Level`, `Value`), in the block style of `deploy_history.txt`. Never rotated.
  - It compares with `status_history.last`, a small derived file of the last level per module, so a run doesn't read the whole history. A missing `.last` is rebuilt from the history.
  - The comparison and append happen under a non-blocking lock on `.last`. A run that finds it held skips, because the run holding it records the same state. Nobody waits.
  - `Application::operatorStatusResults()` runs the board and records changes; both `/tools/` and `/tools/status.txt` use it. The first run records each module's first level, with `Old-Level: -`.
- Verification:
  - `./v3 test OperatorCockpitTest`: 11 run, 11 passed. New tests cover a first run, no change, one change, two changes, the exact block text, rebuilding `.last` from the history, and a run that finds the lock held appending nothing.
  - `./v3 test --smoke OperatorCockpitTest`: passed (see the commit's run).
  - Export check: `state/` is in `.gitignore` and outside the content repository; text and image backups export the content repository only, so the file never reaches an export.
- Notes:
  - Route tests construct `Application` with the checkout as project root, so they write to this checkout's `state/logs/`, as other state does in tests.
  - The Key Risk "history noise" is resolved by the lock and compare.
- Estimate details: original scope as in Step 3; no revision.

**Retrospective stage work: 0.10**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 6 - Header status and "seen"

**Original estimate: 0.15**

- Changes:
  - `templates/partials/app_header.php`: with the flag on, a hidden `<details class="operator-status">` beside the Deploy now slot. Its summary is the pill (count and level word); its panel lists each lit module with its value and reason, an Open Tools link and a Mark seen button. A small inline script right after it fills the pill from this browser's last check before paint, following the `AGENTS.md` first-paint rule and the remembered-state approach of the deploy prompt.
  - New `public/assets/operator_status.js` (deferred, loaded from `layout.php` only with the flag): refreshes from `/tools/status.txt` at most once a minute with a 5-second timeout, caches the result in `localStorage`, and hides the status when the address answers 404 (flag turned off). A failed fetch keeps the last known status.
  - "Seen" is stored per browser as the status signature (each lit module's level and value). Seen hides the pill and shows a dot in the level's colour; the details still open into the reasons. Any change to a lit module's level or value clears it. The summary's `aria-label` names the level and "seen".
  - `TemplateRenderer` passes `operatorStatusEnabled` and the script path. Styles in `site.css` use the theme's status tokens, like the annunciator. On phones the count is hidden and the level word stays.
- Verification:
  - New browser test `tests/browser/operator_status.mjs`, run with a local playwright-core: `operator_status: ok`. With a failing test in the history it checks, at 1280×800 and 390×844: Board, Recent and a thread show "1 Warning" (phone: "Warning"); later pages show it from the cache; the panel lists "Tests Warning 1 failing"; Mark seen survives a reload and shows the dot; a second failing test changes the value and clears seen. No page errors, no horizontal overflow.
  - Screenshots: pill beside the site name on desktop and phone; panel layout fixed after the first screenshot showed a full-width Mark seen button.
  - `./v3 test --smoke OperatorCockpitTest`: 509 run, 509 passed. `./v3 test AppNavigationPlacementTest FastNavigationLayoutTest`: passed.
  - Pending: a page served by high-traffic mode was not loaded with the flag on. The header markup is in the stored HTML when the page is saved with the flag on, and the script reads only `/tools/status.txt`, which always reaches PHP. Checked on prod in Stage 7.
- Notes:
  - The pill count is the number of modules at the top level, not the number of failing tests; the panel gives the detail.
  - Every visitor with the flag on fetches `/tools/status.txt` at most once a minute. Each fetch runs the board (about 100 ms here). Stage 7 checks the cost on prod.
- Estimate details: original scope as in Step 3; no revision.

**Retrospective stage work: 0.20** (the first-paint fill and the seen signature took more than planned)

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Stage 7 - Prod acceptance, iPhone replay and concept entries

**Original estimate: 0.10**

- Changes:
  - New concept entries `docs/concepts/status_check.md` and `docs/concepts/status_history.md`; `docs/concepts/tools_launcher.md` notes the annunciator above the launcher and that the page now scrolls at 1280×720 with the flag on.
- Verification:
  - Concept source paths: every repository link in the two new entries resolves (checked with a loop over the links). `git diff --check`: clean.
  - **Pending (needs the maintainer):** merge, Deploy now on zenmemes.com, and Feature Flags → Operator cockpit on. Then:
    - count modules with a real source on prod (target 7; expected: Deploy, Rebuild, Worker, Keys, Reports or off, Staged, Fastmod or off, Traffic, with Tests and Backup "no source yet");
    - time `/tools/` (target under 300 ms);
    - on the iPhone SE in Safari, load Board and see the header pill, then open `/tools/status.txt` as the fallback;
    - load a page while high-traffic mode is on and see the header status;
    - force one change and see one new block in `state/logs/status_history.txt`.
  - **Prod results, 2026-12-01** (flag on, PR #507 live; Claude from outside, the maintainer on his iPhone SE):
    - Modules with a real source: **9 of 10** (met). Tests has a source on prod (a test history from 2026-11-26), so only Backup reads "no source yet".
    - `/tools/`: about 110 ms over a static file from the same host (0.52 s vs 0.41 s to first byte, six requests each): under 300 ms (met, measured from outside, not server time).
    - Header pill on the iPhone SE in Safari: **shown on Board** (the maintainer). Its panel ran past the right edge and pushed the page sideways; fixed in follow-up `cockpit_prod_feedback`, to be rechecked. `/tools/status.txt` as the phone fallback: not reported.
    - High-traffic mode: a Board page served from the cache (`x-v3-high-traffic: hit`) carries the header markup and the script (met). The maintainer found no indicator that the mode was on: Traffic only appended "· high traffic on" and stayed unlit; it lights in the follow-up.
    - One history block per change: not checked yet (needs `state/logs/status_history.txt` on the server). The first `/tools/status.txt` read showed Deploy "check failed" at 333 ms (limit 250), then "current" on ten more reads, so the file likely holds a deploy `none → failed → none` pair; the follow-up gives Deploy 1000 ms.
    - Also seen: `/tools/status.txt` gets `Cache-Control: max-age=172800` and a 2-day `Expires` from the host's configuration alongside the app's `no-store`; browsers follow `no-store`. Not changed in the repository.
  - Decisions from the check: the header status is for operators only (settles epic item 1b), with a word other than "To do" (now Advisory); a lit module links to where to act instead of saying where.
- Notes:
  - Stage 7 stays open until the history check, the phone recheck after `cockpit_prod_feedback`, and the maintainer's acceptance.
- Estimate details: original scope as in Step 3; prod checks mostly done.

**Retrospective stage work:** pending until the remaining prod checks.

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

## Cycle closeout

- Stages 1–6: done and committed; Stage 7: concept entries done, prod acceptance pending.
- Planning history: Step 1 `a159b346`, Step 2 `44176de3`, Step 3 `cdd4d619`; stage commits follow on `feature/operator_cockpit`.
- Final diff review: new code is under `src/ForumRewrite/Cockpit/` plus small hooks in `Application.php`, `ToolsPageController.php`, `TemplateRenderer.php`, `layout.php`, `app_header.php`, `StagedSubmissionStore.php` and `LocalWriteService.php`. No duplicate of an existing reader: Rebuild and Worker reuse `OperatorStatusCollector`; the other checks call each store's existing reader. No schema change.
- Full test suite: not run (maintainer runs it). Focused runs listed per stage.

**Cycle retrospective: 0.85** (projected 0.80). The header's first-paint fill and seen signature were the main overrun. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*
