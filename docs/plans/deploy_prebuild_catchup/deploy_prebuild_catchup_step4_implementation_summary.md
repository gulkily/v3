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

## Stage 3 - The other kinds, flags and `commits` rows

**Original estimate: 0.15**
**Retrospective: 0.2**

- Changes:
  - `ReadModelCatchUp` maps identity links (with their new public key), approval posts (a new post with a new approval receipt goes to `applyApprovalWrite()`), approval seeds, thread labels and subjects (once per thread), post formats and reactions (once per post, with the reaction files written), site tagsets and feature flags. A deleted label or reaction is read from the starting HEAD to find its thread or post, and its signature row goes (`ReactionSignatureIndex::refreshPaths()`).
  - Order: identities, posts, removals, seeds, labels, subjects, formats, reactions, tagsets, flags, then `commits` rows and `repository_head`.
  - Fall back: profile names, attribution cutoffs, key retirements, invitations, any other `records/` family or instance file, a changed identity or public key, and a change of the verified-attribution flag.
  - New `src/ForumRewrite/ReadModel/FeatureFlagActivity.php`: the builder's flag activity rules (snapshot commits, signed change rows), moved out of `ReadModelBuilder` without change. The builder and the new `IncrementalReadModelUpdater::applyFeatureFlagActivity()` both use it; the updater skips rows already present.
  - `CommitHistoryReader::rows()` takes an optional range; the catch-up adds the range's rows, ignoring shas already present.
  - `tests/Support/ReadModelSnapshot.php`: `take($database, true)` also compares `commits` (without `id`) and its activity count.
- Verification:
  - `ReadModelCatchUpTest` gains 6 tests, all compared with a fresh build, `commits` included: labels, subjects, formats and reactions over six commits; a deleted label and like; a seed, three flag commits (snapshot only, signed record, snapshot only) and site tagsets; real `LocalWriteService` writes (thread, reply, identity link with a new key, approval); kinds that live writes rebuild for fall back with their path; turning on verified attribution falls back. Passed.
  - `./v3 test --smoke ReadModelCatchUpTest WriteApiSmokeTest DeleteRecordCommandTest ActivityItemLinkTest ReadModelResumeTest`: 776 run, 776 passed. Full suite not run.
- Notes:
  - Found by the tests: a public key is an `.asc` file but not a signature, so the lone-signature rule skips `records/public-keys/`; a deleted like kept its signature row until the catch-up refreshed it.
  - Deviation, as recorded at Stage 1: the flag helper is shared with the builder, not with `LocalWriteService`; the live write path is unchanged.
- Estimate details: original 0.15; retrospective 0.2 for the two defects the tests found and the real-write test, which Stage 7 would otherwise have carried.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - Commands: catch-up and a build that catches up

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `ReadModelCandidateBuilder` takes a `catchUp` option (off by default, so page-request slices and other callers are unchanged). With it, a finished resumable or prebuild candidate that ends behind HEAD is kept and caught up, in up to three passes (`CATCH_UP_PASSES`). When posts keep coming, it throws `ReadModelCandidateBehindHead` carrying the kept file (`ReadModelCandidateBehindHead::kept()`). When the catch-up can't map the changes, it deletes the file and throws a plain behind, so the caller builds again.
  - Before building, the same option looks for a finished file of this kind and schema from an earlier HEAD (a worker that died after building, or posts since) and catches it up instead of building again. This answers the Step 3 Stage 4 risk: the file keeps its old name, and a later build finds it by its contents, not its name.
  - `scripts/task_queue.php prebuild-candidate` builds with `catchUp`; `Behind:` now names the kept file. New `prebuild-catchup --candidate --repository-root --database-path`: `Caught-Up: <n> commits` (exit 0) or `Fallback: <reason>` (exit 4). The plan's `--caller-holds-lock` is not needed: the catch-up never touches the live file or its lock.
- Verification:
  - `PrebuildCommandTest` gains 3 tests: a second build finds the earlier finished candidate and catches it up (same file, current HEAD, one candidate left); a post committed during an in-process build is caught up, not built again; `prebuild-catchup` exits 0 with the count, then 4 with the unmapped path. Passed.
  - `./v3 test --smoke PrebuildCommandTest ReadModelCandidateBuilderTest ReadModelResumeTest PrebuildTaskHandlerTest ReadModelCatchUpTest TaskQueueCommandTest`: 564 run, 564 passed. Full suite not run.
- Notes: none beyond the dropped flag.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 5 - The switch catches up under the lock

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - `PrebuildSwitch::run()`: under the write lock, a behind candidate runs the export's `prebuild-catchup` (only the commits since the build), then switches as before (`switchLocked()`, the 4a sequence moved unchanged). When the catch-up can't map the changes, the switch releases the lock and builds again with posting going on, then tries again. After `CATCH_UP_ROUNDS` (3) rounds, it builds once under the lock as the last resort.
  - The catch-up runs only when the export's `scripts/task_queue.php` has `prebuild-catchup`. A target from before this cycle takes 4a's path: build once under the lock.
  - `PrebuildTaskHandler::build()`: exit 3 with `Behind: <file>` hands the kept file on (recorded as the candidate) for the switch to catch up; exit 3 without a file builds again as before. The switch's rebuild closure now returns the build as it is.
  - Deviation (in-scope refinement): `Prebuild::decide()` is unchanged. Whether to prebuild still depends only on `prebuild-candidate`; whether to catch up is decided at the switch, from the export.
  - Deviation: `PrebuildTaskHandler`'s build-again loop stays for a build whose catch-up fell back; a kept file goes straight to the switch.
- Verification:
  - `PrebuildSwitchTest` gains 3 tests: two posts during the build are caught up under the lock with no build; an unmapped file builds again once, with the lock free; when posts keep outrunning the builds, two builds run without the lock and the last one holds it. The 4a test of a post during the build now stands for an older target. Passed.
  - `PrebuildTaskHandlerTest` gains: a build still behind after catching up hands its file on with no second build. Passed.
  - `./v3 test --smoke PrebuildSwitchTest PrebuildTaskHandlerTest PrebuildCommandTest DeployPrebuildTest AppUpdateTest DeployPageTest ReadModelCatchUpTest`: 616 run, 616 passed. Full suite not run.
- Notes:
  - The Deploy page needed no change: the new lines ("catching up the posts written during the build", "Read model: caught up 3 commits", "building again while posting goes on") reach it as progress lines.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 6 - The queued rebuild catches up

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `ReadModelRebuildTaskHandler` builds with the builder's `catchUp` option, so a build overtaken by posts catches up without the lock. Under the lock it catches up the last commits in the same process (`ReadModelCatchUp`), then swaps. Only a catch-up that can't map the changes builds again; after `UNLOCKED_ATTEMPTS` (2) such misses it builds under the lock, as before.
  - Page-request slices (`ReadModelRebuildSlice`) are unchanged: they build without `catchUp`.
- Verification:
  - `ReadModelRebuildTaskHandlerTest`: the write-during-build test now expects one catch-up and no second build; the under-the-lock test commits an unmapped file each time, so it still reaches the last resort. The two "commit lands just before the metadata write" tests compare through `ReadModelSnapshot` (with `commits`) instead of a dump with row IDs, since a caught-up file numbers rows like a live write; their explicit check that the late commit is in `commits` stays. Passed.
  - `./v3 test --smoke ReadModelRebuildTaskHandlerTest AutomaticReadModelRebuildTest ReadModelRequestRebuildTest TaskQueueCommandTest ReadModelCatchUpTest PrebuildSwitchTest`: 569 run, 569 passed. Full suite not run.
- Notes:
  - Three existing tests changed because their expected behavior changed (build again → catch up); none was weakened to pass: each still checks the write is present and the result equals a fresh build.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 7 - Every kind during a real build

**Original estimate: 0.1**
**Revised estimate: 0.15** (2026-12-09, Claude, exposed: new understanding, not changed scope; the test found that a build reads a moving set of files)
**Retrospective: 0.15**

- Changes:
  - `PrebuildSwitchTest::testEveryKindWrittenDuringThePrebuildIsThereAfterTheSwitch` runs the prebuild task with the real switch. A build hook makes real `LocalWriteService` writes partway through the build: thread, reply, upvote, like, feature flag, identity link with a new key, approval, plus subject and format records. Another reply lands after the build, so the switch catches up under the lock too. It repeats with the writes landing in five different build loops (post parsing, labels, reactions, activity, commits). The writer refreshes its own scratch read model, so the live file stays the old one.
  - `testAProfileNameChangedDuringThePrebuildFallsBackAndStillLands`: the catch-up falls back with the path, the task builds again, and the switch still lands with data equal to a fresh build.
  - **Defect found and fixed in `ReadModelCatchUp`:** a build reads files from disk while commits land, so it can hold part of a commit. Here it saw a new identity in its profile pass but missed its bootstrap post in the earlier post pass, and the catch-up skipped the identity as present. An identity in the range is now forgotten and linked again from scratch. Approval state (identities, approval posts and seeds together) is recomputed whenever any of them changed. Posts already present stay skipped: the post pass reads each post whole and feeds every later pass.
- Verification:
  - Both tests compare with a fresh build, `commits` included, and check the code moved and `repository_head` is current. The every-kind test also checks that posting never waited for a build. Passed three runs in a row.
  - `./v3 test --smoke PrebuildSwitchTest PrebuildTaskHandlerTest PrebuildCommandTest ReadModelCatchUpTest ReadModelRebuildTaskHandlerTest ReadModelResumeTest WriteApiSmokeTest DeleteRecordCommandTest ActivityItemLinkTest DeployPrebuildTest AppUpdateTest DeployPageTest`: 882 run, 882 passed. Full suite not run.
- Notes:
  - **Risk that remains:** the five write points cover each pass but not every interleaving. A build that half-sees some other cross-file state could leave a row differing from a fresh build until the next rebuild. The partial-read issue is not new (the queued rebuild swapped such files before when HEAD had not moved), but the catch-up makes it routine. The mitigations: every kind except posts recomputes from files, identities relink from scratch, approvals recompute, and the comparison runs at five points.
  - The late reply in the test uses a path that sorts last: two replies in the same second get random suffixes, and a fresh build orders by path while live writes and the catch-up go by commit.
- Estimate details: revised for the partial-read defect, its fix and the five-point loop.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 8 - Local replay, docs and diff review

**Original estimate: 0.1**
**Retrospective: 0.1**

- Setup: a bare "origin" of this branch, an app clone at its HEAD, and a commit on top bumping the schema to 60. The content repository had 32,003 posts in 8,002 threads (a plain rebuild takes 6.5 s). A loop posted a reply every 0.2 s, each in a fresh PHP process through `LocalWriteService` (which takes the same write lock as the switch), checking `PrebuildSwitch::guard()` first as a page request does, and logged each write's time. Then `./v3 deploy` and one worker run (`scripts/task_queue.php run --limit=1`).
- Verification (replay results):
  - **Deploy:** `Outcome: preparing` in 0.8 s; the code stayed put.
  - **Catch-up:** the build ended 18 commits behind and caught them up without the lock; a second pass caught 1 more, and `Candidate:` was current. At the switch, `prebuild-catchup` caught up 1 commit under the lock, then the code moved and the new code swapped the file in. No build ran twice; the worker took 10.1 s end to end.
  - **Posting:** 40 writes, none failed, none rebuilt. Writes took 184–264 ms throughout, with no wait for the lock. The switch and OPcache settle answered "busy" for 1.2 s (6 writes); counting the gaps on either side, posting paused for under 2 s. Target: under 5 s. Met.
  - **Data:** schema 60, `repository_head` equal to the content HEAD. Compared with a fresh build through `ReadModelSnapshot` with `commits`: the only differences are the 7 `commits` rows (and their count) made by live writes after the switch. Live writes never add `commits` rows; that is the existing limitation in [incremental source removal](../../concepts/incremental_source_removal.md), not this cycle's.
  - **History:** `./v3 deploy --history` shows the deploy of the bump commit.
  - Docs: concept entries [read-model rebuild](../../concepts/read_model_rebuild.md) (new Catch-up paragraph, Availability note), [application update](../../concepts/application_update.md), [incremental source removal](../../concepts/incremental_source_removal.md); the runbook's prebuild section in `docs/runbooks/production_deploy.md`; the checklist's 4b items (all but the production check); the plans index.
  - Diff review (`git diff main`): no duplicated logic. The flag activity code moved rather than copied; the switch's 4a sequence moved unchanged into `switchLocked()`. No storage change; no new dependency. `git diff --check`: clean.
- Not done, with reasons:
  - Deploy page screenshot at iPhone SE width during "catching up": no template or script changed. The new text arrives as progress lines in the 4a Update row, which 4a screenshotted at that width.
  - Posting through the web UI over HTTP: the replay called the write service directly, one process per write, as a request would.
  - **zenmemes.com: pending.** The deploy that ships this code takes 4a's path, since the code it replaces has no catch-up. The first production catch-up is the schema bump after that.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Completion Contract status

- Normal entry and end-to-end outcome: **passed locally** (CLI deploy and worker on a 32,000-post copy with posting in a loop; posting paused under 2 s).
- Recovery: a fallback builds again and says why (**passed**, tests); a killed catch-up repeats safely (**passed**, test); a finished file from an earlier HEAD is caught up (**passed**, test); a target without the catch-up takes 4a's path (**passed**, test); 4a's switch recovery unchanged (**passed**, its tests).
- Deployment check on zenmemes.com: **pending** (needs two schema bumps after #602: one to ship this, one to use it).
- Release: PR open; merge and deploy are the maintainer's.
- Full suite: **not run** (`./v3 fulltest` is the maintainer's). Every stage ran the smoke set plus its touched tests.

## Cycle retrospective

**Retrospective cycle assessment: 1.0** (Step 3 projection 0.9). Delivered scope matches Step 3. The extra came from two defects the tests found and fixed in scope: a build reads files while commits land, so it can hold part of a commit (identities now relink, approval state recomputes); and a public key looked like a lone signature. Deviations, each recorded at its stage: the flag helper is shared with the builder, not the live write; posts already present are skipped in the catch-up, not in the updater; `prebuild-catchup` has no `--caller-holds-lock`; `Prebuild::decide()` is unchanged. Single exposed Claude rater; maintainer comfortable-fit judgment pending.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
