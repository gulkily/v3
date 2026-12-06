> **Feature plan:** [Step 1](./rebuild_resume_step1_solution_assessment.md) · [Step 2](./rebuild_resume_step2_feature_description.md) · [Step 3](./rebuild_resume_step3_development_plan.md) · [Step 4](./rebuild_resume_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_resume`; host ledger [rebuild_resume.md](../effort_ledger/rebuild_resume.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.8**

Epic: cycle 2 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Predecessor: [rebuild_liveness](../rebuild_liveness/rebuild_liveness_step4_implementation_summary.md) (merged in #573). Base: `main` at `f320c87c7`.

# Step 1: Solution Assessment — Rebuild resume

Storage changes: none in any option. No read-model table, column or index is added, changed or removed. Progress is kept as rows in the candidate's existing `metadata` key/value table and removed before the swap. The task-queue database is unchanged. If Step 3 finds an option needs more, it stops and asks.

## Original Query

Next: cycle 2, rebuild_resume (section "## 2. `rebuild_resume`" in the checklist). Mode: staged Railspike cycle. Nothing is approved for it yet: write Step 1 (solution assessment) only, then stop for "Approved Step 1". Include its "Storage changes:" line (read AGENTS.md "Read-model schema changes are loud"). Its scope also carries the batch fallback for hosts that can't start a worker and the per-phase times on the Deploy page.

## Understood Intent

When a worker dies mid-rebuild, the next worker picks up where it stopped instead of starting from zero. Two leftovers from `rebuild_liveness` ride along: page requests advance the rebuild when no worker can start, and the Deploy page shows how long each phase took.

## Problem Statement

Every restart rebuilds from zero, so a host that kills long or memory-heavy processes can kill every attempt at the same point.

## What the code does now (`f320c87c7`)

- `ReadModelCandidateBuilder` builds into `.post_index.sqlite3.candidate-<random>.sqlite3`. A failure deletes it; a killed worker leaves an orphan nothing reuses.
- `ReadModelBuilder::rebuild()` runs every phase in one transaction. The post corpus stays in memory from `index_posts` through `index_activity`. Some fields it carries, such as `source_path` and `source_commit_sha`, are not in the `posts` table.
- Each phase already writes "complete (N ms)" to the task's progress lines. The Deploy page doesn't show them.
- When HEAD moves during the build, `ReadModelRebuildTaskHandler` builds again twice, then a third time under the write lock.
- No code applies a range of commits to a read model. The incremental updater handles one write at a time.
- During a schema rebuild, web writes are blocked: `Application::handle()` needs the read model before routing. So HEAD moves then only through Git itself (sync, a push or the CLI). This is from reading the code.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed in every option.
- [Internal task queue](../../concepts/internal_task_queue.md): restarts resume instead of starting over; every option.
- [Busy page](../../concepts/busy_page.md): no-worker hosts advance the rebuild from page requests; B and C.
- [Application update](../../concepts/application_update.md): phase times on the Deploy page; every option.

## Option A — Resume by phase

**Estimate: 0.4**
Driver: re-reading the corpus on resume. Uncertainty: whether one phase alone outlasts the host's process limit.

The candidate gets a stable name per schema identity and starting HEAD. Each phase commits on its own and records itself done in `metadata`. A new worker opens the same file and skips finished phases. Phases that need the corpus re-read the canonical records without writing them again. Orphans from other identities or HEADs are deleted. The HEAD-moved path stays as it is.

- Pro: small; reuses today's phase boundaries.
- Con: a killed phase restarts from its beginning, so the longest phase can still be killed every time.
- Con: no batch fallback; one phase is too long for a page request.

## Option B — Everything in the checklist

**Estimate: 1.1**
Driver: a new commit-range catch-up. Uncertainty: how many record types the catch-up must map.

A, plus: long phases commit in batches with a cursor, so a restart loses at most one batch. Later phases read back from the candidate's tables, which bounds memory. When no worker can start, each page request advances one batch. When HEAD moved, finish at the starting HEAD, then apply the newer commits with the incremental updater. This needs a new piece that maps each commit's files to updater calls. It drops the build under the write lock.

- Pro: closes every checklist item.
- Con: above 1.0; the catch-up is new and wide.
- Con: the catch-up matters little while web writes are blocked.

## Option C — B without the catch-up (recommended)

**Estimate: 0.8**
Driver: batch cursors in five phases and the read-back. Uncertainty: fields the tables don't hold.

B's resume, batches, read-back, batch fallback, orphan cleanup and phase times. The HEAD-moved catch-up moves to `deploy_prebuild`, which needs the same piece. Until then, a build that falls behind HEAD keeps today's path: build again, then build under the write lock. Where the corpus needs a field the tables lack, Step 3 re-derives it or keeps it in a scratch file beside the candidate, never in a column.

- Pro: fixes the kill loop, and no-worker hosts can finish a rebuild.
- Pro: fits one cycle; the catch-up is built once, where it matters most.
- Con: a HEAD move during a rebuild still costs a full build.

## Recommendation

Option C. Vertical slice: start a schema rebuild, kill the worker in each phase and mid-batch, and the next worker finishes. The result matches an uninterrupted build table for table. With no worker allowed, page requests alone finish it. The Deploy page shows each phase's time. Moving the catch-up to `deploy_prebuild` changes the epic checklist; that edit waits for approval.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study checkpoint

2026-12-06 — Step 1 handoff, `v3/rebuild_resume`, scope v1 (Option C), R1/P2; R1 hashes not re-verified. Starting revision `f320c87c7`. Single exposed Claude rater; no pristine intake: the builder, candidate and task handler code were read before rating, and the epic checklist was written earlier by Claude. Intake and projected total **0.8**; option estimates A 0.4, B 1.1, C 0.8, non-additive.
