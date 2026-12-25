> **Feature plan:** [Step 1](./toy_packs_step1_solution_assessment.md) · [Step 2](./toy_packs_step2_feature_description.md) · [Step 3](./toy_packs_step3_development_plan.md) · [Step 4](./toy_packs_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./toy_packs_debug_log.md))

Status: Step 4 in progress, started 2026-12-25

Effort study: `v3/toy_packs` (standing P2 enrollment) · [ledger](../effort_ledger/toy_packs.md)

Extended estimates: enabled

**Cycle estimate: 1.00**

Storage changes: none

# Step 4: Implementation Summary — toy packs and a Toys page

Planning commits: Step 1 `1096a06`, Step 2 `51c5b06`, Step 3 `f495817`. Branch: `feat/toy_packs`, with main `c87696d` merged in before Stage 1.

Entry projection, 2026-12-25 UTC: **1.00** reaffirmed for scope v1/A (R1 / P2, single exposed Claude rater). Original stage work: 0.10 / 0.15 / 0.15 / 0.15 / 0.15 / 0.20 / 0.10 / 0.10.

Baseline: the smoke set plus nav, icon, site pack, status, private config, worker and feature flag tests ran 593 tests on the merged base; all passed.

## Stage 1 - Spike: a sandboxed toy's files, offline

**Original estimate: 0.10**

**Retrospective stage work: 0.10**

- Changes: the [decision note](./toy_packs_step3_development_plan.md#stage-1-decision--how-a-toy-gets-its-files) in the plan. The spike page and its script stayed uncommitted, as planned.
- Verification:
  - Passed: the train set in Chromium 159, WebKit 26.6 and Firefox 155, three loading designs each, online and with the server shut down. Only `data:` addresses played offline.
  - Passed: a probe in the toy was refused `localStorage`, IndexedDB and the parent page in every engine, and never saw the session cookie. WebKit answers `document.cookie` with an empty string instead of an error.
  - Pending: Ilya's iPhone SE in the installed app, airplane mode on (Stage 8).
- Notes: the frame's own requests never reach the worker in any engine, so the plan's handoff path is required, not optional.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
