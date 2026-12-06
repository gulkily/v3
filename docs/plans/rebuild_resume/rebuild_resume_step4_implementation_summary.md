> **Feature plan:** [Step 1](./rebuild_resume_step1_solution_assessment.md) · [Step 2](./rebuild_resume_step2_feature_description.md) · [Step 3](./rebuild_resume_step3_development_plan.md) · [Step 4](./rebuild_resume_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/rebuild_resume`; host ledger [rebuild_resume.md](../effort_ledger/rebuild_resume.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.9** (Step 3 projection reaffirmed at Step 4 entry, 2026-12-06)

# Step 4: Implementation Summary — Rebuild resume

Planning commits: Step 1 `67e0b4d2b` (epic checklist `b4f4d6ea6`), Step 2 `5da992345`, Step 3 `291978542` on `feat/rebuild-resume` from `main` at `f320c87c7`. Stage originals copied from Step 3: 0.12, 0.12, 0.12, 0.1, 0.08, 0.14, 0.06, 0.1, non-additive; copying is not a new rating.

Storage changes: none so far (read model and task-queue database).

Baseline at `291978542`: smoke set plus ReadModelRebuildTaskHandlerTest, AutomaticReadModelRebuildTest, ReadModelRequestRebuildTest, DeployPageTest, TaskQueueStoreTest: 549/549. No pre-existing failures to fix.

## Stage 1 - Resumable candidate and the compare test

**Original estimate: 0.12**
**Retrospective: 0.12**

- Changes:
  - `ReadModelBuilder::resumable()`: each phase runs in its own transaction and records `resume_phase:<name>` in `metadata`. A later attempt skips recorded phases and doesn't drop the schema. The final phase deletes every `resume_` key before writing the real metadata. Without `resumable()`, the build is one transaction as before.
  - Phases: `create_schema`, `index_corpus` (from `index_posts` to `index_activity`, one unit until Stage 2), `mark_activity_attribution`, `index_commits`, `index_reaction_signatures`, `index_activity_evidence`, `finish` (key retirement, metadata, verified attribution). The attribution cutoff is resolved on every attempt (cheap, read from the repository).
  - Invalid-record counts outlive the corpus phase; they're kept as `resume_count:` keys and read back on resume.
  - `ReadModelCandidateBuilder` takes `bool $resumable` (default false). The file is `.<db>.resume-<hash>.sqlite3`, the hash of schema version, schema fingerprint, starting HEAD and repository root. A repository without a Git HEAD falls back to a random name. A failed attempt keeps the file; a failed validation deletes it. A file a previous attempt finished is returned as is.
  - `ReadModelCandidateBuilder::lock()`: an exclusive, non-waiting lock on `<candidate>.lock`; a second builder gets the new `ReadModelCandidateBusy`. `remove()` deletes a candidate with its journal, scratch and lock files.
- Verification:
  - New `ReadModelResumeTest` (fixture: posts, profiles, 8 labels, 6 reactions, 2 flag changes): two clean builds match (only `history_keys_revision.token` is random, as `ReadModelSnapshot` already notes); a build stopped at 70 points across its 151 progress lines and resumed matches a clean build in every table; finished phases are skipped; a second builder can't take the lock; a new HEAD gives a new file.
  - `./v3 test --smoke ReadModelResumeTest ReadModelCandidateBuilderTest ReadModelBuilderTimingTest ReadModelRebuildTaskHandlerTest ActivityProjectionTest CommitEvidenceLookupTest`: 517/517. Full suite not run.
- Notes:
  - The test stops a build by throwing from the progress reporter, so the open transaction rolls back. A real kill leaves a journal that SQLite rolls back on the next open; Stage 8 replays real kills.
  - Code changes without a schema change and without a new HEAD would resume an old attempt's file. On a deploy the code and records share one repository, so a code change moves HEAD.
  - No caller uses resumable mode yet (Stage 5).

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Corpus phases resume through a scratch file

**Original estimate: 0.12**
**Retrospective: 0.1**

- Changes:
  - The single `index_corpus` phase is split into its twelve steps (`index_posts` to `index_activity`), each its own resumable phase.
  - New `ReadModelResumeScratch`: an append-only file `<candidate>.resume`, one entry per finished corpus phase, in PHP's serialized form (an internal cache, not a human-facing record). Each entry holds the values the phase passes on (posts, profiles, approval state, attribution, profile counts) and the builder's running state (invalid-record counts, the three activity-event lists, source commit hashes).
  - An entry is written just before its phase's commit. Loading keeps only entries for phases the candidate lists as finished, the last one winning, and cuts a torn tail so new entries line up.
  - A fresh build deletes any old scratch; a finished build deletes it. When every corpus phase is finished, a resume keeps only the running state, not the corpus.
  - Stage 1's `resume_count:` metadata keys are gone: the counts travel in the running state.
- Verification:
  - `ReadModelResumeTest` 7/7: the 70-point kill sweep now crosses every corpus phase boundary; a build killed after `index_thread_labels` resumes without parsing posts again and matches a clean build; an entry for an uncommitted phase plus a torn tail are ignored; the scratch file is gone after a finished build.
  - `./v3 test --smoke ReadModelResumeTest ReadModelCandidateBuilderTest ReadModelBuilderTimingTest ReadModelRebuildTaskHandlerTest ActivityProjectionTest`: 515/515. Full suite not run.
- Notes: memory use is as before, as agreed at Step 3. The scratch file holds the corpus once per phase that returns it (posts once), plus the running state after each phase.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - Batches in posts, labels and reactions

**Original estimate: 0.12**
**Retrospective: 0.14**

- Changes:
  - `ReadModelBuilder::parsedInBatches(loop, items, parse)`: parses each item, saving results to the scratch file every batch (200 rows). A later attempt at the same phase reuses them. The parse step must be a pure function of its item, so the three parse loops now return the record (or `false` for an unreadable one) and the counting, viewer tags and label-file bookkeeping happen in a plain loop after.
  - Write loops commit every batch with a cursor (`resume_cursor:<phase>:<loop>` in `metadata`). A resumed attempt still runs the loop, because later rows depend on running totals (thread summaries, sequence numbers), but doesn't write rows before the cursor. Posts use plain inserts, so the skip is required; labels and reactions are updates, and their earlier writes (`viewer_tags`, `thread_label_files`, eligibility) are already rerunnable.
  - `preloadSourceCommitShas()`: the one `git log` per record family is saved in the scratch file and reused by a later attempt at the same phase.
  - Test hooks: `useBatchSizeForTests()` and `useItemHookForTests()` (called after each parsed item and written row).
- Verification:
  - New `ReadModelResumeTest::testAKillInsideABatchedLoopResumesToTheSameReadModelAndRepeatsAtMostOneBatch`: batch size 2; a build stopped after every single parsed item and written row in the six loops, then resumed, matches a clean build table for table, and redoes at most one batch of the loop it was stopped in.
  - Mutation checks (reverted): with the cursor ignored, the resume fails on a duplicate `posts.post_id`; with parse batches never saved, the redo check fails.
  - `./v3 test --smoke ReadModelResumeTest ReadModelCandidateBuilderTest ReadModelBuilderTimingTest ReadModelRebuildTaskHandlerTest ActivityProjectionTest ReadModelProvenanceTest FastmodDerivedTagsTest`: 528/528. Full suite not run.
- Notes:
  - The sorts and the derivation loops between parse and write are rerun on resume; they work in memory on saved results.
  - `preloadLegacyPostCreatedAts()` still runs on every attempt at `index_posts`; Stage 6 times it.
  - Estimate details: new understanding (the parse loops mixed parsing with side effects), same scope.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 4 - Batches in activity, commits and evidence

**Original estimate: 0.1**
**Retrospective: 0.08**

- Changes:
  - `indexActivity`: its six loops insert into `activity` in a fixed order, so one cursor (`writing_activity`) counts rows across all of them. A resumed attempt reruns the loops and writes only rows past the cursor; row IDs come out the same because rolled-back inserts don't use up IDs.
  - `indexCommits`: the same cursor pattern (`writing_commits`) over `CommitHistoryReader::rows()`.
  - `ActivityEvidenceIndex::refresh()` takes an optional `?\Closure $batchDone`, called after each batch; the builder commits there. No cursor is needed: rows without evidence are the work left. Its batch size is settable for tests (`useBatchRowsForTests()`); the incremental path passes nothing and is unchanged.
  - A cursor never moves back (`writtenFloor`), and the posts loop reports only rows it wrote.
- Verification:
  - `ReadModelResumeTest` 9/9. The mid-batch sweep now covers activity (21 rows), commits (17) and evidence (7 batches of 3), each stopped after every row or batch: tables match and no loop redoes more than one batch. New `testAResumedAttemptKilledEarlyKeepsItsPredecessorsWork`: kill, kill the resumed attempt at its first and second row, then finish: tables match.
  - `./v3 test --smoke ReadModelResumeTest ReadModelCandidateBuilderTest ReadModelBuilderTimingTest ReadModelRebuildTaskHandlerTest ActivityProjectionTest CommitEvidenceLookupTest CommitHistoryReaderTest ReadModelProvenanceTest`: 529/529. Full suite not run.
  - Timing on the replayed copy of zenmemes.com (11,048 records, one commit each): resumable 19.1 s, one-transaction 19.3 s, so resumable mode costs nothing measurable. Slowest steps: `LabelOwnership::inactive()` 6.0 s (one unsplittable call before label parsing), reaction parsing 5.7 s, activity evidence 3.6 s.
- Notes:
  - The cursor floor is defense in depth: no loop now reports skipped rows, and a mutation check couldn't trigger it on this fixture.
  - The copy imported in one commit with the instance seed; `git fast-import` replayed it as one commit per record (script outside the repo). Cycle 1 measured 8 s on its copy; this copy's 19 s is the same with or without resume, so it's the data, not this cycle.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 5 - Workers resume; orphans cleaned up

**Original estimate: 0.08**
**Retrospective: 0.08**

- Changes:
  - `ReadModelRebuildTaskHandler` builds resumable candidates. A worker started after one was killed (by `rebuild_liveness`'s restart) opens the same file and skips what's done. The behind-HEAD path is unchanged: its next build has a new HEAD, so a new file.
  - When a worker counted dead still holds the candidate's lock, the new worker waits up to 60 s (`busyWaitSeconds`), writing "waiting for the previous attempt to stop" so it doesn't look silent, then fails its attempt with `ReadModelCandidateBusy`.
  - `ReadModelCandidateBuilder::removeOrphans(string $liveDatabasePath, ?string $keep = null, ?int $now = null): int`, run before each resumable build: deletes resumable candidates for another schema or HEAD (with their scratch and lock files) and one-off candidates older than a day. A candidate whose lock is held is kept.
  - After a swap, or a failed one, the handler deletes the candidate with its lock and scratch files (`ReadModelCandidateBuilder::remove()`).
  - Other callers (`./v3 rebuild`, write refresh, import, static build, high-traffic prepare) still build one-off candidates.
- Verification:
  - `ReadModelRebuildTaskHandlerTest` 6/6, three new: a handler killed after `index_commits` leaves its file, and the next one skips the corpus (no post parsing) and swaps in a current file; leftover candidates removed except the locked one and a new one-off; a held candidate makes the worker wait, then give up.
  - Every handler test now also checks that no resumable candidate files are left.
  - `./v3 test --smoke ReadModelRebuildTaskHandlerTest AutomaticReadModelRebuildTest ReadModelRequestRebuildTest TaskQueueWorkerTest TaskQueueCommandTest ReadModelResumeTest ReadModelCandidateBuilderTest`: 561/561. Full suite not run.
- Notes: the wait is bounded so it can't hold a worker forever; a live-but-silent worker for 120 s is already the abnormal case `rebuild_liveness` handles.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 6 - Page requests advance the build when no worker can start

**Original estimate: 0.14**
**Retrospective: 0.14**

- Changes:
  - `ReadModelBuilder::stopAfter(?float $deadline)`: a resumable build stops with `ReadModelSliceEnded` at its first commit after the deadline (phase end, write batch, evidence batch, saved parse batch). When out of time, batches end early, so a slice overruns by at most one item or one unsplittable call.
  - `rememberedValue()`: `LabelOwnership::inactive()` (6 s on the copy, one call) is kept in the scratch file like the `git log` read, so it runs once per rebuild, not once per slice.
  - New `ReadModelRebuildSlice::advance(\Closure $report): string` (`done`, `more`, `busy`): continues the resumable candidate for `BUDGET_SECONDS` (5 s), then swaps the finished file in under the write lock.
  - `AutomaticReadModelRebuild` takes an optional `advanceRebuild` closure. Where it answered `failed` with `worker_unavailable` (start disabled or failed, before the 15-minute retry), a schema rebuild now runs one slice: claim the task, run the slice, then mark it completed, or hand it back unfinished with `requeueClaimed()` (no attempt spent). A slice that throws spends an attempt (`rebuild_slice_failed`); one the host cut off is released after 120 s of silence and spends one. After 3, the failed page as before.
  - `Application` and `FrontController` pass a slice closure. Stale (readable) rebuilds are unchanged.
- Verification:
  - `ReadModelRequestRebuildTest`: new `testOldSchemaWhenNoWorkerCanStartIsFinishedByPageRequestsInSlices` (worker start fails; zero-second slices; dozens of requests, each "rebuilding", then the site; tables match a clean build apart from `rebuild_reason`; task completed after 1 attempt; one worker start tried; no candidate files left). New `testASliceThatKeepsFailingEndsInTheFailedPage` (rebuilding, rebuilding, failed with `attempts_used_up` and the error). It replaces the old "no worker means failed" case.
  - `LocalAppSmokeTest::testFrontControllerMakesOnlyOneDisabledFallbackLaunchAttempt` updated: with `FORUM_TASK_QUEUE_AUTO_START=false`, the first request shows "Back in a moment" and rebuilds a slice, the second gets the site, and the worker start was tried once (`disabled`).
  - On the replayed copy of zenmemes.com: 4 slices, 19.7 s in all, peak memory 50 MB. Every slice but the first stayed within 5 s; the first took 7.4 s because of the one `LabelOwnership::inactive()` call.
  - `./v3 test --smoke ReadModelRequestRebuildTest AutomaticReadModelRebuildTest ReadModelRebuildTaskHandlerTest ReadModelResumeTest ReadModelBuilderTimingTest ReadModelCandidateBuilderTest ReadModelBusyPageTest TaskQueueStoreTest DeployPageTest`: 565/565. Full suite not run.
- Notes:
  - **For review:** `LabelOwnership::inactive()` is one silent 6 s call locally. On a host 5× slower, one slice runs about 35 s, past PHP's default 30 s limit; at 20× it's also past the 120 s silence rule for workers. Splitting it is outside this cycle; profiling it fits cycle 5.
  - A repository with no Git HEAD has no resumable candidate, so a slice there builds the whole file in one request.
  - The liveness `worker_unavailable` failed state still applies to stale rebuilds and when no slice closure is given (`AutomaticReadModelRebuildTest`).

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 7 - Phase times on the Deploy page

**Original estimate: 0.06**
**Revised estimate: 0.08** (2026-12-06, new understanding: the queue keeps only the newest 250 progress lines, so a rebuild's 600+ per-phase lines are pruned when its worker exits)
**Retrospective: 0.08**

- Changes:
  - A resumable build records each phase's time and the attempt that finished it (`resume_time:<phase>`, `resume_attempt` in the candidate's `metadata`, deleted with the other resume keys). Just before finishing, it writes them as one or two "Read model: phase times:" progress lines of at most 300 characters ("index_posts 1.2 s, index_thread_labels 6.7 s (attempt 2), …"). These are among the rebuild's last lines, so the queue's pruning keeps them.
  - `SqliteTaskQueueStore::phaseTimes(int $taskId): array`: parses those lines, slowest first.
  - `DeployController::rebuildState()` adds `phase_times` for a completed rebuild; the "Site data" row shows them under a closed, copyable "Phase times", the same block as "Worker log".
  - Times count only the attempt that finished each phase; a killed attempt's partial time isn't counted.
- Verification:
  - `TaskQueueStoreTest::testPhaseTimesComeFromTheRebuildsSummaryLinesSlowestFirst`; `ReadModelResumeTest::testAResumedBuildReportsEachPhasesTimeAndTheAttemptThatFinishedIt` (phases before the kill show no attempt, later ones attempt 2, lines ≤ 300 characters).
  - `DeployPageTest` checks "Phase times" alongside the existing finished-row check; like that check, it only runs when the row shows, which needs a deploy record the fixture doesn't have (gap carried from cycle 1).
  - Rendered `/tools/deploy/` in a throwaway worktree with a seeded deploy log (`Read-Model: queued`) and a finished task: "Phase times" shows, slowest first, with attempts.
  - `./v3 test --smoke TaskQueueStoreTest ReadModelResumeTest DeployPageTest ReadModelRebuildTaskHandlerTest ReadModelRequestRebuildTest` passed (the one failure was a wrong constant in the new test, fixed; rerun 38/38). Full suite not run.
- Notes: no screenshot; the row reuses the existing details block, which cycle 1 checked at 375 px.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 8 - Replay the failures; docs

**Original estimate: 0.1**
**Retrospective: 0.12**

- Changes:
  - Concept entries: [read-model rebuild](../../concepts/read_model_rebuild.md) (resumable candidate), [internal task queue](../../concepts/internal_task_queue.md) (restarts resume; page-request slices; `phaseTimes()`), [busy page](../../concepts/busy_page.md) (reloads do slices when no worker can start), [application update](../../concepts/application_update.md) (phase times).
  - Runbook `docs/runbooks/operator_recovery.md`: restarted workers continue the `resume-*` file; don't delete those files mid-rebuild; `FORUM_TASK_QUEUE_AUTO_START=false` without cron now finishes through page requests.
  - Epic checklist: cycle 2 items ticked; the read-back item recorded as the scratch file (Step 3 decision); production check added as pending; `LabelOwnership::inactive()` noted as cycle 5's first candidate; cycle 1's phase-times item ticked.
- Verification (replay scripts outside the repo; real detached workers, real `kill -9`; the hosted-server rule forced on through `useRequestsMayRebuildSchemaForTests(false)`; the replayed copy of zenmemes.com, 11,048 records, one commit each; 120 s of silence and the 15-minute retry simulated by backdating queue timestamps):
  1. Schema bump, no cron: worker killed while parsing posts, then while parsing reactions. The third worker skipped the 10 finished phases and reused 384 parsed reactions; site back; every table matches a clean build of the same commit (`rebuild_reason` aside); `worker.log` shows two `status 137` and one `status 0`; no candidate files left. Passed.
  2. Killed three times (author linking, activity writes, activity evidence): failed page with `attempts_used_up`, 3 of 3, the stall error and `next_try`. After the retry delay, the next visit's worker resumed the same file (every phase up to evidence already built) and finished; tables match. Passed.
  3. `FORUM_TASK_QUEUE_AUTO_START=false`, no cron: page visits only. Visit 1 ran 5.1 s, visit 2 ran 3.2 s, visit 3 got the site; task completed in 1 attempt; tables match; no files left. Passed.
  4. Phase times from `phaseTimes()` after scenario 1: evidence 4.0 s (attempt 3), posts 1.1 s (attempt 2), labels 1.0 s (attempt 2), … Passed. The Deploy page rendering was checked in Stage 7.
  - Smoke set plus every touched test (ReadModelResumeTest, ReadModelRebuildTaskHandlerTest, ReadModelRequestRebuildTest, AutomaticReadModelRebuildTest, ReadModelCandidateBuilderTest, ReadModelBuilderTimingTest, TaskQueueStoreTest, DeployPageTest, ReadModelBusyPageTest, ActivityProjectionTest, CommitEvidenceLookupTest, CommitHistoryReaderTest, TaskQueueWorkerTest, TaskQueueCommandTest, DetachedTaskQueueLauncherTest, ReadModelSchemaVersionTest): 605/605. `LocalAppSmokeTest` in full: 170/170. `git diff --check` clean. Full suite not run.
- Notes:
  - Pending, not claimed: the check on zenmemes.com (DreamHost FastCGI) after Ilya deploys. Locally the slice path ran on the CLI SAPI; DreamHost's time limit and process killer are unmeasured.
  - Cron with a killed worker uses the same handler code as scenario 1 and was not replayed separately.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Cycle closeout

- Delivered: a killed schema-bump rebuild is continued by the next worker from its last committed batch (phases, batches, saved parse results), with a result identical to an uninterrupted build; on a host with no worker, page requests finish it in 5-second slices; leftover candidates are cleaned up; the Deploy page shows each phase's time and which attempt finished it.
- Decided at Step 3 with Ilya: values passed between phases resume from a scratch file beside the candidate, not the tables; memory use is unchanged.
- Changed without a separate decision, for review: the `worker_unavailable` failed state no longer appears for schema rebuilds (page requests do the work instead); `LocalAppSmokeTest::testFrontControllerMakesOnlyOneDisabledFallbackLaunchAttempt` and the request test were updated for that. Phase times needed summary progress lines because the queue keeps only its newest 250 lines.
- Storage changes: none. Read model: no table, column or index changes; `resume_` metadata rows exist only in a candidate and are deleted before it's validated. Task-queue database: none (one new read query).
- Gaps: production evidence pending; `LabelOwnership::inactive()` is one unsplittable 6 s call (cycle 5); the Deploy page's finished row still can't be checked in `DeployPageTest`'s fixture (carried from cycle 1); a repository with no Git HEAD gets no resumable candidate.
- Final diff review: no new storage; no duplicated components (resume helpers live in `ReadModelBuilder`; candidate naming, locking and cleanup in `ReadModelCandidateBuilder`); the slice reuses the candidate builder and promoter; the Deploy row reuses the existing details block.
- **Retrospective cycle assessment: 0.95** (projected 0.9). New understanding rather than new scope: the parse loops' side effects, progress-line pruning for phase times, and the unsplittable label-ownership call. Single exposed Claude rater. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
