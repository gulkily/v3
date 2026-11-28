> **Feature plan:** [Step 1](./local_message_send_step1_solution_assessment.md) · Step 2 · Step 3 · Step 4

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_message_send`; [cycle ledger](../effort_ledger/local_message_send.md). Standing P2 enrollment; parent `v3/local_pull_simple`.

Extended estimates: enabled

**Cycle estimate: 0.60**

## Original Query

"if i write a new message on localhost, is it still an open question how it gets to public?" then "let's just go straight to the sending cycle" (Ilya, 2026-11-28).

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

**Option A.** It makes a connected clone behave like zenmemes.com for sending: one path, current keys, the same ID and time on both sides. It fits [PRINCIPLES.md](../../../PRINCIPLES.md), "Private keys stay in the member's browser": the browser signs and encrypts, and the relay carries only the challenge signature and the ciphertext. Failures follow "Say what failed simply; keep the diagnosis one tap away": **Not sent** with Retry and a closed Details disclosure, never a silent local-only message. Every relayed step gets a named time limit.

Two choices for you in Step 2:
1. **In a connected clone, is local-only sending gone?** Recommended: yes. Every send goes through, so nothing can quietly stay behind.
2. **Messages written locally before this change** (stuck in the clone): ignore them, or list them so you can resend. Recommended: list them with a Resend button. Resending decrypts with your key and re-encrypts with current keys, which reuses part of Option B.

**Vertical-slice viability:** in a connected clone, open a conversation and send "hi". Within seconds it shows as sent, the recipient sees it on zenmemes.com, and your other devices can read it. A Pull afterwards adds 0 new.

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Study Checkpoint

2026-11-28T18:20Z; scope v1; starting revision `1d98d94b`; R1 (hashes not re-verified); P2 standing enrollment, parent `v3/local_pull_simple`. Claude, single exposed rater. Not a pristine intake: written right after building `local_pull_simple`, so the relay and composer were fresh.

- Intake and Step 1 handoff: **0.60 projected total**, Option A plus resend of earlier local-only messages (Option A 0.55, Option B 0.85, Option C 0.15; not additive). Not hours or measured labor; no approval to advance.
