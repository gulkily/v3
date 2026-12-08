# Re-porting adds new comments

Cycle: v3/thread_port_update · One-shot · [Plans](../README.md)
Effort study: railspike-effort, P2, R1, scope v1
Storage changes: none. Matching uses the existing `posts.ported_from` and `posts.thread_id` columns.

**Cycle estimate: 0.15 projected**

Ilya asked (2026-12-08) for the Port HN / Port Lobsters bookmarklets to add new comments when a thread is ported again, instead of stopping at "Already ported". He asked to go straight to a PR. This is the follow-up agreed in the v3/thread_port review (2026-11-19): re-porting a thread updates it, new comments are matched by source comment ID, and edited or deleted source comments are left alone because posts can't be updated in place.

Reuse: the existing held port, preview page (`templates/pages/port.php`), Port button, and `LocalWriteService::createPortedThread` with its single-commit write, rollback, and per-post read-model update. The new `Port\PortedThreadLookup` replaces the duplicate root query that the controller and the writer each had. It also returns the thread's known source addresses, so both use one rule.

Behaviour: when the root was ported before, every port item whose `Ported-From` the thread already holds maps to that post. Each new item is written as a reply under its mapped parent, in one commit (`Add N new ported comments to <thread>`), with no second `#ported` label. With nothing new, nothing is written. The preview links the earlier thread and shows "N new comments to add" with an **Add new comments** button, or "no new comments" with only the link. Pages for the thread and for the existing parents are invalidated.

Out of scope: a comment-root port whose root sits inside an existing thread still makes a copy (the noted duplicate-check limitation from the review). A retracted ported comment loses its `ported_from`, so a re-port brings it back while it is still on the source site. That is recorded for `v3/thread_port_removal`.

*— Claude · 2026-12-08 UTC · Model: claude-opus-5-5*

## Verification

- `ThreadPortPageTest` (adds `testPortingAgainAddsOnlyTheNewCommentsUnderTheirParents`: three new comments land under an old comment, a new comment and the root; one label; the add is its own commit; resending the same file reports nothing new), `ThreadPortWriteTest`, and `ThreadPortRecordTest` all pass.
- The smoke set passes: 514 run, 0 failed. The full suite was not run.
- Not verified: a live re-port from Hacker News or Lobsters on a phone. That needs a deploy. The bookmarklets are unchanged, so no re-copy is needed.

*— Claude · 2026-12-08 UTC · Model: claude-opus-5-5*
