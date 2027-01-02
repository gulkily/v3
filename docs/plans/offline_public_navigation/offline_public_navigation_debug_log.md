# Offline public navigation debug log

## 2026-11-29 UTC · Step 1
*— Codex · 2026-11-29 UTC*

### Necessary/useful instructions

- Step 1, Review and revision. Comparing archive-derived Recent with a saved HTML copy exposed a choice between access without a prior visit and online rendering fidelity. Keep the comparison and approval gate.
- Shared implementation standards, Before dependent work. Early inspection exposed differences in feed eligibility between the online page and the saved archive. Keep the contract check.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

- The Step 4 commit cadence applies after planning approvals.

### Uncertain assessments

- The effort estimate includes a compatibility path for old archives. The implementation plan and browser replay will clarify that cost.

## 2027-01-02 UTC · Step 2
*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step2_feature_description.md`, Shared component inventory. Inspecting the Recent row showed it is still `recent_entry.php`, not a render definition. That decided how the cycle relates to device-first item 2c. Keep.
- `step2_feature_description.md`, Known user or environment. It forced a named iPhone replay; earlier offline cycles passed on desktop and failed there. Keep.
- AGENTS.md, Read-model schema changes. The Storage changes line separated the archive format from the read model. Keep.

### Redundant/unnecessary instructions

- `RAILSPIKE.md`, Approval commit gate ("Keep drafts … uncommitted until approval"). This project commits each step to main as awaiting approval, on the maintainer's instruction. Suggest the host workflow doc state that exception in one place.

### Inapplicable instructions

- Step 2 "establish the host branch/folder now": the folder exists; no branch is needed for plan docs on main.

### Uncertain assessments

- The 0.95 estimate assumes the archive can carry server-built row pieces without a size problem. Step 3 checks the archive size.

## 2027-01-02 UTC · Step 3
*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- `step3_development_plan_do.md`, "include a stage that replays each reported failure". It produced Stage 7 and the `blocked` release condition. Keep.
- `step3_development_plan_do.md`, Canonical components bullet. Tracing consumers found that the second consumer is Inbox, which corrected Step 2. Keep.
- AGENTS.md, Storage changes line. The archive is not the read model, so the rule does not strictly apply; the callout still made the `recent_rows` table and the thread limit visible. Suggest the rule name the saved archive too.

### Redundant/unnecessary instructions

- `step3_development_plan_before.md` and `_after.md` both repeat "keep the draft uncommitted"; this project commits drafts to main as awaiting approval. Consolidate with the Step 2 finding.

### Inapplicable instructions

- Documentation-only scope rules.

### Uncertain assessments

- Stage 3 cannot measure the production archive from this session. The 10 MB stop depends on a number the maintainer supplies.

## 2027-01-02 UTC · Step 4
*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

### Necessary/useful instructions

- Shared implementation standards, "inspect existing implementations" before adding behavior. It found the `author()` twin in `helpers.js` and the existing `#post-ID` scroll, which removed planned work in Stages 1 and 5. Keep.
- Step 3 "record golden fixtures from the old partial before converting". It made the conversion a one-run check. Keep as a named practice for any template conversion.
- `step4_implementation_do.md`, Stage Boundary Protocol. One commit per stage kept the unmeasured archive size attached to Stage 3 alone. Keep.

### Redundant/unnecessary instructions

- Retrospective stage-work numbers for a stage with no code change (Stage 5) add little. Suggest allowing "verified, no change" without a number.

### Inapplicable instructions

- Documentation-only verification rules.

### Uncertain assessments

- The plan's 10 MB stop needs production data the agent cannot reach. A plan that sets a measured threshold should name who measures and when.
- A permission check in this session refused an edit to AGENTS.md. The plan listed that edit; the approval did not carry to the tool.
