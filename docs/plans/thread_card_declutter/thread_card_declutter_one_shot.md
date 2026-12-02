Cycle: `v3/thread_card_declutter`; Mode: one-shot; Record/index: [this record](./thread_card_declutter_one_shot.md), [plans index](../README.md)

Debug mode: enabled ([debug log](./thread_card_declutter_debug_log.md))

Effort study: `railspike-effort` / `v3/thread_card_declutter`; ledger `../effort_ledger/thread_card_declutter.md` (written at completion). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.35**

Status: planned; next permitted action: implementation.

Original request: the maintainer shared a screenshot of a thread page ("this looks very busy, there's a lot of duplicated information and unnecessary text, please make a mockup with improvement"), approved the mockup Claude made ("this looks good, please go ahead with implementing one-shot"), 2026-12-02.

Authorization: explicit one-shot on 2026-12-02 for the approved mockup. Exclusions: unliking (a like stays applied, as today); merging the post, replies and composer into one card (theme-wide layout change, not needed to remove the duplication); the offline reader's own thread rendering (`offline_reader.js`); the paned/Forte layout; QDB quote cards; pledge-campaign compact cards (they already put actions in "More").

Outcome and work type: application change to the thread page cards (root and replies, also the single-post page that shares `post_card.php`):
- Byline is the compact "author · Dec 2" line with the full UTC time as the tooltip, instead of "by author on Dec 2, 2026 at 13:40 UTC".
- The root byline drops "· N replies" (the replies are right below) and drops `like` and `flag` from "Labels:" (the like button and the activity drawer already show them); other labels stay.
- The Like button shows a heart and the like count; the "Liked by …" line on these cards goes, its names moving to the button's tooltip. The thread activity drawer still lists who liked what.
- Reply and Flag move into the existing "…" menu, which now shows for every viewer (Format and Retract stay in it for the author). Tagset buttons (Claim, Resolve, …) and the operator's Agent button stay visible.

Approach and risks:
- Like button keeps `data-action`/`data-tag`/`data-applied-label`; its text moves into a visually hidden `data-reaction-label` span so screen readers and the existing "Like"/"Liked" logic keep working. `thread_reactions.js` writes the label into that span when present (falls back to the whole button, so other reaction buttons are unchanged) and bumps the count when it appends the viewer to the signals line.
- **Risk:** `restoreButtonState` restores `textContent`, which would flatten the heart and count on a failed like. Mitigation: capture and restore the label span instead. Early validation: existing `ReactionOutboxTest`/`ReactionSendOrderTest` plus a new assertion.
- **Risk:** themes style `.thread-reaction-button` and the "…" panel only styles buttons. Mitigation: the Reply menu item reuses the panel's item rule (extended to `a`); check Gloss, Bubblegum and Word97 by screenshot.
- **Risk:** moving Flag into a menu makes it one click further away. Accepted by the approved mockup.

Reuse decisions:
- Byline: `$rowMeta` (`TemplateRenderer::renderRowMeta`, already used for list rows and pledge cards) instead of `$contentMeta`.
- Menu: the existing "…" `details.post-more-actions` in `partials/retract_post_control.php`, extended with a `moreMenuItems` input; no new menu component. `post_retraction.js` already aligns and closes it.
- Likers: `partials/post_signals.php` gains a `signalsFoldLikes` option that keeps the like segment in the DOM (hidden) so `appendSignalActor` still has its count; `partials/thread_activity_drawer.php` unchanged.
- Labels: filter the existing `thread_labels` array before `$renderLabels`.

Completion conditions: on `/threads/<id>`, the root and reply cards show the compact byline, a heart button with the count, and "…" holding Reply and Flag for a guest and a member; liking from the page updates the heart and count without reload; a failed like restores the button with its heart and count; Reply in the menu focuses the inline composer on the root and opens the reply form on replies; Flag in the menu still flags. Deploy with Deploy now; no schema change.

Concepts touched: none in the inventory (post card presentation only).

Verification and recovery plan: `./v3 test --smoke` with `PostSignalsTemplateTest ReactionOutboxTest ReactionSendOrderTest` and the `WriteApiSmokeTest` thread-page assertions touched; Playwright screenshots of a local thread page in Gloss, Bubblegum and Word97 at 380px and 1280px; a JS check of the like label/restore path. Recovery: revert the PR (no data or schema change).

Starting revisions and branch: `feat/thread-card-declutter` from `origin/main` `5c658135e`.

Planning commit: pending (this record's own commit).

Study history:
- 2026-12-02 UTC, intake and execution entry: **0.35**, before implementation, after reading the thread card templates, `thread_reactions.js` and the "…" menu. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-02: plan written. No matching feedback item in `docs/feedback/items/` (searched likes, byline, busy).

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
