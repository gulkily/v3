Cycle: `v3/retracted_byline`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/retracted_byline`; host ledger [retracted_byline.md](../effort_ledger/retracted_byline.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (the lead session), then maintainer review.

Original request: feedback item [PF-20261104-B28](../../feedback/items/PF-20261104-B28.txt), "Retracted placeholder leaks author and time": "The deleted-post placeholder's timestamp and username are leaks. Remove the reported metadata exposure from that display." Its notes: preserve the content-free retraction-record requirement; do not erase durable evidence arbitrarily. Source: https://zenmemes.com/posts/thread-20261103171555-df9abb66 (not read: zenmemes.com is unreachable from this container).

Authorization: Maintainer Ilya, 2026-12-11: picked this item from a ranked backlog list ("These all sound good to me."), asking for one PR per item. Authorizes one-shot work through an open PR; not merging or deploying. In this session pushing and opening the PR are left to the lead session; no claim or thread reply can be posted.

Outcome and work type: application change (display only). Wherever a retracted post's placeholder ("This post was retracted by its author." / "…by an operator.") is shown, no author name and no time is shown with it, in visible text or in data attributes: the thread page (reply cards and the root card), the post page (its card), the paned (Forte) views and the reply composer opened from a retracted post's Reply. The post's anchor (`id="post-…"`, `data-post-id`, `#` permalink) stays, so links and reply trees keep working. The retraction record, its receipt, the read model and `/api/get_post` are unchanged.

Approach and risks:
- Placeholder cards drop the byline (`$rowMeta` author and date), `data-author`, `data-time`, `data-heat` (an age bucket from the post's time) and the agent-authored marks (`agent-authored-post` class, `data-agent-authored`, "Agent-authored reply", the paned AGENT badge), since each names or dates the author.
- On the thread page, a retracted post never joins or extends a same-author run (like a pledge row today). Otherwise a retracted post would merge into its author's run, or the run's byline would sit under the placeholder, both of which say who wrote it.
- The reply composer for a retracted parent titles itself "Reply" and shows the placeholder in place of the parent's byline and empty body.
- Considered: clearing `author_label`/`created_at` in the read model for retracted posts. Rejected: a read-model change, out of this cycle's bounds, and the continuation and reply-tree logic reads those fields.
- Considered: removing `Author:`/`Created-At:` from `/api/get_post`. Left out: an API contract agents read; not the reported display. Named as a follow-up.
- Risk: a retracted post whose run was merged now stands alone, so a same-author post right after it shows its own byline. Intended.

Reuse decisions: the existing placeholder partial `templates/partials/retracted_post_notice.php` and `RetractedPostNotice::text()` (also used for the composer); the existing `$isRetracted` checks in `templates/partials/post_card.php` and `templates/partials/thread_root_card.php`; the pledge-row run exclusion in `templates/pages/thread.php` (`$isPledgeRowPost`) is extended with the same pattern; `templates/partials/paned_thread_reply_tree.php` and `templates/partials/paned_board_content_article.php` keep their placeholder markup. No new CSS, components or payloads. Tests extend `WriteApiSmokeTest::testRetractedRootShowsPlaceholderOnPermalinkKeepsRepliesAndLeavesBoard` (real retraction, full pages) and add a fragment test `tests/RetractedPlaceholderMetadataTest.php` in the style of `ThreadRootCardRepeatedTitleTest`.

Completion conditions: after a real retraction, `/threads/<id>`, `/posts/<id>` and `/forte?selected=<id>` show the placeholder with no author name, `<time>`, `data-author`, `data-time` or `data-heat` on its card, and the anchor `post-<id>` is present; a same-author reply right after a retracted root is not merged into it; `/compose/reply?parent_id=<retracted>` shows no author or date. Recovery: revert the commit.

Concepts touched: [Post retraction](../../concepts/post_retraction.md), changed: one dated line on what the placeholder shows.

Verification and recovery plan: `./v3 test --smoke RetractedPlaceholderMetadataTest WriteApiSmokeTest::testRetractedRootShowsPlaceholderOnPermalinkKeepsRepliesAndLeavesBoard` plus the other retraction rendering tests in `WriteApiSmokeTest` that assert placeholder pages, `php -l` on the touched templates, `git diff --check`, `./v3 feedback index`, `./v3 feedback check`. The reported condition (byline beside the placeholder) is replayed by rendering the pages after a real retraction in the test. No browser here: themes (bubblegum's window title reads `data-author`; thermal reads `data-heat`) are checked by reading their scripts and CSS only. Full suite not run.

Starting revisions and branch: `fix/retracted-byline` from `origin/main` `0229a6c`.

Planning commit: `f9369866f` (this record and its index link, before any implementation).

Dated execution history:
- 2026-12-11: intake from the item; record written and committed before implementation (f9369866f).
- 2026-12-11: implemented as planned. `post_card.php` and `thread_root_card.php` decide `$isRetracted` first; a retracted card has no byline, no `data-author`, `data-time` or `data-heat`, and `$isAgentPost` is false, so no agent class, attribute or label. `thread.php`'s run test returns false when either post is retracted. The paned reply tree skips its author · time line and AGENT badge, the paned root skips "From:" and its time, and the reply composer titles itself "Reply" and shows `RetractedPostNotice::text()` for a retracted parent.
- 2026-12-11: discovery: same-author runs merge only with `FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED` (off by default), so the end-to-end test switches it on around its body.
- 2026-12-11: discovery (correction of method, not scope): checking that the tests fail without the change via `git stash` collided with another worker's worktree, because worktrees share one stash stack. This branch's change came back from a read-only diff; the other worktree's uncommitted work, taken by the pop, was saved to `/home/user/wt/stash-collision-llmstxt-prefilled-links.patch` (outside the repository) and reported to the lead. The other worktree was not touched. Later checks used `git diff > patch` and `git checkout`.
- 2026-12-11: checked and left alone: thread lists, Recent, profiles and search already exclude retracted threads and posts; the offline snapshot excludes them; `title_author` is cleared on retraction; bubblegum's collapsed-window title falls back to a heading when `data-author` is missing, and thermal's heat colours fall back to the neutral rule when `data-heat` is missing.

Study history:
- 2026-12-11 UTC, intake 0.1 (the item's batch rating, read before inspection). Entry and scope v1 **0.15** after reading the six display places, the thread page's run logic and the retraction tests: more places than the item names (paned views, composer, runs). Single exposed Claude rater.

Study closeout: 2026-12-11 UTC, retrospective **0.2**; delivered as scoped v1, no split. Above entry for the flag-gated run test and the stash recovery. Active work time not measured. Maintainer fit judgment pending.

Outcome: a retracted post's placeholder, on the thread page (reply and root cards), the post page, both paned views and the reply composer opened from its Reply, shows no author name, date or time, and its card carries no `data-author`, `data-time`, `data-heat` or agent marks. A retracted post never joins or extends a same-author run, so no neighbouring byline speaks for it. The `post-…` anchor, `data-post-id` and `#` permalink stay. The retraction record, receipt and read model are unchanged.

Follow-ups (not built, outside the reported display): `/api/get_post` still lists `Author:` and `Created-At:` for a retracted post; the post page's advanced facts table still links the author's public key; the downloadable read-model file still stores the author and time (a read-model change, for the maintainer).

Verification:
- `./v3 test --smoke RetractedPlaceholderMetadataTest ThreadRootCardRepeatedTitleTest RetractedLeafFilterTest PostSignalsTemplateTest PostActionThemeTest LocalAppSmokeTest::testThreadMergesSameAuthorQuickRepliesIntoContinuations PledgeCampaignTest::testEachPledgeIsOneClosedRowAndRowsNeverJoinARun PledgeCampaignTest::testCampaignRepliesShowAShortBylineAndKeepTheirButtonsInMore` plus `WriteApiSmokeTest::` `testRetractedRootShowsPlaceholderOnPermalinkKeepsRepliesAndLeavesBoard`, `testOperatorRetractionCapturesAccountEvidenceAtAcceptance`, `testSameAccountQuoteAndReplyNoticesShareAcceptedAttribution`, `testRetractedPostProseIsAbsentFromEveryServedSurface`, `testRetractControlAppearsOnlyForTheAuthorOfAnUnretractedPost`, `testRetractionEndToEndKeepsRepliesRejectsOthersAndSurvivesReimportOfTheOriginalArchive`, `testOperatorRetractsGuestPostAndOthersCannot`, `testAuthorRetractionSuppressesThreadAndRejectsNonAuthorAndBadSignature`: 536 run, 536 passed.
- The new tests fail on the unmodified templates: `RetractedPlaceholderMetadataTest` 4 of 5 (the unretracted control passes), and the extended `WriteApiSmokeTest` case fails without the template changes, without `thread.php`'s run change, without the composer change and without the paned root change, each checked separately.
- `php -l` on the six touched templates, `git diff --check`, `./v3 feedback index`, `./v3 feedback check` (0 problems).
- The reported condition (author and time beside the placeholder) is replayed by rendering the pages after a real signed retraction in the test. Not verified: a real browser, phone and desktop, themes (no headless browser here); the source thread could not be read or answered (zenmemes.com unreachable). Full suite not run.

Final review: diff limited to the six templates, the two tests and `tests/run.php`, this record, its debug log, the index, ledger, the concept line and the item. No CSS, script, dependency, schema or deployment change. Storage changes: none.

Commit/merge/publication status: planning commit f9369866f; completion commit pending at the time of writing (see the PR); not pushed, merged or deployed.

Attribution: Claude, 2026-12-11 UTC.
