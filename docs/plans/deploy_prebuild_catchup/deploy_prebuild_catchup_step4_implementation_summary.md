> **Feature plan:** [Step 1](./deploy_prebuild_catchup_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_catchup_step2_feature_description.md) · [Step 3](./deploy_prebuild_catchup_step3_development_plan.md) · [Step 4](./deploy_prebuild_catchup_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild_catchup`; host ledger [deploy_prebuild_catchup.md](../effort_ledger/deploy_prebuild_catchup.md). Standing P2 enrollment. Split from `v3/deploy_prebuild` at its Step 1.
Extended estimates: enabled

**Cycle estimate: 0.9**

Epic: cycle 4b of the [schema rebuild checklist](../schema_rebuild_checklist.md). Branch `feat/deploy-prebuild-catchup` from `main` at `edf2e4571`.

# Step 4: Implementation Summary — Prebuild catch-up

Storage changes: none. No read-model table, column or index; no new metadata key; task-queue database unchanged.

## Planning history

- Step 1 approved (Option B): `d77067ed4`. Step 2 approved: `339fe601d`. Step 3 approved: `d1f089c31`.
- Verified: each commit holds its approved artifact; the folder, navigation, plans index and checklist pointer resolve.

## Study entry

2026-12-09 — Step 4 entry: projected total **0.9** reaffirmed from Step 3. Stage originals are copied below; copying is not a new rating.

## Stage 1 - Spike: each kind against a fresh build

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - None to the repository. The spike was a throwaway script outside it: copy `tests/fixtures/parity_minimal_v1` into a Git repository, build a candidate, commit one kind, call the updater on the candidate, run the call again, then compare with a fresh build through `ReadModelSnapshot`.
- Verification (findings):
  - **Match a fresh build, and safe to repeat:** thread labels, thread subjects, post reactions, post formats, approval seeds. Each recomputes its rows from the files.
  - **New thread and reply:** match a fresh build, but a second run fails on the unique `post_id`. Confirmed: posts already present must be skipped.
  - **Reply order:** a fresh build orders a thread's posts by file path. The fixture's old posts use undated paths (`records/posts/reply-001.txt`), which sort after a dated new reply, so order differs. With a path that sorts in commit order, it matches. A live write gives the same difference today, so the catch-up is no worse than a live write.
  - **A behind candidate is deleted.** `buildResumable()` validates the finished file against the current HEAD and removes it when that fails. A new build then gets a new name, because the name includes HEAD. Confirmed: Stage 4 must keep the file and find it again on resume.
  - **Flags:** a fresh build derives flag activity from `git log` of the flags snapshot plus the change records (`ReadModelBuilder::featureFlagChangeActivityEvents()`, `featureFlagActivityEvents()`). The live write inserts its own row with today's time. Matching a fresh build means sharing the builder's rule, not the live write's.
  - **Read, not run:** removals, approvals, identity links and tagsets. Their live paths call one updater method each; Stage 3 tests them through real writes against a fresh build.
- Notes:
  - Deviation from Step 3 wording (in-scope refinement): the flag helper is shared by the builder and the catch-up, not by `LocalWriteService` and the catch-up. The goal is to match a fresh build, and the builder is what defines it. The live write path stays untouched.
  - Baseline: `./v3 test --smoke` passed on `d1f089c31` (507 run, 507 passed). Full suite not run.
- Estimate details: original scope as planned; uncertainty low; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - The catch-up: diff, posts and fallback

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - New `src/ForumRewrite/ReadModel/ReadModelCatchUp.php` and `ReadModelCatchUpResult.php`. `catchUp($databasePath)` reads the file's `repository_head`, checks it is an ancestor of HEAD, lists the changed files in one `git diff`, and plans the refresh. New posts apply in the order their commits added them, each with the last commit that touched its file (the builder's rule). Post removals (local or signed receipts) go to `applyPostRemovals()`, which also owns the deleted post, its labels and the request files.
  - Any other file, an existing post file that changed, a lone signature, or a removed like or label returns `fallback` with the path or reason. Later stages add kinds.
  - Last, `writeMetadata()` moves `repository_head` to HEAD; the build's own `rebuilt_at` and `rebuild_reason` are kept, since the Deploy page reports the build.
  - Deviation (in-scope refinement): posts already present are skipped in the catch-up, not inside `applyPostWrite()`. The live write path stays unchanged.
- Verification:
  - New `ReadModelCatchUpTest` (7 tests): threads and replies over three commits match a fresh build; a catch-up killed before the HEAD moved runs again without duplicates; a removal made by `SourceLabelRemoval::run()` matches; nothing to do when current; rewritten history, an unknown file and an edited post file fall back with the path, leaving `repository_head` unchanged. Passed.
  - `./v3 test --smoke ReadModelCatchUpTest DeleteRecordCommandTest`: 527 run, 527 passed. Full suite not run.
- Notes:
  - The first test run also replied on the fixture's old thread, whose posts have undated paths; that order differs from a fresh build exactly as a live write does (Stage 1). The test now replies on a new thread and says why.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
