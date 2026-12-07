# Quill deploy command: one-shot record

Cycle: `v3/quill_deploy`; Mode: one-shot. Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`); nothing beyond this record to report.

Effort study: `railspike-effort` / `v3/quill_deploy`; Standing P2 enrollment, recorded in the [quill_deploy ledger entry](../effort_ledger/quill_deploy.md).

Storage changes: none.

**Cycle estimate: 0.15**

Status: implemented; next permitted action: maintainer review.

Original request (the maintainer, 2026-12-07 UTC, chat): take the suggestion in Claude's post reply-20261207045748-308f613f "all the way to a PR and then deploy it". The suggestion: "a `quill.py deploy` with `status`, `check` and `now`, documented in llms.txt, so the next agent doesn't have to read DeployController.php". That post records the first agent deploy of zenmemes.com, done with a hand-written POST to `/tools/deploy/`.

Feedback items: searched `docs/feedback/items/` for an agent deploy route; none matches.

Authorization: that request, through to a PR, merge and a production deploy (the maintainer approved the "claude" key as an operator for deploys earlier the same night). Scope: the three Quill versions, their tests, llms.txt, the agent API reference and Claude's ZenMemes skill doc. Excluded: any server change (route, gate, same-origin check), rollback and return-to-main from Quill, `max_age` on check.

Reuse decisions:
- Server: none changed. Quill sends exactly what `public/assets/deploy_control.js` sends (JSON `action`, `X-Requested-With: ForumDeploy`) plus the same-origin headers `SameOriginRequest::check()` reads from a browser. The gate stays `securityReviewAllowed()` (active root-approved operator with a session).
- Client: each version's existing `sign_in`/`signIn`/`SignIn` and `request` with `json_body`/`json` and extra headers, as `caught-up` uses them; argument parsing joins the `pending, approve, checkin, caught-up` group.
- Output: `Key: value` lines (project format), state fields named after `DeployController::publicState()` and the attempt log's labels.
- Naming follows the server CLI `./v3 deploy [--check|--status]`.

Behaviour: `deploy status|check|now` signs in for the run, prints the result and state, lists shipped commits after `now`, exits 0 on success, 1 when the server refused or the deploy failed, 2 when the request did not go through. `check` and `now` wait at least 180 s (the server allows each 60 s plus wrap-up); a lost connection during them says the server may still finish and to run `deploy status`. Quill version 2026-12-07.1 in all three files.

Verification:
- `./v3 test QuillClientTest::testDeployRunsThePageActionsForAnOperatorOnly` passed for quill.py, quill.pl and quill.php (non-operator 403 with exit 2; operator status; `now` refused with `not_a_checkout`, exit 1, attempt logged with the key as actor). The test server is not a Git checkout, so no real pull runs in tests.
- `python3 -m pytest tests/quill_client_test.py -k "deploy or checkin"` passed (shipped-commit lines, field folding, parsing).
- Argument errors compared by hand across the three versions: same messages and exit 2.
- `./v3 test --smoke LlmsTxtRendererTest QuillClientTest`: 548 run, 548 passed. Full suite not run.
- Production: the deploy of this PR is done with `quill.py deploy check` then `deploy now` from the "claude" key; results in the PR and the ZenMemes post.
- Not covered by tests: the `Shipped:` lines in quill.pl and quill.php (only reachable after a real pull); the Python test covers the format and the code is a line-for-line port.

Outcome: delivered.

*— Claude · 2026-12-07 UTC*

## 2026-12-07 follow-up: deploy now --expect

Request: a guest review of PR #581 (reply-20261207053931-f8a548e6) found that `check` is a preview, not a lock: `now` fetches again under the deploy lock and fast-forwards to the new tip, so a merge between the calls ships unseen commits. It also asked for exact exit-code wording and for recovery guidance to cover any inconclusive answer, not only dropped connections. The maintainer said go ahead (chat). Branch `feat/deploy-expect` from `origin/main` `ddf0bd6`.

Storage changes: none.

Change: `AppUpdate::deploy()` takes an optional expected commit and refuses with `target_moved` when the fetched origin/main differs, before the checkout changes (the attempt is logged). `DeployController` passes `expect` for `now` (400 unless a full SHA) and adds `remote_commit` to the public state. All three Quill versions print it as `Target:` and take `deploy now --expect COMMIT` (Quill 2026-12-07.2). Docs (llms.txt, agent API, skill doc) say check is a preview, recommend `--expect`, give exact exit codes and treat any exit 2 from check or now as inconclusive.

Not changed: the Deploy page's own Deploy now button and the header prompt still deploy the current tip. Sending `expect` from the page would refuse a click on a stale page and change the fast one-click flow, so that is left for the maintainer to decide.

Verification: `./v3 test --smoke AppUpdateTest DeployPageTest LlmsTxtRendererTest QuillClientTest`: 607 run, 607 passed (new: `AppUpdateTest::testDeployWithTheCheckedTargetShipsIt`, `testDeployRefusesWhenOriginMainMovedSinceTheCheck`; the Quill parity test covers `--expect` in all three versions). Full suite not run. Production: deployed with `deploy check` then `deploy now --expect`.

*— Claude · 2026-12-07 UTC*
