# Loading label when a form sends itself

Cycle: `v3/loading_indicator_on_send`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [loading_indicator_on_send](../effort_ledger/loading_indicator_on_send.md)

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, on zenmemes.com, 2026-12-26): "feature request: meditate/loading indicator should also appear when submitting forms." https://zenmemes.com/threads/thread-20261226221953-763871f1 (PF-20261227-F03).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-27): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Claimed in https://zenmemes.com/threads/thread-20261227075238-21a93261. Excluded: merge, deploy, turning the flag on.

Outcome and work type: application, front-end behavior. With Meditate while loading on (`FORUM_LOADING_INDICATOR_ENABLED`), sending a new thread or a reply from the composer, or a private message that ends on its success page, shows "Meditate…" while it sends. A failed send clears the label so the error under the form can be read.

Why it didn't show: plain forms already get the label, because `loading_indicator.js` listens for `submit` and asks `ForumRequest.leavesPage`. The composer and the private message form call `preventDefault()`, send with `fetch` (or `form.submit()` for an anonymous post, which fires no `submit` event) and only then load the next page, so `leavesPage` sees a handled event and returns false. Claude found this in the thread (reply-20261227001309-9460b501).

Approach and risks:
- `loading_indicator.js`: export `hide()` beside `show()`. `hide()` already existed; it stops the timers and removes the label.
- Composer (`bindComposePage()` in `public/assets/browser_signing.js`): show the label just before `form.submit()` for an anonymous post, and before the identity step for every signed send (image, thread, inline and page replies). Every one of those ends in `navigateToCanonical*()` on success. Hide it in the handler's `catch` and on the "Unable to identify compose form type." path. A reply queued by reply continuation, and a post kept while offline, return before the label is shown, because they stay on the page.
- Private message form (`public/assets/private_message_compose.js`): show it only when the form isn't inline and has a success URL, since only then does a send leave the page; hide it on failure, and when a confirmed send stays on the page (a listener handled `private-message-sent`, or the draft couldn't be saved).
- Not changed: the "choose a name" Save in the composer (`compose_choose_name.js`). It signs the name and stays on the page, so it isn't a send that loads another page, which is what the label means.
- Risk: the label covering an error. The label sits at the top left and is `pointer-events: none`; the `catch` clears it before the error is written. Account creation retries for about 15 s when the server can't be reached; the label stays for that time and goes with the error (checked in Chromium).
- Risk: the flag being off. Every call checks `window.forumLoadingIndicator`, which exists only when the flag loads the script.

Reuse decisions: the existing `window.forumLoadingIndicator` API, as `board_view_switch.js` already uses it; its existing `hide()`. No new component, markup or CSS. Concept doc `docs/concepts/loading_indicator.md` updated.

Completion conditions: with the flag on, a signed and an anonymous post from `/compose/thread` show "Meditate…" while sending; a signed send whose request fails ends with no label and a visible error; a private message form with a success URL shows the label while sending and clears it on failure; with the flag off nothing changes; PF-20261227-F03 updated.

Concepts touched: [loading label](../../concepts/loading_indicator.md).

Verification and recovery plan: `node tests/browser/loading_indicator.mjs` with two new cases (anonymous post; signed post whose `prepare_thread` request is aborted), `tests/browser/private_message_compose.cjs` with a leaving-form case, `./v3 test --smoke PrivateMessageComposerTest LoadingIndicatorLayoutTest` and the tests that load `browser_signing.js`, plus `compose_attempt_replay.mjs` and `composers.mjs` for the composer paths. Recovery: revert the commit.

Starting revision and branch: `feat/loading-indicator-on-send` from `origin/main` `26c7c32`.

Dated execution history:
- 2026-12-27: implemented as planned. The first browser check routed every `/api/` POST, which held the account-creation step; it retries with backoff for about 15 s before failing, so the case now lets the account be created and aborts only `prepare_thread`. A held anonymous POST couldn't be observed from Playwright (the navigation went through unrouted), so that case stubs `HTMLFormElement.prototype.submit` and checks the label at the moment the composer hands the form over.


Planning commit: `fdd92a8`. The code was read, and the change tried in the working tree, before the plan was committed; the plan records the approach as built.

Outcome:
With the flag on, the composer shows "Meditate…" from the moment a signed or anonymous send starts until the next page replaces it, and clears it when the send fails; the private message form does the same when it ends on its success page. `window.forumLoadingIndicator` now has `hide()` too. With the flag off nothing changes.

Verification:
`node tests/browser/loading_indicator.mjs` (Chromium 1243, headless): passes, including the two new composer cases and the existing all-theme colour check. `node tests/browser/private_message_compose.cjs public/assets/private_message_compose.js`: passes; against `origin/main`'s copy of the script the new case fails ("a failed send clears the label"). `compose_attempt_replay.mjs` and `composers.mjs`: pass. `./v3 test --smoke PrivateMessageComposerTest LoadingIndicatorLayoutTest AccountKeyPageHooksTest BrowserSigningNormalizationTest OfflineNavigationWorkerTest PostRetractionScriptTest UnicodeTextRuleParityTest WebServerRoutingTest`: 676 passed. Full suite not run. Not checked: real phones, zenmemes.com (the flag's state there wasn't changed), the private message form in a real browser (its case runs in the script's node harness).

Final review:
Diff limited to `loading_indicator.js`, the compose handler in `browser_signing.js`, `private_message_compose.js`, two browser tests, the concept doc, the item file, this record, the plans index and the ledger. Roles: guest (anonymous post) and a newly created member key (signed post); private messages for a member through the harness. Themes: no markup or CSS changed; the existing colour check over every theme still passes.

Commit/merge/publication status: implementation commit in this branch; PR follows; not merged or deployed.

*— Claude · 2026-12-27 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
