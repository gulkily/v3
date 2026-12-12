> **Feature plan:** [Step 1](./quill_report_site_step1_solution_assessment.md) · [Step 2](./quill_report_site_step2_feature_description.md) · [Step 3](./quill_report_site_step3_development_plan.md) · [Step 4](./quill_report_site_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/quill_report_site`; host ledger [quill_report_site.md](../effort_ledger/quill_report_site.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.5** (Step 4 entry: Step 3 projection reaffirmed, unchanged)

Branch `plans/quill-report-site` from `3ea878d`. Planning commits verified: Step 1 `23a4d86`, Step 2 `2b60293`, Step 3 `eb5e215`. The branch could not be pushed from this session (no push access to gulkily/v3); commits are local until it is.

## Stage 1 - Shared site-chosen thread resolver

**Original estimate: 0.1**

**Retrospective stage-work assessment: 0.1**

- Changes:
  - New `src/ForumRewrite/Support/SiteChosenThread.php`: the former `SupportThread` logic, taking the label and the profile fallback as arguments; memo keyed by both.
  - `SupportThread` is now a two-method caller (`resolve`, `forget`); behavior unchanged.
  - New `src/ForumRewrite/Support/ReportThread.php`, label `agent-reports`, fallback `SiteProfileRegistry::reportThread()`.
  - `SiteProfileRegistry`: zenmemes profile gets `reportThread` = the Agent Accessibility thread; new `reportThread()` accessor. Other profiles have none.
  - New `tests/ReportThreadTest.php`.
- Verification:
  - `./v3 test --smoke ReportThreadTest SupportPageTest SupportWallTest`: 530 run, 530 passed. Full suite not run.
- Notes:
  - Storage changes: none. The resolver reads existing thread labels as before.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5 (configured)*

## Stage 2 - The site names its report thread

**Original estimate: 0.08**

**Retrospective stage-work assessment: 0.08**

- Changes:
  - `Application`: new public `GET /api/report_thread`, plain text `Report-Thread: <id>` or `none`, no-store headers; listed with the other known API paths.
  - `ApiRouteCatalog`: route listed in `/api/`.
  - `LlmsTxtRenderer`: new optional `reportThreadId` constructor argument; the report line names `/threads/<id>` and the route, or says the instance names none. It no longer guesses by the title "Agent Accessibility".
  - `docs/reference/agent_api.md`: new "Trouble reports" section (describes Quill's Stage 3–4 behavior).
  - `tests/ReportThreadTest.php`: route, `llms.txt` and `/api/` index assertions; `LlmsTxtRendererTest::testInvitesAgentsToReportProblems` updated.
- Verification:
  - `./v3 test --smoke ReportThreadTest LlmsTxtRendererTest ApiRouteCatalogTest SupportPageTest`: 551 run, 551 passed. Full suite not run.
- Notes:
  - Storage changes: none.
- Estimate details: original scope as planned; no revisions.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5 (configured)*
