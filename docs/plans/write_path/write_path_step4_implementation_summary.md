> **Feature plan:** [Step 1](./write_path_step1_solution_assessment.md) · [Step 2](./write_path_step2_feature_description.md) · [Step 3](./write_path_step3_development_plan.md) · [Step 4](./write_path_step4_implementation_summary.md)

# Step 4: Implementation Summary — Write path (accept now, index later)

- Debug mode: enabled — [debug log](./write_path_debug_log.md)
- Effort study: `railspike-effort` / `v3/write_path`; [host ledger](../effort_ledger/write_path.md). Extended estimates: enabled.
- Epic record: [Write path checklist](../write_path_checklist.md) ("Resume here").
- PR 1: #800.
- Planning commits on `main`: Step 1 `e5591fa`, Step 2 `5b24dee`, Step 3 `c56330a`.
- Storage changes: none in the read model. PR 1 adds private files `state/private/host_check.txt`, `host_check_run.txt` and two marker files; it adds an entry kind to the existing `read_model_rebuilds.txt`.
- Feedback: PF-20261111-B07, PF-20261021-B04, PF-20261226-B01, PF-20261229-B05. PR 1 fixes none of them; the item files are unchanged.

**Cycle estimate: 3.00**

## Step 4 entry

2026-12-30 UTC · rater: Claude (single, exposed) · **3.00** reaffirmed from Step 3, scope v2. Stage work, copied from Step 3 (not new ratings): S1 0.25, S2 0.15, S3 0.60, S4 0.70, S5 0.50, S6 0.30, S7 0.80, S8 0.50. Reference R1, hashes not re-verified. Measured time unknown.

Baseline: smoke set on `main` at `c56330a`: 534 run, 534 passed.

## PR 1 — Stages 1 and 2

Branch `feat/write-path-1-host-check`. Stop rule limit for this PR: 0.80 (twice 0.40).

## Stage 1 - Host check
**Original estimate: 0.25**
- Changes:
  - New `Host/HostCheck`: one check is three requests to `/api/host_check` (start, report, saved result). The start request answers, then waits 2 seconds and writes a marker; it also starts one detached command that writes a second marker. The report compares the markers with the caller's own timing and saves `state/private/host_check.txt`.
  - New `Host/HostCheckClient` and `./v3 host check --url=<site>` / `./v3 host status` (`scripts/host_check.php`). The client reads over a plain socket and stops at Content-Length, so it measures when the answer was complete.
  - New `Host/AfterResponse`: `finish()` (fastcgi_finish_request) and `flush()`. `Push/PushAfterResponse` now uses `finish()`; its behaviour is the same.
  - `Host/FrontController` serves `/api/host_check` before the read model, like the instance probe, and runs the after-response work.
  - System status: a Host card with the four results, Details, and a Check button that sends the same three requests from the browser.
  - `ApiRouteCatalog`, `docs/reference/host_check.md`, `docs/reference/v3_cli.md`, `scripts/README.md`.
- Verification:
  - `tests/HostCheckTest.php`, 11 tests: fastcgi, flush, an answer that waited, a stopped request, no detached worker, no cron, saving, the 30-second limit before and after a report, token rules, the address through `FrontController` with no repository, and the client's three requests and failure text.
  - Local server (`./v3 start`, PHP 8.3 cli-server): `./v3 host check --url=http://127.0.0.1:8123` gave `After-Response: yes`, `Method: flush`, `Detached-Worker: yes`, `Cron: not_observed`. A closed port gave the step, address and error.
  - Chrome through Playwright on the local System status page: Check showed "Checking…", the page reloaded with a new time, and a second click showed "Try again in 26 seconds." No page errors. Looked at the card at 390 px wide.
  - `./v3 test --smoke` plus the changed tests: 582 run, 582 passed. Full suite not run.
- Acceptance on zenmemes.com (DreamHost), run by the maintainer from System status, 2026-12-31T00:04:41Z: `After-Response: no` (`the response waited for the work (2104 ms)`), `Detached-Worker: yes`, `Cron: fresh` (last run 00:04:02), `Php: 8.4.29 cgi-fcgi`. The check works on production and gave a different answer from the local server, as expected. Stage 1 accepted.
- Notes:
  - **Plan deviation:** the plan had `HostCheck::run(string $url)` do the HTTP requests. The requests moved to `HostCheckClient`, so the site-side class has no network code and the button can do the same steps from the browser.
  - **Plan deviation:** no loopback request from the button. The browser sends the three requests, which is the mitigation Step 3 named for a host that blocks loopback. The button needs JavaScript; without it, use the command.
  - The first client used PHP's HTTP wrapper, which waited for the connection to close and reported 2006 ms on a host that had answered in 10 ms. The socket client fixed it. This is why the caller's timing has to stop at Content-Length.
  - Limit: the address is public and the timing comes from the caller, so a false time saves a false result. Nothing uses the result for correctness. Recorded in the reference page.
  - The run limit first ended when a run was reported; a caller could loop start and report. The start time is now kept after the report.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 2 - Rebuild reasons and counts
**Original estimate: 0.15**
- Changes:
  - `RebuildLog::fallback(update, cause, reason)`: a new `fallback` entry in the existing `read_model_rebuilds.txt`. `LocalWriteService::logRebuildFallback()` writes it (and still writes the error log). Cause is `not_current`, `update_failed` or `no_targeted_path`; all 17 call sites pass the right one.
  - `RebuildLog::countsByReason(since)`: full builds by the builder's reason, and write fallbacks by update and cause.
  - `RebuildLog::unplanned()` counts a `fallback` entry, so the cockpit's rebuild check names the write.
  - System status: a "Full rebuilds, 7 days" card; Recent rebuilds shows the update and cause of a fallback.
  - `docs/concepts/read_model_rebuild.md`.
- Verification:
  - `PageTimingTest::testAWriteFallbackIsLoggedAndCountedByReason` (new) and the forced-failure test in `WriteApiSmokeTest`, which now checks the log entry (`post update`, `update_failed`, the message).
  - The card was read in Chrome on the local server (it showed `missing_database 1`). No PHP test renders the two new cards.
  - `./v3 test --smoke` plus the changed tests: 582 run, 582 passed. Full suite not run.
- Notes:
  - Step 1 said a new rebuild log was needed. The log existed; this stage only adds the write's side to it. Recorded as a correction in Step 3.
  - The count reads up to 5,000 newest entries. The log is capped at 1 MB by `BlockLog`, so a week on a busy site may be cut short; the card then undercounts. Not handled.

## PR 1 — retrospective

Stage work, judged after the fact (not measured time): S1 **0.30** (the socket client and the run-limit fix were not planned), S2 **0.10**. PR 1 together about 0.40 against 0.40 planned; the stop rule did not fire. Stage 1 accepted on zenmemes.com 2026-12-31 UTC; Stage 2's counts need a day of use to read.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
