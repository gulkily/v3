> **Feature plan:** [Step 1](./operator_cockpit_step1_solution_assessment.md) · [Step 2](./operator_cockpit_step2_feature_description.md) · [Step 3](./operator_cockpit_step3_development_plan.md) · [Step 4](./operator_cockpit_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/operator_cockpit`; host ledger [operator_cockpit.md](../effort_ledger/operator_cockpit.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.75

## Original Query

I have recently been impressed by interfaces in the cockpit of the F-15 fighter jet. Can you please tell me what you think this would mean for our website interface, as preparation for designing a new tools page for the site operator.

## Understood Intent

The operator wants a Tools page that answers "does anything need me?" at a glance, the way a cockpit does. The direction was settled in conversation and in mockup D ([design canvas](https://claude.ai/artifact/BowpWbBvXETEmxNSc7viMi)):

- Desktop first. IE6 and phone layouts are out of the first version, but nothing may break them: the page still loads without JavaScript, and the header indicator still works on the iPhone.
- An **annunciator**: ten status modules in two fixed rows, Site (Deploy, Rebuild, Tests, Worker, Backup) and Community (Keys, Reports, Staged, Fastmod, Traffic). Each module has an icon and a one-line description. Unlit modules stay quiet.
- Three levels, each shown as a small tinted pill with its word: **warning** (failing), **caution** (degrading), **to do** (waiting for the operator). A header status shows the most serious level and can be marked seen.
- The command or query behind every value, as on System status.
- Telemetry charts, System facts, a flight log, guarded switches and a command palette.
- Three bolder features: a **flight recorder** to replay any past moment, a **checklist** from `docs/runbooks/` behind each module, and a **copilot** that diagnoses ahead of the operator and hands the problem to an agent with a claim.
- No "master" wording anywhere.

## Problem

The operator can only learn the site's state by opening System status, Deploy, User Access and other tools one by one, so problems are found late or by accident.

Concepts touched: [tools launcher](../../concepts/tools_launcher.md) (changed: an operator section above it), [application update](../../concepts/application_update.md), [read-model rebuild](../../concepts/read_model_rebuild.md), [internal task queue](../../concepts/internal_task_queue.md), [staged submission](../../concepts/staged_submission.md), [usage reports](../../concepts/usage_reports.md), [fastmod scoring](../../concepts/fastmod_scoring.md), [visitor statistics](../../concepts/visitor_statistics.md), [high-traffic mode](../../concepts/high_traffic_mode.md) (all read, unchanged); [work claim](../../concepts/work_claim.md) (reused later by the copilot). Proposed: **status check** (one named check with a level, a short text and its source command) and **status history** (Options B and C). Feedback: [PF-20261104-F54](../../feedback/items/PF-20261104-F54.txt) (shared Tools navigation, done) is related; no open item matches.

## The whole idea is an epic

Mockup D holds about eight cycles of work, far above 1.0. Every option below covers only the **first slice**: the status checks, the annunciator and the header status. The rest follows as separate cycles in an epic checklist:

1. Telemetry charts.
2. System facts, flight log and command palette.
3. Guarded switches (Rollback, Make root and Full import already exist elsewhere).
4. Flight recorder.
5. Runbook checklists.
6. Copilot diagnosis and agent handoff.

## Option A — Live checks only

**Estimate: 0.60**
Main driver: about ten small checks over existing sources, and a new section on `/tools/`. Uncertainty: low.

A small registry of status checks runs when an operator opens `/tools/`. Each check reads a source that already exists: the deploy update check, the read-model stale marker, `internal_tasks`, pending keys in `profiles`, usage report uploads, the newest backup, staged posts, `fast_score_work`, visitor statistics and the smoke test log. The page renders the annunciator on the server, so it works without JavaScript. Nothing new is stored.

- Pro: smallest change; no new files or records.
- Con: the flight recorder has nothing to replay until a later cycle adds storage, and that cycle has to touch every check again.

## Option B — Live checks plus a status history file

**Estimate: 0.75**
Main driver: Option A, plus one append-only file. Uncertainty: low to medium.

Option A, plus each change of a module's level appends one `Key: value` block to `state/logs/status_history.txt`, in the format `deploy_history.txt` already uses. A block holds the time, the module, the old and new level, and the text. The file stays on the server, out of the public export.

- Pro: the recorder gets real history from the first deploy, so cycle 4 only builds the scrubber.
- Pro: one plain file the operator can read over SSH.
- Con: levels change only when something looks, so the history has gaps between page views. A task worker check can close them later.

## Option C — Status as records in the content repository

**Estimate: 1.30**
Main driver: a new record type, its parser, a writer in the task worker and a rule to keep it out of exports. Uncertainty: high.

Each level change becomes a signed record under `records/status/`, so replay is `git log` over that folder, as mockup D shows.

- Pro: the most v3-like; history is versioned with everything else.
- Con: it fills the content history with machine noise and needs a new rule to keep it out of the public export.
- Con: far more than the first slice needs.

## Recommendation

Option B, as the first cycle of an epic named `operator_cockpit`. It delivers the annunciator and header status now and starts the history the recorder needs, for little more than Option A. The mockup's `records/status/` command becomes `state/logs/status_history.txt`; Option C can follow later if versioned history proves its worth.

Vertical slice: on prod, the operator opens Tools on the desktop. The Site row shows Tests at warning, Backup at caution and Deploy at to do, each with its command. The header shows "1 WARNING" on every page, including on the iPhone. Clicking it marks it seen. `status_history.txt` gains one block per change.

I suggest an epic checklist at `docs/plans/operator_cockpit_checklist.md`, created only if you ask for it. Created 2026-12-01: [operator_cockpit_checklist.md](../operator_cockpit_checklist.md).

## Open questions for the maintainer

- Should only root-approved operators see the annunciator, with everyone else seeing today's launcher? This plan assumes yes.
- Several mockup sources were guesses: the backup folder, the staged-post count, the smoke test log and the deploy commit count. Step 2 confirms each real source. A module with no reliable source stays unlit and says "no source yet".
- Should "seen" last until the level changes, as in the mockup, or expire after a set time?

*— Claude · 2026-11-30 UTC · Model: Claude Opus 5.5*

## Study snapshot and approval state

| Field | Value |
| --- | --- |
| Checkpoint | Step 1 handoff |
| Projected total (recommended scope, Option B, first slice only) | 0.75 |
| Alternatives (not summed) | A 0.60, B 0.75, C 1.30 |
| Whole epic (not a cycle score) | about 8 cycles; split recommended |
| Reference / protocol | R1 / P2 |
| Rater | Claude, single exposed rater |
| Exposure | Estimated after building the mockups and reading `ToolsPageSupport.php`, `codebase_state.php`, `operations.php` and several concept entries, so not strictly prospective |
| Baseline | `2ca5bd28` |
| Approval | **Approved Step 1** by the maintainer, 2026-11-30 (Option B), with the answers below |

## Maintainer answers to the open questions

- Everyone sees the annunciator for now, not only operators. System status already shows much of it, and nothing on it is too sensitive.
- Marking a level as seen leaves a small dot instead of hiding it. The dot expands into the reason it is there.
- A check with no confirmed source shows unlit, labelled "no source yet".
