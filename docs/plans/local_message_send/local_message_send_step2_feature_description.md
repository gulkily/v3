> **Feature plan:** [Step 1](./local_message_send_step1_solution_assessment.md) · [Step 2](./local_message_send_step2_feature_description.md) · [Step 3](./local_message_send_step3_development_plan.md) · Step 4

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_message_send`; [cycle ledger](../effort_ledger/local_message_send.md). Standing P2 enrollment; parent `v3/local_pull_simple`.

Extended estimates: enabled

**Cycle estimate: 0.90**

## Problem

A message written in a connected local copy stays there: it never reaches the person, and nothing says so.

## User Stories

- As a member reading my mail in a connected local copy, I want to reply there and have it reach the person on zenmemes.com, so I don't need to switch to the live site to answer.
- As that member, I want my message kept even when zenmemes.com can't be reached, and sent later without me retyping it.
- As that member, I want to see at a glance whether a message I wrote here has reached zenmemes.com yet.
- As that member, I want to decide what happens to messages I wrote here before sending was possible.

## Core Requirements

- **Saved first, sent right away.** In a connected copy, Send:
  1. encrypts for the current keys of you and the recipient, fetched from zenmemes.com through the relay; if those can't be fetched within 10 s, it uses the local copy's keys and marks the message to re-encrypt;
  2. saves the message locally, so it appears in the conversation at once;
  3. sends it to zenmemes.com through the relay with the same message ID.
- **Visible state on the message.** **Sending to zenmemes.com…**, then nothing extra once sent. If the send fails, **Not sent yet · Send now**, with a closed Details disclosure (step, error, wait, source). The message itself is never lost or hidden.
- **Catch up.** Connect and Pull first send every waiting message, oldest first, then pull. A waiting message marked to re-encrypt is decrypted with your key and encrypted again for zenmemes.com's current keys before upload. Same message ID, so no attempt can make a duplicate.
- **One time.** Once zenmemes.com accepts a message, the local copy takes zenmemes.com's `created_at`, so both copies sort the same.
- **Earlier messages.** Messages you wrote here before this change, which zenmemes.com doesn't have, are listed once on `/local/` ("3 messages you wrote here aren't on zenmemes.com") with **Send them** and **Leave them here**. Sending re-encrypts them. **Leave them here** keeps them local and stops asking.
- **Never-connected copies** save locally only, as today, with no sending marks.
- **Nothing new reaches a server unencrypted.** The relay carries challenge signatures and ciphertext only. It forwards one new source path, `POST /api/private_messages`, and also `GET /api/private_messages/recipient_keys`.

## Delivery Scope

Application change in the local copy only: the composer and conversation view, the relay, the pull, and `/local/`. zenmemes.com is unchanged: it already accepts `POST /api/private_messages` and deduplicates by ID. Out of scope:
- read receipts or "seen" sent back to zenmemes.com;
- sending from a copy connected to a different account than the conversation's;
- background sending when no local page is open.

## Completion Boundary

- **Normal entry:** a conversation in local Messages of a connected copy (`./v3 start`, then Connect).
- **End-to-end outcome:** you write "hi" and press Send. It appears at once, and within seconds it is sent. The person sees it on zenmemes.com, and your other devices can read it.
- **Recovery:**
  - zenmemes.com unreachable, refused or slow: **Not sent yet · Send now**, and the next Connect or Pull sends it.
  - Signed out or key no longer approved on zenmemes.com: the Details name it, and Connect fixes it.
  - Closing the tab mid-send: the message is still waiting on reload, and Send now or Pull finishes it without a duplicate.
- **Release condition:** merged and running locally (zenmemes.com needs no deploy). Ilya sends a reply from his local copy, it arrives on zenmemes.com, and a Pull afterwards adds 0 new.

## Known User and Environment

Ilya, Firefox on his laptop, about 60 keys under `ilyag`, a local copy connected through `local_pull_simple`. It may hold a few messages written locally before this cycle. Done means: a reply written locally is readable on zenmemes.com by the recipient and on his other devices.

## Risks

- **Old keys:** encrypting with the local copy's stale keys would leave newer devices unable to read the message. Mitigation: fetch keys from zenmemes.com first, and re-encrypt before upload whenever the local keys were used.
- **Duplicates:** a retry, a Pull and a reload racing each other. Mitigation: the message ID is fixed when the message is saved, and zenmemes.com returns the stored message for a repeated ID.
- **A message that looks sent but isn't.** Mitigation: the waiting mark comes from the local delivery record, not the browser's memory, so it survives reloads, and only zenmemes.com's acceptance clears it.
- **Sending old messages by surprise.** Mitigation: earlier messages need a click on `/local/`.

## Shared Component Inventory

- **Composer** (`private_message_compose.js`): reuse its attempt and Retry; the message ID and envelope stay fixed per attempt. Extend it with save-locally-then-relay in a connected copy.
- **Conversation status** (`private_message_conversation.js`, "Not sent · Retry"): reuse it for **Not sent yet · Send now**.
- **Envelope preparation** (`ForumPrivateMessages.prepareEnvelope`): reuse it, with the key lists passed in instead of fetched.
- **History decryption** (`private_message_history_crypto.js` / reader): reuse it to decrypt your own copy for re-encryption.
- **Relay** (`/local/remote`, `LocalDevelopmentRemote`): extend it with `send_keys` and `send`, each signing in with a fresh challenge.
- **Pull pass** (`local_message_pull.js` `runConnect`): extend it with "send waiting messages" before the pull, and with the earlier-messages prompt.
- **Local message store:** a new local-only table of delivery records (message ID, state, re-encrypt flag, attempts, last error). Envelopes stay in `private_messages`.
- **Outbox** (posts): not reused. Its device-storage queue fits posts written offline, but a DM must also be in the local mailbox at once, so the record lives server-side in the local copy.

## Concepts Touched

- [Local development import](../../concepts/local_development_import.md), messages pull: changed, so the pull also sends.
- [Key handoff](../../concepts/key_handoff.md): reused.
- [Outbox](../../concepts/outbox.md): considered and not reused, for the reason above.

## User Flow

1. In a connected copy, you open the conversation with `alice` and send "hi". The bubble appears with **Sending to zenmemes.com…**.
2. Within seconds the mark goes away: sent.
3. With zenmemes.com unreachable, "hi 2" shows **Not sent yet · Send now**.
4. Later you press Pull on `/local/`: "Sent 1 waiting message", then the usual pull, adding 0 new.
5. On the first Connect after this ships, `/local/` asks about 3 earlier messages: **Send them** or **Leave them here**.

## Success Criteria

- A connected copy's message reaches zenmemes.com with the same ID, readable by the recipient's and your own current keys.
- With zenmemes.com unreachable at Send, the message is saved, marked, and delivered by the next Send now, Connect or Pull, re-encrypted for current keys.
- No path makes a duplicate: retry, Pull and reload in any order.
- Both copies show the same time once a message is sent.
- Earlier local messages are never sent without a click.
- Never-connected copies behave exactly as before.

## Study Checkpoint

2026-11-28T18:45Z; scope v2; starting revision `1d98d94b`; R1; P2 standing enrollment. Claude, single exposed rater.

- Step 2 handoff: **0.90 projected total**, unchanged from the revised Step 1. Not hours or measured labor; no approval to advance.
