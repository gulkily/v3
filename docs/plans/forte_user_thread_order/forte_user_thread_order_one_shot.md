# Forte Users: list a user's threads by the date shown

Cycle: v3/forte_user_thread_order
Debug mode: enabled by the checkout marker
Effort study: railspike-effort, R1, P2. [Ledger](../effort_ledger/forte_user_thread_order.md)
Extended estimates: enabled (no separate stages or options in this cycle)
**Cycle estimate at intake: 0.03** (single exposed Claude rater; `AuthoredContentRepository::visibleThreads()` and its three callers were read before this estimate).
Storage changes: none

## Request and authorization

On 2026-12-31 the maintainer sent a screenshot of the user preview at `/forte/users/` where "todo: history page…" (1 day ago) is listed above "testing new write" (6 hours ago). This was reported back as a defect and he replied "please do the bugs as 4 one-shots". Sibling cycle: [key history link](../forte_user_key_link/forte_user_key_link_one_shot.md). No matching item surfaced in `docs/feedback/items/`.

## Cause

`AuthoredContentRepository::visibleThreads()` orders by `threads.last_activity_at`. The Forte preview (`templates/partials/paned_user_detail_pane.php`) and the Forte username page (`templates/pages/forte_username.php`) print `root_post_created_at` beside each title. A thread with a recent reply therefore sits above a newer thread while showing an older date.

## Outcome

In the Forte user preview and on `/forte/user/<name>`, threads are listed newest-created first, so the list order matches the dates shown.

## Decision

Change the order, not the date shown: the list is "threads this user started", and the Posts list under it is already by creation date. Ordering uses `threads.root_post_created_at`, which the read model already holds.

## Reuse

Extend `visibleThreads()` with an optional `$newestCreatedFirst` argument that only switches the `ORDER BY`; the two Forte callers pass it. `ProfilePageController` (standard profile page) keeps the current order: it is a different surface and was not reported. No new query, markup, CSS or script.

## Out of scope

List length in the preview (separate one-shot). The standard profile page's order.

## Risks and verification

- Risk: a caller relying on activity order. The default is unchanged, so only the two Forte callers change.
- `UserAccessTest`: two threads where the older one has the later activity; the preview lists the newer-created one first.
- `./v3 test --smoke UserAccessTest`. Full suite not run.

Concepts touched: Forte users view (user detail pane), Forte username page. No inventory change proposed.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

Planning commit: 629c23435f26b6eb5c5e238128e10ee97dff3842

## Verification and outcome (2026-12-31)

- Changed: `visibleThreads()` takes `$newestCreatedFirst`; `ForteContentAndUserDetailApiController::userDetail()` and `ForteProfileController::username()` pass it. New test `UserAccessTest::testForteListsAUsersThreadsByTheDateShown`.
- Passed: the new test fails on the unchanged source and passes with the change.
- Passed: `./v3 test --smoke UserAccessTest`, 542 run, 542 passed. The full suite was not run.
- Inapplicable: `ProfilePageController` keeps the default order (unchanged argument).
- Pending: no browser check was made in this workspace. The reported condition (ilyag's preview on zenmemes.com) needs a look after deploy.
- Execution entry estimate reaffirmed at 0.03. Closeout retrospective: **0.03**. No scope changes. Maintainer judgment pending.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
