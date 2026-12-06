> **Feature plan:** [Step 1](./rebuild_liveness_step1_solution_assessment.md) · [Step 2](./rebuild_liveness_step2_feature_description.md) · [Step 3](./rebuild_liveness_step3_development_plan.md) · [Step 4](./rebuild_liveness_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_liveness`; host ledger [rebuild_liveness.md](../effort_ledger/rebuild_liveness.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6** (Step 3 projection reaffirmed at Step 4 entry, 2026-12-06)

# Step 4: Implementation Summary — Rebuild liveness

Planning commits: Step 1 `c885cb63a`, Step 2 `bfc759835`, Step 3 `340ea4d89` on `feat/rebuild-liveness` (branched from `plans/schema-rebuild`, which adds the epic checklist on top of `main` at `6c15b8a0d`). Stage originals copied from Step 3: 0.1, 0.1, 0.08, 0.06, 0.1, 0.12, 0.1, non-additive; copying is not a new rating.

Baseline: smoke set 504/504 and the touched tests (`--smoke` with TaskQueueStoreTest, TaskQueueWorkerTest, DetachedTaskQueueLauncherTest, ReadModelBusyPageTest, ReadModelRequestRebuildTest, DeployPageTest, ReadModelRebuildTaskHandlerTest, TaskQueueCommandTest) 566/566 at `340ea4d89`. No pre-existing failures to fix.

## Stage 1 - Heartbeat and stalled-task release

**Original estimate: 0.1**
**Retrospective: 0.12**

- Changes:
  - `SqliteTaskQueueStore::taskHeartbeatAt(int $taskId): ?string` and `releaseStalledTask(int $taskId, ?string $launchedAt = null, int $silentSeconds = 120, ?int $now = null): string` (`alive`, `requeued`, `failed`, `finished`). A queued task whose worker never wrote a line since its start spends one attempt, so a worker that dies before claiming can't restart forever.
  - `recoverAbandonedRunning()` judges rebuilds by their last progress line, not their claim's age; other task types keep the 900 s claim rule. This also fixes a latent bug: a rebuild running longer than 15 minutes was requeued by cron while still working.
  - `STALLED_TASK_SILENT_SECONDS = 120`.
  - `ActivityEvidenceIndex::refresh()` takes an optional progress callback; the builder reports each 200-row batch.
- Verification:
  - Measurement on a copy of zenmemes.com's public records (`./v3 import-instance zenmemes.com`, 11,030 records) replayed as one commit per record (11,031 commits): full rebuild 8.0 s locally. Before: longest gap between progress lines 4.09 s, in `index activity evidence` (half the rebuild with no line). After: 0.61 s longest gap of 8.4 s (7%); 629 lines. Same `activity` evidence output before and after (6,548 rows, identical total length). Even at 100× slower on the host, the longest gap stays near 60 s, under the 120 s threshold.
  - `./v3 test TaskQueueStoreTest TaskQueueWorkerTest ReadModelRebuildTaskHandlerTest ActivityProjectionTest CommitEvidenceLookupTest`: 45/45 passed, including 5 new store tests (alive despite old claim, requeue then fail with circuit open, never-started worker spends an attempt, handed-back task keeps attempts, heartbeat ignores lines from before the claim).
  - Full suite not run.
- Notes:
  - The import of zenmemes.com needed retries (the agent proxy dropped connections to zenmemes.com mid-download) and a seeded `records/instance/public.txt`; the copy has no real Git history, so history was synthesized. Production timings remain unknown.
- Estimate details: original scope as Step 3; the activity-evidence progress lines were planned ("a line before and after each blocking read") but turned out to need per-batch lines. New understanding, same scope.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Restart a dead rebuild from a page request

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `AutomaticReadModelRebuild::request()`: when its worker was started and the task is silent (running) or never picked up (queued), it releases the task (Stage 1) and starts one more worker by reusing the same launch record. A worker that can't be started still reports `maintenance` (Stage 5 turns that into the failed state). A lost race for the first start now reports `rebuilding` instead of `maintenance`.
  - `SqliteTaskQueueStore::automaticRecoveryLaunch()` and `reuseAutomaticRecoveryLaunch(reason, taskId, previousStartedAt): ?int`; only one request wins a restart for a given previous start. No table or column change: the existing row's status and times are reused.
  - `markCompleted()`/`markFailed()` take the caller's `claimed_at`; the worker passes it for rebuild tasks, so a replaced worker that finishes late can't close or fail the task the new worker holds.
  - `AutomaticReadModelRebuild` takes an optional `DetachedTaskQueueLauncher` (for tests).
- Verification:
  - New `AutomaticReadModelRebuildTest`: one start for a live worker; a silent worker replaced once across two requests; a worker that never starts uses up 3 starts then the circuit opens; a replaced worker can't complete or fail the task.
  - `./v3 test AutomaticReadModelRebuildTest TaskQueueStoreTest TaskQueueWorkerTest`: 34/34. `./v3 test TaskQueueCommandTest ReadModelRebuildTaskHandlerTest ReadModelRequestRebuildTest ReadModelBusyPageTest DeployPageTest DetachedTaskQueueLauncherTest`: 37/37. Full suite not run.
- Notes: the launch's start time (`completed_at`, else `created_at`) is the token for winning a restart, so two requests in the same second can't both restart.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - No schema rebuild inside a hosted page request

**Original estimate: 0.08**
**Retrospective: 0.12**

- Changes:
  - `Application`: a `schema_identity_mismatch` behind a hosting web server (any SAPI other than `cli` and `cli-server`) always goes to the queue and a worker, never `rebuildReadModelInRequest()`. Other reasons (stale marker, behind HEAD, missing or unreadable file, moved repository) are unchanged.
  - `AutomaticReadModelRebuild::requestsMayRebuildSchema()` (with a test override) holds that rule. Schema-reason starts use the new `DetachedTaskQueueLauncher::launchForRebuild()`, which doesn't need `FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED`. This also covers the deploy's `check-read-model` and the front controller's missing-column recovery, which call the same `request()`.
  - `FORUM_TASK_QUEUE_AUTO_START=false` turns those automatic starts off, for a host that forbids background processes; the start then reports `disabled`.
  - `DetachedTaskQueueLauncher::useStartProcessForTests()` so page-request tests record starts instead of spawning workers.
- Verification:
  - `ReadModelRequestRebuildTest`: new cases for a hosted request (old schema, no worker: one start without the flag, wait page, file untouched; start fails: `maintenance`, file untouched) and for the local server (still rebuilds in the request). 8/8.
  - Smoke set plus TaskQueueStoreTest, AutomaticReadModelRebuildTest, DetachedTaskQueueLauncherTest, ReadModelBusyPageTest, DeployPageTest, TaskQueueCommandTest, ReadModelRebuildTaskHandlerTest, ReadModelRequestRebuildTest: 567/567. Full suite not run.
- Notes:
  - **Plan deviation, for review:** Step 2 said a schema rebuild never runs in a page request. A first attempt applied that everywhere and failed 26 tests: the local server and the test suite rely on an old-schema page rebuilding in the request, with no worker. Since the problem is the host's request time limit, the rule now applies only behind a hosting web server; `./v3 start` keeps today's behavior.
  - **Added, for review:** `FORUM_TASK_QUEUE_AUTO_START=false`. Two existing tests (`TaskQueueCommandTest::testCheckReadModelQueuesARebuildOnlyForAnOldSchema`, `LocalAppSmokeTest::testFrontControllerMakesOnlyOneDisabledFallbackLaunchAttempt`) otherwise started a real worker against the checkout's own `state/`; they now set it. Without the switch the tests have no way to keep a CLI subprocess from starting one.
  - Known gap, unchanged: a worker started by `check-read-model` doesn't receive that command's `--database-path`/`--repository-root`; on a deploy both are the defaults, so it rebuilds the right files.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 4 - Worker log

**Original estimate: 0.06**
**Retrospective: 0.06**

- Changes:
  - Detached workers append to `worker.log` beside the task-queue database instead of `/dev/null`: a start line (time, task, PHP binary), the worker's own error output, and `=== worker exited with status N at …` from a small `sh -c` wrapper. Status 137 means the host killed it; no exit line means the whole process group was killed.
  - Over 256 KB the log moves to `worker.log.1` (one older file kept).
  - `DetachedTaskQueueLauncher::workerLogPath(string $queuePath)` and `logTail(string $queuePath, int $lines = 40): list<string>` (reads at most the last 64 KB).
  - The start line is written only for real starts, not when a test records the command.
- Verification:
  - `DetachedTaskQueueLauncherTest` 5/5, including a real start of a stand-in worker that prints a memory error and exits 3 (log shows start, error and status 3), rotation past the limit, an empty tail with no log, and `FORUM_TASK_QUEUE_AUTO_START=false`.
  - `AutomaticReadModelRebuildTest`, `ReadModelRequestRebuildTest`, `TaskQueueCommandTest` pass. Full suite not run.
- Notes: the worker still runs with `--quiet`, so the log holds starts, errors and exits, not progress (progress stays in the queue's progress lines). The worker prints no private configuration.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 5 - The wait page ends in a failure, not forever

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `AutomaticReadModelRebuild::request()` answers `failed` (was `maintenance`) when attempts are used up or no worker could start, and `failure()` says why: `reason` (`attempts_used_up`, `worker_unavailable`), `worker_start`, `attempts` ("3 of 3"), the task's last `error`, `last_progress` and `since`. Unexpected queue errors stay `maintenance` but now keep the error (`queue_error`) instead of swallowing it.
  - `ReadModelUnavailable` carries `reason` and `details`; `Application` passes the failure through.
  - `FrontController`: the failed state reads "This update didn’t finish / The site’s data update stopped. The operator can restart it from Deploy; this page will keep checking." with a closed Details (step `read-model rebuild`, the failure fields, time) and Copy. It still reloads itself. The deploy script's JSON gets `read_model_failed` and the same details. Preview at `/preview/rebuild-failed`.
  - `site.css`: `.wait-page__details`.
- Verification:
  - `AutomaticReadModelRebuildTest`, `ReadModelRequestRebuildTest` (failed state and reasons), `ReadModelBusyPageTest`, `LocalAppSmokeTest::testFrontControllerMakesOnlyOneDisabledFallbackLaunchAttempt` (now the failed page with `worker start: disabled`) and `::testFrontControllerPreviewsWaitPagesWithoutTouchingTheReadModel` (failed preview): all pass.
  - Screenshots of `/preview/rebuild-failed` on the local server at 1200 px and 375 px (Details open); text wraps, no horizontal scroll.
  - Full suite not run.
- Notes: visitors see the task's error and last progress line, never the worker log. The look stays plain; its design is cycle 3 (`wait_page_design`).

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 6 - Automatic retry; Deploy page log, cron and rebuild time

**Original estimate: 0.12**
**Revised estimate: 0.12** (2026-12-06, changed scope: the Deploy page Retry button became an automatic retry; similar size)
**Retrospective: 0.14**

- Finding: the Deploy page can't be opened while the site is in this state. `Application::handle()` calls `ensureReadModel()` before routing `/tools/deploy/`, and the operator check needs the read model's approvals, so during a schema rebuild, or after it fails, the Deploy page shows the same wait page. A Retry button there would be unreachable exactly when it's needed.
- Decision (Ilya, 2026-12-06, asked mid-stage): an automatic retry instead of a Retry button; worker log lines only on the Deploy page, not the failed page.
- Changes:
  - `AutomaticReadModelRebuild`: a rebuild whose attempts are used up opens again on its own 15 minutes after it failed (`AUTOMATIC_RETRY_AFTER_SECONDS = 900`), until more than 3 rebuilds have failed in the last day (`AUTOMATIC_RETRIES_PER_DAY = 3`). A host that couldn't start a worker is tried again after the same delay. The failure details carry `next_try` (a time, or `none today`); the failed page says either "It will try again on its own" or that it won't today and `./v3 rebuild` runs it. Retries are driven by page requests (the failed page reloads itself), as worker restarts already are.
  - `SqliteTaskQueueStore::automaticRecoveryOpenedAt()` and `failedTaskCountSince()`. No storage change.
  - Deploy page "Site data" row: a failed rebuild shows its attempts, last error and the retry rule; a finished one shows how long it took from queued to done and the attempt; the worker log's last 40 lines sit under a closed, copyable "Worker log" (operators only). The "Task worker" row offers the cron line under "Run it every minute with cron" when the worker isn't running (operators only). The row also shows when the last rebuild failed, not only while one is pending.
  - `TaskQueueCron::workerLine()` now builds the cron line for both `./v3 cron` (output unchanged, checked before and after) and the Deploy page. `DeployController` takes the project root for it.
- Verification:
  - `AutomaticReadModelRebuildTest` 6/6: retry after the delay (not before), no automatic retry after four failures in a day (`none today`), a host that can't start a worker tried again after the delay.
  - `DeployPageTest` 8/8: the existing rebuild-following test now also checks the cron line, the failed row (attempts, error, retry rule, worker log) and the finished row. The finished-row check only runs when the row is shown (it appears after a deploy that queued a rebuild); the fixture has no deploy, so that assertion is effectively skipped. Recorded as a gap.
  - Full suite not run.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 7 - Replay the failure paths, docs

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - Concept entries: [internal task queue](../../concepts/internal_task_queue.md) (worker liveness, restarts, automatic retry, `worker.log`, `FORUM_TASK_QUEUE_AUTO_START`), [busy page](../../concepts/busy_page.md) (failed state, new preview), [read-model rebuild](../../concepts/read_model_rebuild.md) (hosted schema mismatch always goes to a worker), [application update](../../concepts/application_update.md) (Site data row).
  - Runbooks: `docs/runbooks/operator_recovery.md` (schema recovery now starts its own worker, restarts, retry, `worker.log`) and `docs/runbooks/production_deploy.md` (`FORUM_TASK_QUEUE_AUTO_START`, worker behavior).
  - Epic checklist: cycle 1 items ticked, with the Retry change and the phase-times gap noted; cycle 3's failed-state item updated.
- Verification (replay script outside the repo, real detached workers, PHP 8.3 CLI standing in for FastCGI through `useRequestsMayRebuildSchemaForTests(false)`, on the 11,031-commit copy of zenmemes.com's records):
  1. Schema bump, no cron, emergency flag off: first visit `rebuilding`; site served again after 10.6 s; `worker.log` shows start and exit 0. Passed.
  2. Worker killed (SIGKILL) mid-rebuild: still `rebuilding` until it counts as silent (backdated); the next visit restarted it; site back 9.8 s later, attempts 2; log shows `Killed`, `status 137`, a new start, `status 0`. Passed.
  3. Killed three times: third visit answers `failed` with reason `attempts_used_up`, attempts 3 of 3, the stall error, last progress line and `next_try` 15 minutes on; 16 minutes later (backdated) the next visit restarted it and the site came back in 10.2 s. Passed.
  4. No worker can start (`FORUM_TASK_QUEUE_AUTO_START=false`): `failed` with `worker_unavailable`, `worker start: disabled` and `next_try`; after the delay a visit started a worker and the site came back in 10.2 s. Passed.
  5. Cron running, no visitors: the page answers `updating` and starts nothing; a cron worker killed mid-rebuild and silent is requeued and finished by the next cron run (`run --limit=1`, 10.6 s) with no page visit. Passed.
  - Smoke set plus all touched tests: 587/587. `LocalAppSmokeTest` in full: 170/170. `git diff --check` clean. Full suite not run.
- Notes:
  - Pending, not claimed: the production check on zenmemes.com (DreamHost FastCGI) after Ilya deploys. The replay ran the CLI SAPI with the hosted-server rule forced on; DreamHost's process limits and real kill behavior are unverified.
  - Waiting 120 s for silence and 15 minutes for the retry were simulated by backdating timestamps in the queue database; the code paths are the real ones.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Cycle closeout

- Delivered: a schema-bump rebuild behind a hosting web server always runs in a worker; a silent or never-started worker is replaced (by a page request or cron) up to 3 attempts; a replaced worker can't close the task; failures show "This update didn’t finish" with Details and retry automatically after 15 minutes, up to 3 times a day; worker errors and exit status land in `worker.log`; the Deploy page shows rebuild time, attempts, last error, the log and the cron line.
- Changed from the approved plan, with Ilya's decision: no Retry button (the Deploy page can't open during a failed rebuild); automatic retry instead; log lines only on the Deploy page.
- Changed without a separate decision, for review: in-request rebuilds after a schema change remain on the local server and CLI (Stage 3); new `FORUM_TASK_QUEUE_AUTO_START=false` switch.
- Storage changes: none (read model and task-queue database).
- Gaps: phase times aren't shown on the Deploy page; the finished-rebuild row check in `DeployPageTest` doesn't run in its fixture; production evidence pending.
- **Retrospective cycle assessment: 0.7** (projected 0.6). New understanding rather than new scope: the activity-evidence progress lines, the hosted-only rule and the Deploy page reachability finding. Single exposed Claude rater. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
