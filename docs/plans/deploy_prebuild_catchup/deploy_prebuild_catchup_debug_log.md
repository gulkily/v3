# deploy_prebuild_catchup — Railspike debug log

## 2026-12-09T06:52Z — Step 1
*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

- `AGENTS.md` "Read-model schema changes are loud": the `Storage changes:` line made the plan state plainly that moving `repository_head` and adding `commits` rows reuse existing storage. Retain.
- `RAILSPIKE.md` Experimental Effort Estimation, split handling ("keep original scope/estimate when splitting"): the parent's 1.4 for 4a+4b is cited rather than re-derived. Retain.
- `step1_solution_assessment.md` "What the code does now" convention (inherited from the 4a Step 1, not the instruction file): reading the refresh paths found that five write kinds already rebuild on every live write, which shaped the shared fallback. Retain as project practice.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- `step1_solution_assessment.md` "Next": the /new reminder is omitted, since the chat held no discussion before this Step 1.
- `RAILSPIKE.md` Follow-up Cycles Before Merge: 4a is merged (#602), so this cycle is on a new branch, not a reuse.

### Uncertain assessments

- The Step 1 length goal (about 600 words) is tight once "what the code does now" and a shared-by-every-option section are included; this artifact runs over. Unclear whether that section should count toward the goal.

## 2026-12-09T07:29Z — Step 2
*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

- `implementation_standards.md` "Inspect existing implementations": reading `applyPostWrite` before writing risks showed it appends rows with the next sequence number. That became the first risk and a Step 3 spike. Retain.
- `step2_feature_description.md` "Known user or environment": forced the note that production proof needs two schema bumps after #602, since the catch-up must be in the incoming code. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- `step2_feature_description.md` documentation-only scope fields: application change.

### Uncertain assessments

- "Shared component inventory" overlaps heavily with Step 1's "What the code does now" when Step 1 already read the code; unclear whether Step 2 should reference rather than restate.

## 2026-12-09T07:36Z — Step 3
*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

- `step3_development_plan_do.md` "Resolve each material risk before dependent work begins": made Stage 1 a spike over every kind before any mapping code. Retain.
- `implementation_standards.md` "Inspect existing implementations": finding `tests/Support/ReadModelSnapshot.php` showed sequence numbers and `commits` are already left out of equivalence checks, which turned a feared risk into a known rule and a small extension. Retain.
- `AGENTS.md` "Storage changes:" line: forced the choice between a "catch-up in progress" metadata key and making each call safe to repeat; the plan chose the latter so storage stays unchanged. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- Documentation-only verification rules: application change.
- Known-user replay of a reported failure: no failure was reported; Stage 8's local replay stands in until production, which needs two schema bumps.

### Uncertain assessments

- The eight-stage limit is met exactly; whether a spike stage should count toward it is unclear.

## 2026-12-09T08:16Z — Step 4
*— Claude · 2026-12-09 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

### Necessary/useful instructions

- `step3_development_plan_do.md` "Resolve each material risk before dependent work" (Stage 1 spike): the spike caught that a behind candidate is deleted and that posts can't be inserted twice, before any catch-up code. Retain.
- `implementation_standards.md` "Complete the recorded outcome through its ordinary entry": the end-to-end test through the real switch with real write-service writes found the partial-read defect (a build seeing an identity but not its bootstrap post), which unit tests on a still repository could not. Retain; this is the strongest finding of the cycle.
- `RAILSPIKE.md` Step 4 commit cadence (one commit per stage with the summary): kept each defect, fix and test together and reviewable. Retain.
- `AGENTS.md` "If implementation needs storage the approved plan didn't name, stop and ask": shaped two choices (sidecar markers and a "caught up from" key were rejected; repeatability came from skipping and relinking instead). Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- Documentation-only verification: application change.
- Known-user replay of a reported failure: no failure was reported; production needs two schema bumps, recorded as pending.

### Uncertain assessments

- Extended estimates for a stage that a later stage's test retroactively enlarges (Stage 3's identity handling was finished in Stage 7): it is unclear whether the revision belongs to Stage 3 or Stage 7. It was recorded on Stage 7, where the work happened.
