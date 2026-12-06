> **Feature plan:** [Step 1](./rebuild_liveness_step1_solution_assessment.md) · [Step 2](./rebuild_liveness_step2_feature_description.md) · [Step 3](./rebuild_liveness_step3_development_plan.md) · [Step 4](./rebuild_liveness_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_liveness`; host ledger [rebuild_liveness.md](../effort_ledger/rebuild_liveness.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Epic: cycle 1 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved direction: Step 1 Option D (`c885cb63a`).

# Step 2: Feature Description — Rebuild liveness

## Problem

After a schema bump, the site shows "Back in a moment" until a full rebuild finishes. If the worker doing it dies, or a page request doing it is cut off, nothing starts it again and nothing records why, so the site can stay on that page indefinitely.

## Concepts touched

- [Internal task queue](../../concepts/internal_task_queue.md): changed (heartbeat-based release of dead claims; more than one worker start per rebuild).
- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed (never runs inside a page request when a schema change made the site unreadable; records its time).
- [Busy page](../../concepts/busy_page.md): changed (a failed state with Details).
- [Application update](../../concepts/application_update.md): changed (Deploy page: Retry, worker log, cron status, rebuild time).
- [Operator command progress](../../concepts/operator_command_progress.md): used unchanged; the rebuild's existing progress lines become its heartbeat.
- Proposed addition to the internal task queue entry: *worker liveness*, a running task counts as alive while its progress lines keep arriving.

## User stories

- As a visitor, I want the "Back in a moment" page to end, either with the site or with an honest "this failed", so that I'm not left refreshing forever.
- As the operator, I want a dead rebuild restarted without SSH so that a deploy from my phone recovers on its own.
- As the operator, I want to see why a rebuild failed and retry it from the Deploy page so that I can fix it from my phone.
- As the operator, I want to know whether cron is running and how to add it so that quiet hosts recover too.
- As the operator, I want each rebuild's duration recorded so that "it takes a long time" becomes a number we can improve.

## Core requirements

- A schema-bump rebuild always runs in a separate worker, never inside a visitor's page request.
- A worker with no progress for about 60 s counts as dead. The next page request or cron run restarts it, up to 3 starts per rebuild.
- After the last start fails, or when the host can't start a worker at all, the wait page shows a failure (short message plus closed Details), not "Back in a moment".
- The worker's output goes to a log file. The Deploy page shows its last lines under Details, a Retry button, cron status with the `./v3 cron` line when cron isn't running, and the last rebuild's duration.
- Details never include secrets; the log holds only what the worker already prints.

## Delivery scope

- Work type: application change.
- Storage changes: none to the read model. ⚠ Task-queue database: the worker-start record must allow up to 3 starts per rebuild instead of 1. Step 3 names the exact change.
- Out of scope: resuming a rebuild (cycle 2), the wait page's design (cycle 3), prebuild (cycle 4).

## Completion boundary

- Normal entry: Deploy now (or `./v3 deploy`) with a commit that changes the read-model schema.
- End-to-end outcome: the site comes back on its own, even when the first worker is killed mid-rebuild.
- Recovery: after 3 failed starts, the wait page says so, and the Deploy page's Retry starts the rebuild again.
- Release: merged, deployed to zenmemes.com, and one schema-bump deploy there either finishes or shows the failure with a reason.

## Known environment

zenmemes.com on DreamHost (PHP as FastCGI). Which of the three stranding paths it's on is unconfirmed. Before Step 3, `./v3 task-queue status` there (or the Deploy page's worker line) shows whether cron runs and whether a detached worker can start. Evidence of recovery: the Deploy page after a real schema-bump deploy there.

## Risks

- **DreamHost kills every attempt at the same point.** Three starts then fail the same way. Impact: failure is shown instead of silence, but the site still can't finish. Earliest check: the worker log from the first real failure. Mitigation: cycle 2 (resume) is next in the epic.
- **Restart storms.** Many visitors could each try to restart a worker. Mitigation: one start per check, recorded under the queue's existing lock, capped at 3.
- **A slow phase with no progress lines looks dead.** Impact: a live worker killed and restarted. Earliest check: Step 3 lists phases that can run 60 s without a line. Mitigation: a throttled line inside long phases.
- **Two workers at once.** A worker thought dead may still be running. Mitigation: the claim release and the swap already happen under locks; Step 3 confirms a late worker's finished file is discarded safely.

## Shared component inventory

- `src/ForumRewrite/TaskQueue/AutomaticReadModelRebuild.php`, `SqliteTaskQueueStore.php` (`requestAutomaticRebuild`, `*AutomaticRecoveryLaunch*`, `recoverAbandonedRunning`, `executorHeartbeatStatus`): extended, not replaced.
- `DetachedTaskQueueLauncher.php`: extended to write a log; `launchForOperator` (Import's no-flag path) is the precedent for always starting a worker.
- `ReadModelRebuildTaskHandler.php` progress lines and `task_queue_progress_events`: reused as the heartbeat.
- `Application::rebuildReadModelInRequest`: no longer used for schema mismatches.
- `FrontController::renderWaitPage` and `templates/pages/deploy.php` (which already shows rebuild status and progress): extended with the failed state, Retry, log and cron status.
- `./v3 cron` and `scripts/task_queue.php reset-recovery`: reused for the cron line and Retry.
- Details disclosure with Copy: reuse the pattern in CONTRIBUTING's error guidance and `templates/partials/agent_prompt.php`.

## User flow

1. The operator taps Deploy now; the commit changes the schema.
2. Visitors see "Back in a moment"; a worker rebuilds.
3. If the worker dies, the next visit or cron run starts another.
4. The site returns, or after 3 starts the wait page shows the failure.
5. The operator opens Deploy, reads the reason under Details, and taps Retry.

## Success criteria

- Killing the worker mid-rebuild on a test copy: the rebuild restarts within about 90 s of the next request and finishes.
- With no worker possible: the wait page shows the failure with the reason within one request, never an endless "Back in a moment".
- No page request performs a full rebuild after a schema bump.
- The Deploy page shows the last rebuild's duration, the log's last lines and cron status, and Retry restarts a failed rebuild.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study checkpoint

2026-12-06 — Step 2 handoff, scope v2 (Option D), R1/P2. Projected total **0.6** reaffirmed; no scope change since Step 1. Single exposed Claude rater.
