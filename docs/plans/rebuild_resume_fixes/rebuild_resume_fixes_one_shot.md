# Rebuild resume fixes

Cycle: v3/rebuild_resume_fixes · Mode: one-shot · [Plans index](../README.md)
Debug mode: enabled (project marker)
Effort study: `railspike-effort` / `v3/rebuild_resume_fixes`; host ledger [rebuild_resume_fixes.md](../effort_ledger/rebuild_resume_fixes.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.2**

Status: complete; pushed to `feat/rebuild-resume` (PR #576). Production check still pending with the parent cycle.
Storage changes: none. No read-model table, column or index; one more `resume_` metadata row in a candidate only (deleted before validation). Task-queue database: none.

Original request: "can you please check the branch for commentary" → my summary of the three findings in the [review handoff](../rebuild_resume_review/rebuild_resume_review_one_shot.md), ending "Should I fix all three as a follow-up one-shot on `feat/rebuild-resume`, with a test for each?" → Ilya: "yes please" (2026-12-06).
Authorization: fix findings 1–3 of the review handoff as a one-shot, with a regression test each, on `feat/rebuild-resume` (open PR #576), and push. Excluded: other changes; the four signed-post test failures Codex saw at base (they pass here, 14/14, so there is nothing to reproduce).
Predecessors: [rebuild_resume Step 4](../rebuild_resume/rebuild_resume_step4_implementation_summary.md); [review handoff](../rebuild_resume_review/rebuild_resume_review_one_shot.md).
Planning commit: `0d2909e92`.
Branch: reuse `feat/rebuild-resume` (unmerged, PR #576 open) at `dc840d6d4`, as asked.
Feedback: no matching item.

## Approach and risks

1. **Wrong HEAD stamped.** The builder reads HEAD once when it starts (for a resumable build, the first attempt's HEAD, kept as a `resume_head` metadata row) and stamps that, not the HEAD at the end. A build that HEAD passed then fails the existing check (`ReadModelCandidateBehindHead`) and is built again by the existing paths. Also applies to one-off builds, where the bug started.
   - Risk: a no-Git repository stamps `no-git` either way; unchanged.
2. **Scratch lost or damaged.** On resume, every finished corpus phase must have a scratch entry. If one is missing, the builder starts the file over (drops the schema, forgets finished phases, deletes the scratch) under the lock it already holds, and says so in a progress line. The append checks the byte count and fails on a short write.
   - Risk: starting over loses work. Only when the scratch is missing or damaged, which is already a broken state.
3. **Late requeue.** `requeueClaimed(int $id, ?string $claimedAt = null)` matches the claim when given, like `markCompleted()`; the page slice passes its claim.

Reuse: `ReadModelCandidateBehindHead` and the handler's rebuild-again path; `ReadModelResumeScratch`; the `claimed_at` guard pattern of `markCompleted()` and `markFailed()`.
Concepts touched: read-model rebuild (stamp, recovery from a lost scratch), internal task queue (requeue guard); entries updated if their text changes.

## Completion and verification plan

- Finding 1: a commit landing just before the metadata write (the review's reproduction) is rejected, and the published file includes the new commit and matches a clean build. Also through a resumed attempt.
- Finding 2: missing scratch, and a truncated entry for a finished phase: the next attempt starts over and matches a clean build. The existing torn-tail test still passes. A short write throws.
- Finding 3: original and replacement claims with distinct times; a late requeue from the original leaves the replacement running with its claim and attempts, and it can finish.
- Smoke set plus touched tests; full suite not run. Push to `feat/rebuild-resume`.

## Study checkpoints

2026-12-06 — intake and execution entry, scope v1, R1/P2. Projection **0.2**. Exposed: the review's findings and reproductions were read before rating. Single Claude rater.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Execution history

- 2026-12-06 — Finding 1. `ReadModelBuilder` keeps `$startingHead`: read once at the start, or for a resumed build from the new `resume_head` row (written with the schema, deleted with the other `resume_` keys). `writeMetadata()` stamps it. Correction of a bug that predates this branch; it affects one-off builds too.
- 2026-12-06 — Finding 2. `ReadModelResumeScratch::load()` also returns which finished phases have an entry. `restoreFromScratch()` checks every finished corpus phase (`CORPUS_PHASES`); if any lacks one, it reports "saved values missing for …; starting this file over", forgets the finished phases, deletes the scratch and rebuilds the file from the schema, under the lock it already holds. `append()` fails unless the whole entry was written.
- 2026-12-06 — Finding 3. `requeueClaimed(int $id, ?string $claimedAt = null)` adds the claim match to its update; `AutomaticReadModelRebuild` passes the slice's claim. The worker's own requeues pass nothing and are unchanged.
- Docs: concept entries [read-model rebuild](../../concepts/read_model_rebuild.md) and [internal task queue](../../concepts/internal_task_queue.md).

## Outcome

All three findings fixed, each with a regression test that fails without the fix:

- Finding 1: `ReadModelRebuildTaskHandlerTest::testACommitLandingJustBeforeTheMetadataWriteIsNotLostWhenStartingFresh` and `…WhenResuming` (the review's reproduction: the late commit is in `commits`, `repository_head` is current, tables match a clean build); `ReadModelCandidateBuilderTest::testACandidatePassedByACommitDuringTheBuildIsBehind`. Without the fix: 3 failures (late commit missing; candidate accepted).
- Finding 2: `ReadModelResumeTest::testALostScratchFileStartsTheFileOver` and `testAScratchEntryCutShortForAFinishedPhaseStartsTheFileOver` (both match a clean build). Without the fix: the review's `TypeError` from `deriveApprovalState()` and `derivePostAttribution()`. The existing torn-tail test still passes. `testAFailedScratchWriteThrows` (`/dev/full`) passes with or without the fix, because PHP reports that write as `false`, not short; the byte-count check itself isn't exercised by a test.
- Finding 3: `TaskQueueStoreTest::testALateRequeueLeavesANewerClaimRunning`. Without the fix: the replacement claim became `queued`.

## Verification

- `./v3 test --smoke ReadModelResumeTest ReadModelRebuildTaskHandlerTest ReadModelCandidateBuilderTest ReadModelRequestRebuildTest AutomaticReadModelRebuildTest TaskQueueStoreTest TaskQueueWorkerTest ReadModelBuilderTimingTest ReadModelProvenanceTest DeployPageTest`: 588/588. Full suite not run.
- The four signed-post failures in the review (`AgentPostingApiTest`, `SingleRequestHttpTest`, `SignedPostBundleValidatorTest`) pass here (14/14) and were left alone.
- Not replayed on the zenmemes.com copy; the fixes are covered by the tests above. DreamHost unverified, as for the parent cycle.

## Final review

Diff checked: three source files plus the slice caller, tests, two concept entries, this record, the index, ledger and debug log. No storage change beyond one more `resume_` row in candidates. No duplicated helpers; the claim guard copies the existing `markCompleted()` pattern.

## Study closeout

2026-12-06 — retrospective **0.2** (projected 0.2), scope unchanged. Single exposed Claude rater. Maintainer fit judgment pending.

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
