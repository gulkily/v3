# Import failure reason

Cycle: v3/import_failure_reason; Mode: one-shot; [Index](../README.md)
Debug mode: enabled (host marker present)
Effort study: railspike-effort / R1 / P2; [ledger](../effort_ledger/import_failure_reason.md)
Extended estimates: enabled
Storage changes: none
Dependency changes: none

**Cycle estimate: 0.10**

Status: locally verified; [PR #575](https://github.com/gulkily/v3/pull/575) open for review, not merged/deployed. Next action belongs to maintainer.

Original request: Select an unfinished high-impact, low-effort backlog item and prepare without implementing. Selected PF-20261122-B01.
Authorization: Ilya G, 2026-12-06: “please go ahead to a pr”. Scope includes this fix, branch push and PR, not merge or deployment.
Starting revision: f320c87c7, freshly fetched origin/main.
Branch: fix/import-failure-reason.
Planning commit: 25f3f6c56 (confirmed before application/test edits).

## Outcome, approach and reuse

Tools → Import shows the import's own failure reason instead of its trailing elapsed-time line. Preserve raw logs, progress, successful/partial results, exception diagnostics, escaping and access gates. No scheduling, ordering, schema, dependencies or general UI redesign.

Reuse InstanceImportRequests::resultFromLog() on BoundedProcess's already collected stdout/stderr. On failed normal completion only, prefer its explicit reason with the existing 'Import failed:' prefix. Preserve lastLine fallback and exception handling. No extra output buffer or log reread. Correct the producer so persisted queue failures and all consumers benefit.

Canonical surfaces: InstanceImportTask::run → TaskQueueWorker → InstanceImportRequests::state → templates/partials/import_run.php. public/assets/import_control.js reloads after completion; the local start page already parses the log. No new component or markup.

Risk: an earlier error must not hide a later process-limit exception. Parse only after normal completion, leaving catch authoritative. Cover 0/1/2 exit codes, absent marker and fallback messages. Keep full logs unchanged.

Ownership: item Workflow ready; no open PRs or dedicated branch found. Claims endpoint returns 404 with 'This site keeps no backlog claims'; branch/PR checks apply. Push dry-run confirms write access. Source is a maintainer session, not a public thread; no source-thread reply needed.

## Completion and verification plan

Normal entry: a root-approved operator queues an import in Tools → Import, the worker runs it, and the failed request displays the reason. Operator can correct the source and submit again. Replay HTTP 500 through the real worker; inspect log/progress, state and rendered failure; verify retry queueing.

Add bounded-process output cases: explicit failure followed by elapsed time, stderr, unterminated line, absent marker and unchanged success/partial output. Check exception fallback and escaped HTML. Run smoke plus InstanceImportTaskTest, ImportPageTest, LocalDevelopmentImportTest and LastImportSummaryTest. Full suite intentionally excluded. Run feedback check/index and diff checks. Record UI/platform limitations rather than claiming production acceptance.

Concepts touched: [Instance content import](../../concepts/instance_content_import.md), update task failure propagation. Local development import concept used unchanged.

## Study history

2026-12-06 UTC: intake 0.10, single exposed rater orange; preparation and source inspection preceded rating (no pristine intake). Scope v1, starting revision f320c87c7, R1/P2. All three frozen R1 hashes verified against effort_estimation_trial.md and manifest. Estimate covers whole cycle, not hours or measured labor. Standing enrollment applies.

2026-12-06 UTC: execution-entry 0.10 reaffirmed, same scope/reference/exposure. One bounded work unit, no invented stages. Maintainer comfortable-fit judgment and acceptance pending.

## Execution and verification

Baseline focused tests: 25/25 passed (InstanceImportTaskTest ImportPageTest LocalDevelopmentImportTest LastImportSummaryTest). PHP was absent; installed host PHP CLI/standard extensions, no repository dependency additions.
2026-12-06 UTC: implemented the six-line failure-selection branch plus a comment in InstanceImportTask; no template/JS/API changes. Explicit failure uses the existing parser, log/progress remain unchanged. Tests cover real HTTP 500 through worker, persisted message, state, shared render and retry queueing; five output variants cover stdout/stderr, trailing elapsed time, final unterminated line, missing reason, and unchanged success/partial exits. Escaping is checked through the existing partial.

Corrections during verification: initial test fixture passed claimNext's list instead of its first task (fixed); HTTP-500 expected copy was corrected from a generic download failure to the actual Source archive returned HTTP 500 message. A 4 MiB output-limit test passed but took 5.3s, so replaced it with a 0.03s progress-reader exception test exercising the same catch precedence without the large payload. Existing BoundedProcess output-limit behavior is unchanged, not newly retested by the final small fixture. Initial synthetic regression failed before the fix on the trailing elapsed-time message, then passed afterward.

Passed: `./v3 test --smoke InstanceImportTaskTest ImportPageTest LocalDevelopmentImportTest LastImportSummaryTest`: **531/531**, 72.91s. Final focused task run: 8/8 in 0.87s; baseline focused run: 25/25. First smoke attempt had 530/531 because host ZIP support was absent; installing host zip/php-zip restored that unrelated archive test (1/1 recheck), then the entire smoke+focused command passed. No product dependency added.

Passed: `./v3 feedback check`: 448 items, 0 problems, 41 existing review advisories. `./v3 feedback index` regenerated only this item's row. `git diff --check` passed. PHP source/test syntax checked. Generated item stays blocked/locally-verified awaiting review/deployment; estimate/impact preserved.

Passed ordinary-entry replay: an external verification harness queued the loopback HTTP-500 import, ran the real worker, then signed in with the existing fixture's root session and captured actual GET /tools/import/. Confirmed the page contains 'Import failed: Source archive returned HTTP 500. Check the source repository download and retry.' Durable evidence outside the repository: `/home/user/store/zenmemes-v3-improvements/render-import-check.php`, `visual/failure.html`, `visual/actual-failure.txt`.

Browser verification: headless Chromium rendered that actual GET HTML with this checkout's assets at 390×844 and 1280×900, light and dark CSS. Visible failure includes reason/retry hint, Import action remains visible, log can expand, no horizontal page overflow. Inspected phone, desktop and phone-dark-expanded screenshots. Evidence: project-level `visual/*.png`, `visual/results.json`, `visual-check.cjs`. These are read-only HTML replays, not a browser POST to a live PHP server. Existing ImportPageTest covers actual import/resume/cancel POST→worker and operator/flag gates; LocalDevelopmentImportTest covers shared local-start behavior.

Not verified: full suite (intentionally not run), production deployment, physical phone/Safari, all other themes, and a browser-driven retry click against a running backend. Retry queueing and ordinary GET are verified locally; no new interactions, access gates, CSS or JS. Release acceptance remains with maintainer after merge/deploy. No migrations or new storage; no schema bump needed.

Final review: focused producer fix, no duplicate parser/component, existing exception fallback and status codes preserved. Reviewed source/test/doc diff for authorization, log retention, escaping and concepts. No extra feature requests or scope additions. Read implementation-standards closeout; no unresolved required local checks.

2026-12-06 UTC retrospective scope assessment: 0.10, same exposed rater/R1/P2/scope v1. Estimate unchanged; setup recovery is recorded, not measured or added as stage arithmetic. Maintainer fit/acceptance pending; no accepted-count increment.

Commit/merge/publication: plan 25f3f6c56; implementation 155afebac44e49be0728e887e7511c04aaba83b7, confirmed and pushed. PR #575 verified OPEN, non-draft, base main; head matched implementation before this records-only handoff update. No merge or deployment authorized. This records-only commit updates confirmed references; its hash is reported in the handoff.

*— orange · 2026-12-06 UTC*
