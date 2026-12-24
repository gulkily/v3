> **Feature plan:** [Step 1](./rebuild_compare_step1_solution_assessment.md) · [Step 2](./rebuild_compare_step2_feature_description.md) · [Step 3](./rebuild_compare_step3_development_plan.md) · [Step 4](./rebuild_compare_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./rebuild_compare_debug_log.md))

Status: Step 2 written 2026-12-24; awaiting approval

Epic: [Code untangling checklist](../code_untangling_checklist.md), item 1.

Effort study: `railspike-effort` / `v3/rebuild_compare`; [host ledger](../effort_ledger/rebuild_compare.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.40**

Storage changes: none

Approved direction: Step 1 Option B, a command plus a button (approval commit `32b3ad8`).

# Step 2: Feature Description — Rebuild and compare

## Problem

The live database is updated a post at a time, by different code from the full rebuild. Nobody can check on a running site that the two agree.

## User stories

- As the operator, I want to compare the live database with a fresh rebuild from my phone so that I know the site shows what the records say.
- As the operator, I want each difference listed so that I can hand it to an agent to fix.
- As an agent changing the shared rules, I want a command that fails on any difference so that I can prove a change moved nothing.
- As a visitor, I want the site to keep working while a check runs.

## Core requirements

- **The live database is only read.** A check never repairs, replaces or marks it. The fresh copy is deleted afterwards, also when the check fails.
- **Same moment on both sides.** Posts made during a check never show up as differences.
- **Real differences only.** Dates taken from records and Git must match. The check ignores only values that differ between any two builds, and the reference page lists them.
- **A clear answer.** The result is one of three: matches, differs, or couldn't finish. "Couldn't finish" never reads as "matches".
- **Useful differences.** The result counts differences by table and shows examples: which row, which field, and the value on each side.

## Delivery scope

Work type: application change.

- `./v3 rebuild compare` prints the result. It exits with success only when both sides match.
- System status gets a "Compare with a rebuild" button, progress while it runs, and the last result with its time and a Copy button. Only operators can start a check or see its result.
- One check runs at a time. Asking again while one runs shows that one.
- Documentation: the CLI reference and the read-model rebuild concept.

Not included: fixing any difference, scheduled checks (item 7), and comparing or keeping the old database at every rebuild (item 8).

## Completion boundary

- Normal entry, operator: open System status, press the button, come back later and read the result.
- Normal entry, agent: run the command.
- Recovery: a check that stops shows which step failed and can be started again. Leftover files from a stopped check are removed by the next one. A database that is stale, or from another schema, is reported as "can't compare yet" with the reason.
- Release condition: merged, deployed, and one check finished on zenmemes.com from the button. A result with differences still counts as finished; each difference becomes its own follow-up.

## Known user or environment

The maintainer runs zenmemes.com on shared hosting and works from an iPhone. The host may stop long processes, and cron may not be running. He presses the button, can close the page, and later sees a result or a plain reason with a way to retry. Evidence: his own run on production. A local run doesn't replace it.

## Risks

- **False differences.** Impact: nobody trusts the check. Check first: compare two fresh builds of the same content, which must match. Then try a database that has taken every kind of live write.
- **Two different moments.** Impact: a new post looks like a bug. Check first: post while a check runs. Mitigation: build from the exact commit the live copy records, in a separate copy of the content that keeps its Git history.
- **Too heavy for the host.** Impact: the check is stopped, or slows the site. Check first: measure memory, time and disk on a large set of posts. Mitigation: read rows in small batches, and reuse the resumable build.
- **Private data in results.** Impact: a difference shows something visitors shouldn't see. Mitigation: operators only, stored outside the public folder.

## Shared component inventory

- Side-by-side build (`ReadModelCandidateBuilder.php`): reused, without swapping the result in.
- Comparison (`tests/Support/ReadModelSnapshot.php`): moved into `src/` and changed to read in batches. The existing tests use the moved version, so there is one list of ignored values.
- Background work (`SqliteTaskQueueStore.php`, `TaskQueueWorker.php`, `DetachedTaskQueueLauncher.php`): extended with one task type. Its progress and stalled-worker handling are reused.
- System status page (`CodebaseStateController.php`, `codebase_state.php`): extended. Its Details block with Copy is reused.
- Operator check, as Deploy uses it (`DeployController.php`): reused.

No new component is needed beyond the comparison class moved from the tests.

## Concepts touched

[Read-model rebuild](../../concepts/read_model_rebuild.md) and [internal task queue](../../concepts/internal_task_queue.md): changed. No new concept.

## Simple user flow

1. Open Tools → System status.
2. Press "Compare with a rebuild".
3. See its progress, or leave the page.
4. Come back to "Matches", or to a list of differences.
5. Copy the differences and hand them to an agent.

## Success criteria

- Two fresh builds of the same content always match.
- A database that has taken each kind of live write matches a rebuild, or each difference is explained and logged as follow-up work.
- Changing one value in a copy of the database makes the check report that row and field.
- Posting during a check succeeds and adds no difference.
- The live database file is byte-for-byte unchanged by a check when nobody posts.
- A check stopped halfway never reports a match, and the next one starts cleanly.

## Study checkpoint

2026-12-24 UTC — Step 2 handoff. Scope v1 (Option B) unchanged. Projected total **0.40** reaffirmed. R1 / P2, single exposed Claude rater.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
