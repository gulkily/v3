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
