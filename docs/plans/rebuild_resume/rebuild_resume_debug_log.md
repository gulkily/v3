Cycle: v3/rebuild_resume
Debug mode: enabled (project marker)

## 2026-12-06 UTC — Step 1

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: AGENTS.md "Read-model schema changes are loud"; CONTRIBUTING.md "Justify new storage".
Observation: Read-back of the corpus from candidate tables (checklist item) would need `source_path` and `source_commit_sha`, which the `posts` table lacks. The rule pushed the plan toward re-deriving them or a scratch file instead of quietly adding columns.
Suggestion: Retain.

Source: step1_solution_assessment.md, Recommendation ("If the recommended estimate is above 1.0, discuss a split").
Observation: The checklist as written scored 1.1; the rule led to moving the commit-range catch-up to `deploy_prebuild`, which needs the same piece.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step1_solution_assessment.md "Next", /new reminder and Step 1 link.
Observation: This chat opened with the Step 1 request; no earlier discussion, so both were omitted.
Suggestion: None.

### Uncertain assessments

Source: Effort estimation, intake before detailed inspection.
Observation: The handoff prompt asked for reading AGENTS.md, RAILSPIKE.md and the checklist first; the code had to be read to find what the checklist assumes (for example, that no commit-range updater exists). Intake was therefore not pristine.
Suggestion: For later epic cycles, allow intake at the epic checklist's cycle section, with exposure disclosed.

## 2026-12-06 UTC — Step 2

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: step2_feature_description.md, Known user or environment ("Evidence from a different supported platform does not satisfy this condition").
Observation: Made the plan say that if DreamHost can start a worker, the page-request slice won't be exercised there and is replayed only locally.
Suggestion: Retain.

Source: RAILSPIKE.md approval commit gate.
Observation: The approved split also changed the epic checklist, which the gate's include list doesn't name; it went in a separate commit right after the approval commit.
Suggestion: Name epic checklist updates that record an approved step's decision as allowed in, or right after, the approval commit.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step2_feature_description.md, documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

No supported findings.

## 2026-12-06 UTC — Step 3

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: AGENTS.md "If implementation needs storage the approved plan didn't name … stop and ask".
Observation: Reading the builder showed later phases need far more in-memory state than the corpus; the rule steered the plan to a scratch file beside the candidate rather than columns, and to flag the change of approach for review.
Suggestion: Retain.

Source: step3_development_plan_do.md, eight-stage limit and stage size.
Observation: The plan lands at exactly eight stages; batching was split into two stages to stay near an hour each.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step3_development_plan_do.md, documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: Step 2 approved text versus Step 1 Option C ("read back from the candidate's tables, which bounds memory").
Observation: Step 2's wording ("re-derived or kept in a scratch file") allows the scratch file, but Step 1 promised bounded memory. Whether this needs renewed Step 1 approval is a judgment call; the plan raises it as a decision for review instead.
Suggestion: Say whether a Step 3 that narrows a Step 1 benefit, within Step 2's wording, needs an explicit note or a renewed approval.

## 2026-12-06 UTC — Step 4

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: implementation_standards.md, "Replay each reported failure in the relevant user/environment as acceptance evidence".
Observation: Drove the replay with real workers and `kill -9` on a copy of zenmemes.com, which found nothing the unit tests missed but did catch my own replay script's false "tables match" (it skipped `schema_version`).
Suggestion: Retain; consider saying a replay's comparison must first prove the new file is live.

Source: step4_implementation_do.md, stage boundary protocol.
Observation: Eight stage commits kept each change reviewable; the mid-cycle discovery about progress-line pruning was recorded as a dated stage revision before the dependent work.
Suggestion: Retain.

Source: AGENTS.md, "Read-model schema changes are loud".
Observation: Phase times first looked like they needed durable storage; the rule pushed toward summary progress lines instead of new metadata keys in the live file.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step4_implementation_do.md, documentation-only verification.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: Step 3 plan versus Stage 6 behavior.
Observation: The plan said slices replace `worker_unavailable` failures; it didn't call out that an existing smoke test encoded the old behavior. Updating it was in scope but is listed for review.
Suggestion: Ask plans to name tests whose expectations an approved behavior change reverses.
