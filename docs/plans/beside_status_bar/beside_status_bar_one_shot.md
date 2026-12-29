# Beside pane above the status bar

Cycle: `v3/beside_status_bar`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [beside_status_bar](../effort_ledger/beside_status_bar.md)

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, on zenmemes.com, 2026-12-29): "bug: in midnight/word97 themes, the beside frame overlaps the statusbar" (screenshot) https://zenmemes.com/threads/thread-20261229001732-f0822d95 (PF-20261229-B04).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-29): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Claimed in https://zenmemes.com/threads/thread-20261229075249-066ea56c. Excluded: merge, deploy.

Outcome and work type: application, CSS. In Midnight and Word97 the Beside pane ends above the fixed status bar instead of running under or over it. Other themes are unchanged.

Approach and risks:
- `public/assets/theme-midnight.css`, `public/assets/theme-word97.css`: each sets `--status-bar-height: 2.2rem` on its `:root` and uses it for the space the body already reserves below the page (was a literal 2.2rem).
- `public/assets/open-beside.css`: `.open-beside` goes from `bottom: 0.5rem` to `bottom: calc(var(--status-bar-height, 0px) + 0.5rem)`. Without a status bar the fallback keeps 0.5rem.
- `public/assets/site.css`: the phone app shell, which hides these status bars, also sets the variable to 0 on the body, next to the existing `padding-bottom: 0`.
- `open_beside.js` needs no change: it sets only the pane's top, and stacked frames take their height from `pane.clientHeight`.
- Risk: a theme other than these two gaining a status bar later without the variable. The variable sits next to the padding it replaces, so a copy of either theme carries it.

Reuse decisions: the existing `.open-beside` rule and the themes' own status bar rules; one custom property shared by them. No new markup or behavior.

Completion conditions: in Midnight and Word97 the pane's bottom edge is at or above the status bar's top; `tests/browser/open_beside.mjs` checks it; PF-20261229-B04 updated.

Verification and recovery plan: `tests/browser/open_beside.mjs` (with screenshots), `tests/browser/beside_stack.mjs`, the smoke set. Recovery: revert the commit.

Starting revision and branch: `fix/beside-status-bar` from `origin/main` `3544e23`.

Dated execution history:
- 2026-12-29: implemented as planned in one pass.
- 2026-12-29: `open_beside.mjs` already failed on main, before this change, at "the main page is not refreshed (known limitation)". Since bad373d (2026-12-28, in-place replies came back) a reply posted in the pane stays in place, and reply_continuation.js's storage listener also shows it on the main page when that page is the same thread. The test now expects both: the main page shows the reply, and the like check waits for the pane's sent card to become the rendered post instead of waiting for a reload that no longer happens.

Outcome:
In Midnight and Word97 the Beside pane stops 0.5rem above the status bar.

Verification:
`PLAYWRIGHT_MODULE=... node tests/browser/open_beside.mjs <shots>` (headless Chromium): ok, including the new check for both themes at 2048 px; screenshots of every theme at 2048 and 1280 px looked at for Midnight and Word97 (pane ends above the bar). `node tests/browser/beside_stack.mjs`: ok. `./v3 test` (smoke set): 534 passed. Full suite not run. Not checked: Firefox, a real Windows desktop, zenmemes.com.

Final review:
Diff limited to the three stylesheets and site.css's app-shell rule, the browser test, the item file, this record, the plans index and the ledger. Themes: Midnight and Word97 changed; every other theme has no `--status-bar-height` and keeps `bottom: 0.5rem`. Roles: any viewer with Beside on. No navigation destinations, so no icon changes.

Commit/merge/publication status: implementation commit in this branch; PR follows; not merged or deployed.

*— Claude · 2026-12-29 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
