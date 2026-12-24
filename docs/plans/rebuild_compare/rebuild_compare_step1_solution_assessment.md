> **Feature plan:** [Step 1](./rebuild_compare_step1_solution_assessment.md) · [Step 2](./rebuild_compare_step2_feature_description.md) · [Step 3](./rebuild_compare_step3_development_plan.md) · [Step 4](./rebuild_compare_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./rebuild_compare_debug_log.md))

Status: Approved Step 1 (Option B), 2026-12-24 UTC ("Approve step one ... for now, option B works.")

Epic: [Code untangling checklist](../code_untangling_checklist.md), item 1.

Effort study: `railspike-effort` / `v3/rebuild_compare`; [host ledger](../effort_ledger/rebuild_compare.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Feedback: no matching item in `docs/feedback/items/`.

# Step 1: Solution Assessment — Rebuild and compare

## Original Query

"You know what would be great, Claude, if we could, at any point, be able to rebuild the database while keeping the current database and compare them. We don't have anything like that currently, do we?" Follow-up: "Because they should match perfectly, right?" and "Most of the timestamps should come either from signed data or the Git repo, right?"

## Understood Intent

Find out whether the live read model equals a fresh build from the records, without touching the live one. The same check then protects the refactors in the epic.

## Problem

Live writes and full rebuilds derive the same rows through separate code, and nothing checks on a running site that they agree.

## What exists now

- `ReadModelCandidateBuilder` builds a new database beside the live one. Rebuilds then swap it in without comparing the two.
- `tests/Support/ReadModelSnapshot.php` compares two databases and skips values that differ between any two builds. Only tests use it, and it loads every row into memory.
- At least 17 tests check that a live update equals a rebuild, each for one case.
- `ReadModelBuilder` and `IncrementalReadModelUpdater` share 18 method names. Nine bodies are identical. The approval rule differs only in wording today. Nothing keeps it that way.

## Rules for every option

- **Same moment.** Both sides must cover the same commit. The check copies the live database, then builds from the commit that copy records.
- **No catch-up on the fresh side.** `ReadModelCatchUp` uses the live-update code, so it would hide the mistakes this check looks for.
- **Dates count.** Post dates come from the records and Git, so they must match. The check skips only build times, random revisions, row numbers and the `commits` list, which live writes never fill.
- **Report only.** The check never repairs or replaces the live database.

## Concepts touched

[Read-model rebuild](../../concepts/read_model_rebuild.md) in every option. [Internal task queue](../../concepts/internal_task_queue.md) in Option B. [Status check](../../concepts/status_check.md) in Option C.

## Option A — A command

**Estimate: 0.25**

Storage changes: none

`./v3 rebuild compare` builds the fresh copy, prints the differences by table, and deletes the copy. It exits with an error when something differs.

- Pro: the smallest useful piece, and easy for agents and scripts to run.
- Con: only a site that takes live writes has anything to find. An imported clone starts from a rebuild, so its two sides already agree.
- Con: checking zenmemes.com therefore needs SSH.

Driver: pinning both sides to one commit. Uncertainty: memory and time on a large site.

## Option B — The command plus a button

**Estimate: 0.40**

Storage changes: none

Adds a "Compare with a rebuild" button for root operators to System status. It queues the same check as a background task and shows the last result: matches, or a list of differences with a copy button.

- Pro: the maintainer can check production from a phone.
- Pro: the build runs outside any page request.
- Con: a second entry to build and test, and a result file to keep.

Driver: the task handler and result page. Uncertainty: a shared host may stop a long build, so the task must resume or say where it stopped.

## Option C — Compare at every rebuild

**Estimate: 0.30**

Storage changes: none

Each rebuild compares its new copy with the database it is about to replace, and logs the differences.

- Pro: no extra build, and nobody has to remember to run it.
- Con: it can't run "at any point". Rebuilds are rare on purpose.
- Con: most rebuilds follow a schema change, when the two databases can't be compared.

Driver: hooking into every rebuild path. Uncertainty: how often it would produce a usable result.

## Recommendation

**Option B**, in two slices. The command comes first and is useful alone. The button follows.

Production is the only place with a real history of live writes, and the maintainer deploys from the browser. A command alone would leave the useful check behind SSH.

A nightly run with a cockpit warning is a separate item in the epic. It makes sense once a run comes back clean.

The first run may find something. An [earlier plan](../unified_reaction_records/unified_reaction_records_step4_implementation_summary.md) notes that live updates skip one kind of invalid reply label in `reaction_signatures`. Whether that is still true was not checked. Fixing what a run finds is separate work.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*

## Enhancement requests

- **Request (2026-12-24 UTC):** "it seems like it's a free good thing to compare on rebuild. So maybe in the future we may want to at least log it or something. And maybe even save the old version if that's easy. But for now, option B works."
  - Disposition: separate work, as the maintainer said. Recorded as item 8 of the [epic](../code_untangling_checklist.md). Not started or approved.

## Study checkpoint

2026-12-24 UTC — Intake and Step 1 handoff. Scope v1: Option B, with tests, CLI reference and concept updates. Starting revision `b963a67`; R1 / P2. Projected total **0.40**; options 0.25 / 0.40 / 0.30, not additive. Single Claude rater, exposed: the code was read before rating, so there is no blind intake. R1 hashes were not re-verified.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
