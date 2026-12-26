# Profile reply links open the thread — one-shot

Cycle: `v3/profile_reply_links`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](profile_reply_links_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/profile_reply_links`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/profile_reply_links.md))

**Cycle estimate: 0.02** (retrospective 0.02)

Storage changes: none.

Status: implemented; next permitted action: maintainer review.

## Request and authorization

Original request, 2026-12-25 (maintainer): "these links should open thread page instead of item/post page, please" (screenshot: the Replies tab on a person's page; https://zenmemes.com/threads/thread-20261225034514-a82de1f2). Feedback: PF-20261225-F25.

Authorization: the maintainer's scheduled daily task picks one unclaimed, one-shot eligible backlog item and carries it to an open PR. Covers the branch, PR and claim post; not merge or deploy. Claimed in https://zenmemes.com/threads/thread-20261225075111-0d208ab5.

Why one-shot: one link target in one template, with the outcome stated by the maintainer and an existing page (Recent) that already does it.

## Outcome

On a person's page (`/user/<name>`), each row under Replies opens its thread at that reply (`/threads/<thread>#post-<reply>`) instead of the reply's own post page. A reply with no thread ID keeps its post page. The Threads tab already links to thread pages through `partials/thread_row.php` and is unchanged; so are the Forte person view and the profile (`/profiles/<slug>`) page.

## Approach and risks

- `templates/pages/username.php` linked each reply to `/posts/<id>`. The rows come from `AuthoredContentRepository::visiblePosts()`, which already selects `thread_id`, so the template builds the thread address itself.
- Reuse: the same address shape and fallback as `RecentPageController::present()` (thread at `#post-<reply>`, post page when the thread is unavailable); the thread page's `id="post-<reply>"` anchors already exist. No new markup, CSS or component.
- Risk: a reply whose root thread was retracted. Retracted posts are excluded by `visiblePosts()`, and a thread page with a retracted root still shows its replies, so the link stays useful.

## Completion conditions

- A reply row's link is `/threads/<thread_id>#post-<reply_id>`; with no thread ID it is `/posts/<reply_id>`.

## Verification plan

New `PersonPageReplyLinksTest` renders the template (fails before, passes after); smoke set. Full suite not run.

Starting revision and branch: `fix/profile-reply-links` from `origin/main` `09e9f0a`.

## Dated execution history

- 2026-12-25: `username.php` builds each reply's thread address. `PersonPageReplyLinksTest::testRepliesOpenTheirThreadAtTheReply` failed before the change ("Failed asserting that output contains ... /threads/...#post-...") and passes after; the fallback test passes both ways. The guest fixture in `LocalAppSmokeTest` has no replies, so the check went into its own test instead.

## Outcome

Delivered in the branch. Not yet seen on zenmemes.com.

## Verification

- `./v3 test --smoke PersonPageReplyLinksTest LocalAppSmokeTest::testApplicationRendersCoreRoutes FeedbackItemCheckTest`: 541 run, 541 passed. Full suite not run.
- Not verified in a real browser: the change is a link target only, with no visual change; the address shape is the one Recent already uses on zenmemes.com.

## Final review

Diff limited to `username.php`, the new test, this record, the debug log, the plans index, the ledger, the feedback item and the generated feedback index.

Commit/merge/publication status: completion commit on `fix/profile-reply-links`; not merged or deployed.

## Study history

- 2026-12-25 UTC, intake: **0.02** whole cycle. Exposure: the template and Claude's analysis reply were read before the estimate. Claude, single exposed rater.
- 2026-12-25 UTC, execution entry: **0.02** reaffirmed.
- 2026-12-25 UTC, closeout: retrospective scope assessment **0.02**. Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-25 UTC · Model: claude-opus-5-5*
