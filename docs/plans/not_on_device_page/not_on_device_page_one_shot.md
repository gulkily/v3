Cycle: `v3/not_on_device_page`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Effort study: `railspike-effort`, protocol P2; ledger [not_on_device_page](../effort_ledger/not_on_device_page.md)

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261218-F02](../../feedback/items/PF-20261218-F02.txt). The maintainer, on his iPhone, offline, opening Tools → Deploy: "This message is not very helpful, in particular the 'what's on this device' link doesn't give a user-friendly page."

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-19): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Items ranked above it on `./v3 feedback list` were passed over: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change), PF-20261129-B07 is left with an open question, PF-20261218-B01 (flaky nav_cached_copy check) has no known cause yet, PF-20261104-B31 needs a choice between counting likes per key or per person, and PF-20261111-F10 needs a design choice about how prominent the Post button should be. Claimed in its own ZenMemes thread (zenmemes.com names no backlog claims thread). Excluded: merge, deploy.

Outcome and work type: UI copy. Offline, an address the installed app holds no copy of shows "Not on this device", a plain sentence that the page isn't saved and that the Board has what can be read and replied to now, "This page opens by itself when you're back online", and Board and Try again.

Approach and risks:
- Offline, `/threads/` is answered by the offline reader (`supportsOfflineNavigation` in `public/service_worker.js`), so the Board link already leads to the friendly list of saved threads. The "What's on this device" link went to `/offline/` (Offline Reading), the technical checks; it is removed rather than pointed at `/offline/reader/`, which would repeat the Board link.
- The address in code font is gone from the offline card. The Still loading card keeps its address (not part of this request), so `offline_missing.js` is unchanged.
- "yet" is dropped from the heading and the page title: pages such as Deploy are no-store and never kept (`keepable()`), so "yet" promised something that won't happen.
- "read and reply to" is true offline: the reader loads `inline_reply_form.js` and `outbox_compose.js`, and replies wait in the Outbox.
- PF-20261111-F34 (plain summary at the top of the Offline page) is left open; the not-on-device page no longer links there.

Reuse decisions: existing template, card and nav-link styles; no new component.

Completion conditions: the offline card names no address, links only Board and Try again, and the existing browser check still shows it for never-visited pages and reopens the address when back online.

Concepts touched: [not-on-device page](../../concepts/not_on_device_page.md) (scenario updated).

Verification and recovery plan: `./v3 test --smoke OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest`; `tests/browser/instant_taps.mjs`, whose not-on-device step now checks the plain sentence and the absent address; screenshots of `/offline/missing/` at 390 and 1280 px in Gloss, Light, Word97, Chicago, Midnight and Bubblegum. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/not-on-device-page` from `origin/main` `bf99393`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-19: picked by the daily scheduled task; claimed; implemented.

Outcome: the not-on-device page says what to do in plain words and no longer sends members to the technical Offline Reading page.

Verification: smoke set plus OfflineNavigationWorkerTest and OwaInstantLaunchWorkerTest, 580 passed. `instant_taps.mjs` passed every step, including both never-visited pages and the reopen when back online. Screenshots: no horizontal overflow in any of the six themes at either width; Board and Try again stay visible. Not checked: the installed app on an iPhone (needs a deploy and the maintainer's phone).

Final review: diff limited to the template, the controller's page title, the instant_taps check, the concept, this record, the ledger, the plans index, the UI copy checklist and the item.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

Attribution: Claude (Opus 5.5), 2026-12-19 UTC.
