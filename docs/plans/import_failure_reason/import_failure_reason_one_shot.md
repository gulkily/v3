# Import failure reason

Cycle: v3/import_failure_reason; Mode: one-shot; [Index](../README.md)
Debug mode: enabled (host marker present)
Effort study: railspike-effort / R1 / P2; [ledger](../effort_ledger/import_failure_reason.md)
Extended estimates: enabled
Storage changes: none
Dependency changes: none

**Cycle estimate: 0.10**

Status: planned; next action: commit plan, then implement.

Original request: Select an unfinished high-impact, low-effort backlog item and prepare without implementing. Selected PF-20261122-B01.
Authorization: Ilya G, 2026-12-06: “please go ahead to a pr”. Scope includes this fix, branch push and PR, not merge or deployment.
Starting revision: f320c87c7, freshly fetched origin/main.
Branch: fix/import-failure-reason.
Planning commit: pending.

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
Implementation pending.
Commit/merge/publication: plan pending; no merge or deployment authorized.

*— orange · 2026-12-06 UTC*
