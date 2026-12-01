# Railspike debug log: operator_cockpit

## 2026-11-30 UTC · Step 1 handoff
*— Claude · 2026-11-30 UTC · Model: Claude Opus 5.5*

### Necessary/useful instructions
- `step1_solution_assessment.md`, Structure: Original Query plus Understood Intent. Essential here, because the direction came from a long design conversation and five mockup revisions; the intent section is the only place those decisions are recorded. Retain.
- `step1_solution_assessment.md`, Recommendation: "If the recommended estimate is above 1.0, discuss a split and suggest an epic checklist." Directly shaped the plan: the mockup is about eight cycles, so every option was scoped to a first slice. Retain.
- `concepts.md`, Planning: Concepts touched with proposed entries. Useful; surfaced that the status check and status history are new concepts, while nine existing concepts are read unchanged. Retain.
- `RAILSPIKE.md`, Experimental Effort Estimation, Visible estimates. Useful; the per-option estimate lines made the A/B/C cost gap visible. Retain.

### Redundant/unnecessary instructions
- `RAILSPIKE.md`, Debug Mode, Project default: four bullets on marker semantics (contents, directories, ancestor search). Only file presence mattered; the rest was overhead for this step. Suggest consolidating to one sentence plus a link to the full rules.

### Inapplicable instructions
- `step1_solution_assessment.md`, Next: the /new or /clear reminder applies, because discussion preceded this Step 1. Not redundant, noted for completeness.
- Step 3/4 commit cadence rules: not used at Step 1.

### Uncertain assessments
- `RAILSPIKE.md`, Agent attribution: "Include the model name when verified." The model name comes from the session's system context; it is treated as verified, but the instruction does not say whether system-provided identity counts as verified metadata. Suggest clarifying.
- The design was developed outside Railspike (mockups on a design canvas). Railspike has no guidance for linking an external design artifact from Step 1; a link in Understood Intent was used. Suggest a short rule on design references.

## 2026-11-30 UTC · Step 2 handoff
*— Claude · 2026-11-30 UTC · Model: Claude Opus 5.5*

### Necessary/useful instructions
- `implementation_standards.md`, Before dependent work: "Inspect existing implementations … A mockup … does not substitute for this inspection." Essential: the inspection found `OperatorStatusCollector` (reused), showed that Backup has no real source, and that test history exists only where tests run. The mockup had guessed all three. Retain.
- `step2_feature_description.md`, Known user or environment. Useful: forced the iPhone header case and a text fallback into the plan. Retain.
- `step2_feature_description.md`, Risks with earliest validation. Useful; surfaced the cached-page problem for the header, which raised the estimate. Retain.

### Redundant/unnecessary instructions
- No supported findings.

### Inapplicable instructions
- Documentation-only scope fields: this is an application change.

### Uncertain assessments
- `step2_feature_description.md`, Guardrails: "Avoid … database schema." The module source table names stores and files, not schemas; judged acceptable because Step 2 must record reuse decisions with source paths. The boundary between a source path and an implementation detail could be stated more clearly.
- Maintainer answers recorded only in memory, outside the repo, were applied at the Step 1 approval commit. Railspike has no rule for answers given in another channel; they were copied into Step 1 as approval context.

## 2026-11-30 UTC · Step 3 handoff
*— Claude · 2026-11-30 UTC · Model: Claude Opus 5.5*

### Necessary/useful instructions
- `step3_development_plan_do.md`: "split stories into vertical slices, not layers." Useful: Stage 1 delivers a readable `/tools/status.txt` instead of a bare contract, and later stages each light real modules. Retain.
- `step3_development_plan_do.md`, known user or environment replay stage. Useful: produced Stage 7's iPhone SE check. Retain.
- `step3_development_plan_do.md`, `**High risk:**` prefix. Useful for flagging the check-runner risk that could break Tools for everyone. Retain.

### Redundant/unnecessary instructions
- `step3_development_plan_before.md`, Effort estimation and the Do file's estimation paragraph repeat the RAILSPIKE.md estimate rules nearly word for word. Suggest one link instead of the restatement.

### Inapplicable instructions
- Documentation-only Completion Contract fields.

### Uncertain assessments
- Stage size "about <=50 lines of change": Stages 2 and 6 may run over in markup and CSS. They were kept whole because splitting them would leave a stage with no visible outcome. Raised in the handoff as split candidates.

## 2026-12-01 UTC · Step 4 handoff
*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*

### Necessary/useful instructions
- `step4_implementation_do.md`, Stage Boundary Protocol (verify, summary, commit, log). Useful: kept each stage's evidence next to its commit; the summary records a real defect found in Stage 4 (a static closure) and its fix.
- `implementation_standards.md`: "Complete the recorded outcome through its ordinary entry." Essential: the unit tests passed while `/tools/status.txt` on a fresh install showed three failed checks; only the end-to-end request found it. Retain.
- `AGENTS.md` (host), "Pages must look final on first paint." Shaped Stage 6: the header status is filled synchronously from cache instead of appearing after a fetch.
- `step3_development_plan_do.md` known-environment replay stage. Kept the iPhone SE check visible as pending instead of letting a desktop browser pass stand in for it.

### Redundant/unnecessary instructions
- `step4_implementation_do.md` and `step4_implementation_after.md` each restate the extended-estimate rules from `RAILSPIKE.md` and `effort-estimation.md`. Suggest one link.

### Inapplicable instructions
- Documentation-only verification rules.
- Split-repository branch rules.

### Uncertain assessments
- Stage 7 depends on the maintainer's deploy and phone. Railspike has no state between "stage complete" and "stage blocked" for a stage whose local part is done and whose external acceptance waits on someone else; it was recorded as committed with acceptance pending.
- The Effort ledger table's "Projected total" cell was stale (0.75) after Step 2 changed it to 0.80; no instruction says to update that cell at each checkpoint. Corrected in this handoff commit.
