Cycle: `v3/retracted_byline`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/retracted_byline`; host ledger [retracted_byline.md](../effort_ledger/retracted_byline.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Storage changes: none

Status: planned; next permitted action: implement as recorded below.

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

Planning commit: pending (this file, the index link).

Dated execution history:
- 2026-12-11: intake from the item; record written before implementation.

Study history:
- 2026-12-11 UTC, intake 0.1 (the item's batch rating, read before inspection). Entry and scope v1 **0.15** after reading the six display places, the thread page's run logic and the retraction tests: more places than the item names (paned views, composer, runs). Single exposed Claude rater.

Outcome: pending.

Verification: pending.

Final review: pending.

Commit/merge/publication status: pending.

Attribution: Claude, 2026-12-11 UTC.
