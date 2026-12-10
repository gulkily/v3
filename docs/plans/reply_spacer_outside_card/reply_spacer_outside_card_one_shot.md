# End-of-page spacer sits after the reply card — one-shot

Cycle: `v3/reply_spacer_outside_card`; Mode: one-shot; Record/index: this file, [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](reply_spacer_outside_card_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/reply_spacer_outside_card.md)

Extended estimates: disabled (one-line follow-up with the fix named in the thread)

**Cycle estimate: 0.02 (intake; scored after reading `inline_reply_form.js` and the side-effect report, so not fully prospective)**

Status: implemented and verified locally and against the live page; next action: maintainer review, merge and deploy.

Storage changes: none.

## Original request

Follow-up on PF-20261210-B01 (PR #617, deployed). The maintainer on the live fix: "it is definitely better than before, and there's a strange side effect" with a screenshot of a tall, empty box under the reply form (https://zenmemes.com/posts/reply-20261210034634-db788ed4). Claude's reading (reply-20261210051754-24ed1f5b): the end-of-page spacer is added with `composer.after(spacer)`, and the composer is the div inside the reply card, so the space lands inside the card's border.

Feedback item: PF-20261210-B01 (same outcome: clicking away from an empty reply box without the page jumping). Claimed in the item's thread: reply-20261210080336-967f6b2b (zenmemes.com keeps no claims thread; `/backlog/claims.txt` answers 404).

## Authorization

The maintainer's scheduled daily task (stored prompt, run 2026-12-10): pick the most salient unclaimed one-shot-eligible backlog item, claim it, implement it with the repo's one-shot conventions and open a PR. Excluded: merge, deployment, changing the collapse behaviour or the card layout.

## Outcome and work type

Application change (one line in a browser script plus a test assertion). At the end of a thread page, after focusing the empty reply box and clicking elsewhere, the blank space that holds the page height shows as page background below the reply card, not as an empty area inside the card.

## Approach and reuse

- Extend `public/assets/inline_reply_form.js` in place: insert the spacer after `composer.closest('[data-compose-root]')`, falling back to the composer. `data-compose-root` is the existing hook every inline composer card carries (thread page, board, music, offline reader templates), so no new selector or class.
- Spacer size, removal on scroll or refocus, and the anchor scroll compensation are unchanged; the spacer's height is still the composer's lost height, and the card's padding and border do not change size when the composer collapses.
- Test: extend `tests/browser/reply_blur_drawer_click.mjs` (the same scenario) with an assertion on where the spacer sits.

Risks: none material. If no compose root exists, behaviour is as before.

## Completion conditions

In the existing fixture at 390px and 1280px, after the click: no spacer inside the compose root, and the compose root's next sibling is the spacer; the drawer still opens on the first click and does not move. On the live thread page with the branch script, the same holds.

## Verification

- `node tests/browser/reply_blur_drawer_click.mjs`: with the new assertion and main's script, fails ("no spacer inside the composer card"); with the branch script, passes at 390px and 1280px.
- Live replay, headless Chromium on https://zenmemes.com/threads/thread-20261210032359-cc30178d at 1280x800, logged out: as served (e99985c), drawer open, spacer inside `card inline-reply-composer`; with the branch's `inline_reply_form.js` substituted, drawer open, spacer after the card.
- `inline_reply_link.mjs`, `board_compose_focus.mjs`, `compose_layout_stability.mjs`: pass. `composers.mjs`: passed once on the branch; other runs on both the branch and main stopped on a harness error (`Protocol error (Network.getResponseBody): No resource with given identifier found`), not an assertion.
- `./v3 test` (smoke set): 507 run, 507 passed. Full suite not run.
- Not verified: iPhone Safari, Firefox, signed-in pages, themes other than the live default.

## Dated execution history

- 2026-12-10: claimed in the item's thread; fix and assertion written; replayed before and after as above.

## Final review

Diff limited to `inline_reply_form.js`, one browser test, this record, its debug log and ledger, the plans index and the feedback item. No CSS, template, dependency or storage change.

## Commit/merge/publication status

Branch `fix/reply-spacer-outside-card` from `e99985c`; PR https://github.com/gulkily/v3/pull/621 open. Not merged or deployed.

## Attribution

Claude Opus 5.5 (claude-opus-5-5), 2026-12-10 UTC.
