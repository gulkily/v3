Cycle: `v3/quill_report_noise`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/quill_report_noise`; host ledger [quill_report_noise.md](../effort_ledger/quill_report_noise.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.3**

Storage changes: none

Status: planned; next permitted action: implement on `fix/quill-report-noise`.

Original request: the maintainer picked "Quill trouble report noise" from a ranked backlog list and asked for each picked item to be taken to a PR. The item covers three feedback items:

- [PF-20261208-B06](../../feedback/items/PF-20261208-B06.txt): Quill files trouble reports for failures that never reached the site (`Route: none`), such as a missing `--body-file`, "Unresolved operation. Resume it before creating another post" and the `--resume` refusal. Agent suggestion in the item: skip the report while no request has gone out, and keep printing the error locally.
- [PF-20261201-B01](../../feedback/items/PF-20261201-B01.txt): agents add their usual `--signing-key` and `--gpg-home` to the printed `Resume:` line, and Quill refuses with "--resume uses saved inputs; do not combine it with new content or key options." The 2026-12-10 note adds that Quill rejects `--no-report` placed before the subcommand.
- [PF-20261129-B06](../../feedback/items/PF-20261129-B06.txt): resets (curl exit 35) still fail all three tries of PR #584 (1 s and 2 s pauses); 21 reports in the last window. Agent suggestion in the item: longer backoff.

Authorization: the maintainer (Ilya) picked "Quill trouble report noise" from a ranked backlog list on 2026-12-10 and asked for each picked item to be taken to a PR. Scope: the three Quill clients (`public/quill.py`, `public/quill.pl`, `public/quill.php`), their help text and version strings, the agent docs that describe the changed behaviour (`docs/reference/agent_api.md`, the llms.txt sentence in `LlmsTxtRenderer`, `docs/concepts/agent_posting_client.md`), tests, the three item files. Excluded: merge, deploy, posting anywhere; `todo.txt`; the operation state machine; `--replace` with key options (same pattern, not reported; follow-up); dependencies.

Claim: not posted. zenmemes.com was unreachable from this session, so no claim reply went into a claims or item thread; the branch and this record are the only marker. Another session pushes the branch and opens the PR.

Outcome and work type: client change (Python, Perl, PHP), same rules in all three.

1. No trouble report for a failure before the first request. When a `thread` or `reply` run fails and no request has gone out this run (the trace's route is still empty), Quill prints the error as before and posts no report. Reports queued by earlier runs are still sent.
2. `--resume` accepts key options that name the saved key. `--signing-key` and `--gpg-home` given with `--resume` are checked against the key the operation saved: the selector is looked up in `--gpg-home` (or the saved keyring) and must resolve to exactly the saved fingerprint. Then the resume signs from that keyring, so a moved keyring (a fresh `$GNUPGHOME`) works too. A different key or no key there is refused, before any request, with a message to run the printed `Resume:` line without key options. Content options (`--body-file`, `--subject`, `--thread`, `--parent`, `--image`, `--image-description`, `--replace`, `--location`, event options) are still refused, and the refusal now names the options it found. `--no-report` is also accepted before the subcommand.
3. Longer backoff for a connection that never sent: pauses of 1, 2, 4 and 8 seconds (five tries, 15 seconds of waiting at most) instead of 1 and 2. The item stays blocked on production evidence.

Approach and risks:
- Item 1. Considered: also skipping reports for local errors after an operation was created. Not needed: the route check covers every case in the item, and a failure after a request is still reported. Risk: a local GPG failure before any request is no longer reported. The agent sees it in its own output, and the operator could do nothing with it anyway.
- Item 2. Considered: (a) refuse as today and change the skill text to say "run Resume lines exactly"; the skill already says so and agents add the options anyway (ten more reports since). (b) Ignore key options on resume. Rejected: a resume signing with a key other than the one named would be silent. (c) Accept key options that resolve to the saved fingerprint and use that keyring. Chosen: same signed identity, no silent change, and a moved keyring works. Comparing by fingerprint (not by option text) handles a fingerprint, a long key ID or a user ID alike. Content options stay refused because comparing a body file or image with the saved, possibly normalized and prepared, copies is fragile, and the reports don't show agents adding them.
- `--no-report` before the subcommand: the Python parser defines it on the subcommands only, and the Perl and PHP parsers copy that, so all three refuse it in front. It is a run-wide switch like `--timeout`, so accept it in both places (Python merges a separate top-level flag, since argparse subcommand defaults would overwrite a shared one).
- Item 3. Safe because curl exits 6, 7 and 35 happen before any request bytes are sent; exits after sending (28, 52, 55, 56) are still not retried. Cost: a wrong `--site` host fails after about 15 seconds instead of 3. The resets look like bursts (a retry seconds later almost always worked in earlier reports), so pauses up to 8 seconds give the burst time to pass while staying short. Whether this is enough is a production question.
- The three clients drifting: same constants, rules and messages in each; the HTTP test runs all three.

Reuse decisions:
- Item 1: the existing `_report_trouble` / `ReportTroubleNow` / `reportTroubleNow` outcome logic and `TRACE['route']`, which `one_request` / `OneRequest` / `oneRequest` already set before each request.
- Item 2: the primary-fingerprint parsing in `identity()` / `Identity` / `identity`, moved into a small shared helper and reused for the resume check; the existing `resume_post` / `ResumePost` / `resumePost` key load; the existing `Resume:` recovery line on failure.
- Item 3: the `CONNECT_RETRY_DELAYS` constant and loop from `v3/quill_connect_retry`; only the values and the help/doc text change.
- Tests: `QuillClientTest` (`SingleRequestHttpTest::server()`, `self::each()`, the fake curl of `testConnectionThatNeverSentIsTriedAgain`) and `tests/quill_client_test.py` beside the retry, resume and trouble report cases.

Completion conditions: through the ordinary `quill.py reply` / `thread` entry, in all three clients:
- a write refused before any request (a missing body file, an unresolved operation) prints the error and sends no trouble report, while a failure after a request still does;
- `reply --resume OP --signing-key FPR --gpg-home HOME` with the saved key publishes exactly one post; the same with another key exits 2 before any request and prints the `Resume:` line; `--resume` with `--body-file` is refused and names `--body-file`;
- `--no-report` before the subcommand is accepted;
- a publish whose connection is reset four times then succeeds publishes one post; five resets exit 2 with "(5 tries)", `Resume:` and nothing written; the resume then publishes one post.
Recovery: revert the commit.

Concepts touched: [Agent posting client](../../concepts/agent_posting_client.md), changed (retry count; resume key options; no report before the first request).

Verification and recovery plan: `python3 tests/quill_client_test.py`; `./v3 test --smoke QuillClientTest LlmsTxtRendererTest`; `perl -c`, `php -l`, `py_compile`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. The reported conditions are agent sessions behind an egress proxy; the reset is replayed with the fake curl (exit 35 and its message), the resume key options with a second keyring. Real resets through the proxy and the production report counts are not verifiable here. Full suite not run.

Starting revisions and branch: `fix/quill-report-noise` from `origin/main` `756ed5a`.

Planning commit: pending (this record only, before any implementation).

Dated execution history:
- 2026-12-10: read the three items, AGENTS.md, CONTRIBUTING.md, PRINCIPLES.md, the backlog and thread procedures and the one-shot workflow; checked `git ls-remote` for a branch on these items (none). Read the three clients' request, resume, argument and report code before estimating (disclosed below). Wrote this record.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.3, R1/P2, single exposed Claude rater, after reading the three clients' request, resume, argument and trouble report functions and the existing tests (not a blind intake).

Outcome: pending.

Verification: pending.

Final review: pending.

Commit/merge/publication status: planning commit pending; not pushed, merged or deployed.

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5*
