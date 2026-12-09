> **Feature plan:** [Step 1](./deploy_prebuild_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_step2_feature_description.md) · [Step 3](./deploy_prebuild_step3_development_plan.md) · [Step 4](./deploy_prebuild_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild`; host ledger [deploy_prebuild.md](../effort_ledger/deploy_prebuild.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 1.0**

Epic: cycle 4 (4a) of the [schema rebuild checklist](../schema_rebuild_checklist.md). Branch `feat/deploy-prebuild` from `main` at `387c7e456`.

# Step 4: Implementation Summary — Deploy prebuild

Storage changes: none. No read-model table, column or index; task-queue database unchanged.

## Planning history

- Step 1 approved (Option A as cycle 4a): `43be0da72`. Checklist split into 4 and 4b: `d11bb6704`.
- Step 2 approved: `c7c73d264`. Step 3 approved: `debf87bf7`.
- Verified: each commit holds its approved artifact, and the folder, navigation and plans index resolve.

## Study entry

2026-12-09 — Step 4 entry: projected total **1.0** reaffirmed from Step 3. Stage originals are copied below; copying is not a new rating.

## Stage 1 - Spike: switch window, promotion and the export

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - None to the repository. The spike ran on a local copy (a bare "origin" of this branch, a live clone with its read model, and a commit bumping the schema to 60 with one extra index).
  - The two-commit fixture moves to Stage 3, where `AppUpdateTest` first uses it; an unused helper here would be dead code.
- Verification (findings):
  - **Schema version read:** `git show <commit>:src/ForumRewrite/ReadModel/ReadModelMetadata.php` takes 3 ms. Ordinary deploys need no export.
  - **Export:** `git archive <commit> | tar -x` into `state/prebuild/<commit>/` takes 0.3 s and 77 MB. No change to the live checkout's Git state.
  - **Build with the new code:** the exported code built a resumable candidate against the live content and database paths, given as arguments. Confirmed: the copy needs no settings of its own.
  - **Promotion by the old code fails:** the old promoter rejects the new candidate ("metadata does not match the current repository"). Confirmed: promotion must run in the new code.
  - **Switch window:** 60 page requests looped while the code moved, then the new code promoted 1 s later. All answered 200, but a request in that second saw the old file and rebuilt it in the request (local server). The final file came from that rebuild (`rebuild_reason=schema_identity_mismatch`), not from the prebuild. On FastCGI the same request would queue a worker rebuild and show the wait page. Confirmed: the switch marker is needed.
  - **Orphan cleanup:** after the build, the candidate's lock is released, so the old code's `removeOrphans()` would delete it on any rebuild. Confirmed: prebuild candidates need their own prefix.
- Notes:
  - No finding changes the approved plan.
  - Baseline: `./v3 test --smoke` passed (507 run, 507 passed) on `debf87bf7` before any change.
- Estimate details: original scope as planned; uncertainty low; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - The incoming code's build and promote commands

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - `ReadModelCandidateBuilder`: a `prebuild` constructor option builds a resumable candidate named `.prebuild-<key>` (same key as a resumable one). `prebuildPath()` and `prebuildCandidates()` find it. `removeOrphans()` skips prebuild candidates unless asked; a prebuild build asks, so it clears its own leftovers from earlier HEADs.
  - `scripts/task_queue.php prebuild-candidate`: builds with the code it lives in, against the paths given (both required, since an exported copy has no settings). Prints progress, then `Candidate: <path>`. Exit 3 with `Behind:` when content moved during the build. Never touches the task queue.
  - `scripts/task_queue.php prebuild-promote`: validates and swaps the candidate in, removes its leftovers, then runs `afterReadModelRebuild()`. `--caller-holds-lock` skips taking the write lock, for a deploy that holds it through the switch. Exit 3 with `Behind:` when content moved since the build.
  - `afterReadModelRebuild()`: the queued rebuild's after-rebuild closure, moved into one function both paths call (offline snapshot, saved wait page, tour).
- Verification:
  - New `PrebuildCommandTest` (5 tests): build then promote replaces an old-schema model and queues the offline snapshot; a second build finds the finished candidate; promote refuses a candidate passed by a commit (exit 3, live unchanged); the serving code's cleanup keeps a prebuild candidate; the build refuses missing paths. Passed.
  - `./v3 test --smoke PrebuildCommandTest ReadModelCandidateBuilderTest TaskQueueCommandTest ReadModelRebuildTaskHandlerTest AutomaticReadModelRebuildTest`: 542 run, 542 passed. Full suite not run.
- Notes:
  - Resume within a prebuild works while content HEAD holds still; a commit in between starts a new candidate (the key includes HEAD). Cycle 4b's catch-up is what makes a busy site cheap.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - Deploy starts a prebuild

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - New `src/ForumRewrite/Deploy/Prebuild.php`: the prebuild record (`state/prebuild.txt`, `Key: value`, written atomically), `decide()` (schema versions of both commits by `git show`, the site flag, and whether the target has `prebuild-candidate`), `start()` (export by `git archive` to `state/prebuild/<commit>/`, record, queue the build), `poke()`, `clear()` (record, export and prebuild candidates).
  - The build is queued through `AutomaticReadModelRebuild::request()` under its own recovery reason, `deploy_prebuild`. So it gets cycle 1's worker start, dead-worker restart and attempt limit without a new task type. A new prebuild resets that reason's used-up attempts.
  - `AppUpdate::deploy()` takes `$prepare` (default true). A schema change returns the outcome `preparing` and leaves HEAD; the attempt is logged, nothing enters the history. While a prebuild runs, a deploy is refused (`preparing`). Without preparing, the deploy stops it, then goes ahead and says so.
  - Today's path runs when versions can't be read, match, the flag is off, the target can't build, or starting fails; the result message names the last three.
  - Site flag `FORUM_DEPLOY_PREBUILD_ENABLED` ("Prepare schema updates"), on by default.
  - `TaskQueueWorker`: a queued deploy that answers `preparing` completes its task instead of failing it.
- Verification:
  - New `DeployPrebuildTest` (8 tests): a bump prepares and leaves the code; same schema deploys as today; flag off and a target without the command switch first; a failed queue leaves no record or export; a second deploy is refused; Deploy without preparing stops it and ships the newest commit; a queued deploy that prepares completes its task. Passed.
  - `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags` expected the old list; added the flag there.
  - `./v3 test --smoke DeployPrebuildTest AppUpdateTest FeatureFlagEvaluatorTest DeployPageTest TaskQueueCommandTest`: 590 run, 590 passed. Full suite not run.
- Notes:
  - Rollback still takes today's path; Stage 7 routes it through the same `startPrebuild()`.
  - The export takes the deploy lock for about 0.3 s (Stage 1); no need to release it early.
  - Deviation from Step 3 wording: the task keeps the shared `read-model` deduplication key and is told apart by the record, not by its key. A rebuild already queued by the serving code is absorbed into the prebuild, whose switch brings fresh data anyway.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - The worker builds the candidate

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - New `src/ForumRewrite/Deploy/PrebuildTaskHandler.php` (and `PrebuildFailed`). `build()` runs the exported copy's `prebuild-candidate` with the instance's paths and relays every line through the task's progress, which is also its heartbeat. It records `Candidate` and `Built-At`. A failure throws with the exit code and the last three lines, so the task fails and cycle 1's attempts apply. A record removed or replaced meanwhile ends the run quietly. `run()` builds again when content moved (exit 3), up to two builds; Stage 5 replaces the give-up with a build under the write lock.
  - `stream()` stops a child silent for 110 s, just under the 120 s at which the rebuild heartbeat counts a task dead.
  - `scripts/task_queue.php`: the read-model task goes through `rebuildOrPrebuild()`. With a prebuild record (instance paths only), it runs the prebuild; otherwise the ordinary rebuild, followed by the prebuild if one started meanwhile.
  - `Prebuild::pokeIfDue()`, called after each page response in `FrontController::handle()`: while a record exists, at most once a minute it asks for the build again. A dead worker is restarted though no page waits on it; with no prebuild it costs one stat.
- Verification:
  - New `PrebuildTaskHandlerTest` (7 tests): lines become progress and the candidate is recorded; a failed build fails with its last lines; content moving once builds again; moving twice fails; a stopped prebuild ends quietly; `stream()` keeps order and exit code across stdout and stderr; the poke runs at most once a minute and not without a record. Passed.
  - `./v3 test --smoke PrebuildTaskHandlerTest PrebuildCommandTest DeployPrebuildTest TaskQueueCommandTest ReadModelRebuildTaskHandlerTest`: 551 run, 551 passed. Full suite not run.
  - The real worker path (`./v3 task-queue run` with a record and an export) is replayed in Stage 8.
- Notes:
  - Silence detection at 110 s can't be unit-tested without a long sleep; Stage 8 kills the worker instead.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 5 - The switch, and recovery from a crash in it

**Original estimate: 0.2**
**Retrospective: 0.2**

- Changes:
  - New `src/ForumRewrite/Deploy/PrebuildSwitch.php` (and `PrebuildSwitching`). `run()` takes the read-model write lock. If posts landed since the build, it builds once more while holding it (reads go on, posting waits). Then it marks the record `switching`, moves the code (`AppUpdate::moveForPrebuild()`), marks `code_moved` and runs the new code's `prebuild-promote --caller-holds-lock`. Last, it logs the deploy (`AppUpdate::recordPrebuildSwitch()`: attempt plus history, as the deploy or rollback it was) and clears the record.
  - The record is the switch marker; there is no second file. `Step` and `Switch-At` say how far the switch got and when.
  - `PrebuildSwitch::guard()` runs first in `Application::ensureReadModel()`. Within 120 s of `Switch-At`, it throws `PrebuildSwitching`, which `FrontController` answers with the busy page (or busy JSON for the API and Deploy page script). Older: the request recovers under the write lock. Code moved means the new code swaps the file in and the deploy is logged. Code never moved means the record goes back to `building`, and the task's next attempt switches.
  - A failed code move (say the checkout moved over SSH) leaves old code and data, and hands the record back to `building` with the failure.
  - `PrebuildTaskHandler::run()` now ends in the switch; two builds overtaken by posts no longer fail the task but go to the build under the lock.
  - The switching process loads every class it needs after the move before moving, so it never mixes old and new code on disk.
  - `AppUpdate`: `moveForPrebuild()`, `recordPrebuildSwitch()`, `appRoot()`, `currentCommit()`.
- Verification:
  - New `PrebuildSwitchTest` (6 tests, real content repository, real candidate, real promoter): code and data move together and the history records the deploy; a post written during the build is in the data after the switch (one build under the lock); a crash after the code moved gives the busy page, then the next request after 120 s finishes it; a crash before the move hands it back; a failed move leaves old code and data and doesn't block requests; no record or a building record doesn't block requests. Passed.
  - `./v3 test --smoke PrebuildSwitchTest PrebuildTaskHandlerTest PrebuildCommandTest DeployPrebuildTest AppUpdateTest ReadModelRequestRebuildTest DeployPageTest`: 601 run, 601 passed. Full suite not run.
- Notes:
  - Not unit-tested: a page loop across a real switch. Stage 8 replays it with the local server and a worker.
  - Deviation: the plan's separate switch marker is the record's `Step` field instead; same behavior, one file.
- Estimate details: original scope as planned; no revision. It is the largest stage (about 200 lines with tests), as raised at Step 3.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 6 - Deploy page, header prompt and CLI

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `DeployController`: state carries the prebuild (target, action, step, started, failed). Failed means the prebuild's recovery reason is blocked or its task failed. The JSON state adds `prebuild_target`, `prebuild_step` and `prebuild_failed`. `now` takes `prepare=0`.
  - `templates/pages/deploy.php`: an Update row shows "preparing <commit>: rebuilding site data" with the task's progress line, "switching to <commit> now", or "preparing <commit> failed" with the error and the automatic retry rule. A "Deploy without preparing" form (`now`, `prepare=0`) shows while a prebuild exists. The read-model row stays hidden then, since its task is the prebuild's. The status line says "Preparing the update; it switches on its own."
  - `deploy_control.js`: a `preparing` reply polls; the poll says "Preparing the update: rebuilding site data… <progress>" or "Switching to the update…". It reloads when the prebuild is gone, with the deploy celebration when the switch logged a deploy.
  - `deploy_prompt.js`: a check that finds a prebuild, or a Deploy now answered `preparing`, shows "Preparing update… Open Deploy" without the button.
  - `./v3 deploy --no-prepare`; `--status` prints a `Preparing:` line; `preparing` exits 0.
- Verification:
  - New `DeployPageTest::testPageFollowsAnUpdateThatPrepares` (its own project directory, linked to this checkout, so its state stays private): no prebuild, no button; building with progress; failed with its error; a request during the switch is refused with `PrebuildSwitching`. Passed.
  - `tests/browser/deploy_prompt.mjs` with two new cases (preparing from a check; Deploy now that prepares): `deploy_prompt: ok`. Ran with `playwright-core` linked into an ignored `node_modules/`.
  - `./v3 test --smoke DeployPageTest DeployPrebuildTest AppUpdateTest`: 575 run, 575 passed. Full suite not run.
- Notes:
  - The Deploy page at iPhone SE width is screenshotted in Stage 8 with a real prebuild.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 7 - Rollback across a bump, and documents

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `AppUpdate::rollback()` takes `$prepare` and goes through the same `startPrebuild()`: across a schema change it answers `preparing` ("Preparing the rollback to …"). The record says `Action: rollback`, and the switch resets instead of fast-forwarding and logs a rollback. A target from before this cycle has no `prebuild-candidate`, so it rolls back the usual way and says so. While a prebuild runs, rollback is refused, and Return to main too.
  - `DeployController` passes `prepare` for rollback; `./v3 deploy --rollback=… --no-prepare` works.
  - Documents: `docs/runbooks/production_deploy.md` (how preparing works, Deploy without preparing, failure and crash recovery, the flag, disk use; rollback note), `docs/reference/v3_cli.md` (usage line), concepts [application update](../../concepts/application_update.md), [read-model rebuild](../../concepts/read_model_rebuild.md) and [busy page](../../concepts/busy_page.md), and the checklist's section 4 boxes (all but the production check).
- Verification:
  - `DeployPrebuildTest`: rollback across a bump prepares and a second rollback is refused; rollback to a version from before preparing rolls back the usual way. Passed (10 tests in the class).
  - Links in the touched documents resolve; `git diff --check` clean.
  - `./v3 test --smoke DeployPrebuildTest AppUpdateTest DeployPageTest`: 577 run, 577 passed. Full suite not run.
- Notes:
  - The rollback preview still warns about a format change in general words; it doesn't say the rollback will prepare. Left as is (UI copy: the result message says it).
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
