# The Toys page keeps the update status

Cycle: `v3/toy_status_cache`; Mode: one-shot; Record/index: this file, [plans index](../README.md); follows [toy_update_check](../toy_update_check/toy_update_check_one_shot.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_status_cache.md)

Extended estimates: disabled

**Cycle estimate: 0.20**

Status: built and verified on `feat/toy-status-cache`; next: the maintainer's word on merge and deploy.

Storage changes: none in the read model or records. One key in the operator's browser storage (`forum_toys_update_status`).

## Original request

2026-12-29: "for the toys update status, please make it cached?" Asked which of two changes was meant (the server keeps its answer longer; the device remembers the status), the maintainer chose "Both".

Feedback items: none matches (searched `docs/feedback/items/` for toys and Update).

## Authorization

The request and the answer above: build both and open a PR. Merge and deploy are the maintainer's.

## Outcome

- **Server.** The answer from a toy's repository is used again for one hour, where it was one minute.
- **Device.** An operator's browser remembers which toys show Update and when the server last checked. Opening the Toys page asks the server at most once an hour.
- **A saved copy of the page.** When the page comes from a copy older than what the device remembers, the rows follow the device's memory before the page is painted. A page newer than the memory wins, and the memory follows it.
- **After Update.** The device remembers that the toy is current, so an older copy of the page does not show Update again.
- **Reload asks now.** Reloading the Toys page checks at once, with the one-minute rule, so a version merged a moment ago can be found without waiting an hour.

Not included: checking on a timer; a control for checking; any change for visitors.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/ToyInstaller.php` | `checkedAt()`: the newest Checked-At it remembers |
| `src/ForumRewrite/Http/DeployController.php` | `toys_check` uses an hour; `fresh` uses the minute. The answer carries `checked_at` |
| `src/ForumRewrite/Http/ToysPageController.php`, `templates/pages/toys.php` | The list carries that time (`data-toys-checked`). It changes only when a check or an update happens, so two copies of an unchanged page are the same |
| `public/assets/toys.js` | The memory, the hourly rule, reload |
| `tests/ToyInstallerTest.php`, `tests/ToysPageTest.php`, `tests/browser/toy_update.mjs` | Follow |
| `docs/concepts/toy_pack.md` | Updating, changed |

## Risks

- **A new version is not seen for up to an hour.** Reload asks at once. Update still shows whenever nothing is known.
- **The memory and the page disagree.** Both carry the server's check time; the newer one wins. Equal times go to the memory, which is the case after pressing Update on an older copy.
- **Two operators.** The other operator's update gives the page a newer time, so the page wins on the next fresh copy.
- **Late interface changes.** The memory is applied when the script starts, before paint. After paint the page still only adds Update.

## Completion conditions

As an operator: open `/toys/` twice within the hour and the second opening sends no check. Reload sends one. A new version shows after reload. After Update, an older copy of the page shows no Update.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (Updating).

## Verification plan

`ToyInstallerTest`, `ToysPageTest`, `DeployPageTest`, the smoke set. `tests/browser/toy_update.mjs` and `toys.mjs`. Pending: production.

Starting revision: `b9cdb6bd1` on `main`. Planning commit: `98b221286`.

## Execution history

Built as planned. One addition: after Update the device asks again at the next opening, because a pack's other toys were updated with it.

## Verification

- `./v3 test --smoke ToyInstallerTest ToysPageTest DeployPageTest`: 557 passed. The full suite was not run.
- `tests/browser/toy_update.mjs` in Chromium, with the fixture pack and with the real train set: no check on a second opening within the hour; the rows follow a memory newer than the page, both ways; a newer page replaces the memory; reload sends `fresh` and finds a new version; after Update the memory holds the toy as current.
- `tests/browser/toys.mjs` in Chromium: passed.
- Not checked: a saved copy served by the worker on a real phone; Firefox and WebKit; production.

## Final review

Diff read for duplication and scope: `ToyInstaller.php`, `DeployController.php`, `ToysPageController.php`, `toys.php`, `toys.js`, three tests, the concept note and this record. Completion commit: `251810ff0`. PR: gulkily/v3#788.

## Study history

2026-12-29: intake and plan handoff **0.20**, scope v1, starting revision `b9cdb6bd1`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-29: closeout **0.20**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
