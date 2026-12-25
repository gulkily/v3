> **Feature plan:** [Step 1](./shared_post_controls_step1_solution_assessment.md) · [Step 2](./shared_post_controls_step2_feature_description.md) · [Step 3](./shared_post_controls_step3_development_plan.md) · [Step 4](./shared_post_controls_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `railspike-effort` / `v3/shared_post_controls`; standing P2 enrollment. Extended estimates: enabled.
Planning gate: Step 1 `a3e78f176`, Step 2 `daf3aba2b`, Step 3 `91268460a` on `feat/shared-post-controls`, verified.
Storage changes: none
Feedback: PF-20261111-B25

**Step 4 entry projection: 0.50** (Step 3 reaffirmed, unchanged)

## Stage 1 - Server reports operator status

**Original estimate: 0.08** (unchanged)

- Changes:
  - `AuthApiController.php`: `/api/authenticate_identity` adds `operator=1|0`; `/api/auth_status` adds it for approved sessions only. Both use `RetractionAuthority::currentOperator`, the same check the format and retraction routes use.
- Verification:
  - New `WriteApiSmokeTest::testAuthStatusReportsOperatorForApprovedSessions`: operator gets `operator=1`, approved member `operator=0`, signed-out viewer no line. Passed.
- Notes:
  - Cost: `currentOperator` runs two `git` commands, only for approved viewers who are active operators. The browser calls `/api/auth_status` only while its status is unknown (with backoff), not on every page, so no timing regression on page loads.
- Retrospective stage-work assessment: 0.06.

## Stage 2 - Browser remembers operator status

**Original estimate: 0.08** (unchanged)

- Changes:
  - `member_approval.js`: remembers `forum_pki_operator_fingerprint` and `forum_pki_operator_checked` beside approval; sets `data-operator` on the root; `isOperator()`, `forgetOperator()` and `operatorFrom()` on `window.ForumMemberApproval`. A remembered member whose operator status is unknown asks `/api/auth_status` once (same backoff path), so members signed in before this change learn it. Losing approval or changing keys drops operator status.
  - `private_site_auth.js`: passes `operator=` from `/api/authenticate_identity` to `record()`.
  - `layout.php` head script: sets `data-operator` before paint, same rule as `isOperator()`.
- Verification:
  - `tests/browser/member_approval_contract.cjs` (node, no browser): updated the remembered-approval case to need known operator status; new cases for learning operator status, `forgetOperator()`, loss with approval, and another key's status. Passed.
  - `./v3 test PrivateSiteAuthTest AuthNavigationTest`: 17 passed.
- Notes:
  - Behaviour change: an approved member with no operator memory makes one `/api/auth_status` request after deploy; afterwards none.
- Retrospective stage-work assessment: 0.08.
