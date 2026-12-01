> **Feature plan:** [Step 1](./operator_cockpit_step1_solution_assessment.md) · [Step 2](./operator_cockpit_step2_feature_description.md) · [Step 3](./operator_cockpit_step3_development_plan.md) · [Step 4](./operator_cockpit_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/operator_cockpit`; host ledger [operator_cockpit.md](../effort_ledger/operator_cockpit.md). Standing P2 enrollment.

Extended estimates: enabled. Original stage-work values are copied from the approved Step 3 plan by the same rater; copying is not a new rating.

**Cycle estimate: 0.80** (Step 4 entry, Step 3 projection reaffirmed)

Planning gate: Step 1 `a159b346`, Step 2 `44176de3`, Step 3 `cdd4d619`, all on `feature/operator_cockpit`, verified before Stage 1.

Full test suite: not run (maintainer runs it). Each stage lists the smoke set plus the tests for what changed.

## Stage 1 - Check contract, two Site checks and the text address

**Original estimate: 0.15**

- Changes:
  - New flag `FORUM_OPERATOR_COCKPIT_ENABLED` (Operator cockpit, Experience group, off by default) in `FeatureFlagRegistry.php`.
  - New `src/ForumRewrite/Cockpit/`: `StatusResult` (module, area, level, value, reason, source, detail), the `StatusCheck` interface, `StatusBoard` (fixed order, per-check error catch and 250 ms limit, `top()`, `toText()`), `StatusBoardFactory` (the ten modules), `OperatorSnapshot` (one `OperatorStatusCollector::collect()` per run), `RebuildCheck`, `WorkerCheck` and `NoSourceCheck`.
  - Eight modules return "no source yet" until Stages 3 and 4. Backup says why: archives are built on download and nothing records the last backup.
  - `/tools/status.txt` in `Application.php`: a `top=` and `top_count=` line, then one `key=value` block per module; `no-store`; 404 while the flag is off. Added to the application routes list.
- Verification:
  - `./v3 test --smoke OperatorCockpitTest FeatureFlagEvaluatorTest`: 503 run, 503 passed.
  - `OperatorCockpitTest` covers the Rebuild and Worker level rules, a throwing check and a slow check failing alone, the text format, and the route following the flag with no absolute path in the output.
  - `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags` needed the new flag added to its expected list; it failed only because of this stage's change.
- Notes:
  - The Key Risk "a slow check breaks Tools" is resolved for errors; a slow check is measured and marked, not stopped, as planned.
  - Rebuild's source is `/api/read_model_status`, which already exposes the same fields.
- Estimate details: original scope as in Step 3; uncertainty low; no revision.

**Retrospective stage work: 0.15**

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*
