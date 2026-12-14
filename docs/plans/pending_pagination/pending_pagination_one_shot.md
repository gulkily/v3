Cycle: `v3/pending_pagination`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none (reads the existing `profiles` and `activity` tables with LIMIT/OFFSET and a COUNT; no table, column or index change)

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261211-B03](../../feedback/items/PF-20261211-B03.txt). The maintainer: "the page /users/pending is not paginated,, it's quite long on qdb.us (5000k+ pending)".

Authorization: the report, taken as a request to fix it through to a PR (2026-12-11). Scope: Users › Waiting page, its tab count, and callers that load the whole list only to count it. Excluded: `/api/pending_keys` (agent API, keeps returning all keys), bulk approve/reject, the order of the list, merge, deploy.

Outcome and work type: application change. Users › Waiting shows 100 keys per page with the site's usual Previous / Next / First page links (`?page=2`); the tab still says the total, e.g. "Waiting (5123)".

Approach and risks:
- `ProfileRepository::pendingDirectoryProfiles` gains optional `$limit` / `$offset` (default: all rows, so the API is unchanged); new `pendingDirectoryCount()` is a plain COUNT with the same WHERE.
- `UserAccessController::waiting` reads `page` through `PageNavigation::pageNumber`, fetches 101 rows to know whether a next page exists, and renders `partials/page_navigation.php` below the table.
- The Users directory tab count and the cockpit Keys check switch from `count(pendingDirectoryProfiles(...))` to `pendingDirectoryCount()`; same number, without the per-key subquery.
- `pending_approvals.js` counted the rows on the page for the tab; it now starts from the total (`data-pending-total`) and subtracts rows approved on this page.
- Risk: approving keys shifts later rows up a page, so a few can be skipped on Next; acceptable for a moderation queue (they show on reload). A page past the end shows the empty card with First page link.

Reuse decisions: `src/ForumRewrite/Pagination/PageNavigation.php` (`pageNumber`, `numbered`) and `templates/partials/page_navigation.php`, as used by Recent, Tags and Activity. No new component.

Completion conditions: with more than 100 waiting keys, /users/pending shows 100 rows, the full count in the tab, and a Next link; `?page=2` shows the rest with Previous; approving a row lowers the tab count by one from the total.

Concepts touched: none.

Verification and recovery plan: new test for paging on /users/pending; `./v3 test --smoke` plus the tests touching this page (QuillClientTest, KeyBootstrapTest, PrivateAccessConfirmationTest, OperatorCockpitTest, ApprovalSeedCommandTest); `php -l`, `node --check`, `git diff --check`, `./v3 feedback check`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/pending-pagination` from `origin/main` `c3e9a0b`.

Planning commit: 01a4a5b.

Dated execution history:
- 2026-12-11: intake; item filed; record written.
- 2026-12-11: implemented as planned. `ProfileRepository::pendingDirectoryProfiles` takes `$limit`/`$offset`; new `pendingDirectoryCount()`. `UserAccessController::waiting` pages 100 per page via `PageNavigation`; `templates/pages/users_pending.php` renders `partials/page_navigation.php` ("Waiting pages") and puts the total in the tab and in `data-pending-total`. Users directory tab and cockpit Keys check now use the count. `pending_approvals.js` counts the tab down from the total. Addition found while implementing: "No one is waiting." now depends on the total, not on this page's rows, so a page past the end doesn't claim the queue is empty.

Outcome: Users › Waiting shows 100 keys per page with Previous / Next / First page; the tab still shows the full count and drops by one per approval.

Verification:
- New `UserAccessTest::testWaitingListPagesAHundredKeysAtATime`: 150 extra waiting keys; page 1 has 100 rows and a link to `?page=2`, page 2 has the rest and Previous, page 9 has no rows, a hidden empty card and First page; the count matches on Waiting and on /users/.
- `./v3 test --smoke UserAccessTest QuillClientTest KeyBootstrapTest PrivateAccessConfirmationTest OperatorCockpitTest ApprovalSeedCommandTest UsersDirectorySortTest`: 601 run, 601 passed.
- `php -l` on changed PHP, `node --check public/assets/pending_approvals.js`, `git diff --check`, `./v3 feedback check`.
- Not verified: qdb.us itself, and the tab countdown in a browser (the JS change is small and syntax-checked). Full suite not run.
- Left as is: `/api/pending_keys` still returns every key, with the same per-key subquery.

Commit/merge/publication status: planning commit 01a4a5b; completion commit and PR follow; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-11.*
