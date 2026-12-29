# A toy's write panel sends and closes at once

Cycle: `v3/toy_send_close`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/toy_send_close.md)

Extended estimates: disabled

**Cycle estimate: 0.25**

Status: built and verified on `feat/toy-send-close`; next: the maintainer's word on merge and deploy.

Storage changes: none.

## Original request

2026-12-29, the maintainer in the Model Train Set thread (`reply-20261229071104-e7b7eadf`), written from the toy's write panel: "for the messages i send through this form, please just make the form optimistically put it in the outbox and go away right away. i don't need to see any technical details, only that it's on its way."

Feedback items: none matches (searched `docs/feedback/items/` for toy, Outbox and the panel; F01 and F02 of 2026-12-26 and F08 of 2026-12-27 are other changes).

## Authorization

2026-12-29, after a triage of that thread listed this as a one-shot: "please complete one-shots that do not require feedback". Build it and open a PR. Merge and deploy are the maintainer's.

## Outcome

- Post in a toy's write panel puts the text in the Outbox, empties the box and closes the panel at once. The toy keeps running.
- A short note under the write button says "On its way", then goes.
- The Outbox sends it from the same page. With no connection it stays queued and the note says "Saved. Not sent yet."
- A message that could not be sent leaves "Not sent" with a link to the Outbox, where it waits with its reason. No Details on the toy.
- With Attach screenshot ticked the Outbox can't hold the post (it takes no images). The panel still closes at once with the same note and the post is sent from the page. If that fails, the panel opens again with the text, the picture and the reason, as today.
- "Posted. See it" and the progress lines ("Preparing signed reply…") are no longer shown here.

Not included: images in the Outbox ([outbox_attachments](../outbox_attachments/)); any change to other reply forms.

## Approach and reuse

| File | Change |
| --- | --- |
| `public/assets/toys.js` | The panel's own submit step. Text goes through `forumOutboxCompose.queueFromForm` and `sendWaitingPosts` (`outbox_compose.js`), as a post written offline already does. A post with a picture keeps the composer's send (`browser_signing.js`), with the panel closed |
| `templates/pages/toy.php` | The note, beside the buttons; the "Posted" line goes |
| `public/assets/toy.css` | The note's look, in the buttons' own colours |
| `tests/browser/toys.mjs` | The write checks follow the new behaviour |
| `docs/concepts/toy_pack.md` | Writing about a toy, updated |

No change to `browser_signing.js` or the Outbox scripts: the toy page already loads them.

## Risks

- **A text that the server refuses is no longer in the box.** It stays in the Outbox with its reason, and the note links there. Check a refused post by hand.
- **A sender with no key yet.** The Outbox makes the identity as the composer does; the existing check runs with automatic guest keys on and off.
- **The draft.** The composer keeps a draft of the box; it must be gone after Post so the next opening is empty.
- **Two tabs.** The Outbox's own lock already keeps one item from being sent twice.

## Completion conditions

From `/toys/<toy>/`: write, Post, the panel is gone in the same moment, the note shows, the reply is in the toy's thread once. Offline: the same, and it arrives once when the connection returns. Refused or failed: the note links to the Outbox and the item is there.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (Writing about a toy), [shared composer](../../concepts/shared_composer.md) (used unchanged).

## Verification plan

`ToysPageTest`, the smoke set, `node tests/browser/toys.mjs`. Screenshots at 375 and 1280 px: the note, the offline note, the failed note. Pending: production.

Starting revision: `3544e2350` on `main`. Planning commit: `3e3b16004`.

## Execution history

- **Changed while building:** the panel closes in the same turn as Post, before the Outbox has finished saving. If the save fails, the text comes back and the panel opens with the reason and Details. The first version waited for the save, and the panel was still up for a moment.
- **Found while building:** a form inside its own submit event is not submitted again, so the picture post is handed to the composer one turn later. A hidden form submits normally; a workaround for that was written on a wrong guess and removed.
- **Correction to the plan:** a refused text is not lost and needs no new handling; the Outbox keeps it with its reason. Signing that fails to load no longer keeps the text in the box: it waits in the Outbox and goes on the next send.
- **Not changed:** after a failed picture upload, Attach screenshot stays unavailable until the page is loaded again. That is the composer's own rule and was so before.
- Removed text is logged in [the UI copy checklist](../ui_copy_audit_checklist.md) (Toy panel, quiet after Post).

## Verification

- `./v3 test --smoke ToysPageTest`: 540 run, 540 passed. The full suite was not run.
- `TOY_PACKS=../v3-toy-trains node tests/browser/toys.mjs` in Chromium: all passed. It covers: the panel closing with Post, the note, one copy of each reply, a post before signing has loaded, with automatic guest keys on and off, the server not answering, a refused post, no connection, signing that fails to load, a post with a picture, and a picture post that fails.
- Looked at: the three notes at 375 px.
- Not checked: Firefox and WebKit; production. The maintainer's report was from his phone, so acceptance there is pending.

## Final review

Diff read for duplication and scope: `toys.js`, `toy.php`, `toy.css`, `toys.mjs`, the concept note, the UI copy checklist and this record. No change to the composer or the Outbox scripts. Completion commit: `7c35fe1fa`. PR: gulkily/v3#786.

## Study history

2026-12-29: intake and plan handoff **0.25**, scope v1, starting revision `3544e2350`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-29: closeout **0.25**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-29 UTC · Model: claude-fable-5-2*
