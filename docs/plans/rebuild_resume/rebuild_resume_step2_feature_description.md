> **Feature plan:** [Step 1](./rebuild_resume_step1_solution_assessment.md) · [Step 2](./rebuild_resume_step2_feature_description.md) · [Step 3](./rebuild_resume_step3_development_plan.md) · [Step 4](./rebuild_resume_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_resume`; host ledger [rebuild_resume.md](../effort_ledger/rebuild_resume.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.8**

Epic: cycle 2 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved direction: Step 1 Option C (`67e0b4d2b`); checklist updated in `b4f4d6ea6`. Branch `feat/rebuild-resume` from `main` at `f320c87c7`.

# Step 2: Feature Description — Rebuild resume

## Problem

Every restart of a schema-bump rebuild begins from zero. A host that kills long or memory-heavy processes can kill each attempt at the same point, so `rebuild_liveness`'s three restarts end in the failed page. A host that can't start a worker never rebuilds at all.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed. The candidate keeps a stable name, finished phases and batches survive a kill, and later phases read from the candidate instead of memory.
- [Internal task queue](../../concepts/internal_task_queue.md): changed. A restarted worker resumes the candidate instead of starting a new one.
- [Busy page](../../concepts/busy_page.md): changed. With no worker, each page request advances the rebuild by one short slice.
- [Application update](../../concepts/application_update.md): changed. The Deploy page shows each phase's time.
- Proposed addition to the read-model rebuild entry: *resumable candidate*, a candidate file that records its finished phases and batch position.

## User stories

- As the operator, I want a killed rebuild to continue where it stopped so that the three restarts make progress instead of repeating it.
- As the operator on a host that forbids background processes, I want visitors' page loads to finish the rebuild so that the site comes back without SSH.
- As a visitor, I want the wait page to stay quick to load even when it is doing rebuild work.
- As the operator, I want to see how long each phase took so that we know which phase to speed up.

## Core requirements

- A restarted worker reuses the last attempt's candidate and loses at most one batch of work.
- A resumed build gives the same read model as an uninterrupted build, table for table.
- When no worker can start, page requests advance the rebuild one time-boxed slice at a time. Only one request works at a time; the others show the wait page.
- Candidates from another schema identity or another starting HEAD are deleted at the start of a rebuild.
- The Deploy page shows each finished rebuild's phase times, including resumed phases, from the task's existing progress lines.

## Delivery scope

- Work type: application change.
- Storage changes: none. No read-model table, column or index is added, changed or removed. Progress lives in rows of the candidate's existing `metadata` table and is removed before the swap. Fields the tables lack (`source_path`, `source_commit_sha`) are re-derived or kept in a scratch file beside the candidate. The task-queue database is unchanged.
- Out of scope: catching up after HEAD moves (moved to `deploy_prebuild`), the wait page's design (cycle 3), making phases faster (cycle 5).

## Completion boundary

- Normal entry: Deploy now (or `./v3 deploy`) with a commit that changes the read-model schema.
- End-to-end outcome: the site comes back even when each worker is killed partway through.
- Recovery: a killed worker's replacement resumes; with no worker, visitors' page loads finish the rebuild; the failed page from `rebuild_liveness` stays for real errors.
- Release: merged and deployed to zenmemes.com; one schema-bump deploy there finishes, and the Deploy page shows its phase times.

## Known environment

zenmemes.com on DreamHost (PHP as FastCGI). Its request time limit and process killer are unmeasured, and cycle 1's production check is still pending. Evidence: the Deploy page's phase times and attempts after a real schema-bump deploy there. If DreamHost can start a worker, the page-request slice is not exercised there; it is replayed locally with worker starts turned off.

## Risks

- **A resumed build differs from a clean one.** Impact: wrong counts or missing rows go live. Earliest check: a test kills the worker in every phase and mid-batch, then compares every table with a clean build. Mitigation: the comparison blocks the swap in tests; any phase that can't resume safely restarts from its beginning instead.
- **Reading the corpus back changes results.** Two fields aren't in the tables. Earliest check: Step 3 lists every corpus field each later phase uses and its source. Mitigation: re-derive, or a scratch file; never a column without renewed approval.
- **A page-request slice runs past the host's time limit.** Impact: the slice is cut off every time. Earliest check: Step 3 sets the slice budget well under PHP's default limit and keeps batches small. Mitigation: a cut-off slice loses only its own batch.
- **Two workers write one candidate.** A worker thought dead may still run. Mitigation: only the task's current claim may write; Step 3 names the lock.

## Shared component inventory

- `src/ForumRewrite/ReadModel/ReadModelBuilder.php`: phases split so each can commit and be skipped; `measure()` and `progressItems()` stay the progress and timing source.
- `ReadModelCandidateBuilder.php`: stable candidate name, resume and orphan cleanup; `assertValid()` unchanged.
- `ReadModelCandidatePromoter.php`, `ReadModelRebuildTaskHandler.php`: reused; the behind-HEAD path is unchanged.
- `src/ForumRewrite/TaskQueue/AutomaticReadModelRebuild.php`: the `worker_unavailable` path advances a slice instead of failing.
- `templates/pages/deploy.php` "Site data" row and `DeployController`: extended with phase times read from the task's progress lines.

## User flow

1. The operator taps Deploy now; the commit changes the schema.
2. A worker builds the candidate, committing phase by phase and batch by batch.
3. The host kills the worker; the next visit or cron run starts another, which continues.
4. On a host with no worker, each visit advances the build a little.
5. The site returns; the Deploy page shows each phase's time.

## Success criteria

- Killing the worker in each phase and mid-batch, on the copy of zenmemes.com's records: the next worker finishes, and every table matches a clean build.
- A resumed attempt repeats at most one batch of the killed attempt's work.
- With worker starts turned off, page requests alone finish the rebuild, each request under the slice budget.
- No orphan candidates remain after a finished rebuild.
- The Deploy page shows phase times after a finished rebuild.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study checkpoint

2026-12-06 — Step 2 handoff, scope v1 (Option C), R1/P2. Projected total **0.8** reaffirmed; no scope change since Step 1. Single exposed Claude rater.
