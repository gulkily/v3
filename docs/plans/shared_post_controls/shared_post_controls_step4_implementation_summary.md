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
