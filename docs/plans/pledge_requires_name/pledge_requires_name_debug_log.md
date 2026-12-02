# Railspike debug log — pledge_requires_name

## 2026-11-27 UTC — Step 1

**Necessary/useful instructions**
- `AGENTS.md`, new branch from a freshly fetched `origin/main` for follow-ups: kept this cycle off the open cycle 13 branch. Retain.
- `RAILSPIKE.md`, Extended estimates: the 0.45 / 0.25 / 0.15 spread makes the cost of the inline field visible. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Step 4 commit cadence: no commit in Step 1.

**Uncertain assessments**
- Whether the server refusal is part of "a guest username is not ok for pledging at all" or a separate choice; asked in Step 2's questions.

## 2026-12-02 UTC — Step 2

**Necessary/useful instructions**
- `step2_feature_description.md`, Risks with early validation: listing the signed paths surfaced the same-request key bootstrap, which the Step 1 estimate had missed. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope fields: this is an application change.

**Uncertain assessments**
- Base moved from `a14caee` to `5c3d875` between Steps 1 and 2 (the pause). The plan doesn't depend on anything in between except the support wall, which is now merged.

## 2026-12-02 UTC — Step 3

**Necessary/useful instructions**
- `step3_development_plan_do.md`, "Resolve each material risk before dependent work begins": reading `saveRegisteredName()` before planning showed the claim finishes before it returns, which narrowed the same-request risk to other clients. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only alternatives in the Completion Contract.

**Uncertain assessments**
- The read model's timing right after a name claim is assumed, not yet tested; Stage 1 tests it first.

## 2026-12-02 UTC — Step 2 revision and Step 3 rewrite

**Necessary/useful instructions**
- No supported findings.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- No supported findings.

**Uncertain assessments**
- Step 2 approval preceded a scope change the maintainer asked for (no server refusal). Recorded as a dated Revision in Step 2 rather than a new approval; the rewritten Step 3 asks for approval as usual.

## 2026-12-02 UTC — Step 4

**Necessary/useful instructions**
- `AGENTS.md`, Error messages (added to main after Step 3 was written): the claim failure needed a closed Details disclosure with the step and Copy. Caught only because the instructions were re-read at Step 4 entry. Retain.
- `CONTRIBUTING.md`, "Verify the failure path": led to failing the claim and the post separately in the browser check. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- No supported findings.

**Uncertain assessments**
- Steps 2 and 3 assumed usernames are unique ("a taken username"). They aren't; the plan should have checked `prepareProfileName` before naming that case. Suggest Step 3's risk section ask "does this failure case exist?" for each named error case.
