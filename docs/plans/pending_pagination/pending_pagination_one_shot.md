Cycle: `v3/pending_pagination`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none (reads the existing `profiles` and `activity` tables with LIMIT/OFFSET and a COUNT; no table, column or index change)

Status: planned; next permitted action: implement.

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

Planning commit: pending.

Dated execution history:
- 2026-12-11: intake; item filed; record written.
