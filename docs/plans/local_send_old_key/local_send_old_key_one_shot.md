Cycle: `v3/local_send_old_key`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_send_old_key`; host ledger [local_send_old_key.md](../effort_ledger/local_send_old_key.md). Standing P2 enrollment; parent `v3/local_message_send`.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.25**

Status: implemented and committed; next permitted action: maintainer review (PR). Feedback item: none matched.

Original request: Ilya pasted a failure from Pull in his local copy and asked "can you please help me with this" (2026-11-29):

```
step: local send: waiting
error: Error decrypting message: No decryption key packets found
source: https://zenmemes.com
key: openpgp:a7ac29ea3188be71bb6e600100a87109e4d85931
```

Authorization: the maintainer's request for help with a bug in the just-merged `local_message_send` (#460). Under AGENTS.md's one-shot default, it authorizes a fix through to an open PR. Not merging or deploying.

Diagnosis: Pull sends waiting messages first. A message marked to re-encrypt (one saved with this copy's keys, or an earlier message chosen with **Send it/them**) is decrypted with this browser's key and encrypted again for zenmemes.com's current keys. Ilya's earlier local messages were written with the copy's old key (…C0E5ED38), before Connect replaced it with his zenmemes.com key and set the old one aside as `forum_pki_previous_*`. The envelope has no packet for the current key, so decryption fails. Three faults made it worse:
1. The set-aside key was never tried.
2. One message that can't be opened stopped the whole Pull, and so it fails on every Pull.
3. The Details gave a vague step (`local send: waiting`) and no message ID.

Outcome and work type: application change in the local copy only.
- Re-encryption tries this browser's key and then the set-aside previous key.
- A message neither key can open is kept here (`kept_local`), with the reason, instead of blocking. Its card says **Kept here only**, and the Pull's final status names how many were kept and why.
- Any other send failure stops sending the rest (they stay waiting), but the Pull still runs; the status says what wasn't sent.
- Details name `local send: re-encrypt`, the message ID and the fingerprints tried (never key material).

Approach and risks:
- Considered: (A) try the set-aside key, keep what still can't be opened; (B) send the old envelope as it is. Chose A: B breaks the rule that an envelope for old keys is never sent, and the recipient's newer devices couldn't read it.
- Risk: low. Re-encryption and the catch-up loop are local, and the delivery record keeps every message.

Reuse decisions:
- `local_relay.js` and `local_message_pull.js` change in place.
- New delivery-store method `keepLocal()` and relay action `keep_local`.
- The card's **Kept here only** reuses `private-message-send-status`.

Completion conditions:
- A message written with the set-aside key is re-encrypted and sent.
- One that no available key opens is kept with a visible reason, and the Pull completes.
- A refused send no longer stops the pull.

Concepts touched: [local message delivery](../../concepts/local_message_delivery.md) (updated).

Verification and recovery plan:
- Extend `tests/browser/local_message_send.mjs`:
  - an earlier message encrypted only to an old key held as `forum_pki_previous_private_key` is sent and readable by Bob;
  - one encrypted to a key the browser doesn't have is kept, the Pull completes with the note, and the card says Kept here only.
- PHP test for `keepLocal()`.
- `local_message_pull.mjs`, `key_handoff.mjs` and the smoke set.
- Recovery: revert.

Starting revisions and branch: `fix/local-send-old-key` from `origin/main` `09f0dec6`.

Debug log: [local_send_old_key_debug_log.md](local_send_old_key_debug_log.md)

Study history:
- 2026-11-29 UTC, intake: **0.25**, after reading the re-encryption and catch-up code (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

## Implementation

- `local_relay.js` decrypts with this browser's key and the set-aside `forum_pki_previous_private_key`. If neither opens the message, it fails with code `undecryptable`; the Details carry `step: local send: re-encrypt`, `message_id` and `keys_tried` (fingerprints only). Every delivery failure now carries `message_id`.
- `local_message_pull.js` `sendWaiting()`:
  - a message no key opens is kept (`keep_local`) and the pass continues;
  - any other failure stops sending, but the pull still runs;
  - the final status names both, as a warning with Details.

  `setStatus` now shows Details for a warning that has an error.
- New `LocalMessageDeliveryStore::keepLocal()` (waiting → kept, with the reason) and `unkeep()` (kept → waiting, re-encrypt first). New relay actions `keep_local` and `send_kept`.
- Cards: `kept_local` renders **Kept here only · Send now**, server-side and in `messageCard()`. Send now runs `send_kept`, then the usual delivery; if the key is still missing, the card says Kept here only again.
- **Beyond the plan:** Send now on kept cards. Ilya replaced his old local key with the Replace dialog of #455, before #457 started setting it aside. So his old messages may have no key in this browser, and only another browser (with its own key) could send them. Without Send now they would be stuck.

## Verification

- `local_message_send.mjs` adds a sixth case, replaying the reported condition: an earlier message encrypted only to an older Alice key that is set aside is sent and readable by Bob's new key; one encrypted to a key the browser lacks is kept. The Pull completes, and the status says "1 message written here was kept here only…", with Details naming the step, the message ID and both fingerprints tried, and no key material. A later Pull is not blocked or asked again; the card says Kept here only; with the key set aside, Send now sends it.
- New `LocalMessageSendTest::testAMessageNoKeyOpensIsKeptAndCanBeSentLater`.
- Passing: `key_handoff.mjs`, `private_message_chat_recovery.mjs`, `private_message_redesign.mjs`, `private_message_history.mjs` and `private_message_compose.cjs`. Smoke set plus the related PHP tests: 519 of 519. Full suite not run.
- `local_message_pull.mjs` timed out once while six test runs shared the machine: the page's own attempt to start the task worker gave up. That path is untouched here, and the test passes when run alone.
- Unverified: Ilya's own copy. If his old local key isn't set aside in his browser, his earlier messages will show Kept here only; Send now from the browser they were written in should send them.

- **Found on the final run:** the browser test raced the page. "Connected." shows just before the pass asks about earlier messages, so a click right after could overlap a running pass. That causes no duplicates (sends are idempotent), but the outcome was confusing. Fixed: the earlier-messages choice does nothing while a pass runs and marks the page busy while it sends; a new pass hides a stale prompt; the test waits for Pull to be idle. After the fix, `local_message_send.mjs` passed twice in a row and `local_message_pull.mjs` passed.

Retrospective assessment: **0.30** (Send now on kept cards was added).
