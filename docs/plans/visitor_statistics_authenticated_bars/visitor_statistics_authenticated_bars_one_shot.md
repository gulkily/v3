# Visitor statistics authenticated-user bars

Cycle: v3/visitor_statistics_authenticated_bars · Mode: one-shot · [Plans index](../README.md)
Debug mode: enabled
Effort study: railspike-effort · [Cycle ledger](../effort_ledger/visitor_statistics_authenticated_bars.md)
Extended estimates: enabled

**Cycle estimate: 0.20**

Status: Implemented and verified with focused tests. Browser checks and production acceptance are pending.

Original request: [PF-20261129-F07](../../feedback/items/PF-20261129-F07.txt) asks to swap the graph formats to emphasize authenticated users. [Source discussion](https://zenmemes.com/threads/thread-20261129011510-ad35ba11).

Authorization: On 2026-11-29, the requester wrote “Please work on this v3 backlog item as one Railspike cycle, one-shot or staged as AGENTS.md says” and “Work in a clone of the repository and open the pull request yourself.” This authorizes the chart change, branch publication and PR. Merge and deployment are outside this cycle.

Outcome and work type: In Tools → Visitor Statistics, show estimated authenticated users as bars and total eligible requests as a line. Keep the request split in the existing summary and table.

Approach and risks: Swap the mapping in the existing SVG. Scale each series to its own peak, label both peaks and distinguish the series by shape and color. Keep lines and bar centers aligned to the existing UTC bucket positions. A separate chart would widen the change and make time comparisons harder.

Reuse decisions: Extend `templates/pages/visitor_statistics.php`, `public/assets/visitor_statistics.css` and the Bubblegum chart overrides in `public/assets/theme-bubblegum.css`. Reuse the buckets supplied by `VisitorStatisticsController` and `VisitorStatisticsStore`, the existing Tools entry and the existing data table. Extend `VisitorStatisticsPageTest` through the normal route.

Completion conditions: A root-approved signed-in viewer can open Tools → Visitor Statistics, see authenticated-user bars and the eligible-request line, and change periods. An anonymous-only period keeps its requests visible. Existing initialization, recovery and access paths apply. Production acceptance follows deployment.

Concepts touched: Add a Visitor Statistics entry in the concept inventory. The Tools launcher entry and access policy are used unchanged.

Verification and recovery plan: Run smoke and focused page/store tests, feedback checks and diff checks. Render phone and desktop widths, including Bubblegum and default chart styles, when a browser and PHP are available. Check hourly and daily periods, anonymous-only traffic, access denial and the existing state messages. The change is server-rendered and has no data migration.

Starting revision and branch: `41e5e9231005fd31f90268021a986b514f0138a9` · `feat/visitor_statistics_authenticated_bars`.

Planning commit: `43f2a87554c56166d5a54e05ce98293666a3f856` (local clone), `f6a80b039a54f1e6481ff90809055aed6383cb3a` (GitHub, same tree).

## Study history

- Intake 0.20 (2026-11-29 UTC, Codex, v1/R1/P2, starting at 41e5e9231). Based on the backlog item and repo workflow, before chart code inspection. Bounded to swapping the two series with page verification and documentation.
- Execution entry 0.20 (2026-11-29 UTC, Codex, v1/R1/P2). Reaffirmed after finding one chart template, shared axis and two theme-specific selectors. Separate peaks and an anonymous-only case fit the original scope.

*— Codex · 2026-11-29 UTC*

## Outcome and verification

- 2026-11-29: The existing SVG now displays authenticated-user bars and an eligible-request line with independent peak labels and matching time positions. The anonymous and authenticated split remains in the summary and table. Updated the Bubblegum bar style and documented the Visitor Statistics concept.
- Passed: `./v3 test VisitorStatisticsPageTest VisitorStatisticsStoreTest VisitorStatisticsObserverTest VisitorStatisticsDatabaseConfigTest`, 10 tests. The page test covers the default daily chart, hourly buckets, anonymous-only traffic within an hour, period selection, invalid-period recovery and access denial.
- Baseline failures reproduced: `./v3 test --smoke VisitorStatisticsPageTest VisitorStatisticsStoreTest VisitorStatisticsObserverTest VisitorStatisticsDatabaseConfigTest` had seven failures. The same seven tests failed in the smoke run on untouched `origin/main`. Six reported GPG agent startup errors and one reported a failed signed-post CLI invocation. A direct GPG agent launch reported `can't create socket: Operation not permitted`.
- Passed: PHP lint for the template and page test, feedback check (392 items, zero problems, 36 existing shared-source review notices), feedback index regeneration, and `git diff --check`.
- Pending: phone and desktop browser layout, live theme checks, and production acceptance. The local Chromium executable is missing; the cloud browser could not connect to the fixture server. The source-thread API timed out from the workspace, so the reply is pending. The full test suite was not run.
- Final review: reviewed the chart, test and documentation diffs. Existing UTC buckets, data storage, navigation and access rules require no migration or new recovery path.
- Study closeout (2026-11-29 UTC, Codex, v1/R1/P2): retrospective scope 0.20, covering template and styles, route-level tests, baseline comparison and documentation. Browser and production evidence remain pending. Maintainer fit judgment is pending.
- Completion commit: pending in this record. PR target is main. Deployment and merge are outside this cycle.

*— Codex · 2026-11-29 UTC*
