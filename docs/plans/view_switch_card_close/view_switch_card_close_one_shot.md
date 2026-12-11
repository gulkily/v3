Cycle: `v3/view_switch_card_close`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/view_switch_card_close`; host ledger [view_switch_card_close.md](../effort_ledger/view_switch_card_close.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.12**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (another session), then maintainer review.

Original request: feedback item [PF-20261209-B03](../../feedback/items/PF-20261209-B03.txt), "The view-switch failure card has no Close button": "this dialog needs a close button also" (screenshot of the card with Retry and Details). Attached 2026-12-10, the maintainer on another screenshot: "We already discussed additional data, where is it? Needs a close button. Still don't understand what this is about, site seems to work fine otherwise." Claude's analysis (reply-20261209051936-9c7a903d, reply-20261209222142-3d4bca52): Close is safe because `failed()` in `public/assets/layer_switch.js` restores the previous view cookie before `report()`; the card means `/layer.css` failed to load and the old view was kept, which the message could say plainly instead of "Couldn't change the view"; the screenshots' Details lacked the Dec 8 Page, Stylesheet and Probe lines, so those tabs ran the older script. Sources: https://zenmemes.com/threads/thread-20261209033859-cad4b968, https://zenmemes.com/posts/reply-20261209051936-9c7a903d, https://zenmemes.com/threads/thread-20261209213555-5f5dea1f, https://zenmemes.com/posts/reply-20261209222142-3d4bca52.

Authorization: the maintainer (Ilya) picked this item from a ranked backlog list on 2026-12-10 and asked for each pick to be taken to a PR. The brief adds: Close only hides the card and drops the pending retry; the message says plainly what happened (the new view's stylesheet didn't load, so the page kept the current view), short, per the UI copy and error-message rules; keep the Details disclosure; reuse existing button styles; check themes that style the card. Scope: the card's markup in `templates/layout.php`, `public/assets/layer_switch.js`, tests, the layer-setting concept line, this record, the index, ledger, debug log and the item. Excluded: why `/layer.css` fails on the reporter's devices (the "additional data" question is answered by the Dec 8 Details lines, which those tabs did not have yet), merge, deploy, pushing and opening the PR (another session does that), the thread reply.

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application change (UI). The view-switch failure card has a Close button beside Retry. Close hides the card and forgets the retry; the page stays in the view it already shows, and the saved choice was already put back. The message says what happened in plain words, by case:
- a switch (this tab's or another tab's) whose styles failed: "The new view's styles didn't load, so the page kept the current view. Retry or reload the page."
- the first load of the page: "This view's styles didn't load, so the page shows the default view. Retry or reload the page."
- a browser that didn't keep the setting (`CookieError`): "This browser didn't save the new view, so the page kept the current one. Retry or reload the page."
Details, Copy and the Details lines stay as they are.

Approach and risks:
- Markup: one more `<button type="button" data-layer-close>Close</button>` after Retry, a plain button like Retry itself (and like the Close in `templates/partials/sqlite_dialog.php` and `post_analysis.js`), so the card's existing button styles apply in every theme. The message `<p>` gets `data-layer-message`; its server text is the switch case, since the card is hidden until a failure and every view of it is set by `report()` before it shows (first paint is unaffected).
- Script: `report()` sets the message from the trigger and error name, before it unhides the card. A Close handler sets `failure.hidden = true` and `retry = null`. A later failure shows the card again, as now; a later success hides it, as now.
- Considered: a × corner button like `paned-dialog-close`. Rejected: those belong to dialogs with their own CSS; a word button beside Retry needs no new CSS and reads the same on every theme.
- Considered: naming `/layer.css` in the message. Rejected per the error-message rule (no internals in the message); the Details already carry `Step: layer stylesheet` and the `Stylesheet:` URL.
- Risk: the message must match the case. The three cases come from fields `report()` already receives (`error.trigger`, `error.name`).

Reuse decisions: the card (`templates/layout.php` `.layer-failure`, styled only in `public/assets/site.css`; no theme CSS or theme script names it, checked with grep across `public/assets`), its `report()`/`retry` state in `public/assets/layer_switch.js`, the plain button pattern of Retry. Tests: `LayerSettingTest::testLayerStylesheetRouteAndPageLinkFollowTheFlagOnAnySite` already renders a page with the card and gets assertions for the message and Close; `tests/browser/layer_switch.mjs` gets the Close and message steps.

Completion conditions: on a page with the layered interface on, when a view switch's stylesheet fails, the card shows the switch message with Retry, Close, Reload and a closed Details; Close hides it, the working view stays, and Retry is no longer armed; a later switch that fails shows the card again. The first-load failure and the cookie failure show their own messages. Recovery: revert the commit.

Concepts touched: [Layer setting](../../concepts/layer_setting.md), changed (the failure card offers Close and names the case).

Verification and recovery plan: `./v3 test --smoke LayerSettingTest`, `php -l templates/layout.php`, `node --check` on the script and the browser test, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. `node tests/browser/layer_switch.mjs` replays the failure (aborted, 404, timeout and first-load) if a Chromium is available here; otherwise unverified in a browser, and the reported condition (a real `/layer.css` failure on the reporter's device) stays unreplayed. Full suite not run.

Starting revisions and branch: `fix/view-switch-card-close` from `origin/main` `756ed5a`.

Planning commit: `4a0ec90` (plan only, before any implementation).

Dated execution history:
- 2026-12-10: intake; record written and committed before implementation (4a0ec90).
- 2026-12-10: implemented as planned, with one change to the markup plan: Retry and Close sit in the shared `button-row button-row-natural` row (as on post cards), because the site's base `button` rule is full width and two stacked full-width buttons made the card taller for no gain. This makes Retry natural width too. Still no new CSS; themes that style `.button-row` apply.
- 2026-12-10: `report()` sets `[data-layer-message]` from a new `summary(error)` (page load, `CookieError`, otherwise a switch) before it unhides the card. The Close handler sets `failure.hidden = true` and `retry = null`; nothing else, since the saved choice is already back (or never changed).
- 2026-12-10: concept [Layer setting](../../concepts/layer_setting.md) updated: the card says what happened and offers Close.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.12, R1/P2, single exposed Claude rater, after reading `layer_switch.js`, the card markup, its CSS and its browser test (inspection preceded the score).
- 2026-12-10 UTC, closeout. Retrospective 0.12; delivered as scoped (the shared button row is a reuse choice, not new scope), no split. Active work time not measured. Maintainer fit judgment pending.

Outcome: the view-switch failure card has Close beside Retry; Close hides the card, keeps the working view and leaves no retry armed, and a later failure shows the card again. The message says plainly what happened in each of the three cases; Details, Copy and Reload are unchanged.

Verification:
- `./v3 test --smoke LayerSettingTest`: 513 run, 513 passed. `LayerSettingTest::testLayerStylesheetRouteAndPageLinkFollowTheFlagOnAnySite` now checks, on mitrapclub and zenmemes, the card's message, the Retry and Close row and the closed Details, and still checks that the page and its static copy match byte for byte.
- A throwaway Node harness (outside the repository, a stub DOM around the real `layer_switch.js`): a failed switch shows the switch message and puts the cookie back to the working view; Close hides the card; Retry after Close starts no request; the next failed switch shows the card again with Retry armed; a first-load failure shows the default-view message.
- `php -l` on the template and the test, `node --check` on the script and `tests/browser/layer_switch.mjs`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. Themes: only `public/assets/site.css` styles `.layer-failure` (grep across `public/assets`, theme CSS and theme scripts included).
- Not verified: `node tests/browser/layer_switch.mjs`, updated with the message checks and a Close step, did not run: this session has `playwright-core` but no Chromium. So the rendered card (phone and desktop widths, themes, the row's wrap, focus after Close) was not looked at, and the reported condition (a real `/layer.css` failure on the reporter's device) was not replayed. Full suite not run.

Final review: diff limited to the card's markup, `layer_switch.js`, one PHP test, the browser test, the concept line, this record, the index, ledger, debug log and the item. No new CSS, dependency, schema or deployment change.

Commit/merge/publication status: planning commit 4a0ec90; completion commit pending at the time of writing (see the PR); not pushed, merged or deployed.

Attribution: Claude, 2026-12-10 UTC.
