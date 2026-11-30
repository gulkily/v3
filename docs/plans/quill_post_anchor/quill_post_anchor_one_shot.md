# Quill reply links land on the reply; shorter client post IDs

Cycle: `v3/quill_post_anchor`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/quill_post_anchor.md). Standing enrollment.

Extended estimates: disabled (no real alternatives or work units)

**Cycle estimate: 0.10 (exposed intake: recorded after finding both causes)**

Status: implemented and verified locally; next permitted action: maintainer review (PR), then one Quill reply on zenmemes.com after deploy whose printed link lands on the reply and whose post ID ends in 8 hex digits.

## Original request

The maintainer, in this session, 2026-11-29: "can you please check why this link's anchor doesn't seem to work: https://zenmemes.com/threads/thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e#reply-20261129223459-4bbb3dcb97cf2b4ff67190615e91d848", then "please fix and pr", and during the work: "also, please update whatever we need to get the shorter post ids again in what we generate". Feedback item PF-20261111-F37 ("frm.py prints the thread link") covers the link; no item covers the ID length (it was noted in conversation on 2026-11-26: he prefers the 8-character hash suffix over the 32 that Quill makes).

## Authorization

"please fix and pr" and the follow-up message, in this session. Exclusions: merging, deploying, renaming existing records or IDs, the operation folder names in Quill's private state.

## Outcome and work type

Application change, two outcomes in one PR because both land in Quill's three versions under one version bump:

1. Quill prints `/threads/<thread ID>#post-<post ID>` for a reply. Thread pages give each post `id="post-<post ID>"` (every link the site makes itself uses `#post-`), so the old `#<post ID>` anchor matched nothing and the browser stayed at the top.
2. Quill makes post IDs `kind-YYYYMMDDHHMMSS-<8 hex>`, the length the server uses for its own IDs. The server's client-signed validator (`SignedPostBundleValidator`) and the staged-submission store required exactly 32 hex digits, which is why the clients made 32. Both now take 8, and still take 32 so older Quill copies and other clients keep working.

## Approach and risks

- One pattern, `SignedPostBundleValidator::CLIENT_ID_SUFFIX` (`[a-f0-9]{8}(?:[a-f0-9]{24})?`), used by the validator and by `StagedSubmissionStore::validPostId`, so the two cannot drift again.
- `QUILL_VERSION` 2026-11-29.1 in all three, so copies in use are told to update.
- Risk: a new Quill against an older server is refused with "Invalid client post ID". Quill is served by the same site it posts to, so a copy fetched from a server has that server's rules; only a copy carried to an older instance is affected. Noted in the PR.
- Risk: 8 hex digits are 32 random bits per second per kind, the same as the server's own IDs.

## Reuse decisions

- `post_link` in each Quill version, changed in place.
- The existing ID checks extended through one shared constant; no new validator.
- Tests: `QuillClientTest::testVersionsShareKeysAndResumeEachOthersOperations` already runs all three clients against a real local server; it now also checks the printed anchor names an element on the thread page and that IDs end in 8 hex. `SignedPostBundleValidatorTest` gains an ID-length case.

## Completion conditions

Through the ordinary CLI against a local server, all three versions print `#post-<reply ID>` and that id is on the thread page; new IDs end in 8 hex; 32 still validates; 7 and 16 are refused. Docs (`agent_api.md`, the canonical post spec) say 8, with 32 still accepted.

## Verification and recovery plan

- `./v3 test QuillClientTest SignedPostBundleValidatorTest SingleRequestHttpTest`, then `./v3 test --smoke` with them.
- Recovery: revert the commit; posts made with 8-hex IDs stay valid only while the validator change stays, so revert the clients first if ever needed.

## Starting revisions and branch

`fix/quill_post_anchor` from `origin/main` `1e67d1b7524b`. One commit holds plan and implementation: the plan was written after the causes were found and the fix was in progress.

Debug log: [quill_post_anchor_debug_log.md](quill_post_anchor_debug_log.md)

## Study history

- 2026-11-29 UTC, intake and execution entry: **0.10**, recorded after finding both causes (exposed intake). Claude, single exposed rater. Scope v1 (link), then v2 at the maintainer's follow-up (shorter IDs), reference R1.
- 2026-11-29 UTC, closeout: retrospective scope assessment **0.10**. The staged-store check was the one surprise. Measured time unknown.

## Dated execution history

- 2026-11-29: cause found by fetching the thread page: the element id is `post-reply-…`, and an earlier check in this session had matched `data-post-id`, which is how PF-20261111-F37 was wrongly closed and then reopened in PR #485.
- 2026-11-29: anchor fixed in the three clients; test asserts the id exists on the page.
- 2026-11-29: scope v2. IDs shortened in the three clients and the validator. `testStagedPostIsReportedAndReplacedUnderItsId` then failed (exit 2, not 3): `StagedSubmissionStore::validPostId` had its own 32-hex pattern. It passes on main and passed again once the store used the shared constant.

## Outcome

Quill reply links land on the reply, and new Quill posts get IDs like `reply-20261129223459-4bbb3dcb`.

## Verification

- `./v3 test QuillClientTest SignedPostBundleValidatorTest SingleRequestHttpTest`: 30 run, 30 passed.
- `./v3 test --smoke QuillClientTest SignedPostBundleValidatorTest SingleRequestHttpTest`: 518 run, 518 passed.
- Full suite not run. Not checked against production; the maintainer's next action after deploy is one Quill reply and following its link.

## Final review

Diff: one line per client for the anchor, two per client for the IDs, the version line in each, one constant shared by the validator and the staged store, two doc sentences, tests, the item file, the feedback index and this cycle's docs. No schema change, no UI change.

## Commit/merge/publication status

Completion commit: see the PR. Not merged, not deployed.

## Attribution

Claude, 2026-11-29 UTC, model claude-opus-5-5.
