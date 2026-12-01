# Operators retract guest posts

Cycle v3/operator_retract_guest_posts · One-shot · [Plans](../README.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/operator_retract_guest_posts`; host ledger [operator_retract_guest_posts.md](../effort_ledger/operator_retract_guest_posts.md). Standing P2 enrollment. Extended estimates: disabled.

**Cycle estimate: 0.20**

Status: implemented, PR open; next permitted action: maintainer merge, deploy, and retracting the guest root of thread-20261119204718-feb832b1 on zenmemes.com.

## Original request

"how come i cannot retract this post: https://zenmemes.com/threads/thread-20261119204718-feb832b1" (Ilya, 2026-11-30). The thread's root post is a guest post. Asked whether there was a reason operators can't retract guest posts, he was told none is recorded: [operator_record_deletion](../operator_record_deletion/operator_record_deletion_step1_solution_assessment.md) extended author self-delete, which never covered unsigned posts, and its Step 2 carried that over as "supported posts with a signing author" without discussion. Then: "one-shot please" (2026-12-01).

## Authorization

A bounded one-shot through an open PR: an approved current operator can retract a guest (unsigned) post through the existing "…" → Retract post flow and the signed retraction API. Not authorized: guests retracting their own posts, new entry points, bulk actions, changes to what retraction deletes, or to signed-post rules.

## Outcome and work type

Application change.

- The signed request for a guest target says `Author-Identity-ID: guest`. That value is valid only with `Retraction-Class: operator` and an `Actor-Identity-ID`; everything else in the request is unchanged.
- The receipt's `Author-Identity-ID` stays empty for such a target, as local-operator receipts already allow for anonymous authors. A signed-retraction receipt may have it empty only with `Retraction-Class: operator`.
- `RetractedPosts::applies` matches a guest post to a `guest` operator retraction, so rebuilds, raw routes and imports suppress it the same way.
- The writer accepts a guest target for an approved current operator and says plainly that only an operator can retract a guest post otherwise.
- The "…" menu shows Retract post on guest posts to operators.

## Risks

- **A guest value weakens author binding for signed posts.** Mitigate: the parser rejects `guest` without the operator class, and `applies` matches it only to posts with no author.
- **Receipt readers assume a signed receipt has an author.** Mitigate: check every consumer of the receipt's `post.author_identity_id` (retry checks, label ownership) handles null.

## Reuse decisions

- Extend `PostRetractionRecordParser`, `RetractionReceipt`, `RemovalReceipt`, `RetractedPosts::applies` and `LocalWriteService::requireRetractablePost` in place; constant `PostRetractionRecord::GUEST_AUTHOR`.
- `templates/partials/retract_post_control.php` keeps its single condition, widened for operators.
- Client `browser_signing.js` already signs as the viewer (`actor_identity_id`); unchanged.
- Specs `docs/specs/post_retraction_record_v1.md` and `removal_acceptance_record_v1.md` updated; concept [post retraction](../../concepts/post_retraction.md) used, updated if it states the signing-author limit.

## Completion conditions

`./v3 test --smoke` plus the retraction tests: an operator prepares, signs and finalizes a retraction of a guest thread; the thread is suppressed after a full rebuild; a non-operator is refused; the parser rejects `guest` without the operator class; the thread page shows Retract post to the operator. PR open. Feedback: no matching item in `docs/feedback/items/`.

Verification on production (Ilya's thread) is the maintainer's after merge and deploy.

Starting revision and branch: `bd03178a3`, `feat/operator-retract-guest-posts`. Planning commit: `8c345652b`.

## Study history

- 2026-12-01 UTC, intake and entry: **0.20**. Claude, single exposed rater. R1 not reverified this session.
- 2026-12-01 UTC, closeout: retrospective **0.20**. Same rater.

## Execution history

- 2026-12-01: Found one more consumer the plan did not list: `ContentImportPlanner` adds an `identity:<author>` dependency for every retraction, which would leave a `guest` request unresolved on import. It now skips the dependency for a guest author (correction within scope).
- 2026-12-01: The receipt's `post.author_identity_id` decodes to null for a guest target. Checked its readers: the retry checks in `LocalWriteService` compare it to an OpenPGP id (never equal), and `LabelOwnership` compares it to a label's author (a guest post's labels have none). No change needed.

## Outcome

An approved current operator sees Retract post in the "…" menu of a guest post and can retract it the usual way: the request names `Author-Identity-ID: guest` with the operator as actor, the guest post's file is removed, its replies stay under the "retracted by an operator" notice, and the retraction holds after a full rebuild and after importing the original records again. Anyone else is refused with "Only an approved operator can retract a guest post." Signed-post rules are unchanged.

Changed: `PostRetractionRecord` (constant), `PostRetractionRecordParser`, `RetractionReceipt`, `RemovalReceipt`, `RetractedPosts::applies`, `LocalWriteService` (`requireRetractablePost`, prepare and finalize target author), `ContentImportPlanner`, `retract_post_control.php`; specs `post_retraction_record_v1.md`, `removal_acceptance_record_v1.md`; reference `author_post_retraction.md`; concept `post_retraction.md` (changed: guest targets line).

## Verification

- Passed: `./v3 test --smoke CanonicalRecordParsersTest RetractionReceiptTest AcceptedRetractionTest ReadModelPostRetractionsTest WriteApiSmokeTest::testOperatorRetractsGuestPostAndOthersCannot WriteApiSmokeTest::testOperatorRetractionSignsAsActorAndRechecksPrivilegeAtFinalize WriteApiSmokeTest::testAuthorRetractionSuppressesThreadAndRejectsNonAuthorAndBadSignature`, 518 run, 518 passed (smoke set included).
- New `WriteApiSmokeTest::testOperatorRetractsGuestPostAndOthersCannot`: member refused with the guest message and sees no Retract post; operator sees it; signed operator request names `guest`; receipt actor is the operator and author null; thread prose gone and reply kept live and after full rebuild; retry reports already retracted; import of the original records keeps it suppressed.
- New `CanonicalRecordParsersTest::testGuestAuthorRetractionRequiresOperatorClass`: `guest` parses only with the operator class.
- Not verified: production (the reported thread), theme screenshots (the menu item is the existing one, shown under a widened condition). Not run: the full suite.

## Final review

Diff: the files listed under Outcome, the two new tests, this record, the index, the ledger and the debug log. No client, UI copy, nav or schema change. Feedback: none matching.

Commit/merge/publication status: completion commit pending at time of writing; PR to be opened from `feat/operator-retract-guest-posts`.

*Claude Opus 5.5, 2026-12-01 UTC*
