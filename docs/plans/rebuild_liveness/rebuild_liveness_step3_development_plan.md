> **Feature plan:** [Step 1](./rebuild_liveness_step1_solution_assessment.md) · [Step 2](./rebuild_liveness_step2_feature_description.md) · [Step 3](./rebuild_liveness_step3_development_plan.md) · [Step 4](./rebuild_liveness_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_liveness`; host ledger [rebuild_liveness.md](../effort_ledger/rebuild_liveness.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Approved: Step 1 Option D (`c885cb63a`), Step 2 (`bfc759835`). Epic: cycle 1 of the [schema rebuild checklist](../schema_rebuild_checklist.md).

# Step 3: Development Plan — Rebuild liveness

Storage changes: none. Read model: no table, column or index changes. Task-queue database: also none. Step 1 and 2 expected the one-start-per-rebuild key in `automatic_recovery_launches` to change; instead, a restart reuses the existing row (its status goes back to `starting`), and the existing `internal_tasks.attempts` / `max_attempts` (already 3 for rebuilds) is the cap.

## Concepts touched

- [Internal task queue](../../concepts/internal_task_queue.md): changed; add *worker liveness* (a running rebuild is alive while its progress lines arrive) and restarts.
- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed; a schema mismatch never rebuilds in a page request.
- [Busy page](../../concepts/busy_page.md): changed; adds the failed state.
- [Application update](../../concepts/application_update.md): changed; Deploy page Retry, worker log, cron status, rebuild time.
- [Operator command progress](../../concepts/operator_command_progress.md): used unchanged.

## Completion Contract

- Normal entry: Deploy now, the queued Deploy or `./v3 deploy` with a commit that changes the read-model schema.
- End-to-end outcome: the site returns on its own, including when the first worker is killed mid-rebuild, with no page request doing the rebuild.
- Recovery: after 3 starts fail, or when no worker can start, the wait page shows a failure with closed Details; the Deploy page's Retry starts it again.
- Deployment/external verification: Ilya deploys to zenmemes.com; the Deploy page after the next schema-bump deploy shows the rebuild's time, or the failure and its reason.
- Release condition: merged, deployed, and that evidence seen.

## Key Risks

- **High risk:** **a live worker is declared dead.** A blocking step (Git history reads) can run long without a progress line. Impact: a second worker starts. Early validation: Stage 1 measures the longest gap between lines on the benchmark fixture and a qdb-sized copy. Mitigation: the threshold sits well above that gap (starting at 120 s), plus a line before and after each blocking read.
- **Two workers finish the same task.** Impact: double swap or a stale `completed` mark. Mitigation: Stage 2 marks completion only for the worker holding the current claim (matching `claimed_at`); the swap already runs under the write lock and validates the candidate.
- **No worker can start on DreamHost.** Impact: the failed state instead of a rebuild. Early validation: Stage 7 checks `proc_open` there via the Deploy page. Mitigation: the reason names it; cycle 2 adds the per-request fallback.
- **DreamHost kills every attempt at the same point.** Mitigation: the log from Stage 4 shows where; cycle 2 is next.

## Stage 1

**Estimate: 0.1**

- Goal: tell a dead rebuild from a slow one.
- Dependencies: none.
- Expected changes: `SqliteTaskQueueStore::taskHeartbeatAt(int $taskId): ?string` (latest progress line, else `claimed_at`); `releaseStalledTask(int $taskId, int $silentSeconds): string` returns `requeued`, `failed` (attempts used up; opens the existing circuit) or `alive`. `recoverAbandonedRunning()` uses the heartbeat for rebuild tasks (120 s) and keeps 900 s for others. Progress lines around the builder's blocking Git reads.
- Verification approach: `TaskQueueStoreTest` cases for each outcome; measure the longest gap between progress lines on the fixture and a qdb-sized copy, recorded in Step 4.
- Estimate details: driver: heartbeat query plus measurement; uncertainty: the longest gap on a large repo.
- Risks or open questions:
  - Impact: a live worker requeued.
  - Early warning / validation: the measured gap.
  - Mitigation: threshold well above it.
- Canonical components/API contracts touched: `SqliteTaskQueueStore` (`recoverAbandonedRunning`, `task_queue_progress_events`), `ReadModelBuilder` progress reporter.

## Stage 2

**Estimate: 0.1**

- Goal: restart a dead rebuild from a page request.
- Dependencies: Stage 1.
- Expected changes: `AutomaticReadModelRebuild::request()`: when the launch is `launched` (or `failed`) and the task is silent, release it (Stage 1); if requeued, reset the same launch row to `starting` and start a worker. One restart per check, under the queue's immediate transaction. `markCompleted`/`markFailed` take the claim's `claimed_at` so a late worker can't close a task someone else holds.
- Verification approach: tests: silent task → one restart; concurrent requests → one restart; third failure → `failed`; late worker's completion ignored.
- Estimate details: driver: launch bookkeeping; uncertainty: low.
- Risks or open questions: restart storms; mitigated by the transaction and the attempts cap.
- Canonical components/API contracts touched: `AutomaticReadModelRebuild`, `reserveAutomaticRecoveryLaunch`/`completeAutomaticRecoveryLaunch` (gain a reuse path), `TaskQueueWorker`.

## Stage 3

**Estimate: 0.08**

- Goal: a schema mismatch never rebuilds inside a page request.
- Dependencies: Stage 2.
- Expected changes: in `Application` (the `workerAvailable()` branch), unreadable reasons always queue and start a worker through the ungated launcher path (as `launchForOperator` does for Import). Readable reasons (stale marker, behind HEAD) keep today's behavior. When starting fails (`unavailable`/`failed`), the state is `failed` with reason `worker_unavailable`.
- Verification approach: `ReadModelRequestRebuildTest`: schema mismatch with the flag off starts a worker and shows the wait page; `proc_open` unavailable → failed state; stale marker unchanged.
- Estimate details: driver: keeping readable paths unchanged; uncertainty: local installs without `./v3 start`'s worker.
- Risks or open questions: a host that relied on in-request rebuilds now shows a failure; the failure names the cause and Retry/`./v3 rebuild` fix it.
- Canonical components/API contracts touched: `Application::rebuildReadModelInRequest` (no longer reached for schema reasons), `DetachedTaskQueueLauncher`.

## Stage 4

**Estimate: 0.06**

- Goal: keep the worker's output.
- Dependencies: none.
- Expected changes: `DetachedTaskQueueLauncher` appends to `worker.log` in the task-queue directory instead of `/dev/null`, with a start line (time, task id, PHP binary); kept under 256 KB by moving the old file to `worker.log.1`. `DetachedTaskQueueLauncher::logTail(int $lines): list<string>`.
- Verification approach: `DetachedTaskQueueLauncherTest`: command writes to the log; rotation; tail on a missing file.
- Estimate details: driver: shell redirection; uncertainty: low.
- Risks or open questions: secrets in the log; the worker prints progress and errors only, and the test checks no private config values appear.
- Canonical components/API contracts touched: `DetachedTaskQueueLauncher`.

## Stage 5

**Estimate: 0.1**

- Goal: the wait page ends in a failure, not forever.
- Dependencies: Stages 2–3.
- Expected changes: `ReadModelUnavailable` gains state `failed` with a reason (`attempts_used_up`, `worker_unavailable`); the blocked circuit maps to `failed`, not `maintenance`. `renderReadModelRecovery`: "The site's update didn't finish. The operator can retry it from Deploy." plus closed Details (step `read-model rebuild`, reason, attempts, last progress line, time) with Copy; no log lines for visitors. Preview at `/preview/rebuild-failed`. Wait page JSON for the deploy script carries the same code.
- Verification approach: `ReadModelBusyPageTest` for each state; preview screenshots at phone and desktop width.
- Estimate details: driver: state plumbing; uncertainty: low. Visual design is cycle 3.
- Risks or open questions: wording; follows AGENTS.md UI copy rules.
- Canonical components/API contracts touched: `FrontController::renderWaitPage`, `WAIT_PREVIEWS`, error Details pattern (CONTRIBUTING).

## Stage 6

**Estimate: 0.12**

- Goal: the operator can see why and retry, from a phone.
- Dependencies: Stages 4–5.
- Expected changes: Deploy page rebuild row: failed state with Retry (POST `action=retry_rebuild`, root only, same checks as the other Deploy actions; resets the circuit and requests a rebuild); the log's last 40 lines under closed Details with Copy; cron line: running, or not seen with the `./v3 cron` output; last rebuild's duration and attempts (from the task's times). The "run `./v3 rebuild` over SSH" text stays as a fallback in Details.
- Verification approach: `DeployPageTest` for each state and Retry permissions; screenshot at iPhone SE width.
- Estimate details: driver: page states; uncertainty: low.
- Risks or open questions: Retry while a worker is alive; refused with "already running".
- Canonical components/API contracts touched: `DeployController`, `templates/pages/deploy.php`, `scripts/task_queue.php reset-recovery`, `./v3 cron`.

## Stage 7

**Estimate: 0.1**

- Goal: replay the failure paths end to end, and record.
- Dependencies: Stages 1–6.
- Expected changes: none in code. On a local copy with a schema bump: (1) flag off, no cron: worker starts, site returns; (2) worker killed mid-rebuild: restarted after the next request, site returns; (3) killed three times: failed page, Retry works; (4) `proc_open` disabled: failed with `worker_unavailable`; (5) cron running: recovery without page requests. Update the concept entries and tick the epic checklist.
- Verification approach: smoke set plus the touched tests (full suite not run); screenshots of the failed wait page and Deploy page.
- Estimate details: driver: five scenarios; uncertainty: killing at a repeatable point.
- Risks or open questions: production evidence (Known environment) waits for Ilya's deploy; recorded as pending, not claimed.
- Canonical components/API contracts touched: concept docs, `docs/plans/schema_rebuild_checklist.md`.

## Study checkpoint

2026-12-06 — Step 3 handoff, scope v2 (Option D), R1/P2. Projected total **0.6** reaffirmed. New understanding, same scope: no task-queue storage change is needed. Stage work estimates 0.1, 0.1, 0.08, 0.06, 0.1, 0.12, 0.1, non-additive. Single exposed Claude rater.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
