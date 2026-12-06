> **Feature plan:** [Step 1](./rebuild_liveness_step1_solution_assessment.md) · [Step 2](./rebuild_liveness_step2_feature_description.md) · [Step 3](./rebuild_liveness_step3_development_plan.md) · [Step 4](./rebuild_liveness_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_liveness`; host ledger [rebuild_liveness.md](../effort_ledger/rebuild_liveness.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6** (revised from 0.5)

Epic: cycle 1 of the [schema rebuild checklist](../schema_rebuild_checklist.md).

# Step 1: Solution Assessment — Rebuild liveness

## Original Query

Site rebuilds after a schema bump take a long time, sometimes never finish, and also the page looks very plain and unfinished. Let's work on a plan to address all of these, please?

Is the rebuild made of small atomic steps so that it can be resumed?

Great work! Are we ready to start building?

I feel like all options have something useful we can pull together?

## Understood Intent

This cycle covers "sometimes never finish": after a schema bump, a rebuild either completes or the site says plainly that it failed, with a way to retry and the reason. Resuming, the wait page and prebuild are later cycles in the checklist.

## Revised Direction

Ilya asked to pull useful parts from all three options together (2026-12-06). Option D below combines them; the original options stay as written.

## Problem Statement

A schema-bump rebuild can end up with nothing running while every page still says "Back in a moment", and nobody can see why.

## What the code does now

Three paths can strand it, depending on how the host is set up:

1. **No cron, detached launch on** (`FORUM_TASK_QUEUE_EMERGENCY_LAUNCH_ENABLED`): one worker starts, and only one launch is ever allowed per task. If it dies, the task stays `running` and visitors are told "rebuilding" indefinitely.
2. **No cron, launch off:** a page request rebuilds inside itself under the write lock. If the request is cut off (FastCGI timeout, process limit), the next one starts again from zero.
3. **Cron running:** a dead worker's claim is released only after 900 s, and only the next cron run notices.

In every path the worker's output goes to `/dev/null`. Which path zenmemes.com is on is unconfirmed; `./v3 task-queue status` there would tell us.

## Concepts touched

- [Internal task queue](../../concepts/internal_task_queue.md): changed in every option.
- [Read-model rebuild](../../concepts/read_model_rebuild.md): used unchanged.
- [Busy page](../../concepts/busy_page.md): changed in every option (a failed state).
- [Application update](../../concepts/application_update.md): changed in A, B and D (rebuild time, cron status and Retry on the Deploy page).

## Option A — Visitors' requests supervise the rebuild

**Estimate: 0.5**
Driver: launch bookkeeping and dead-worker detection. Uncertainty: what actually kills the worker on DreamHost.

The rebuild's existing progress lines become its heartbeat. When a page request finds the task running with no heartbeat for about 60 s, it releases the claim and starts a new worker, up to 3 tries. A schema rebuild always uses a detached worker, even without the emergency flag (as Import already does since `import_without_worker`), so page requests never rebuild in place. The worker writes to a log file. When tries run out, the wait page says the rebuild failed, and the Deploy page shows Retry, the log's last lines under Details, and each rebuild's time.

- Pro: works on any host with traffic, no cron needed.
- Pro: removes path 2, the only path where a visitor's request does the rebuild.
- Con: with no traffic, a dead worker waits for the next visitor.

## Option B — Cron supervises the rebuild

**Estimate: 0.4**
Driver: setup guidance for each host. Uncertainty: DreamHost's cron interval.

The Deploy page checks for a fresh cron heartbeat and walks the operator through adding the `./v3 cron` line when it's missing. The worker releases a dead claim by heartbeat instead of after 900 s. Log file, failed state, Retry and timings as in A.

- Pro: one supervisor for every queued task, not only rebuilds.
- Con: a manual step on each host; local installs usually have no cron.
- Con: until cron is set up, paths 1 and 2 remain.

## Option C — The rebuild advances in small steps, one per request

**Estimate: 0.8**
Driver: needs `rebuild_resume` first. Uncertainty: total time when traffic is light.

Each page request runs one short batch of the rebuild and returns, so no long-lived process exists to be killed.

- Pro: nothing to kill on a strict shared host.
- Con: depends on cycle 2; slower overall; visitors' requests do the work.

## Option D — All three together (recommended)

**Estimate: 0.6**
Driver: A's launch bookkeeping plus B's cron check. Uncertainty: what kills the worker on DreamHost.

- **From A:** the rebuild's progress lines are its heartbeat; a page request that finds no heartbeat for about 60 s restarts the worker, up to 3 tries. A schema rebuild always gets a detached worker, so page requests never rebuild in place. Worker log file, failed state on the wait page, Retry, log under Details and rebuild times on the Deploy page.
- **From B:** the worker itself releases a dead claim by heartbeat instead of after 900 s, so hosts with cron recover within a minute, even with no visitors. The Deploy page shows whether cron is running and, when it isn't, the `./v3 cron` line to add. A suggestion, never a requirement.
- **From C:** when no detached worker can start at all (`proc_open` disabled or failing), page requests advance the rebuild one batch at a time instead of attempting all of it. That needs `rebuild_resume`, so this cycle only reports the host as unable to start a worker (failed state, with that reason under Details); cycle 2 adds the batch fallback.

Why together: A covers hosts with traffic and no cron, B covers quiet hosts with cron, C covers hosts that can't start processes. Each one alone leaves one of those stranded.

## Recommendation

Option D. Vertical slice: deploy a schema bump, kill the worker mid-rebuild, and the site either finishes (restarted by a visitor or by cron) or shows a failure with the reason and Retry. C's batch fallback lands in `rebuild_resume`.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

Storage changes: none to the read model. ⚠ Task-queue database (not the read model): allowing more than one launch per task changes `automatic_recovery_launches`, whose (reason, task_id) key now allows exactly one. Step 3 will name the exact change.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study checkpoint

2026-12-06 — Step 1 handoff, `v3/rebuild_liveness`, scope v1 (Option A plus B's claim release), R1/P2; R1 hashes not re-verified. Starting revision `6c15b8a0d`. Single exposed Claude rater; no pristine intake (the rebuild, queue and deploy code were read while writing the epic checklist). Intake and projected total **0.5**; option estimates A 0.5, B 0.4, C 0.8, non-additive.

2026-12-06 — Step 1 revision, scope v2 (Option D: A + B's claim release and cron check + C's fallback deferred to `rebuild_resume`). Projected total 0.5 → **0.6**; changed scope, not new understanding: the Deploy page cron check and the no-worker failure reason are added. Same rater, exposure and references.
