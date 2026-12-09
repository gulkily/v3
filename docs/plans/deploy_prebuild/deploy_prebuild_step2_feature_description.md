> **Feature plan:** [Step 1](./deploy_prebuild_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_step2_feature_description.md) · [Step 3](./deploy_prebuild_step3_development_plan.md) · [Step 4](./deploy_prebuild_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild`; host ledger [deploy_prebuild.md](../effort_ledger/deploy_prebuild.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.9**

Epic: cycle 4 (4a) of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved direction: Step 1 Option A (`43be0da72`); checklist split into 4 and 4b in `d11bb6704`. Branch `feat/deploy-prebuild` from `main` at `387c7e456`.

# Step 2: Feature Description — Deploy prebuild

## Problem

A deploy that changes the read-model schema moves the code first. Every page then shows the wait page until a full rebuild finishes, which can take minutes on zenmemes.com.

## Concepts touched

- [Application update](../../concepts/application_update.md): changed. Deploy and rollback prepare a schema change in the background, then switch on their own.
- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed. A candidate can be built by the incoming code in a second checkout, and the switch swaps code and data together.
- [Internal task queue](../../concepts/internal_task_queue.md): reused. The prebuild runs as a task with cycle 1's heartbeat, retries and cycle 2's resume.
- [Feature flags](../../concepts/feature_flags.md): one new site flag, on by default, chooses prebuild or today's path.
- [Busy page](../../concepts/busy_page.md): reused for the second of the switch.
- Proposed addition to the application update entry: *prebuild*, building the incoming code's read model before the code moves.

## User stories

- As the operator, I want Deploy now to return at once on a schema change so that I don't watch a dark site.
- As a member, I want to keep reading and posting while an update prepares so that an update never locks me out.
- As the operator, I want to see "Preparing update" with progress and know the switch will happen without me.
- As the operator, I want a stuck or failed prebuild to say why and offer today's path, so that I can still ship.
- As a member, I want a post I wrote during the preparation to be there after the switch.

## Core requirements

- Deploy, queued deploy and the header prompt compare the schema identity of the running code and the incoming commit before moving any code. No schema change: deploy exactly as today.
- On a schema change, the old code keeps serving and accepting writes. The incoming commit's code builds a candidate beside the live database, from a separate checkout under `state/`.
- When the candidate is ready, the switch happens on its own: catch up on writes (build again as today), move the code to the prebuilt commit, swap the file, run the usual after-rebuild steps. Requests during the switch get the busy page, never the wrong-schema path.
- While preparing, the Deploy page and header prompt say "Preparing update: rebuilding site data", with progress and the target commit. Another deploy or rollback is refused with that message.
- A failed prebuild (after cycle 1's retries) shows the reason and a "Deploy without preparing" action that runs today's switch-then-rebuild. The same path runs when the flag is off, the checkout can't be made, or the target code has no build command. Rollback across a schema change uses prebuild the same way.

## Delivery scope

- Work type: application change.
- Storage changes: none. No read-model table, column or index; task-queue database unchanged (the prebuild reuses existing task rows and progress lines). New plain files under `state/`: the second checkout, a prebuild record and the switch marker.
- Out of scope: the commit-range catch-up (cycle 4b); faster rebuilds (cycle 5); Return to main across a schema change (keeps today's path); task-queue database changes made by the incoming code.

## Completion boundary

- Normal entry: an operator taps Deploy now (Tools → Deploy or the header prompt), or queues a deploy, for a commit that bumps the schema.
- End-to-end outcome: Deploy returns within seconds; the board keeps answering and taking posts; the Deploy page shows progress; the new code goes live on its own; a post from mid-build is there.
- Recovery: a killed worker resumes the candidate; a failed prebuild offers today's path; a worker that dies after moving the code but before the swap is finished by the next request; the second checkout and leftover candidates are removed after success or cancel.
- Release: merged and deployed to zenmemes.com; the first schema-bump deploy after that keeps the site up.

## Known user and environment

Ilya on zenmemes.com (DreamHost, PHP as FastCGI, cron worker), signed in on an iPhone SE. He taps Deploy now and keeps using the board. Next action unaided: wait, or tap "Deploy without preparing" on a failure. He verifies on the Deploy page (Preparing, then the new commit and rebuild time) and by posting during the build. The first real check needs a schema bump; that deploy carries this code, so it still takes today's path. **The first prebuild in production is the schema bump after that one.** Locally, a replay deploys a schema-bumping commit to a running copy.

## Risks

- **The switch window.** Readers take no lock, so between moving the code and swapping the file a request can see mismatched code and data and queue the wrong rebuild. Impact: a dark site or a wasted rebuild. Earliest check: a Step 3 spike that requests pages in a loop across the switch. Mitigation: the switch marker, checked before the schema check.
- **The second checkout on DreamHost.** Disk space, a second checkout's permissions, or the deployment settings it doesn't see. Impact: no prebuild there. Earliest check: Step 3 reads which settings the build command needs and passes them explicitly. Mitigation: the flag and today's path.
- **Busy sites rebuild twice.** Writes during the build make the candidate behind; after two misses, writes wait for one build while reads stay up. Impact: posting pauses for minutes. Mitigation: cycle 4b; until then the Deploy page names the pause.
- **Old code deletes the new candidate.** Its orphan cleanup removes unlocked candidates of another schema. Earliest check: a Step 3 test with a dead prebuild worker. Mitigation: leave prebuild candidates to the prebuild.

## Shared component inventory

- `src/ForumRewrite/Deploy/AppUpdate.php` `runDeploy()`, `runRollback()`, `record()`, `checkReadModelWithNewCode()`: extended with the schema comparison, prebuild start and switch. One lock and one attempt log stay.
- `ReadModelCandidateBuilder` (resumable candidates, `removeOrphans()`), `ReadModelCandidatePromoter::promoteWhileLocked()`: reused by the incoming code's build command and by the switch.
- `ReadModelRebuildTaskHandler`: reused for build-again-then-lock; the after-rebuild steps (offline snapshot, saved wait page) run after the switch too.
- `SqliteTaskQueueStore`, `AutomaticReadModelRebuild`, `DetachedTaskQueueLauncher`: reused for the task, heartbeat and retries.
- `scripts/task_queue.php` (`check-read-model`): extended with a build-a-candidate command the old code runs in the incoming checkout.
- `DeployController`, `templates/pages/deploy.php`, `public/assets/deploy_control.js`, `deploy_prompt.js`: extended with the Preparing state and "Deploy without preparing".
- `FeatureFlagRegistry`: one site flag beside the Deploy prompt flag.
- `Application::ensureReadModel()`: extended to answer the busy page during the switch marker.

## User flow

1. Ilya taps Deploy now; the incoming commit bumps the schema.
2. Deploy returns: "Preparing update: rebuilding site data". The board keeps working.
3. He posts a reply while it builds.
4. The Deploy page shows Posts 12,400 of 30,000, then the new commit and the rebuild time.
5. His reply is on the board, served by the new code.

## Success criteria

- In a local replay, Deploy now returns in under 10 seconds, and pages answer 200 throughout the build.
- A post written during the build is in the read model after the switch (test).
- No request during the switch queues a rebuild (test, pages in a loop).
- Killing the worker mid-build, then mid-switch, still ends on the new code with current data (tests).
- With the flag off, or the target lacking the build command, today's path runs (tests).
- Rollback across a schema bump keeps pages answering (local replay).

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Study checkpoint

2026-12-09 — Step 2 handoff, scope v1 (Option A as cycle 4a), R1/P2. Projected total **0.9** reaffirmed; no scope change since Step 1. Single exposed Claude rater.
