# Railspike debug log — pollyanna_messages

## 2026-12-30 UTC — Step 1

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `docs/workflow/step1_solution_assessment.md`, Structure ("Original Query first", "Understood Intent"): kept the request and the inferred goal apart, which mattered because the request's guess about Cookie/Client IDs was wrong. Retain.
- `AGENTS.md`, Read-model schema changes ("Storage changes: line near the top of every Step 1 option"): forced an explicit statement per option. Retain.
- `RAILSPIKE.md`, Visible estimates: one line per option was quick to write. Retain.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Experimental Effort Estimation: long relative to what a Step 1 needs (one snapshot line and a ledger row). Suggest a short "Step 1 checklist" at the top of that section. Consolidate.
- `step1_solution_assessment.md` asks for about 600 words while AGENTS.md adds Storage, Feedback and effort fields; the target cannot be met with all of them. Clarify which counts toward the length.

## 2026-12-30 UTC — Step 2

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step2_feature_description.md`, Shared component inventory: found two existing hold stores and the ported-post writer before any design, which removed a planned new store. Retain.
- `step2_feature_description.md`, Known user or environment: made the host `gpg` gap explicit instead of relying on the workspace test. Retain.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Approval commit gate ("host feature branch" at first approval) conflicts with this project's practice of plan commits on main; the step was committed on main. Clarify for hosts that keep plans on main.

## 2026-12-30 UTC — Step 3

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step3_development_plan_do.md`, "Canonical components/API contracts touched" per stage: reading `createSignedPost` for it showed the signed-bundle contract cannot carry a Pollyanna message, which changed Stage 3 to the ported-post pattern. Retain.
- `step3_development_plan_do.md`, known-environment replay stage: produced Stage 8. Retain.

### Redundant/unnecessary instructions

- `step3_development_plan_do.md`, "about <=1 hour or <=50 lines" per stage with a limit of about eight stages: this feature cannot meet both. Stages 3 and 4 are larger. Clarify which limit yields.
