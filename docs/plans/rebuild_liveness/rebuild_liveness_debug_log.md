Cycle: v3/rebuild_liveness
Debug mode: enabled (project marker)

## 2026-12-06 UTC — Step 1

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: AGENTS.md "Read-model schema changes are loud" (Storage changes line).
Observation: Prompted a separate check of the task-queue database, which the read-model rule doesn't cover; the one-launch-per-task key would otherwise have changed unannounced.
Suggestion: Retain; consider extending the rule's wording to other SQLite stores the app owns.

Source: step1_solution_assessment.md, Understood Intent.
Observation: Needed to scope this cycle to one part of a three-part request split across an epic.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: step1_solution_assessment.md "Next", /new reminder.
Observation: Applies (discussion preceded this Step 1); included once.
Suggestion: None.

### Uncertain assessments

Source: Effort estimation, pristine intake.
Observation: The epic checklist was written in the same session after reading the code, so no pristine intake was possible.
Suggestion: For epic-first cycles, say whether intake may be taken at the epic level.

## 2026-12-06 UTC — Step 2

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: step2_feature_description.md, Known user or environment.
Observation: Made the unconfirmed host state (cron, detached launch) an explicit pre-Step 3 check rather than an assumption.
Suggestion: Retain.

Source: Shared component inventory.
Observation: Found that the Deploy page already shows rebuild status and progress, so the plan extends it instead of adding a new panel.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: Documentation-only scope fields.
Observation: Application change; not used.
Suggestion: None.

### Uncertain assessments

No supported findings.

## 2026-12-06 UTC — Step 3

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: AGENTS.md "Read-model schema changes are loud", Storage changes line in Step 3.
Observation: Writing the line forced a second look at the launch table; the existing attempts cap and a reused launch row avoid the task-queue change Steps 1–2 expected.
Suggestion: Retain; the line pays off even when it ends up "none".

Source: step3_development_plan_do.md, known-environment replay stage.
Observation: Produced Stage 7's five scenarios and kept production evidence marked pending.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: Documentation-only fields.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: Stage sizing (<=1 hour or <=50 lines).
Observation: Stage 6 (Deploy page) is near the limit; left whole because its parts share one template and test.
Suggestion: Say whether a shared template counts toward splitting.

## 2026-12-06 UTC — Step 4

*— Claude · 2026-12-06 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

### Necessary/useful instructions

Source: implementation_standards.md, "Complete the recorded outcome through its ordinary entry".
Observation: Checking how the Deploy page is reached showed it sits behind `ensureReadModel()`, so the planned Retry button would have been unreachable; caught before building it, and the decision went to the maintainer mid-stage.
Suggestion: Retain; consider a Step 3 prompt to confirm each planned UI entry is reachable in the failure state it serves.

Source: step4_implementation_do.md, Stage Boundary Protocol.
Observation: One commit per stage kept the Stage 3 rework (26 failing tests on a first attempt) contained and reviewable.
Suggestion: Retain.

Source: AGENTS.md "Tests" (smoke set plus touched tests).
Observation: The smoke set caught the Stage 3 regression that touched-test runs alone missed.
Suggestion: Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Source: Documentation-only stage checks.
Observation: Application change.
Suggestion: None.

### Uncertain assessments

Source: Enhancement Requests / scope-change approval.
Observation: Two small deviations (hosted-only rule, `FORUM_TASK_QUEUE_AUTO_START`) were needed to keep existing local and test behavior; they were recorded for review rather than stopping for approval, while the Retry change did stop. Where the line sits between "needed to deliver the approved outcome" and "changed scope" is a judgment call.
Suggestion: Give an example of each in the Step 4 guidance.
