Cycle: `v3/rebuild_wait_page`; Mode: one-shot; Record/index: this file, [plans index](../README.md); predecessor: wait page design (PR #577, merged)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/rebuild_wait_page`; host ledger [rebuild_wait_page.md](../effort_ledger/rebuild_wait_page.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.10**
Status: implemented and committed; next: PR, then Ilya merges and runs `./v3 rebuild` or deploys.

Original request (2026-12-07, schema rebuild wait page chat): Claude noted that `./v3 rebuild` doesn't save the new wait page (only task-queue rebuilds and page-triggered rebuilds do) and offered "I can make `./v3 rebuild` refresh the wait page too, as a small one-shot change." On 2026-12-08 by voice, Ilya asked "isn't that done already?" and, told it wasn't, asked Claude to find and do work while he drives.

Authorization: the offered one-shot plus the 2026-12-08 instruction to take on tasks. Bounded to the manual rebuild command; no change to the wait page itself.

Outcome and work type: application change. After a successful `./v3 rebuild`, the saved wait page is refreshed the same way a task-queue rebuild refreshes it: detached, never failing or slowing the rebuild, off when `FORUM_WAIT_PAGE_AUTO_REFRESH=0`. Boundary: `scripts/rebuild_read_model.php`, `scripts/wait_page.php` usage text if needed, a test.

Approach and risks:
- Reuse `SavedWaitPage::startRefresh()`, the call `scripts/task_queue.php` already makes after a rebuild. Risk: a refresh failure hidden from the operator. Mitigation: the rebuild prints that a refresh started and names `./v3 wait-page status` to check it.
- Risk: tests spawning a background PHP. Mitigation: the test runner already sets `FORUM_WAIT_PAGE_AUTO_REFRESH=0`.

Reuse decisions: no new component; same detached refresh as the queue path.

Completion conditions: after `./v3 rebuild` on a host with no saved page, `./v3 wait-page status` shows "in use" a few seconds later.

Concepts touched: none in the inventory (saved wait page behavior already described by `scripts/wait_page.php`).

Verification and recovery plan: `./v3 test --smoke SavedWaitPageTest` plus a local `./v3 rebuild` followed by `./v3 wait-page status`. Recovery: `./v3 wait-page refresh` by hand, as before.

Starting revision and branch: `226a728f` on `fix/rebuild-wait-page`.
Planning commit: `e57d727f`.

Dated execution history:
- 2026-12-08: `scripts/rebuild_read_model.php` calls `SavedWaitPage::startRefresh()` after a successful rebuild and prints whether the refresh started; a failed rebuild skips it. `scripts/wait_page.php` usage now names `./v3 rebuild`.

Outcome: `./v3 rebuild` saves the wait page like queued rebuilds.
Verification:
- Local install: `./v3 wait-page status` said "none yet"; `./v3 rebuild` printed "Wait page: refresh started in the background"; status 8 seconds later said "in use (saved 2026-12-08T19:15:01Z)".
- `./v3 test --smoke SavedWaitPageTest`: 510 run, 510 passed. The full suite was not run.
- No new test: the runner sets `FORUM_WAIT_PAGE_AUTO_REFRESH=0`, so a rebuild test would only see the off path; the on path was checked by hand above.

Limitations: production not checked. On zenmemes.com the page is saved after the next `./v3 rebuild` or deploy-triggered rebuild; `./v3 wait-page refresh` still works by hand.

Study: one-shot completion 0.10 as estimated.
