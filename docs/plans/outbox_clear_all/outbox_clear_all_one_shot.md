Cycle: `v3/outbox_clear_all`; Mode: one-shot; Record/index: [plans index](../README.md). Builds on [`v3/offline_outbox`](../offline_outbox/offline_outbox_step1_solution_assessment.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/outbox_clear_all`; host ledger [outbox_clear_all.md](../effort_ledger/outbox_clear_all.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (another session), then maintainer review.

Original request: feedback item [PF-20261111-F24](../../feedback/items/PF-20261111-F24.txt), "Clear the Outbox from the UI": "There's no way to clear the Outbox through the interface." Sources (not read; zenmemes.com unreachable from this session): https://zenmemes.com/posts/thread-20261108230824-39d176c6, https://zenmemes.com/posts/reply-20261108230930-510bd857. The 2026-12-11 backlog sweep noted it as partly built: the Outbox has per-item Discard and Remove (`public/assets/outbox.js`) but no way to clear everything at once. The runbook says the same: "This MVP does not yet provide ... bulk clear confirmation" (`docs/runbooks/offline_reading.md`).

Authorization: Maintainer Ilya, 2026-12-11: picked this item from a ranked backlog list ("These all sound good to me."), asking for one PR per item. Authorizes one-shot work through an open PR; not merging or deploying. This session commits on `feat/outbox-clear-all`; another session pushes and opens the PR. Excluded: claims and thread replies (zenmemes.com unreachable), read-model schema, dependencies, changes to per-item actions, export, draft editing.

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application change. On Tools → Outbox, one **Clear all** button under the list removes every Outbox item on this device in one action, after the browser's own confirm() names how many items will go. The button is hidden while the Outbox has nothing it can remove. Items in the `sending` state stay, exactly as per-item Discard is not offered for them; the confirm count excludes them.

Approach and risks:
- Per-item Discard/Remove call `forumOutboxStorage.remove(id)` and are offered for every state but `sending` (an in-flight delivery would otherwise save its result over a deleted record). Clear all applies the same rule.
- Add `forumOutbox.canDiscard(item)` (state is not `sending`) to `outbox_store.js`, so the rule is in one testable place, and `forumOutboxStorage.discardAll()` to `outbox_storage.js`: one readwrite transaction that walks the store with a cursor and deletes every item `canDiscard` allows, resolving with the number removed. Deciding inside the transaction means an item a background send moved to `sending` after the page rendered is kept, not deleted under it.
- Considered: reuse the existing `forumOutboxStorage.clear()` (`store.clear()`). Rejected: it deletes `sending` items too. Considered: call `remove(id)` per listed item. Rejected: N transactions can stop half way and decide from a list that may be stale.
- Failure: the status line shows a short message with a next step, and the shared `ForumFailureDetails` (`public/assets/failure_details.js`) adds the closed, copyable Details naming the step `outbox clear all`. The clear has a time limit (IndexedDB open can stall when another tab blocks it) that names the step. The button re-enables.
- Risk: data loss on a mistaken press. Mitigated by confirm() with the count, and by keeping `sending` items. Residual race shared with per-item Discard: a send that has read a `queued` item but not yet saved `sending` can re-save it after the clear. Not widened here.

Reuse decisions: page template `templates/pages/outbox.php` (a hidden button in the existing card, server HTML static, shown by `outbox.js` after the list loads, as the status line already changes after load); button row class `compose-form-actions` used by the per-item actions; `window.confirm` as in `post_retraction.js` and `browser_signing.js`; storage `useStore`-style transaction in `outbox_storage.js`; `ForumFailureDetails.show/clear`, added to the page's script list in `ToolsPageController::outbox()` (the service worker caches the page's `/assets/` scripts from its HTML, so it is cached for offline use). No new CSS.

Completion conditions: on `/tools/outbox/` with items saved, Clear all appears; pressing it asks "Discard N Outbox items?" (singular for one); OK removes every non-sending item and the page shows the empty status; Cancel removes nothing. With an empty Outbox, or only sending items, the button is hidden. A storage failure shows the message and Details; the button works again. Recovery: revert the commit.

Concepts touched: [Outbox](../../concepts/outbox.md), changed (a bulk action on the page); the entry's sources already name the touched files; no inventory change beyond that, to be rechecked at closeout.

Verification and recovery plan: `./v3 test --smoke LocalAppSmokeTest OfflineOutboxStateTest OfflineOutboxStorageTest OfflineOutboxPresentationTest` with new tests: the page renders the hidden Clear all control and loads `failure_details.js`; a node test of `canDiscard`; a node test of `discardAll` against a small in-memory IndexedDB stand-in (no dependency) that keeps `sending` items and reports the count; a node check that `outbox.js` confirms with the count before discarding. `php -l`, `node --check`, `git diff --check`, `./v3 feedback index`, `./v3 feedback check`. Not available here: a real browser (no Chromium), so the rendered page, the confirm dialog, theme fit and the failure Details are not exercised visually; recorded as unverified. Full suite not run.

Starting revisions and branch: `feat/outbox-clear-all` from `origin/main` `0229a6c`.

Planning commit: `fa7eef866` (plan only, before any implementation).

Dated execution history:
- 2026-12-11: intake; record written and committed before implementation (fa7eef866).
- 2026-12-11: implemented as planned. `forumOutbox.canDiscard` in `outbox_store.js`; `forumOutboxStorage.discardAll(timeoutMs)` in `outbox_storage.js` (own cursor transaction; refuses to run if `canDiscard` is missing, so a stale cached `outbox_store.js` can never delete a send in progress; a record too damaged to validate is discarded unless it says `sending`; 10 s default limit). The template gets `<p data-role="outbox-clear-row" hidden>` with the button; a plain `<p>` because `.compose-form-actions` sets `display: flex`, which would override `hidden`. `outbox.js` counts discardable items on each render, shows or hides the row, confirms "Discard N Outbox item(s)?", calls `discardAll`, reloads; on failure it re-enables the button, sets the status line and shows `ForumFailureDetails` under it (cleared on the next render). `failure_details.js` added to the Outbox page's scripts. Per-item actions unchanged.
- 2026-12-11: docs: the runbook's "does not yet provide ... bulk clear confirmation" line now names Clear all; the Outbox concept's Limits says Discard, Remove and Clear all never delete an item being sent.

Study history:
- 2026-12-11 UTC, intake and execution entry, scope v1. Projected whole cycle 0.1, R1/P2, single exposed Claude rater, after reading the Outbox page, its scripts and tests and the item's 0.1 estimate (inspection preceded the score).

- 2026-12-11 UTC, closeout. Retrospective 0.12; delivered as scoped, no revisions or split. The storage transaction with its time limit and Details, and a fake-DOM page test, took a little more than the button alone. Active work time not measured. Maintainer fit judgment pending.

Outcome: Tools → Outbox shows **Clear all** under the list whenever it holds an item that is not being sent. Pressing it asks "Discard 3 Outbox items?" (or "1 Outbox item"); OK removes them in one transaction and the page shows the remaining items or the empty status; Cancel removes nothing. Items being sent stay, decided inside the transaction. A failure or a stall past 10 s shows a short message with the next step and a copyable Details naming `outbox clear all`. Limitation, shared with per-item Discard: a send that has read a queued item but not yet saved it as `sending` can save it back after the clear.

Verification:
- `./v3 test --smoke LocalAppSmokeTest OfflineOutboxStateTest OfflineOutboxStorageTest OfflineOutboxPresentationTest OfflineNavigationWorkerTest`: 540 run, 540 passed. New: `OfflineOutboxStateTest::testEveryStateButSendingCanBeDiscarded`; `OfflineOutboxStorageTest::testDiscardAllKeepsItemsBeingSentAndCountsTheRest` (in-memory IndexedDB stand-in: keeps the `sending` item, counts 4 removed including a damaged record, aborted transaction rejects with the storage message and `step: outbox clear all`, a stalled open times out naming the step); `OfflineOutboxPresentationTest::testClearAllConfirmsTheCountAndIsHiddenWhenNothingCanGo` (fake DOM: hidden when empty and when only a send is in progress, Cancel discards nothing, OK discards and hides the row, singular prompt). `LocalAppSmokeTest::testOutboxRouteIsAvailableFromToolsWithLocalStorageAssets` asserts the hidden control and the `failure_details.js` asset. The page test was checked to fail with the confirm removed.
- `php -l` on the template and controller, `node --check` on the three scripts, `git diff --check`, `./v3 feedback index`, `./v3 feedback check` (0 problems).
- Not verified: a real browser (no Chromium here): the rendered button in each theme and on a phone, the native confirm dialog, real IndexedDB, the failure Details on the page. No screenshots. Full suite not run.

Final review: diff limited to the Outbox page template, its controller's script list, the three Outbox scripts, their four test classes, the runbook paragraph, the Outbox concept entry, this record, the index, ledger, debug log and the item. No new CSS, dependency, schema, navigation destination or deployment change. The unused `forumOutboxStorage.clear()` is left as it was.

Commit/merge/publication status: planning commit fa7eef866; completion commit pending at the time of writing (see the PR); not pushed, merged or deployed.

Attribution: Claude, 2026-12-11 UTC.

*Claude · 2026-12-11 UTC*
