> **Feature plan:** [Step 1](./deploy_prebuild_catchup_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_catchup_step2_feature_description.md) · [Step 3](./deploy_prebuild_catchup_step3_development_plan.md) · [Step 4](./deploy_prebuild_catchup_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild_catchup`; host ledger [deploy_prebuild_catchup.md](../effort_ledger/deploy_prebuild_catchup.md). Standing P2 enrollment. Split from `v3/deploy_prebuild` at its Step 1.
Extended estimates: enabled

**Cycle estimate: 0.9**

Epic: cycle 4b of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved: Step 1 Option B (`d77067ed4`), Step 2 (`339fe601d`). Branch `feat/deploy-prebuild-catchup` from `main` at `edf2e4571`.

# Step 3: Development Plan — Prebuild catch-up

Storage changes: none. No read-model table, column or index is added, changed or removed, and the task-queue database is unchanged. The catch-up writes rows the tables already have (posts, labels, reactions, activity, `commits`) and moves the existing `repository_head` metadata key. It adds no metadata key: a killed catch-up is safe because every call is made safe to repeat (Stage 2). If any stage needs more, it stops and asks.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed; Stage 8 adds *catch-up* to its entry.
- [Application update](../../concepts/application_update.md): changed; Stage 8 notes that the switch catches up instead of building again.
- [Incremental source removal](../../concepts/incremental_source_removal.md): reused; Stage 8 notes its equivalence rule now covers a range of commits, `commits` included.

## Completion Contract

- **Normal entry:** an operator taps Deploy now (Tools → Deploy or the header prompt), queues a deploy or runs `./v3 deploy` for a schema bump while members post. Also any queued `rebuild_read_model` task while members post.
- **End-to-end outcome:** the build ends, the candidate catches up in seconds, and the switch follows. Writes wait only for the last catch-up under the lock. Every post, reply, like, label, subject, format, approval and flag written during the build is on the board.
- **Recovery:** an unmappable change builds again outside the lock and says why on the Deploy page. A killed catch-up repeats safely on the next attempt. 4a's switch recovery is unchanged. A target without the catch-up command takes 4a's path.
- **Deployment check:** the deploy that ships this code takes 4a's path. The next schema bump after it carries the catch-up in its incoming code. That production check stays open in the checklist.
- **Release:** merged, deployed and noted in the checklist, with the production check left open.

## Key Risks

- **High risk: data drift.** A refresh that differs from a fresh build leaves wrong rows until the next rebuild. Early validation: Stage 1 compares each kind with a fresh build. Mitigation: a kind that doesn't match falls back until fixed.
- **Post order.** `applyPostWrite` adds a row with the next sequence number; a fresh build numbers posts by thread. Live writes already differ the same way, so `ReadModelSnapshot` leaves out `sequence_number`. Mitigation: apply new posts in commit order, so order within a thread matches.
- **High risk: a killed catch-up.** `repository_head` moves last, so a retry refreshes the same files again. Inserts must not duplicate. Mitigation: skip posts, activity rows and `commits` rows already present (Stage 2).
- **A behind candidate is thrown away.** `prebuild-candidate` exits 3 without naming its file. Early validation: Stage 1 checks the finished file survives. Mitigation: Stage 4 reports it for the catch-up.

## Stage 1 — Spike: each kind against a fresh build

**Estimate: 0.1**

- Goal: know, per kind, whether refreshing from the files on disk matches a fresh build.
- Dependencies: none.
- Expected changes: none to production code. Findings go in the Step 4 summary.
- Verification approach: with `RebuildHistoryFixture`, build a candidate at one HEAD, then commit one kind at a time: post, reply, removal, label, subject, format, reaction, approval, approval seed, tagsets, identity link, flag. Call the updater on the candidate by hand and compare tables with a fresh build. Record which match, which add rows twice when run twice, and whether a behind candidate's file is kept.
- Estimate details: driver: twelve kinds; uncertainty: how many differ.
- Risks or open questions:
  - Impact: a kind that differs changes Stage 3's list.
  - Early warning / validation: this stage is the validation.
  - Mitigation: a differing kind falls back; a finding that breaks the plan returns to Step 3.
- Canonical components/API contracts touched: `tests/Support/RebuildHistoryFixture.php` and `tests/Support/ReadModelSnapshot.php` (reused); `IncrementalReadModelUpdater` (read only).

## Stage 2 — The catch-up: diff, posts and fallback

**Estimate: 0.15**

- Goal: a caught-up candidate for ranges that touch only posts, replies and removals; a named fallback for anything else.
- Dependencies: Stage 1.
- Expected changes:
  - New `src/ForumRewrite/ReadModel/ReadModelCatchUp.php`: `catchUp(string $candidatePath): CatchUpResult`, with result `caught_up` (commit count) or `fallback` (reason).
  - It checks that HEAD descends from the candidate's `repository_head`, lists changed files in one diff, and sorts them into kinds. An unknown file or a kind on the rebuild list returns `fallback`.
  - New posts apply in commit order, with the last commit that touched each file. Posts already present are skipped.
  - Last, `writeMetadata()` moves `repository_head`.
- Verification approach: new `ReadModelCatchUpTest`: posts and replies match a fresh build; a removal matches; running twice changes nothing; a profile-name file and a non-descendant HEAD return `fallback` with reasons.
- Estimate details: driver: classifying paths; uncertainty: low after Stage 1.
- Risks or open questions:
  - Impact: a missed path type leaves stale data.
  - Early warning / validation: unknown paths fall back by default, never pass silently.
  - Mitigation: the fallback list is explicit, not inferred.
- Canonical components/API contracts touched: `IncrementalReadModelUpdater::applyPostWrite()`, `applyPostRemovals()`, `writeMetadata()` (reused; the post insert gains a skip when present); `CanonicalPathResolver` (reused).

## Stage 3 — The other kinds, flags and `commits` rows

**Estimate: 0.15**

- Goal: every kind with a live incremental path catches up; the result matches a fresh build table for table.
- Dependencies: Stage 2.
- Expected changes:
  - `ReadModelCatchUp` maps thread labels, subjects, formats, reactions, approvals, approval seeds, tagsets and identity links to their updater calls, once per touched thread, post or identity.
  - Flag changes replay one commit at a time. Their activity row moves out of `LocalWriteService::syncReadModelAfterFeatureFlagWrite()` into a shared helper both call. A change that moves the attribution cutoff falls back, as the live write rebuilds.
  - `CommitHistoryReader::rows()` takes an optional range; the catch-up adds the range's rows, skipping shas present.
  - `tests/Support/ReadModelSnapshot.php` gains an option to include `commits` (without `id`) and its activity count, which it skips today.
- Verification approach: `ReadModelCatchUpTest` gains one test per kind and a mixed range, each compared with a fresh build, `commits` included. `./v3 test --smoke ReadModelCatchUpTest WriteApiSmokeTest DeleteRecordCommandTest ActivityItemLinkTest`, which cover the moved flag helper.
- Estimate details: driver: eight kinds; uncertainty: Stage 1's findings.
- Risks or open questions:
  - Impact: the moved flag helper changes a live write path.
  - Early warning / validation: the existing flag write tests.
  - Mitigation: move the code without changing it.
- Canonical components/API contracts touched: the updater's `apply*` calls (reused); `LocalWriteService` flag activity (moved into a shared helper, not duplicated); `CommitHistoryReader`, `ReadModelSnapshot` (extended).

## Stage 4 — Commands: catch-up and a build that catches up

**Estimate: 0.1**

- Goal: the incoming code can catch a candidate up, inside or outside the lock.
- Dependencies: Stage 3.
- Expected changes:
  - `scripts/task_queue.php prebuild-catchup --candidate --repository-root --database-path`: prints progress, then `Caught-Up: <n> commits` (exit 0) or `Fallback: <reason>` (exit 4).
  - `prebuild-candidate`: when the build ends behind, it catches up, up to three passes without the lock. It prints `Candidate:` once current, or `Behind:` with the path when posts keep coming. A fallback builds again, as today.
  - `ReadModelCandidateBuilder` hands back a finished candidate that is behind instead of throwing it away (from Stage 1's finding).
- Verification approach: `PrebuildCommandTest` gains: a post during the build ends in `Candidate:` after a catch-up; `prebuild-catchup` exits 0 and 4 as described.
- Estimate details: driver: the builder change; uncertainty: low.
- Risks or open questions:
  - Impact: the resumable candidate's name uses its starting HEAD; a caught-up file keeps that name.
  - Early warning / validation: the orphan cleanup test.
  - Mitigation: cleanup reads `repository_head`, not the name, for a prebuild candidate.
- Canonical components/API contracts touched: `prebuild-candidate`, `prebuild-promote` (extended / reused); `ReadModelCandidateBuilder` (extended).

## Stage 5 — The switch catches up under the lock

**Estimate: 0.15**

- Goal: posting waits only for the last catch-up, never a build.
- Dependencies: Stage 4.
- Expected changes:
  - `PrebuildSwitch::run()`: under the write lock, a behind candidate runs the export's `prebuild-catchup --caller-holds-lock`. On exit 0 it switches as today.
  - On fallback it releases the lock, builds again outside it, and tries the switch again, at most twice. Then it builds under the lock as the last resort, as 4a does.
  - `PrebuildTaskHandler::run()`: the build-again loop goes; `Behind:` with a path goes to the switch.
  - `Prebuild::decide()` and the switch check the export for `prebuild-catchup`; a target without it keeps 4a's path.
- Verification approach: `PrebuildSwitchTest` gains: a post during the build switches with one catch-up and no build; a fallback builds outside the lock; an older target builds under the lock as before. `PrebuildTaskHandlerTest` updated.
- Estimate details: driver: lock release and retry; uncertainty: the retry interacting with crash recovery.
- Risks or open questions:
  - Impact: a switch that loops between fallback and retry.
  - Early warning / validation: the two-retry bound in a test.
  - Mitigation: the last-resort build under the lock always ends.
- Canonical components/API contracts touched: `PrebuildSwitch`, `PrebuildTaskHandler`, `Prebuild` (extended); the progress lines on the Deploy page (reused; new text only).

## Stage 6 — The queued rebuild catches up

**Estimate: 0.1**

- Goal: a queued rebuild overtaken by posts catches up instead of building under the lock.
- Dependencies: Stage 3.
- Expected changes: `ReadModelRebuildTaskHandler`: a behind candidate catches up in the same process, without the lock, then under it before the swap. A fallback builds again; after two, it builds under the lock as today.
- Verification approach: `ReadModelRebuildTaskHandlerTest`: a post during the build swaps with a catch-up and no build under the lock; a fallback still finishes.
- Estimate details: driver: none in particular; uncertainty: low.
- Risks or open questions:
  - Impact: the same code serves and catches up, so an updater bug hits both paths.
  - Early warning / validation: Stage 3's comparisons.
  - Mitigation: the fallback.
- Canonical components/API contracts touched: `ReadModelRebuildTaskHandler` (extended); `ReadModelCatchUp` (reused).

## Stage 7 — Every kind during a real build

**Estimate: 0.1**

- Goal: the checklist test: every kind written during a build is there after the switch, matching a fresh build.
- Dependencies: Stages 5 and 6.
- Expected changes: one end-to-end test through `PrebuildTaskHandler` and the real switch. A write hook during the build adds a post, reply, like, label, subject, format, approval and flag; a second run adds a profile-name change (fallback).
- Verification approach: the test, compared table for table with a fresh build. Then `./v3 test --smoke` plus every test touched in Stages 2–6. Full suite not run.
- Estimate details: driver: a hook inside a build; uncertainty: low.
- Risks or open questions:
  - Impact: none beyond a slow test.
  - Early warning / validation: test time under 20 s.
  - Mitigation: a small fixture.
- Canonical components/API contracts touched: `ReadModelBuilder::useItemHookForTests()` (reused).

## Stage 8 — Local replay, docs and diff review

**Estimate: 0.1**

- Goal: show the switch takes seconds on a busy local copy; record it.
- Dependencies: Stage 7.
- Expected changes:
  - Replay as in 4a's Stage 8: a running copy deploys a schema-bumping commit while a loop posts replies. Measure the longest write wait at the switch and the Deploy page lines.
  - Update the three concept entries, the checklist's 4b items and the plans index.
  - Review the whole diff for duplication and scope.
- Verification approach: the replay's numbers in the summary (target: writes wait under 5 s). An iPhone SE-width screenshot of the Deploy page during "catching up".
- Estimate details: driver: setting up the replay; uncertainty: low, the 4a replay script is reusable.
- Risks or open questions:
  - Impact: a slow catch-up under the lock on the replay.
  - Early warning / validation: the measured wait.
  - Mitigation: more lock-free passes before the switch.
- Canonical components/API contracts touched: 4a's replay steps (reused); concept entries (updated).

## Study checkpoint

2026-12-09 — Step 3 handoff, scope v1 (Option B), R1/P2. Projected total **0.9** (from 0.8). New understanding: a killed catch-up must repeat safely; the builder must keep a behind candidate; the flag activity row moves into a shared helper. Stage estimates 0.1, 0.15, 0.15, 0.1, 0.15, 0.1, 0.1, 0.1 (not summed). Single exposed Claude rater.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
