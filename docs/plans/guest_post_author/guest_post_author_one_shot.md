# Guest post author — one-shot

Cycle: `v3/guest_post_author`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Storage changes: ⚠ NEW CANONICAL RECORD FAMILY `records/post-authors/` (one small text record per reassignment, same shape as `records/thread-subjects/`). No read-model schema change: the existing `posts.author_identity_id`, `author_profile_slug` and `author_label` columns carry the result.

**Cycle estimate: 0.3**

Effort study: `railspike-effort` / `v3/guest_post_author`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/guest_post_author.md))

Status: approved by the maintainer 2026-12-20 ("Approved."); technically complete on `feat/guest_post_author`, PR #712 open for review. Not merged or deployed. Next action: maintainer review, merge, deploy, then turn on `FORUM_POST_AUTHOR_DIRECTIVE_ENABLED` for zenmemes.com.

## Request and authorization

Feedback item: [PF-20261116-F07](../../feedback/items/PF-20261116-F07.txt), "Move a guest or unsigned post onto an identity".

Request, 2026-12-20 (Claude session): the maintainer asked for the shortest path to reassign a post from a guest to an existing account. Claude proposed an operator-only `author:` directive in a signed reply, modeled on `title:` ([reply_title_directive](../reply_title_directive/)) and `#approved` ([post_approval_label](../post_approval_label/post_approval_label_one_shot.md)). The maintainer: "Yes, please write the plan, but don't implement until I approve."

Exclusions: claimant-initiated claims, proof of ownership, disputes, reassigning signed posts, a UI button, merge and deployment.

## Outcome

An operator replies to a guest or unsigned post with a signed reply containing a line:

```
author: <username>
```

When that happens:

- The reply posts as normal text, like a `title:` reply, and also writes a `post-authors` record naming the target post, the new identity, the operator and the reply that carried it.
- The target post then shows that account as its author everywhere that reads `posts.author_*`: the thread, `get_post`, the Prompts page, the profile's post list and counts, and Recent.
- The original post file is never touched. The history shows who reassigned what and when (the reply, plus the record).
- Undo: retract the directive reply. Its record stops counting on the next render, the same way a retracted `title:` reply's subject stops counting (`ThreadSubjectState::sourceActive`). A later `author:` reply on the same post wins over an earlier one.
- Agents can do it already through `create_reply`; no new API route.

Anything else produces no record, and the reply stays plain text. That covers a non-operator, a target that is already signed or verified, an unknown username, a username with no approved key, and a flag that is off.

## Rules

1. **Who:** a current operator only (`RetractionAuthority::currentOperator`), checked at write time like `TitleDirectiveAuthority`. A record keeps counting if its writer later stops being operator. A record is a decision made at the time, not a standing grant. This matches how we treat approvals.
2. **Which post:** the reply's parent post. It must be a guest or unsigned post (no `Author-Identity-ID`, or `attribution_verified = 0`). Signed posts can't be reassigned, because that would put someone's name on content they didn't sign.
3. **Which account:** the username resolves at write time to an approved, unretired identity of that name. If several keys share the name, use the one with the earliest approval. The record stores both the identity ID and the username as typed.
4. **Verified by the signed reassignment:** the operator's `author:` reply is signed, and that counts as verification (maintainer, 2026-12-20). A reassigned post gets `attribution_verified = 1` and counts toward the profile's claimed and verified counts. Who vouched stays on record: the post-author record names the operator, and so does the reply that carried it. If the reply is retracted, the post goes back to guest and unverified.
5. **Line parsing:** same rules as `title:`. Unquoted lines only, case-insensitive key, first match wins. `author:` with an empty value is ignored.
6. **Feature flag:** `FORUM_POST_AUTHOR_DIRECTIVE_ENABLED`, off by default. We turn it on for zenmemes.com.

## Approach and reuse

Copy the thread-subject path end to end. Each piece has a direct counterpart:

| Piece | Reuse from |
|---|---|
| `PostAuthorDirective` (line parser) | `Support/TitleDirective` |
| `PostAuthorDirectiveAuthority` | `Security/TitleDirectiveAuthority` (operator branch only) |
| `PostAuthorRecord` + parser, `CanonicalPathResolver::postAuthor()`, `CanonicalRepository::loadPostAuthor()` | `ThreadSubjectRecord`, its parser and path/loader |
| `LocalWriteService::postAuthorDirectiveRecord()` | `titleDirectiveRecord()` + `buildThreadSubjectRecord()` |
| Allowed path in `SignedPostTransaction` | add `post-authors` to the existing allowlist regex |
| Full rebuild: apply records **after** `linkPostAuthors` (otherwise the link step overwrites them) | `ReadModelBuilder` thread-subject derivation |
| Incremental: `applyPostAuthorWrite()` after a reply write | `IncrementalReadModelUpdater::applyThreadSubjectWrite()` |
| Catch-up and import | the `thread-subjects` entries in `ReadModelCatchUp` and `ContentImportPlanner` |
| "Still active" check (source reply exists, unretracted, hash matches) | `ThreadSubjectState::sourceActive` |

Record shape (as built; see the correction in the history below):

```
Record-ID: post-author-…
Created-At: …
Target-Post-ID: thread-… | reply-…
Assigned-Identity-ID: openpgp:…      (the new author)
Assigned-Username: …                 (as typed)
Author-Identity-ID: openpgp:…        (the operator, as in every other record)
Source-Post-ID: reply-…
Source-Post-SHA256: …
Reason: Author directive in reply
```

Docs: update "Repairing a post" in `docs/reference/agent_api.md` and the matching llms.txt text (agents: post the signed copy is no longer needed; ask an operator to reply `author: <you>`). Add the flag to the feature-flag reference. Profile post counts need no separate work because the rebuild recomputes them after the step that applies the records.

No new dependency, route or read-model column.

## Risks

- **Ordering in the rebuild.** If records are applied before `linkPostAuthors`, its `WHERE author_identity_id = …` update will undo them. The test below pins this.
- **Profile counts in incremental mode.** The incremental path has to bump the new author's claimed and verified counts. If it doesn't, they lag until the next rebuild. I'll check `applyThreadSubjectWrite`'s neighbours for an existing count refresh to call, and won't hand-roll one.
- **Prose that starts with `author:`.** Only an operator's reply on a guest post can trigger it, so the false-positive surface is tiny.
- **Wrong account.** An operator typo lands a post on the wrong person. Recovery is retracting the reply or writing a newer `author:` reply.

## Completion conditions and verification

- An operator replies `author: alice` to a guest thread. The thread, `get_post`, alice's profile and the Prompts page show alice as author. Incremental mode does this without a rebuild, and a full rebuild gives the same result.
- A non-operator's `author:` reply changes nothing and still posts as text.
- A signed post can't be reassigned.
- Retracting the directive reply puts the post back to guest. A newer directive replaces an older one.
- The reassigned post shows as verified, and the new author's verified counts go up by one. After a retraction, both go back.
- Flag off: nothing happens.
- Checks: `./v3 test --smoke` plus the new `PostAuthorDirectiveTest` and the touched `ThreadSubject*`/`ReadModel*` tests. Full suite not run (maintainer runs it). Any test that also fails on the base commit gets fixed as part of the work.

Starting revision: `f7421e1bd74470c4875d5328ba3dc252ec67ddd9` on `main` (2026-12-20). Branch on approval: `feat/guest_post_author`.

## Decisions (maintainer, 2026-12-20)

1. The directive word is `author:`.
2. Operators only for now. Members claiming their own posts is a later cycle.
3. The signed reassignment counts as verification (rule 4).

Approved for implementation, 2026-12-20.

## Dated execution history

- 2026-12-20T22:02Z: maintainer approval. Planning commit `c9fa8e9` on `feat/guest_post_author`.
- 2026-12-20T22:05Z: correction to the record shape, not a scope change: `Author-Identity-ID` names the operator who wrote the record, as it does in every other record family (the post records list and import planner read it as the record's author); the new author is `Assigned-Identity-ID` / `Assigned-Username`.
- 2026-12-20T22:10Z: built. Pieces, each copied from its thread-subject counterpart: `PostAuthorRecord` + parser, `CanonicalPathResolver::postAuthor`, `CanonicalRecordRepository::loadPostAuthor`, `SourcePathValidator`, `SignedPostTransaction` allowlist, `ArchiveRecordCatalog` + `ContentImportPlanner` (depends on target, source reply and assigned identity), `PostRecordList` (shows as "Author: name" on both posts), record page route; `Support/PostAuthorDirective`, `Security/PostAuthorDirectiveAuthority`, `ReadModel/PostAuthorState`; `LocalWriteService::postAuthorDirectiveRecord()` in all three reply write paths (plain `createReply` only when signed); flag `FORUM_POST_AUTHOR_DIRECTIVE_ENABLED` (off, site-mutable); `/llms.txt` and `agent_api.md` repair text follow the flag; [spec](../../specs/post_author_record_v1.md) and [concept](../../concepts/post_author.md).
- Decisions made while building (within scope): (1) Full rebuild: a new corpus phase `index_post_authors` runs before attribution and counts and rewrites `posts.author_identity_id`, so `link_post_authors` labels the post like any of that account's posts; moved posts count as verified. (2) Incremental: only the common case, a guest post's first move, is applied in place; moving back (a removed `author:` reply or target), moving off a named account, or a newer move to a different account throws, and the caller's existing rebuild fallback runs. (3) Catch-up treats a new post-author record as a reason to build again. (4) A move clears generated pages like a retraction does (`invalidateAllGeneratedPresentation(false)`), since it touches two profiles and every author list; moves are rare. (5) Name lookup: the account the name routes to when approved and unretired, else the first approved, unretired key with that name. (6) A post is "signed" for eligibility when it has a detached `.asc` beside it; bootstrap posts are excluded.
- Discovery: the test fixture's operator is named `guest`, so `author: guest` resolves to a real account; harmless, noted.

## Verification

- `./v3 test --smoke PostAuthorDirectiveTest FeatureFlagEvaluatorTest LocalWriteServiceTitleDirectiveTest ReadModelThreadSubjectsTest ReadModelResumeTest LlmsTxtRendererTest` and `./v3 test --smoke ContentImportPlannerTest ReadModelCatchUpTest SignedPostBundleValidatorTest SignedPostIdentityTest SignedPostTransactionTest ReactionRetractionTest ThreadActivityTest WriteApiSmokeTest CanonicalRecordParsersTest ImportInstanceCommandTest`: all passed. Full suite not run (maintainer runs it).
- `PostAuthorDirectiveTest` covers: directive parsing; an operator's signed reply (prepared-post path) moving a guest thread, with the record in the reply's commit, the post showing the account, verified, the account's counts up by one, the original file unchanged, and a full rebuild giving the same row and counts; a newer move to another account winning (via the rebuild fallback); deleting the newer reply restoring the older move and deleting both restoring guest; a non-operator, an unknown name, a signed target and an unsigned operator reply writing nothing; the flag off by default; parser rejections.
- `FeatureFlagEvaluatorTest` lists updated for the new flag.
- Not verified: the `create_signed_post` (quill.py) path end to end (it calls the same method as the prepared path); retraction through the signed retraction flow (deletion of the reply file was used, which is what retraction does to content); production.
