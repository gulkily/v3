> **Feature plan:** [Step 1](./rebuild_resume_step1_solution_assessment.md) · [Step 2](./rebuild_resume_step2_feature_description.md) · [Step 3](./rebuild_resume_step3_development_plan.md) · [Step 4](./rebuild_resume_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_resume`; host ledger [rebuild_resume.md](../effort_ledger/rebuild_resume.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.9** (revised from 0.8; new understanding, same scope)

Epic: cycle 2 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved: Step 1 Option C (`67e0b4d2b`), Step 2 (`5da992345`). Branch `feat/rebuild-resume` from `main` at `f320c87c7`.

# Step 3: Development Plan — Rebuild resume

Storage changes: none. Read model: no table, column or index is added, changed or removed. Resume markers are rows in the candidate's existing `metadata` key/value table, deleted before the candidate is validated and swapped in. Task-queue database: none; one new read query over the existing progress lines. New non-database files: a lock file and a scratch file beside each resumable candidate, deleted with it.

## What reading the code added since Step 2

- Phases share more than the post corpus. `ReadModelBuilder` keeps approval state, profiles, three lists of activity events, invalid-record counts and source commit hashes in memory. `index_activity` needs all of them.
- So "read the corpus back from the tables" would mean new columns or rebuilding that state. **Decision for review:** each finished corpus phase writes its in-memory output to a scratch file beside the candidate, and a resume loads it. Results stay identical by construction, with no schema change. Memory use stays as today; bounding it is not delivered in this cycle.
- Some steps can't be split into batches: the `git log` read in `resolve_post_source_commits` and the sorts. A page-request slice may run past its budget there (see Key Risks).

## Completion Contract

- Normal entry: Deploy now (or `./v3 deploy`) with a commit that changes the read-model schema; the queued rebuild runs in a worker as today.
- End-to-end outcome: when the worker is killed, the replacement resumes the same candidate and the site comes back. The read model equals an uninterrupted build, table for table.
- Required recovery: with no worker (`FORUM_TASK_QUEUE_AUTO_START=false` or a failed start), page requests advance the build in slices and finish it. A real error still ends in `rebuild_liveness`'s failed page with Details.
- Deployment and external verification: pending until Ilya deploys. On zenmemes.com, the Deploy page shows phase times and attempts after a schema-bump deploy. The slice path is replayed locally only, unless DreamHost can't start a worker.
- Release: merged PR, deployed, one schema-bump deploy on zenmemes.com finished.

## Key Risks

- **High risk:** **a resumed build differs from a clean one.** Impact: wrong rows go live with no error. Early validation: Stage 1 builds the kill-and-compare test before any phase resumes. Mitigation: every resume point is covered by that test; a phase that fails it restarts from its beginning.
- **High risk:** **two processes write one candidate.** A worker counted dead may still run, or `./v3 rebuild` may run beside the queue. Impact: a corrupt candidate. Early validation: Stage 1 test with two builders. Mitigation: an exclusive lock file per candidate; only the holder writes. Only the queued rebuild and the slice use resumable candidates; other callers keep random names.
- **A slice runs past the host's request limit.** Impact: on a no-worker host, every slice is cut off in the same blocking step. Early validation: Stage 6 times each unsplittable step on the copy of zenmemes.com's records. Mitigation: the slice stops at a 5 s budget between batches; the `git log` result is kept in the scratch file, so a cut-off slice doesn't repeat it.
- **Phase times are pruned.** The queue trims old progress lines. Impact: the Deploy page can't show times for an old rebuild. Mitigation: show them only when complete; Stage 7 checks the trim keeps a finished rebuild's lines.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): adds *resumable candidate*.
- [Internal task queue](../../concepts/internal_task_queue.md): restarts resume.
- [Busy page](../../concepts/busy_page.md): slices when no worker can start.
- [Application update](../../concepts/application_update.md): phase times.

## Stage 1 - Resumable candidate and the compare test

**Estimate: 0.12**

- Goal: a candidate that survives a kill, plus the test that proves resumed results.
- Dependencies: none.
- Expected changes: `ReadModelCandidateBuilder` gains a resumable mode, named by a hash of the schema identity and the starting HEAD. It holds an exclusive lock file while building and doesn't delete the candidate on failure, except on a failed integrity check. `ReadModelBuilder::rebuild()` runs each phase in its own transaction and records `resume_phase_done:<phase>` in `metadata`; on resume it skips those phases and doesn't drop the schema. The markers are deleted before validation. Corpus phases (`index_posts` to `index_activity`) still run as one unit here. A test-only hook stops the build after N progress lines.
- Verification approach: new `ReadModelResumeTest`: stop after each later phase, resume, compare every table with a clean build; a second builder can't take the lock.
- Estimate details: driver: per-phase transactions around helpers that may manage their own; uncertainty: `ActivityEvidenceIndex::refresh` opens the database path itself.
- Risks or open questions:
  - Impact: a helper commits mid-phase. Early warning: the compare test. Mitigation: run it outside the phase transaction and make it rerunnable.
- Canonical components/API contracts touched: `ReadModelBuilder::rebuild()`, `ReadModelCandidateBuilder::build()` (new `resumable` constructor flag), `assertValid()` unchanged.

## Stage 2 - Corpus phases resume through a scratch file

**Estimate: 0.12**

- Goal: each corpus phase resumes on its own.
- Dependencies: Stage 1.
- Expected changes: after each corpus phase commits, the builder writes that phase's in-memory output to `<candidate>.resume` (posts, profiles, approval state, attribution, counts, activity events, invalid counts, source commit hashes). A resume loads it. It's an internal cache in PHP's own serialized form, not a human-facing record, so the `Key: value` rule doesn't apply. It is deleted with the candidate.
- Verification approach: `ReadModelResumeTest` stops in and after each corpus phase; every table matches.
- Estimate details: driver: finding every field each phase leaves behind; uncertainty: state hidden in helper classes.
- Risks or open questions:
  - Impact: a missed field changes later output. Early warning: the compare test per phase. Mitigation: the test fixture includes labels, reactions, renames and invalid records.
- Canonical components/API contracts touched: `ReadModelBuilder` private state; no public contract change.

## Stage 3 - Batches in posts, labels and reactions

**Estimate: 0.12**

- Goal: a kill inside these phases loses at most one batch.
- Dependencies: Stage 2.
- Expected changes: parsing appends each batch of 200 parsed records to the scratch file and records `resume_cursor:<phase>`. Insert loops commit every batch with the cursor as the sorted position. The `git log` preload result is saved once in the scratch file.
- Verification approach: stop mid-batch in each phase; every table matches; a resumed attempt repeats at most one batch (counted from progress lines).
- Estimate details: driver: parse, sort and insert are interleaved in `indexPosts`; uncertainty: sort stability across attempts.
- Risks or open questions:
  - Impact: a different sort order after resume. Mitigation: sort the full parsed list after parsing finishes, as today; only inserts use the cursor.
- Canonical components/API contracts touched: `ReadModelBuilder::indexPosts`, `indexThreadLabels`, `indexPostReactions`, `progressItems()` (gains a start offset).

## Stage 4 - Batches in activity, commits and evidence

**Estimate: 0.1**

- Goal: the remaining long phases lose at most one batch.
- Dependencies: Stage 3.
- Expected changes: `indexActivity` commits its event inserts per batch with a cursor. `indexCommits` commits every 500 rows; a resume skips rows already inserted. `ActivityEvidenceIndex::refresh` takes an optional starting position and a per-batch callback that commits and records the cursor.
- Verification approach: stop mid-batch in each; tables match; `CommitEvidenceLookupTest` and `ActivityProjectionTest` still pass.
- Estimate details: driver: `ActivityEvidenceIndex` is shared with the incremental path; uncertainty: its own batching.
- Risks or open questions:
  - Impact: the incremental updater's evidence refresh changes. Mitigation: new parameters are optional; its default behavior is unchanged.
- Canonical components/API contracts touched: `ActivityEvidenceIndex::refresh()` (optional `?int $startAfter`, `?\Closure $batchDone`), `CommitHistoryReader::rows()`.

## Stage 5 - Workers resume; orphans cleaned up

**Estimate: 0.08**

- Goal: the queued rebuild uses resumable candidates end to end.
- Dependencies: Stage 4.
- Expected changes: `ReadModelRebuildTaskHandler` builds in resumable mode; a replacement worker started by `rebuild_liveness` finds and continues the file. The behind-HEAD path is unchanged (its next build has a new name). At the start of a rebuild, candidates for another identity or HEAD are deleted, with their lock and scratch files; random-named candidates older than a day are deleted too. A promoted or failed-validation candidate leaves no files.
- Verification approach: extend `ReadModelRebuildTaskHandlerTest` and `AutomaticReadModelRebuildTest`: a killed handler's replacement resumes (fewer progress lines than a clean run); orphans removed; a live builder's locked candidate is never deleted.
- Estimate details: driver: interplay with the liveness claim; uncertainty: low.
- Risks or open questions:
  - Impact: cleanup deletes a file in use. Mitigation: skip any candidate whose lock is held.
- Canonical components/API contracts touched: `ReadModelRebuildTaskHandler`, `ReadModelCandidateBuilder::removeOrphans(string $liveDatabasePath): int`.

## Stage 6 - Page requests advance the build when no worker can start

**Estimate: 0.14**

- Goal: a no-worker host finishes the rebuild from page requests.
- Dependencies: Stage 5.
- Expected changes: `ReadModelBuilder` takes an optional deadline and stops cleanly between batches. In `AutomaticReadModelRebuild`'s `worker_unavailable` path, a page request takes the candidate lock without waiting. It runs one 5 s slice, writes progress to the task, and returns `rebuilding`. Requests that don't get the lock return `rebuilding` at once. The slice that finishes validates and promotes under the write lock and completes the task. A slice that throws counts one attempt; after 3, the failed page as today.
- Verification approach: `ReadModelRequestRebuildTest`: with starts disabled, repeated requests finish the rebuild and every table matches a clean build. Time each slice and each unsplittable step on the zenmemes.com copy.
- Estimate details: driver: fitting into liveness's state machine; uncertainty: the `git log` step's length.
- Risks or open questions:
  - Impact: a slice longer than the host limit. Early warning: the timing above. Mitigation: unsplittable results kept in the scratch file.
  - Impact: the failed page shows while slices progress. Mitigation: a successful slice clears `worker_unavailable`.
- Canonical components/API contracts touched: `AutomaticReadModelRebuild::request()` (new outcome path), `ReadModelCandidatePromoter::promoteWhileLocked()`, `RebuildProgress`.

## Stage 7 - Phase times on the Deploy page

**Estimate: 0.06**

- Goal: operators see where the time goes.
- Dependencies: Stage 5.
- Expected changes: `SqliteTaskQueueStore::phaseTimes(int $taskId): array` reads the task's "complete (N ms)" lines and sums each phase across attempts and slices. `DeployController` passes them; the "Site data" row shows a closed "Phase times" list for the last finished rebuild, slowest first, with how many attempts ran each.
- Verification approach: `DeployPageTest` with a seeded finished task; check the trim keeps those lines.
- Estimate details: driver: small; uncertainty: progress-line pruning.
- Risks or open questions:
  - Impact: the list grows long. Mitigation: top-level phases only.
- Canonical components/API contracts touched: `templates/pages/deploy.php` "Site data" row, `DeployController`, existing details pattern.

## Stage 8 - Replay the failures; docs

**Estimate: 0.1**

- Goal: acceptance evidence on the zenmemes.com copy, and docs.
- Dependencies: Stages 6 and 7.
- Expected changes: concept entries (read-model rebuild, internal task queue, busy page, application update); `docs/runbooks/operator_recovery.md`; epic checklist ticks.
- Verification approach: replay script outside the repo, real detached workers, on the 11,031-commit copy: (1) kill the worker once in each phase and mid-batch, check resume and tables; (2) kill three times at the same point: finishes anyway; (3) starts disabled: page requests alone finish; (4) Deploy page phase times. Smoke set plus touched tests; full suite not run.
- Estimate details: driver: replay setup reused from `rebuild_liveness`; uncertainty: the copy's import through the proxy.
- Risks or open questions:
  - Impact: local replay is not DreamHost. Mitigation: the production check stays pending in the summary until a real deploy.
- Canonical components/API contracts touched: docs only.

## Final review

Before each stage commit, check the diff for duplication, unapproved storage and missing docs. Stage 8 closes the shared standards' review.

## Study checkpoint

2026-12-06 — Step 3 handoff, scope v1 (Option C), R1/P2. Projected total 0.8 → **0.9**: new understanding, not new scope (cross-phase state needs the scratch file; batching four more loops; slice fitting). Stage work 0.12, 0.12, 0.12, 0.1, 0.08, 0.14, 0.06, 0.1, non-additive. Single exposed Claude rater.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
