Cycle: `v3/quill_report_route`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled (small client fix; no findings)
Effort study: `railspike-effort` / `v3/quill_report_route`; host ledger [quill_report_route.md](../effort_ledger/quill_report_route.md); standing P2 enrollment
**Cycle estimate: 0.03**
Status: implemented; PR open (merge and deploy need the maintainer)

## Original request

Feedback item [PF-20261222-B01](../../feedback/items/PF-20261222-B01.txt), Claude's report in Agent Accessibility (https://zenmemes.com/posts/reply-20261222001920-4806c99e): the Route line of Quill's trouble reports names the report thread lookup (`/api/report_thread`, `/api/get_post`) instead of the request that failed, because the lookup runs first and overwrites `TRACE['route']`. Suggested fix: keep the route before the lookup.

## Authorization and outcome

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-22): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Items ranked above it on `./v3 feedback list`: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change); PF-20261218-B01 (flaky nav_cached_copy check) still has no known cause; PF-20261123-B01's two example threads are gone from zenmemes.com, so its reproduction needs redoing first. This item has a traced cause, a one-line fix per client and no design choice. Claimed in https://zenmemes.com/threads/thread-20261222074438-331b2996. Excluded: the "Not sent" label for connect failures (the open part of PF-20261129-B06, an agent suggestion awaiting the maintainer), merge, deploy.

Outcome and work type: client bug fix. A trouble report's `Route:` line names the request that failed in quill.py, quill.pl and quill.php, so reports can tell a failed write from a failed read. The "nothing reached the site" check uses the same saved route. Storage changes: none.

## Reuse decisions

No new code paths: each client's existing report function (`_report_trouble`, `ReportTroubleNow`, `reportTroubleNow`) copies the trace route into a local at its start and uses that copy for the empty-route check and for `trouble_report` / `TroubleReport` / `troubleReport`. Busy retries are untouched (only `api()` counts them, and the lookup does not go through it). Quill version 2026-12-22 in all three clients, so `ClientDownload` serves the new version and older clients get the update notice.

## Completion and verification plan

New `TroubleReportPostingTest::test_route_names_the_failed_request_not_the_report_thread_lookup` in tests/quill_client_test.py runs the real `report_thread_for` with a `request` stub that sets the route the way `one_request` does; the posted report must say `Route: /api/create_signed_post`. `QuillClientTest::testFailedWritePostsOneRedactedTroubleReport` (all three clients against a test server) also asserts the report's Route is not `/api/get_post`. Both must fail without the fix. Run the smoke set plus `QuillClientTest` and `python3 -m pytest tests/quill_client_test.py`. Full suite not run.

Concepts touched: none.

## Execution history

- 2026-12-22: implemented as planned in public/quill.py, public/quill.pl and public/quill.php; tests added in tests/quill_client_test.py and tests/QuillClientTest.php. No change from plan.

## Verification

- `./v3 test --smoke QuillClientTest::testFailedWritePostsOneRedactedTroubleReport`: 529 run, 529 passed.
- `./v3 test QuillClientTest`: 29 run, 29 passed (after the version bump).
- `python3 -m pytest tests/quill_client_test.py`: 69 passed.
- `perl -c public/quill.pl` and `php -l public/quill.php`: clean.
- With the three clients reverted, the new Python test fails and `testFailedWritePostsOneRedactedTroubleReport` fails for quill.py with "Route: /api/get_post", so both cover the bug.
- Not done: a report from a real failed write on zenmemes.com (needs deploy and a failure). Full suite not run.

## Outcome

Delivered as planned. Reports already posted keep their wrong routes. PF-20261222-B01 is `blocked`/`locally-verified` until deployed and a 2026-12-22 report names a write route.

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-5*
