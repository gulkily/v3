> **Feature plan:** [Step 1](./deploy_prebuild_catchup_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_catchup_step2_feature_description.md) · [Step 3](./deploy_prebuild_catchup_step3_development_plan.md) · [Step 4](./deploy_prebuild_catchup_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild_catchup`; host ledger [deploy_prebuild_catchup.md](../effort_ledger/deploy_prebuild_catchup.md). Standing P2 enrollment. Split from `v3/deploy_prebuild` at its Step 1.
Extended estimates: enabled

**Cycle estimate: 0.8**

Epic: cycle 4b of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved direction: Step 1 Option B (`d77067ed4`). Branch `feat/deploy-prebuild-catchup` from `main` at `edf2e4571`.

# Step 2: Feature Description — Prebuild catch-up

## Problem

When posts land during a schema prebuild or a queued rebuild, the new read model is built again from scratch. The last build holds the write lock, so on a busy site posting stops for a whole build.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed. A candidate that is behind catches up instead of building again.
- [Application update](../../concepts/application_update.md): changed. The prebuild's switch runs the incoming code's catch-up under the write lock.
- [Incremental source removal](../../concepts/incremental_source_removal.md): reused. Its "same as a fresh build" test rule now covers a range of commits.
- Proposed addition to the read-model rebuild entry: *catch-up*, bringing a candidate from its build's HEAD to the current HEAD by refreshing only what the commits touched.

## User stories

- As a member, I want to keep posting while an update switches so that an update never locks me out for minutes.
- As the operator, I want a schema deploy on a busy board to switch in seconds so that "Preparing update" ends when the build ends.
- As a member, I want everything I wrote during the build (posts, replies, likes, labels, approvals) to be there after the switch.
- As the operator, I want the Deploy page to say when a catch-up fell back to a full build and why.

## Core requirements

- When HEAD moved past a candidate, the catch-up takes one diff from the candidate's HEAD to HEAD. It refreshes each touched post, thread, reaction set and identity once, from the files on disk.
- Feature-flag changes replay one commit at a time, since each is its own activity row. The range's commits go into the `commits` table. The candidate's `repository_head` moves to HEAD.
- Anything it can't map falls back to building again outside the lock, then catching up again. That covers unknown files, the five kinds live writes rebuild for, and a HEAD that isn't a descendant. Building under the lock stays only as the last resort.
- The prebuild catches up without the lock until it is close to HEAD. Under the lock it catches up the last commits and switches. The incoming code runs every catch-up, never the serving code.
- `ReadModelRebuildTaskHandler` uses the same catch-up when its build is overtaken. A rollback to code from before this cycle builds again, as today.

## Delivery scope

- Work type: application change.
- Storage changes: none. No read-model table, column or index; task-queue database unchanged. The catch-up writes rows tables already have and moves the existing `repository_head` key.
- Out of scope: faster full builds (cycle 5); making the five rebuild-on-write kinds incremental; a catch-up on the live read model outside rebuilds.

## Completion boundary

- Normal entry: Deploy now (Tools → Deploy or the header prompt) for a schema bump, or any queued rebuild, while members post.
- End-to-end outcome: the switch finishes within seconds of the build ending; posting pauses only for those seconds; everything written during the build is on the board.
- Recovery: a fallback builds again and says so on the Deploy page; a killed catch-up leaves the candidate behind, so the next attempt catches up again; 4a's crash recovery for the switch is unchanged.
- Release: merged and deployed to zenmemes.com; a schema-bump deploy during posting switches in seconds.

## Known user and environment

Ilya on zenmemes.com (DreamHost, PHP as FastCGI, cron worker), on an iPhone SE. He taps Deploy now on a schema bump and keeps posting. Next action unaided: none; on a fallback he waits, or taps "Deploy without preparing" if it fails. He verifies on the Deploy page: the progress names "catching up N commits", then the new commit. His posts from mid-build are on the board. **The first production check needs two schema bumps after #602 ships:** one to carry 4a, one to carry this cycle's catch-up into the incoming code. Locally, a replay posts in a loop during a prebuild.

## Risks

- **Post rows are inserted, not recomputed.** `applyPostWrite` appends a row with the next sequence number. Impact: new posts in a different order than a fresh build. Earliest check: a Step 3 spike comparing tables after several posts and replies. Mitigation: apply new posts in commit order, or fall back.
- **Refresh calls may append.** Each updater call must recompute its rows from the files, not add to them. Impact: duplicate activity or reaction rows. Earliest check: the spike, one kind at a time. Mitigation: a kind that appends falls back until fixed.
- **Activity tied to commits.** A fresh build gives each row the last commit that touched its file. Impact: rows differ only in their commit. Earliest check: the table comparison. Mitigation: pass that commit per path, as the builder does.
- **Writes that never stop.** On a very busy site the lock-free passes may never get close to HEAD. Mitigation: a bounded number of passes, then the catch-up under the lock, which is still seconds per commit.

## Shared component inventory

- `IncrementalReadModelUpdater` (`applyPostWrite`, `applyPostRemovals`, `applyThreadLabelWrite`, `applyThreadSubjectWrite`, `applyPostFormatWrite`, `applyPostReactionWrite`, `applyApprovalWrite`, `applyApprovalSeedWrite`, `applyTagsetsWrite`, `applyIdentityLink`, `writeMetadata`): reused as the refresh calls.
- `LocalWriteService::syncReadModelAfterFeatureFlagWrite()`: its activity row moves to a shared place both it and the catch-up call.
- `CommitHistoryReader`: reused for the range's `commits` rows.
- `ReadModelCandidateBuilder::assertValid()`, `ReadModelCandidatePromoter`: reused unchanged.
- `PrebuildSwitch::run()`, `PrebuildTaskHandler`, `scripts/task_queue.php`: extended with a catch-up command and the two passes.
- `ReadModelRebuildTaskHandler`: its build-again loop becomes catch-up.
- `RebuildHistoryFixture` and the table comparison in `ReadModelResumeTest`: reused for the equivalence tests.

## User flow

1. Ilya taps Deploy now on a schema bump.
2. While it builds, he and others post replies, like posts and add labels.
3. The build ends; the Deploy page shows "catching up 14 commits", then switches.
4. Posting paused for a second or two at most.
5. Every reply, like and label is on the board, served by the new code.

## Success criteria

- In a local replay with posting in a loop, writes wait under 5 seconds at the switch.
- After each kind is written during a build, the caught-up candidate matches a fresh build table for table, `commits` included (tests).
- A profile-name change and a history rewrite during a build fall back and still land (tests).
- A queued rebuild overtaken by posts catches up without a build under the lock (test).
- A rollback target without the catch-up command builds again (test).

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Study checkpoint

2026-12-09 — Step 2 handoff, scope v1 (Option B), R1/P2. Projected total **0.8** reaffirmed; no scope change since Step 1. New understanding: `applyPostWrite` appends rows, so new posts need commit order; within the estimate's uncertainty. Single exposed Claude rater.
