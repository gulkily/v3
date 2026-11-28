> **Feature plan:** [Step 1](./local_message_send_step1_solution_assessment.md) · [Step 2](./local_message_send_step2_feature_description.md) · [Step 3](./local_message_send_step3_development_plan.md) · Step 4

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_message_send`; [cycle ledger](../effort_ledger/local_message_send.md). Standing P2 enrollment; parent `v3/local_pull_simple`.

Extended estimates: enabled

**Cycle estimate: 0.90**

## Original Query

"if i write a new message on localhost, is it still an open question how it gets to public?" then "let's just go straight to the sending cycle" (Ilya, 2026-11-28).

Choice after the first draft: "i prefer option b, which immediately tries to also relay to zenmemes.com, but a local copy is saved." (Ilya, 2026-11-28.)

## Understood Intent

A message you write in a connected local clone should reach the person on zenmemes.com, just as if you had written it there, and the local copy should show the same message.

## Problem Statement

`private_message_local_pull` decided "keep the pull one-way: messages sent from localhost stay local". Today a message written locally is saved only in the clone's database, and nothing says so. You can believe you replied when you didn't.

Since `local_pull_simple`, the clone uses the same key that zenmemes.com already approves. So zenmemes.com would accept that key's sign-in and send as-is, with no new registration or approval.

What the code already gives us:
- `POST /api/private_messages` is idempotent by `message_id`: the same ID returns the stored message. The server takes the sender from the session and sets `created_at`.
- The browser encrypts to the sender's own approved keys plus the recipient's, both from `recipient_keys` on whichever server it calls. A clone's lists come from its last import, so they can miss keys added since. Then the recipient's newest device, or your own, couldn't read the message.
- The `/local/remote` relay signs in on the source with a browser-signed challenge for each request, and forwards only a fixed list of paths.

## Concepts touched

- All options: [local development import](../../concepts/local_development_import.md), messages pull (changed); [key handoff](../../concepts/key_handoff.md) (reused).
- Option B: [outbox](../../concepts/outbox.md) (reused for messages).

## Solution Options

### Option A: In a connected clone, Send goes through zenmemes.com
**Estimate: 0.55**
Driver: running the composer's send through the relay with two signed-in steps. Uncertainty: low to medium; how the Messages pages learn the clone is connected (source and relay token).

When the clone is connected, the local composer sends through the relay:
1. Sign in, then fetch your keys and the recipient's from zenmemes.com.
2. Encrypt in the browser.
3. Sign in again, then `POST /api/private_messages` to zenmemes.com with the same message ID.
4. Save the accepted message locally exactly as zenmemes.com returned it: same ID, same time.

If zenmemes.com can't be reached or refuses, the message shows **Not sent** with Retry, as the composer already does. Retry reuses the message ID, so it can't send twice. A clone that was never connected keeps sending locally, for development.

- Pros: one path, no queue, no second copy that can drift. Keys are always current, and the next pull finds the message already there.
- Cons: sending needs zenmemes.com to be reachable. Each send makes two sign-ins through the relay, about one extra second.

### Option B: Save locally first, then push during the pull
**Estimate: 0.85**
Driver: re-encrypting queued messages for the source's current keys before upload, plus time and state reconciliation. Uncertainty: medium.

The composer sends locally as today and marks the message as waiting. Connect and Pull upload waiting messages through the relay. Before uploading, they decrypt each one with your key and re-encrypt it for zenmemes.com's current keys. The message shows "Saved here, not sent yet" until then, like the post [outbox](../../concepts/outbox.md).

- Pros: works with no connection; sends catch up later.
- Cons: two states to show and reconcile. zenmemes.com sets a later time than the one shown here. A re-encryption step. The message reaches the person only when you next pull.

### Option C: Reply on zenmemes.com
**Estimate: 0.15**
Driver: links only. Uncertainty: low.

In a connected clone, the composer is replaced with "Reply on zenmemes.com", which opens that conversation there.

- Pros: tiny; nothing new can fail.
- Cons: you leave the local copy to write, and you have to pull to see your own reply locally.

## Recommendation

**Option B, with an immediate send attempt** (Ilya's choice). Send always saves the message in the local copy first, then right away tries to deliver it to zenmemes.com through the relay. In detail:

1. **Encrypt for current keys when possible.** Before encrypting, the composer asks zenmemes.com, through the relay, for your keys and the recipient's. If zenmemes.com can't be reached, it falls back to the local copy's keys, and the message is marked to be re-encrypted before upload.
2. **Save locally, marked "waiting".** The message appears in the conversation at once, marked **Saved here, sending to zenmemes.com…**.
3. **Deliver immediately.** The browser signs in through the relay and `POST`s the message to zenmemes.com with the same message ID. On success, the local copy is marked sent and takes zenmemes.com's time.
4. **On failure:** offline, refused or timed out, the message stays marked **Saved here, not sent yet**, with Send now and a closed Details disclosure. Connect and Pull also send every waiting message before pulling. Before uploading a message marked for re-encryption, the browser decrypts it with your key and encrypts it again for zenmemes.com's current keys.
5. **No duplicates.** Sending is idempotent by message ID, so a retry or a Pull that races an earlier attempt can't make a second copy. When the pull later brings the message back, it is already there.

This keeps what Option A did well (current keys, the same ID on both sides, the person usually gets the message within seconds) and adds what you wanted: the message is never lost when zenmemes.com can't be reached. It fits [PRINCIPLES.md](../../../PRINCIPLES.md): the browser signs and encrypts, and the relay carries only a challenge signature and ciphertext. Failures follow "Say what failed simply; keep the diagnosis one tap away".

Settled by the choice:
- A connected copy never leaves a message local-only without saying so: every unsent message shows that it is waiting, and the next send attempt or Pull retries it.
- **Messages written locally before this change** are ordinary unsent messages. The first Connect or Pull lists them ("3 messages written here before sending was possible") with **Send them** and **Leave them here**. They are never sent without that click, because they may be old.

For Step 2:
- **Time shown.** Recommended: show the local time until zenmemes.com accepts, then zenmemes.com's time, so both copies agree.
- **A copy that was never connected** saves locally only, as today, with no waiting mark.

**Vertical-slice viability:** in a connected copy, send "hi". It appears at once as sending, then as sent within seconds, and the recipient sees it on zenmemes.com. With the relay blocked, "hi 2" shows **Not sent yet**. Unblock it and press Pull, and it is delivered first, with 0 new pulled.

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Study Checkpoint

2026-11-28T18:20Z; scope v1; starting revision `1d98d94b`; R1 (hashes not re-verified); P2 standing enrollment, parent `v3/local_pull_simple`. Claude, single exposed rater. Not a pristine intake: written right after building `local_pull_simple`, so the relay and composer were fresh.

- Intake and Step 1 handoff: **0.60 projected total**, Option A plus resend of earlier local-only messages (Option A 0.55, Option B 0.85, Option C 0.15; not additive). Not hours or measured labor; no approval to advance.
- Revision 2026-11-28T18:30Z, scope v1 → v2: **0.90 projected total**, up from 0.60. Reason: Ilya chose Option B with an immediate send attempt, which adds the waiting state, the key fallback with re-encryption before upload, sending waiting messages during Connect and Pull, and the list of earlier local-only messages. Same rater and exposure.
