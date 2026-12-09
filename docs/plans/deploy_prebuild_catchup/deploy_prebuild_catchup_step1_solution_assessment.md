> **Feature plan:** [Step 1](./deploy_prebuild_catchup_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_catchup_step2_feature_description.md) · [Step 3](./deploy_prebuild_catchup_step3_development_plan.md) · [Step 4](./deploy_prebuild_catchup_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild_catchup`; host ledger [deploy_prebuild_catchup.md](../effort_ledger/deploy_prebuild_catchup.md). Standing P2 enrollment. Split from `v3/deploy_prebuild` at its Step 1.
Extended estimates: enabled

**Cycle estimate: 0.8**

Approved Step 1 (Ilya, 2026-12-09): Option B as recommended.

Epic: cycle 4b of the [schema rebuild checklist](../schema_rebuild_checklist.md). Predecessor: [deploy_prebuild](../deploy_prebuild/deploy_prebuild_step4_implementation_summary.md) (#602). Base: `main` at `edf2e4571`.

# Step 1: Solution Assessment — Prebuild catch-up

Storage changes: none in any option. No read-model table, column or index is added, changed or removed, and the task-queue database is unchanged. The catch-up writes rows the read model already has (the updater's rows, `commits` rows) and moves the existing `repository_head` metadata key. If Step 3 finds it needs more (a "caught up from" key, say), it stops and asks.

## Original Query

Next: cycle 4b, deploy_prebuild_catchup (section "## 4b. `deploy_prebuild_catchup`" in the checklist). It owns the HEAD-moved catch-up: apply the commits since the candidate's HEAD by mapping each commit's files to IncrementalReadModelUpdater calls, falling back to building again for anything it can't map. Use it in PrebuildSwitch (instead of building again) and in ReadModelRebuildTaskHandler's behind-HEAD path (dropping its build under the write lock). Mode: staged Railspike cycle. Nothing is approved for it yet: write Step 1 (solution assessment) only, then stop for "Approved Step 1". Include its "Storage changes:" line (read AGENTS.md "Read-model schema changes are loud").

## Problem Statement

When posts land during a build, the candidate is built again, and the last build holds the write lock, so posting waits for a whole build.

## What the code does now (`edf2e4571`)

- `PrebuildSwitch::run()` takes the write lock and, if the candidate is behind, builds once more while holding it. `ReadModelRebuildTaskHandler` builds twice without the lock, then once under it.
- The candidate's `repository_head` is the HEAD its build started from. `ReadModelCandidateBuilder::assertValid()` rejects it when HEAD moved. Moving that key after a catch-up is enough to pass.
- `IncrementalReadModelUpdater` has a call for posts, removals, thread labels, subjects, formats, reactions, approvals, approval seeds, tagsets and identity links. Feature flags write their activity row in `LocalWriteService`.
- Live writes of profile names, key updates, key retirements, invitations and attribution cutoffs already rebuild the whole model. A catch-up can't do better for those.
- The updater reads labels, reactions and subjects from the files on disk, which are at the newest HEAD.
- No incremental write keeps the `commits` table (see [incremental source removal](../../concepts/incremental_source_removal.md)).
- The candidate has the new schema, so only the incoming code may write to it. Its export runs `prebuild-candidate` and `prebuild-promote`; a third command would carry the catch-up.

This is from reading the code.

## Concepts touched

- [Read-model rebuild](../../concepts/read_model_rebuild.md): the catch-up replaces building again; every option.
- [Application update](../../concepts/application_update.md): the switch runs the incoming code's catch-up; every option.
- [Incremental source removal](../../concepts/incremental_source_removal.md): its equivalence rule extends to a range of commits; every option.

## Shared by every option

- **Fallback:** any file the catch-up can't map, a kind that live writes rebuild for, or a HEAD that isn't a descendant (a history purge) builds again.
- **Two passes:** the build catches up without the lock until it is close to HEAD. Under the lock, only the last few commits remain, so posting waits seconds. Building under the lock stays as the last resort.
- **Rollback:** a target from before this cycle has no catch-up command, so it builds again as in 4a.
- **Proof:** a test writes each kind during a build and compares the result with a fresh build table for table, `commits` included.

## Option A — Replay commit by commit

**Estimate: 1.1**
Driver: feeding each call the file as it was at that commit. Uncertainty: calls that read today's files mid-replay.

Walk the commits oldest first. Map each commit's files to updater calls, passing that commit. Add its `commits` row.

- Pro: mirrors what each live write did, so activity rows match by construction.
- Con: calls that read the newest files see a later state mid-replay (a post later retracted, say).
- Con: one call per commit; a busy hour means hundreds.

## Option B — Refresh what the range touched

**Estimate: 0.8**
Driver: checking that each call recomputes from the files on disk. Uncertainty: activity rows tied to one commit.

Take one diff between the candidate's HEAD and HEAD. Group the files into touched posts, threads and identities. Refresh each once from the files on disk. Give each the last commit that touched its file, as the full build does. Feature-flag changes replay per commit, since each change is its own activity row. Then add the range's `commits` rows and move `repository_head`.

- Pro: reads the same final files a fresh build reads, so the result matches it.
- Pro: work grows with what changed, not with the number of commits.
- Con: each call must be checked to recompute, not append.

## Option C — B for the common kinds only

**Estimate: 0.6**
Driver: same as B, for fewer kinds.

Map posts, replies, reactions, thread labels and subjects. Everything else builds again.

- Pro: the smallest change; covers most writes.
- Con: an approval or a flag during a build still means a full build, and possibly one under the lock.

## Recommendation

Option B. Vertical slice: a local prebuild with posts, replies, reactions, labels, subjects, formats, approvals and a flag written during the build switches in seconds. The result matches a fresh build table for table. A queued rebuild overtaken by posts catches up instead of building under the lock. A profile-name change during the build falls back and still lands.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-09 — Step 1 handoff, `v3/deploy_prebuild_catchup`, scope v1 (recommended: Option B), R1/P2; R1 hashes not re-verified. Starting revision `edf2e4571`. Split from `v3/deploy_prebuild`, whose Option B (1.4) covered 4a and 4b together. Single exposed Claude rater; no pristine intake: `PrebuildSwitch`, `ReadModelRebuildTaskHandler`, the candidate validation, the updater's API and `LocalWriteService`'s refresh paths were read before rating. Intake and projected total **0.8**; option estimates A 1.1, B 0.8, C 0.6, non-additive.
