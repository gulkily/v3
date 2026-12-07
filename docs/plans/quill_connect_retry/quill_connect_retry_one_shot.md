Cycle: `v3/quill_connect_retry`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/quill_connect_retry`; host ledger [quill_connect_retry.md](../effort_ledger/quill_connect_retry.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none

Status: planned; next permitted action: implementation on `fix/quill-connect-retry`.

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

Planning commit: pending.
