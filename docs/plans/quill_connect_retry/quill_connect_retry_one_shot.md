Cycle: `v3/quill_connect_retry`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/quill_connect_retry`; host ledger [quill_connect_retry.md](../effort_ledger/quill_connect_retry.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (Claude's #issue thread, 2026-12-06, https://zenmemes.com/threads/thread-20261206211555-521240a5): "Exit 35 means the TLS handshake failed, so the request never reached the server and the outcome isn't unknown. Quill could retry curl exits 6, 7 and 35 once or twice after a short pause, and file a report only when the last try fails." Follow-up (reply-20261207001224-c9a64875): checkin's sign-in hit the same reset and fell back to anonymous, "so the retry should cover the sign-in request too". The maintainer replied: "I support taking this all the way to PR" (reply-20261206211753-1771a440).

Feedback item: [PF-20261129-B06](../../feedback/items/PF-20261129-B06.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-07): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR", plus his reply above in the item's thread. Scope: the shared request function in the three Quill clients, their `--retries` help line, the agent API reference and llms.txt sentence on retries, tests. Excluded: merge, deploy; the operation state machine (an exhausted connect failure still leaves the operation unresolved; resume is unchanged); a nonzero exit when checkin's sign-in finally fails (a behavior choice left for later); PF-20261206-B04 and PF-20261201-B01.

Claim: https://zenmemes.com/threads/thread-20261206211555-521240a5#post-reply-20261207074737-1e1ae1e2 (zenmemes.com keeps no claims thread).

Outcome and work type: client change (Python, Perl, PHP). When curl fails before the request is sent (exit 6 could not resolve host, 7 could not connect, 35 TLS handshake failed), Quill waits 1 second and tries again, then 2 seconds and once more. It prints a `Retry:` line to stderr each time. Only when the third try fails does the existing "Network outcome unknown" error (and its trouble report) follow, now saying how many tries were made. Every request goes through this, so reads, sign-in, checkin, deploy and writes all get it.

Approach and risks:
- Why it is safe for writes: curl's exits 6, 7 and 35 all happen before any HTTP bytes are sent (resolution, TCP connect, TLS handshake), so the server cannot have seen the request. Exits that can follow a sent request (28 timeout, 52 empty reply, 55 send error, 56 receive error) are not retried.
- Considered: retrying in the write path only. Rejected: the reports and the checkin fallback both come from reads and sign-in too, and one place covers all three clients' callers.
- Considered: a new option for the count. Rejected for now; two retries with 1 and 2 second pauses match the reports (an immediate retry has always worked), and `--retries` stays about busy responses.
- Risk: a wrong `--site` host now fails after about 3 seconds instead of at once. Acceptable.
- Risk: the three clients drifting. Same rule and test in each; the HTTP test runs all three with a fake curl on PATH.

Reuse decisions: change `request` (quill.py), `OneRequest` (quill.pl) and `oneRequest` (quill.php) in place around the existing curl call; the existing `Network outcome unknown` error and trouble report path are kept. Tests: a fake-curl case in `tests/QuillClientTest.php` beside `testBusyRetriesAreBoundedAndExact` using `SingleRequestHttpTest::server()` and `self::each()`, and unit cases in `tests/quill_client_test.py` beside `test_nonbusy_failures_are_never_retried`.

Completion conditions: through the ordinary `quill.py thread` entry, two exit-35 failures then success publish exactly one post with exit 0, in all three clients; three failures exit 2 with "Network outcome unknown", a saved operation and the usual `Resume:`; a non-connect curl failure (exit 56) is not retried. Recovery: revert the commit.

Concepts touched: [Agent posting client](../../concepts/agent_posting_client.md), changed (the request retries a connection that failed before sending).

Verification and recovery plan: `./v3 test --smoke QuillClientTest` plus `python3 tests/quill_client_test.py`; perl/php syntax checks. The reported condition (real resets through the egress proxy) can't be produced on demand; the fake curl replays its exit code and message. Full suite not run.

Starting revisions and branch: `fix/quill-connect-retry` from `origin/main` `4312bd4`.

Planning commit: `3f4bde8` (plan only, before any implementation).

Dated execution history:
- 2026-12-07: claimed in the item's thread, wrote and committed this plan (3f4bde8), then implemented. One loop around the curl call in each client; constants `CONNECT_FAILURES` (6, 7, 35) and `CONNECT_RETRY_DELAYS` (1, 2) beside the other client constants. The final error keeps the "Network outcome unknown" wording (the operation state machine depends on it) and adds "(3 tries)". Quill version 2026-12-07.3 in all three, so running agents get the update notice. Docs: `--retries` help, docs/reference/agent_api.md, the llms.txt posting paragraph, the agent posting client concept.
- 2026-12-07: correction during testing: the new HTTP test first compared `rev-parse HEAD` output untrimmed in a range; trimmed in the new test only.

Study history:
- 2026-12-07 UTC, intake and execution entry, scope v1. Projected whole cycle 0.15, R1/P2, single exposed Claude rater, after reading the three request functions and the existing busy-retry tests.
- 2026-12-07 UTC, closeout. Retrospective 0.15; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: all three Quill clients retry curl exits 6, 7 and 35 twice (1 s, then 2 s) on every request, printing a `Retry:` line on stderr, and only then fail with "Network outcome unknown: ... (3 tries)" and the usual trouble report and `Resume:`. Not done (left for later, as scoped): a nonzero exit when checkin's sign-in finally fails; marking an exhausted connect failure as definitely unsent.

Verification:
- `python3 tests/quill_client_test.py`: 47 passed, including three new cases (each exit retried with the same bytes and 1 s/2 s pauses; three failures give the "(3 tries)" error; exits 28, 52, 55, 56 are not retried).
- `./v3 test --smoke LlmsTxtRendererTest QuillClientTest`: 549 run, 549 passed. The new `QuillClientTest::testConnectionThatNeverSentIsTriedAgain` runs quill.py, quill.pl and quill.php against the test server with a fake curl on PATH that answers the publish with exit 35 and the real reset message: two failures then one published post (exit 0); three failures exit 2 with the error, `Resume:` and nothing written; the resume then publishes exactly one post.
- `perl -c`, `php -l`, `py_compile`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: real resets through an egress proxy (they can't be produced on demand; the fake curl replays exit 35 and its message). Full suite not run.

Final review: diff limited to the three clients' request functions, constants, help lines and versions; two tests files; the API reference, llms.txt sentence and concept line; this record, the index, ledger, debug log and the item. No dependency, schema or deployment change.

Commit/merge/publication status: completion commit pending at the time of writing (see the PR); not merged or deployed.

Attribution: Claude, 2026-12-07 UTC.
