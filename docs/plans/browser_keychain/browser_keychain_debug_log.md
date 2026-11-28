# browser_keychain debug log

## 2026-11-28T18:15Z · Step 1

**Necessary/useful instructions**
- `step1_solution_assessment.md` "Understood Intent": writing down how pollyanna works next to v3's four ways of replacing a key showed that v3 already has two one-slot versions of the idea (`forum_pki_previous_*` and the in-memory Clear Undo). Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- Pollyanna is an unrelated repository read for prior art. Its file paths are cited from a shallow clone at `7a5666d`; Step 1 has no field for "prior art from another project".

## 2026-11-28T18:40Z · Step 2

**Necessary/useful instructions**
- `step2_feature_description.md` "Shared component inventory" (inspect existing surfaces): the inspection showed that a restore of a different key is refused today and that the header shows a link, not a menu. Both changed Step 1's assumptions before Step 3. Retain.
- `RAILSPIKE.md` "Enhancement Requests": gave the "log out but keep key" part of PF-20261104-F19 a visible pending record instead of silently adding or dropping it. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- "Known user or environment": the request names no user or machine.
- Documentation-only scope fields.

**Uncertain assessments**
- Step 1 was merged to main (#458) before Step 2. `RAILSPIKE.md` "Planning Artifacts" expects one planning commit of Steps 1–3 after `Approved Step 3`, and says nothing about a step that is already on main. Step 2 was written on a new branch from `origin/main` because the old plan branch is merged.

## 2026-11-28T18:55Z · Step 3

**Necessary/useful instructions**
- `step3_development_plan_do.md` "Canonical components/API contracts touched" as its own bullet: naming the touched contracts in each stage showed that every key write goes through `browser_signing.js` (key bootstrap and Connect call `window.__forumBrowserIdentity`), so no new script is needed. Retain.
- `step3_development_plan_do.md` "Prefix usability, data, or rollback risks **High risk:**": put key loss and wrong-key signing at the top. Retain.

**Redundant/unnecessary instructions**
- `step3_development_plan_after.md` checklist item 1 repeats most of the field list already given in `step3_development_plan_do.md` "Structure". It costs a second pass through the same list. Suggest consolidating into a short reference back to Structure.

**Inapplicable instructions**
- Known user or environment replay stage: Step 2 names none.
- Documentation-only Completion Contract fields.

**Uncertain assessments**
- The "≤1 page" limit and the required per-stage fields pull against each other for a six-stage plan; this plan runs past one page. Whether that limit is meant strictly is unclear.

## 2026-11-28T20:40Z · Step 4

**Necessary/useful instructions**
- `implementation_standards.md` "Complete the recorded outcome through its ordinary entry": the Stage 6 replay of the Step 2 user flow through Account's own controls found a defect (a hidden `account-group` showed as an empty box) that stage-level checks missed. Retain.
- `step4_implementation_do.md` "Stage Boundary Protocol" with one commit per stage: kept each fix traceable, including the honest note that Stages 1–4 left a PHP test failing. Retain.
- Host `AGENTS.md` rule, adopted by the shared standards, to fix tests that fail on the base commit: `account_states.mjs` was stale on main since `125a58c0`. Running the updated test on the base commit proved the fix was test-only. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only verification rules.
- Known user or environment replay: none was named.

**Uncertain assessments**
- `step4_implementation_do.md` asks for verification "for that stage", while `AGENTS.md` limits runs to the smoke set plus changed tests. Neither says how to find the tests a change affects beyond the obvious ones. Here `BrowserSigningNormalizationTest` covers `browser_signing.js` but wasn't run until Stage 5, so four stage commits recorded passes while that class failed. A line saying "run the test classes that load the files you changed" might have caught it at Stage 1.
- The Step 4 entry snapshot rule says copying the Step 3 estimate isn't a new rating; the summary says so. Whether a mid-stage revision (Stage 5, 0.15 → 0.25) also needs a cycle-level re-projection before dependent work is unclear; the cycle projection was left at 0.80 and the closeout records 0.95 retrospectively.
