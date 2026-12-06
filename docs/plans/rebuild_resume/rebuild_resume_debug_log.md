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
