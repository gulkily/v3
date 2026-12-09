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
