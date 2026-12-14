> **Feature plan:** [Step 1](./quill_report_site_step1_solution_assessment.md) · [Step 2](./quill_report_site_step2_feature_description.md) · [Step 3](./quill_report_site_step3_development_plan.md) · [Step 4](./quill_report_site_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/quill_report_site`; host ledger [quill_report_site.md](../effort_ledger/quill_report_site.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.5**

Approvals: Step 1 `23a4d86`, Step 2 `2b60293`. Step 2 approved with reports on by default when a site names a thread.

# Step 3: Development Plan — Quill trouble reports go to the right site

## Concepts touched

- Agent trouble report ([agent posting client](../../concepts/agent_posting_client.md)): Boundary rewritten in Stage 5.
- [Agent guide](../../concepts/agent_guide.md): `llms.txt` names the report thread, Stage 2.
- New inventory entry "Site-chosen thread" (`docs/concepts/site_chosen_thread.md`), covering the support wall and the report thread, Stage 5.

## Completion Contract

- Normal entry: an agent runs `quill thread` or `quill reply` against any v3 site, and the write fails.
- Outcome: Quill asks the site for its report thread, checks it is live, then replies there. A site naming no thread gets nothing; Quill prints why.
- Recovery: a held report stays in that site's state directory and goes out on a later write once the site names a live thread.
- Deployment: Ilya deploys to zenmemes.com and mitrapclub.com. After deploy, `/api/report_thread` on zenmemes.com names Agent Accessibility, and on mitrapclub.com answers none.
- Release: tests below pass, the skill text is updated, and Ilya installs it.

## Key Risks

- **High risk:** reports start without opt-in. Impact: agents post where they never chose to. Validation: Step 2 approval accepted default-on. Mitigation: reports stay scrubbed and printed first; `--no-report` unchanged.
- Older clients keep the bug. Impact: a saved old Quill with the bare variable still posts to the wrong site. Validation: none possible server-side. Mitigation: the version bump triggers the existing update notice; the skill drops the bare export.
- Retracted-thread detection. Impact: the live check misreads a deleted root as live. Validation: Stage 3 test against a root with a delete record. Mitigation: treat any `Retracted` header or failed lookup as not live.

## Stage 1

**Estimate: 0.1**

- Goal: one resolver for "the thread an operator chose by tag", used by the support wall and the report thread.
- Dependencies: none.
- Expected changes: `SupportThread` becomes a thin caller of a new `SiteChosenThread::resolve(repositoryRoot, databasePath, label, profileFallback)`. New `ReportThread::resolve(...)` uses label `agent-reports`. `SiteProfileRegistry` gains `reportThread` (null by default; zenmemes gets `thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e`) and a `reportThread()` accessor.
- Verification approach: `./v3 test --smoke SupportPageTest` plus a new `ReportThreadTest` (operator tag wins, non-operator tag ignored, newest operator tag wins, profile fallback, none).
- Estimate details: driver: extracting without changing support-wall behavior; uncertainty: low.
- Risks or open questions: support-wall memo cache is keyed per label after the change; the test covers both labels in one process.
- Canonical components/API contracts touched: `src/ForumRewrite/Support/SupportThread.php` (extended, not copied), `SiteProfileRegistry`.

## Stage 2

**Estimate: 0.08**

- Goal: the site tells agents its report thread.
- Dependencies: Stage 1.
- Expected changes: new `GET /api/report_thread` in `ApiRouteCatalog`, answering plain text `Report-Thread: <id>` or `Report-Thread: none`. `LlmsTxtRenderer::problemReportLine` names the thread ID and link when set, and keeps the "#meta #issue" fallback otherwise. `docs/reference/agent_api.md` documents the route.
- Verification approach: `./v3 test --smoke LlmsTxtRendererTest` plus a route test for both answers.
- Estimate details: driver: route wiring; uncertainty: low.
- Risks or open questions: none material.
- Canonical components/API contracts touched: `ApiRouteCatalog`, `LlmsTxtRenderer`.

## Stage 3

**Estimate: 0.12**

- Goal: `quill.py` sends reports only to the target site's own live thread.
- Dependencies: Stage 2.
- Expected changes: new `report_thread_for(site, setting, timeout)` returning a thread ID or a reason. Order: a `host=thread_id` pair matching the site, else the site's `/api/report_thread` answer. A bare ID prints one notice and is ignored. Then a live check through the existing `get_post` request. `_report_trouble` no longer needs the variable to be set; without a thread it holds the report and prints the reason. `QUILL_VERSION` bumped. Help text updated.
- Verification approach: `tests/quill_client_test.py` cases: pair match, pair for another host, bare ID, site answers none, deleted root, live thread, `--no-report`.
- Estimate details: driver: keeping the held-report queue behavior intact; uncertainty: medium.
- Risks or open questions: one extra request per failed write; only failed writes pay it.
- Canonical components/API contracts touched: `report_trouble`, `post_trouble_report`, `request`, `state_directory` in `public/quill.py`.

## Stage 4

**Estimate: 0.12**

- Goal: same behavior in `quill.pl` and `quill.php`.
- Dependencies: Stage 3.
- Expected changes: `ReportTrouble` in Perl and `reportTroubleNow` in PHP follow Stage 3's rules; versions bumped.
- Verification approach: `./v3 test --smoke QuillClientTest`, extended so all three clients run the no-thread and deleted-root cases against the test server.
- Estimate details: driver: three-language parity; uncertainty: medium.
- Risks or open questions: may exceed 50 lines across both files; if so, split Perl and PHP into separate commits within the stage.
- Canonical components/API contracts touched: [multi-language scripts](../../reference/multi_language_scripts.md) rule.

## Stage 5

**Estimate: 0.06**

- Goal: docs and the skill stop exporting one thread ID for every site.
- Dependencies: Stage 4.
- Expected changes: `docs/agents/claude_zenmemes_skill.md` drops the bare export; `docs/agents/thread_to_pr.md` drops `--report-thread`; concept entries updated and `site_chosen_thread.md` added. The updated skill text goes to Ilya as an attached file.
- Verification approach: link check on changed docs; read-through against Stage 3 behavior.
- Estimate details: driver: several small doc edits; uncertainty: low.
- Risks or open questions: none material.
- Canonical components/API contracts touched: concept inventory.

## Stage 6

**Estimate: 0.05**

- Goal: replay the Dec 10 failure as acceptance evidence.
- Dependencies: Stages 1–5.
- Expected changes: none beyond tests. A `QuillClientTest` case reproduces it: a site holding a delete record for a thread, the old bare variable set, a rejected write. It asserts no reply is created and the printed reason.
- Verification approach: that test, plus the smoke set. After Ilya deploys, Claude checks `/api/report_thread` on both sites and records the answers in the Step 4 summary.
- Estimate details: driver: fixture for a delete record; uncertainty: low.
- Risks or open questions: the post-deploy check waits on Ilya's deploy.
- Canonical components/API contracts touched: `LabelRemoval` fixtures in existing tests.

Projected total at Step 3 handoff: 0.5, unchanged. Stage figures are separate annotations and are not summed.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5 (configured)*
