> **Feature plan:** [Step 1](./deploy_prebuild_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_step2_feature_description.md) · [Step 3](./deploy_prebuild_step3_development_plan.md) · [Step 4](./deploy_prebuild_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild`; host ledger [deploy_prebuild.md](../effort_ledger/deploy_prebuild.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 1.0**

Epic: cycle 4 (4a) of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved: Step 1 Option A (`43be0da72`), checklist split (`d11bb6704`), Step 2 (`c7c73d264`). Branch `feat/deploy-prebuild` from `main` at `387c7e456`.

# Step 3: Development Plan — Deploy prebuild

Storage changes: none. No read-model table, column or index is added, changed or removed, and the task-queue database is unchanged. The prebuild is an ordinary `rebuild_read_model` task row with its own deduplication key. New plain files under `state/`: the exported copy of the incoming commit, `state/prebuild.txt` (a `Key: value` record) and the switch marker. If any stage needs more, it stops and asks.

## Concepts touched

- [Application update](../../concepts/application_update.md): changed; Stage 7 adds *prebuild* to its entry.
- [Read-model rebuild](../../concepts/read_model_rebuild.md): changed; Stage 7 adds the candidate built by other code and the switch.
- [Internal task queue](../../concepts/internal_task_queue.md): reused; no entry change.
- [Feature flags](../../concepts/feature_flags.md): one new site flag; the registry is its record.
- [Busy page](../../concepts/busy_page.md): reused during the switch; one line in its entry.

## Completion Contract

- **Normal entry:** an operator taps Deploy now on Tools → Deploy or in the header prompt, queues a deploy, or runs `./v3 deploy`, for a commit whose schema version differs.
- **End-to-end outcome:** Deploy returns in seconds with "Preparing update". Pages answer 200 and posts are accepted during the build. The Deploy page shows progress. The site switches on its own to the prebuilt commit with current data, including posts from the build.
- **Recovery:** a killed worker resumes the candidate (cycles 1–2). A crash after moving the code and before the swap is finished by the next request. A failed prebuild shows its reason and "Deploy without preparing". The flag off, a failed export, or a target without the build command take today's path.
- **Deployment check:** the deploy that ships this code takes today's path. The production check is the next schema bump, listed in the checklist and left unchecked here.
- **Release:** merged, deployed and noted in the checklist; the production check stays open until that deploy.

## Key Risks

- **High risk: the switch window.** Readers take no lock. New code can meet the old file, or old code the new one, and queue the wrong rebuild. Early validation: Stage 1 loops page requests across a hand-made switch. Mitigation: a switch marker checked before the schema check; the busy page while it stands.
- **High risk: promotion needs the new code.** The old code's promoter checks the old schema identity, so it would refuse the new candidate. Early validation: Stage 1 promotes by hand. Mitigation: after the code moves, the new code's short command promotes and runs the after-rebuild steps.
- **High risk: rollback leaves a half-switched site.** Code moved but data not, or the reverse. Mitigation: one ordered sequence under the write lock, a prebuild record naming each step done, and recovery from that record (Stage 5).
- **The export on DreamHost.** Disk, permissions, or settings the copy can't see. Early validation: Stage 1 lists the settings the build reads; the build gets paths as options and inherits the environment. Mitigation: the flag and today's path.
- **Old code deletes the candidate.** Mitigation: prebuild candidates get their own name prefix that `removeOrphans()` skips (Stage 2).

## Stage 1 — Spike: switch window, promotion and the export

**Estimate: 0.1**

- Goal: settle the three high risks by running them, not by reading code.
- Dependencies: none.
- Expected changes: a test helper that makes a throwaway app repository with two commits, the second bumping `ReadModelMetadata::SCHEMA_VERSION`. Findings go in the Step 4 summary. No production code.
- Verification approach: by hand on a local copy: export the second commit with `git archive`, build a candidate with its code against the live paths, then move the code and rename the file while a loop requests pages. Record every non-200 and every queued rebuild, with and without a marker. Then promote with the new code.
- Estimate details: driver: a realistic local copy; uncertainty: low.
- Risks or open questions:
  - Impact: a wrong assumption here breaks Stages 4–5.
  - Early warning / validation: this stage is the validation.
  - Mitigation: a finding that breaks the plan stops Step 4 and returns to Step 3.
- Canonical components/API contracts touched: `tests/AppUpdateTest.php` fixture pattern (reused); `ReadModelCandidateBuilder`, `ReadModelCandidatePromoter` (read only).

## Stage 2 — The incoming code's build and promote commands

**Estimate: 0.15**

- Goal: code from this cycle on can build a candidate for another running copy and promote it later.
- Dependencies: Stage 1.
- Expected changes: `scripts/task_queue.php` gains `prebuild-candidate` (builds a resumable candidate beside the live database, prints progress lines, prints the candidate path last, never promotes) and `prebuild-promote` (validates, renames, runs the after-rebuild steps of the rebuild task). Both take `--repository-root` and `--database-path`. `ReadModelCandidateBuilder` names these candidates with a `.prebuild-` prefix; `removeOrphans()` leaves them alone.
- Verification approach: tests: build then promote matches a normal rebuild; a killed build resumes; `removeOrphans()` keeps a prebuild candidate; promote refuses a candidate behind HEAD.
- Estimate details: driver: reusing the after-rebuild steps; uncertainty: the tour refresh's instance-path check.
- Risks or open questions:
  - Impact: the after-rebuild steps run twice or not at all.
  - Early warning / validation: a test counts the offline snapshot task.
  - Mitigation: one shared after-rebuild function for both callers.
- Canonical components/API contracts touched: `ReadModelCandidateBuilder` (extended), `ReadModelCandidatePromoter` (reused), the after-rebuild closure in `scripts/task_queue.php` (moved into one function).

## Stage 3 — Deploy starts a prebuild

**Estimate: 0.15**

- Goal: Deploy now on a schema change returns "Preparing update" and starts the build; no code moves.
- Dependencies: Stage 2.
- Expected changes: `AppUpdate` reads the incoming commit's schema version with `git show` and compares it. On a difference with the flag on, it exports the commit to `state/prebuild/<commit>/`, writes `state/prebuild.txt` (target, old commit, action, actor, task, steps done), enqueues a `rebuild_read_model` task keyed `prebuild`, starts a worker, and returns the outcome `preparing`. While the record exists, deploy and rollback return `preparing` again. New site flag `FORUM_DEPLOY_PREBUILD_ENABLED`, on by default. Off, an unreadable version or a failed export: today's path.
- Verification approach: `AppUpdateTest`: same schema deploys as today; a bump prepares and leaves HEAD; flag off and a failed export take today's path; a second deploy is refused.
- Estimate details: driver: four outcomes through one lock; uncertainty: the export's time on a slow disk.
- Risks or open questions:
  - Impact: the deploy lock held for the export.
  - Early warning / validation: time the export in Stage 1.
  - Mitigation: release the lock before the export when it runs long.
- Canonical components/API contracts touched: `AppUpdate::runDeploy()`, `record()` (extended); `SqliteTaskQueueStore::enqueue()`, `AutomaticReadModelRebuild` (reused); `FeatureFlagRegistry` (one entry).

## Stage 4 — The worker builds the candidate

**Estimate: 0.15**

- Goal: the task runs the incoming code's build with cycle 1's heartbeat, retries and failure reasons.
- Dependencies: Stage 3.
- Expected changes: `TaskQueueWorker` sends a `prebuild` rebuild task to a new `PrebuildTaskHandler`. It runs `prebuild-candidate` from the exported copy as a child process and relays each line through `recordTaskProgress()`. A dead child or nonzero exit fails the attempt with its last lines; the existing retries apply.
- Verification approach: tests with a fake build command: lines become progress, a crash fails with the reason, a retry resumes. A dead claim is recovered as for any rebuild.
- Estimate details: driver: child process and timeouts; uncertainty: FastCGI and detached children on DreamHost.
- Risks or open questions:
  - Impact: a stuck child holds the task forever.
  - Early warning / validation: a test with a child that stops printing.
  - Mitigation: the 120 s heartbeat from cycle 1 kills and retries it.
- Canonical components/API contracts touched: `TaskQueueWorker::runClaimed()` (extended), `ReadModelRebuildTaskHandler` (pattern reused), `DetachedTaskQueueLauncher` (reused).

## Stage 5 — The switch, and recovery from a crash in it

**Estimate: 0.2**

- Goal: when the candidate is ready, the site moves code and data together, and a crash anywhere in that leaves a site that finishes on its own.
- Dependencies: Stage 4.
- Expected changes: under the write lock, `PrebuildTaskHandler` writes the switch marker and checks the candidate against content HEAD. When HEAD moved, it builds again (twice, then once while holding the lock). It moves the code to the target commit (fast-forward for a deploy, reset for a rollback), then runs `prebuild-promote` with the new code. It records the attempt and history, clears the marker, and removes the export and record. `Application::ensureReadModel()` answers the busy page while a marker stands. A request from code at the target that finds a record with "code moved" runs the promotion itself.
- Verification approach: tests: a post written during the build is present after the switch; a crash after each step ends on the new code with current data; no request during the marker queues a rebuild.
- Estimate details: driver: the ordered steps and their recovery; uncertainty: a marker left by a crash before the code moved.
- Risks or open questions:
  - Impact: a stale marker shows the busy page for good.
  - Early warning / validation: a crash test at each step.
  - Mitigation: the marker names its step and time; one older than 120 s with code not moved is cleared and the prebuild is failed.
- Canonical components/API contracts touched: `ExecutionLock`, `AppUpdate` moves (reused), `Application::ensureReadModel()` (extended), `ReadModelRebuildTaskHandler` build-again logic (reused).

## Stage 6 — Deploy page, header prompt and CLI

**Estimate: 0.1**

- Goal: the operator sees Preparing and progress, and can always ship by today's path.
- Dependencies: Stage 5.
- Expected changes: `DeployController` state gains the prebuild (target, started, progress from the task). `templates/pages/deploy.php` shows "Preparing update: rebuilding site data" in the Site data row, and on failure the reason with "Deploy without preparing" (`now` with `prepare=0`). `deploy_prompt.js` shows Preparing instead of Deploy now. `./v3 deploy --status` prints it; `./v3 deploy --no-prepare` matches the button.
- Verification approach: `DeployPageTest` for both states; the page script at iPhone SE width.
- Estimate details: driver: copy and states; uncertainty: low.
- Risks or open questions:
  - Impact: the page can't open during the switch.
  - Early warning / validation: open it with the marker set.
  - Mitigation: the marker lasts seconds; the page retries.
- Canonical components/API contracts touched: `DeployController::rebuildState()` (extended), `deploy.php`, `deploy_control.js`, `deploy_prompt.js`, `scripts/deploy.php`.

## Stage 7 — Rollback across a bump, and documents

**Estimate: 0.1**

- Goal: rollback uses prebuild; a target older than this cycle falls back; concepts and runbook match.
- Dependencies: Stage 5.
- Expected changes: `runRollback()` takes the Stage 3 path. A target with no `prebuild-candidate` command takes today's path. Update the application update, read-model rebuild and busy page entries, `docs/runbooks/production_deploy.md`, `docs/reference/v3_cli.md`, and the checklist's section 4 boxes.
- Verification approach: `AppUpdateTest`: rollback across a bump prepares; rollback to an older target falls back. Link check and `git diff --check`.
- Estimate details: driver: documents; uncertainty: low.
- Risks or open questions:
  - Impact: none beyond Stage 5.
  - Early warning / validation: the tests above.
  - Mitigation: none needed.
- Canonical components/API contracts touched: `AppUpdate::runRollback()`, `rollbackRefusal()` (extended); concept entries.

## Stage 8 — End-to-end replay (Ilya's deploy, locally)

**Estimate: 0.15**

- Goal: acceptance evidence for the Step 2 user and recovery conditions.
- Dependencies: Stages 1–7.
- Expected changes: none to code unless the replay finds a defect.
- Verification approach: a local "origin" with a schema-bumping commit, the local server and the task worker. Deploy now; a loop requests pages and posts a reply during the build; record status codes and times. Kill the worker mid-build and mid-switch. Repeat with the flag off, and with a rollback across the bump. Screenshot the Deploy page at iPhone SE width. Then the smoke set plus the touched tests; not the full suite.
- Estimate details: driver: setting up the replay; uncertainty: the worker's behavior outside the test harness.
- Risks or open questions:
  - Impact: a defect found late.
  - Early warning / validation: Stage 1 already uses the same copy.
  - Mitigation: fix in scope, rerun; record anything left as pending.
- Canonical components/API contracts touched: none new.

## Study checkpoint

2026-12-09 — Step 3 handoff, scope v1 (Option A as cycle 4a), R1/P2. Projected total **1.0** (from 0.9): promotion must run in the new code, and a crash mid-switch needs its own recovery. Stage work: 0.1, 0.15, 0.15, 0.15, 0.2, 0.1, 0.1, 0.15, non-additive. Single exposed Claude rater.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
