# deploy_prebuild — Railspike debug log

## 2026-12-09T04:55Z — Step 1 (solution assessment)

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: AGENTS.md "Read-model schema changes are loud" (Storage changes line).
Observation: Forced an explicit check that the prebuild needs no new task-queue columns; the answer depends on reusing the `rebuild_read_model` task, which the Step 1 line now states as a condition.
Suggestion: Retain.

Source: step1_solution_assessment.md, "Recommendation ... If the recommended estimate is above 1.0, discuss a split".
Observation: Option B (the checklist as written) rated 1.4; the rule produced a concrete 4a/4b split instead of an oversized cycle.
Suggestion: Retain.

Source: shared implementation standards, "Inspect existing implementations before creating ... behavior".
Observation: Reading the code found two hazards the checklist missed: readers take no lock during the switch, and old code's orphan cleanup can delete a new-code candidate.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step1_solution_assessment.md, the "/new or /clear" reminder.
Observation: No discussion preceded this Step 1 in the chat.
Suggestion: None.

### Uncertain assessments

Source: RAILSPIKE.md "Recommend ... combine compatible options"; epic checklist ownership.
Observation: The handoff prompt says this cycle owns the catch-up, but the split recommendation moves it to a new cycle. It is surfaced as an epic change for the maintainer rather than decided.
Suggestion: Ask epic checklists to say whether an item's ownership may move on a split, or needs the maintainer.

## 2026-12-09T05:10Z — Step 2 (feature description)

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: step2_feature_description.md, "Known user or environment".
Observation: Made explicit that the deploy carrying this code still takes today's path, so the first production prebuild is the schema bump after it.
Suggestion: Retain.

Source: shared implementation standards, "required failure/retry recovery".
Observation: Produced the "Deploy without preparing" recovery and the mid-switch crash case, which Step 1 left implicit.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step2_feature_description.md, documentation-only scope fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: RAILSPIKE.md, Approval commit gate, "Exclude ... unrelated work".
Observation: The maintainer's request to expand the epic checklist came with Approved Step 1; it was committed separately right after the approval commit rather than inside it. The gate doesn't say which is preferred.
Suggestion: Say whether epic checklist edits requested at approval belong in the approval commit.

## 2026-12-09T05:25Z — Step 3 (development plan)

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: step3_development_plan_do.md, "Resolve each material risk before dependent work begins".
Observation: Planning the switch surfaced that the old code's promoter would refuse a new-schema candidate; the plan moves promotion into the new code and puts a runtime spike first (following the wait_page_design log's suggestion that spikes run the request).
Suggestion: Retain.

Source: step3_development_plan_do.md, "Prefix usability, data, or rollback risks High risk".
Observation: Three risks qualified; the label kept them ahead of the operational ones.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step3_development_plan_do.md, documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: step3_development_plan_do.md, "Stages should be about <=1 hour or <=50 lines of change".
Observation: Stage 5 (switch plus crash recovery) is likely over 50 lines; splitting it would separate the sequence from its recovery, which must be tested together. Kept whole and raised in the handoff.
Suggestion: Allow a stage to exceed the size guide when splitting would separate behavior from its recovery, with the reason recorded.

## 2026-12-09T05:55Z — Step 4 (implementation)

*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

Source: step3_development_plan_do.md, "include a stage that replays each reported failure as acceptance evidence", and the shared standards' "a pass elsewhere does not establish recovery".
Observation: The Stage 8 replay found a defect no unit test could: OPcache runs old and new files side by side for a few seconds after the switch, which queued the very rebuild prebuild exists to avoid. 639 focused tests had passed before it.
Suggestion: Retain; consider naming "run it under the real server process" for any change that swaps code while requests run.

Source: step4_implementation_do.md, Stage Boundary Protocol (one verified commit per stage).
Observation: Eight stage commits made the Stage 8 fix a small, reviewable change on top of a known-good Stage 7.
Suggestion: Retain.

Source: wait_page_design debug log suggestion carried into Step 3 ("spikes run the request").
Observation: Stage 1's runtime spike confirmed three risks (old promoter refuses, the switch window, orphan cleanup) before any code; none needed replanning.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step4_implementation_after.md, documentation-only checks.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: step4_implementation_do.md, "Commit the stage artifact plus the Step 4 summary update for that stage in the same commit before beginning the next stage".
Observation: The Stage 8 replay needed the fix in an "origin" before it was committed; it was replayed from a throwaway clone of the working tree and committed once verified. The workflow is silent on replaying uncommitted work.
Suggestion: Say that a replay may run from a throwaway commit outside the branch, with the branch commit after verification.

Source: step3 "Stages should be about <=1 hour or <=50 lines".
Observation: Stages 3 and 5 each ran about 200 lines with tests; splitting would have separated a behavior from its recovery tests.
Suggestion: As in the Step 3 entry: allow the size guide to bend when a split would separate behavior from its recovery, with the reason recorded.
