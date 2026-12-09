> **Feature plan:** [Step 1](./deploy_prebuild_step1_solution_assessment.md) · [Step 2](./deploy_prebuild_step2_feature_description.md) · [Step 3](./deploy_prebuild_step3_development_plan.md) · [Step 4](./deploy_prebuild_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/deploy_prebuild`; host ledger [deploy_prebuild.md](../effort_ledger/deploy_prebuild.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.9**

Approved Step 1 (Ilya, 2026-12-09): the recommendation as written. This cycle is 4a (Option A); the commit-range catch-up becomes cycle 4b, `deploy_prebuild_catchup`, in the checklist. No squeezing of Option B.

Epic: cycle 4 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Predecessors: [rebuild_liveness](../rebuild_liveness/rebuild_liveness_step4_implementation_summary.md) (#573), [rebuild_resume](../rebuild_resume/rebuild_resume_step4_implementation_summary.md) with its [fixes](../rebuild_resume_fixes/rebuild_resume_fixes_one_shot.md) (#576), [wait_page_design](../wait_page_design/wait_page_design_step4_implementation_summary.md) (#577) and the one-shot rebuild_wait_page (#593). Base: `main` at `387c7e456`.

# Step 1: Solution Assessment — Deploy prebuild

Storage changes: none in any option. No read-model table, column or index is added, changed or removed, and the task-queue database is unchanged. The prebuild reuses the existing `rebuild_read_model` task row and its progress lines; the switch marker and the separate checkout are plain files under `state/`. If Step 3 finds an option needs more (a new task type with its own columns, say), it stops and asks.

## Original Query

Next: cycle 4, deploy_prebuild (section "## 4. `deploy_prebuild`" in the checklist). It owns the HEAD-moved catch-up moved out of rebuild_resume (Option C there), and must keep the current switch-then-rebuild path, with the new wait page, as a flag-gated fallback. Mode: staged Railspike cycle. Nothing is approved for it yet: write Step 1 (solution assessment) only, then stop for "Approved Step 1". Include its "Storage changes:" line (read AGENTS.md "Read-model schema changes are loud").

## Understood Intent

A deploy that changes the read-model schema returns at once and the site stays up on the old code. The new code builds its read model in the background and goes live on its own when it is ready (Ilya's decision of 2026-12-06).

## Problem Statement

A schema-bump deploy moves the code first, so every page shows the wait page until a full rebuild finishes.

## What the code does now (`387c7e456`)

- `AppUpdate::runDeploy()` fast-forwards, then `record()` runs the new code's `check-read-model`, which queues `rebuild_read_model`. Rollback and Return to main take the same path.
- **Content and code are separate checkouts.** Posts live in `FORUM_REPOSITORY_ROOT` (default `state/local_repository`), not in the app checkout. New code in a second app checkout can read the same content and write a candidate beside the live database.
- During today's dark rebuild, web writes fail, so HEAD rarely moves. **With prebuild the site stays up, so writes land during every build.** The catch-up turns from rare to routine.
- When HEAD moved, `ReadModelRebuildTaskHandler` builds again twice, then once under the write lock. No code applies a commit range; the incremental updater only has one call per write kind (posts, labels, reactions, approvals and about eight more).
- Readers take no lock. Between the fast-forward and the swap, new code meets an old-schema file (or old code a new one), and either would queue a rebuild of the wrong kind.
- Old code's `removeOrphans()` deletes any unlocked candidate for another schema, so it could delete a prebuild left by a dead worker.

This is from reading the code.

## Concepts touched

- [Application update](../../concepts/application_update.md): deploy, rollback and Return to main gain a prebuild step; every option.
- [Read-model rebuild](../../concepts/read_model_rebuild.md): a candidate built by other code, and the switch; every option. The catch-up: B and C.
- [Internal task queue](../../concepts/internal_task_queue.md): the prebuild runs as a task with cycle 1's liveness; every option.
- [Feature flags](../../concepts/feature_flags.md): a flag picks prebuild or today's path; every option.
- [Busy page](../../concepts/busy_page.md): shown for the second of the switch; every option.

## Shared by every option

- **Detect:** Deploy compares the schema identity of HEAD and the incoming commit before moving code.
- **Build:** the incoming commit is checked out into `state/` as a second app checkout. A task of the old code runs the new code's "build a candidate" command there and relays its lines as progress and heartbeat. Cycles 1–2 give liveness and resume.
- **Wait:** the Deploy page and header prompt show "Preparing update: rebuilding site data" with progress. The site keeps serving the old code.
- **Switch:** under the write lock and a switch marker, catch the candidate up, fast-forward, swap the file, clear the marker. Requests during the marker get the busy page.
- **Rollback** across a schema change uses the same path. A target older than this cycle lacks the build command, so it takes the fallback.
- **Fallback:** a flag (on by default) chooses prebuild. Off, or when the checkout or the build command fails, Deploy does today's switch-then-rebuild with the saved wait page.

## Option A — Prebuild; the catch-up builds again

**Estimate: 0.9**
Driver: the switch and the second checkout. Uncertainty: how often writes land during a production build.

When HEAD moved, build a fresh candidate at the new HEAD, as the handler does today. After two misses, build once more under the write lock. Reads stay up then, but writes wait for a whole build.

- Pro: no new catch-up code; the smallest change.
- Con: a busy site builds two or three times and can block writes for minutes.
- Con: leaves the catch-up the checklist assigns to this cycle undone.

## Option B — Prebuild with a commit-range catch-up (checklist as written)

**Estimate: 1.4**
Driver: mapping each commit's files to updater calls for about twelve write kinds. Uncertainty: commits the web app didn't make (imports, removals, history purges).

At the switch, list the commits since the candidate's HEAD. Map each changed file to its incremental-updater call and apply them in order. Any unmapped file falls back to a fresh build under the lock. The queued rebuild's behind-HEAD path uses the same catch-up and drops its build under the lock.

- Pro: the switch takes seconds, however busy the site is.
- Pro: fixes the queued rebuild too.
- Con: above 1.0; a large new piece that must match each write path exactly.

## Option C — Prebuild with a write journal

**Estimate: 1.2**
Driver: a journal format both code versions read. Uncertainty: writes outside the web app.

While a prebuild runs, the old code appends one line per write (kind, record id, commit) to a plain file. At the switch, the new code replays the lines through its updater. A commit missing from the journal falls back to a fresh build.

- Pro: no file-to-call mapping.
- Con: CLI imports and direct pushes bypass the journal, so their fallback is the slow path.
- Con: both versions must agree on the journal; does not help the queued rebuild.

## Recommendation

Option B's outcome, split into two cycles, because B is above 1.0:

- **Cycle 4a, `deploy_prebuild`, this cycle:** Option A. Vertical slice: a local deploy of a schema-bumping commit returns at once, the board keeps answering, the Deploy page shows progress, and the new code goes live on its own. A post written mid-build appears after the switch. Rollback across the bump does the same. With the flag off, today's path runs.
- **Cycle 4b, `deploy_prebuild_catchup`:** B's commit-range catch-up replaces A's rebuild-again and the queued rebuild's build under the lock.

This changes the epic: the catch-up moves to a new checklist item. If you would rather keep one cycle, choose Option B at 1.4.

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-09 — Step 1 handoff, `v3/deploy_prebuild`, scope v1 (recommended: Option A as cycle 4a), R1/P2; R1 hashes not re-verified. Starting revision `387c7e456`. Single exposed Claude rater; no pristine intake: `AppUpdate`, the candidate builder and promoter, the rebuild task handler, `ensureReadModel()` and the incremental updater's API were read before rating, and the epic checklist was written earlier by Claude. Intake and projected total **0.9**; option estimates A 0.9, B 1.4, C 1.2, non-additive.
