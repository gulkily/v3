> **Feature plan:** [Step 1](./local_message_send_step1_solution_assessment.md) · [Step 2](./local_message_send_step2_feature_description.md) · [Step 3](./local_message_send_step3_development_plan.md) · Step 4

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_message_send`; [cycle ledger](../effort_ledger/local_message_send.md). Standing P2 enrollment; parent `v3/local_pull_simple`.

Extended estimates: enabled

**Cycle estimate: 0.95**

## Completion Contract

- **Normal entry:** a conversation in local Messages of a connected copy.
- **End-to-end outcome:** Send saves the message locally at once and delivers it to zenmemes.com within seconds, with the same ID and, once accepted, the same time. The recipient and your other devices can read it.
- **Required recovery:** every Step 2 case: zenmemes.com unreachable, refused or slow; signed out or key not approved; a tab closed mid-send; Retry, Pull and reload racing. Earlier local-only messages wait for a click on `/local/`.
- **Deployment:** local only; zenmemes.com needs no change.
- **Release condition:** Stage 5, on Ilya's laptop against production.

## Key Risks

- **High risk: data.** A message that looks sent but isn't, or one sent twice. Validation in Stages 1–2, before any UI depends on it:
  - PHP tests for every delivery-record transition;
  - a stand-in source that refuses, times out and answers a repeated ID.

  Mitigation: the delivery record, not the browser, decides "waiting". Only a 201 or 200 from zenmemes.com with a matching ID, sender and recipient clears it. The ID is fixed when the message is saved.
- **Stale keys.** Validation in Stage 4: a recipient key added on the source after the import must be able to read the delivered message. Mitigation: keys are fetched from the source; fallback sends are re-encrypted before upload.
- **Look final on first paint** (AGENTS.md). Mitigation: the delivery state is server-rendered on each message card, and only real changes (sending → sent) update after paint.
- **The relay token on Messages pages.** Mitigation: rendered only on a loopback local-development request, the same guard as `/local/`. The relay keeps checking Origin and the token.
- **Rollback:** additive. Without the connection marker, every code path behaves as today.

## Stage 1

**Estimate: 0.20**

- Goal: the local copy records which messages it still owes zenmemes.com.
- Dependencies: none.
- Expected changes:
  - **Connection marker:** Connect's last step (`saved_copies`) also writes `state/private/local_connection.json` (source, identity ID, username, time; 0600). Pull refreshes it.
  - New `ForumRewrite\Messaging\LocalMessageDeliveryStore`: table `private_message_deliveries` in the local messages database. Columns: `message_id` PK, `state` (`waiting`, `sent`, `kept_local`), `reencrypt` 0/1, `attempts`, `last_error`, `last_attempt_at`, `sent_at`.
  - Local `POST /api/private_messages` on a connected loopback copy takes an optional `delivery: "waiting" | "reencrypt"` and writes the record in the same transaction as the envelope. Elsewhere the field is rejected.
  - `private_message_item.php` gets `data-delivery-state` from the record, and the conversation/conversations JSON carries `delivery_state`, only in a connected copy.
- Verification approach:
  - `LocalMessageDeliveryTest`: save with each value, refusal without the marker or off loopback, rendered state and JSON field, and no records or attributes in a never-connected copy.

## Stage 2

**Estimate: 0.20**

- Goal: the relay can fetch current keys and deliver one waiting message.
- Dependencies: Stage 1.
- Expected changes:
  - `LocalDevelopmentRemote::PATHS` adds `GET /api/private_messages/recipient_keys` and `POST /api/private_messages`.
  - New relay actions, each signing in with a fresh browser-signed challenge:
    - `send_keys` returns your encryption keys and the recipient's, from the source.
    - `send` reads the envelope from the local store, refuses one marked `reencrypt`, and POSTs it with its ID. On a matching accepted message, it sets the local `created_at` to the source's (new `PrivateMessageStore::setCreatedAt`) and marks it `sent`. Otherwise it stores `attempts`, `last_error` and `last_attempt_at`, and fails with Details.
  - `replace_envelope` swaps the envelope of a `waiting` + `reencrypt` message for a re-encrypted one, from the same sender with the same ID, and clears the flag.
  - Relay time limit for each: 30 s.
- Verification approach:
  - A stand-in source in `LocalDevelopmentImportTest`: accepted, then repeated with the same ID (200, same message), refused (403), malformed answer, timeout. Each test checks the record afterwards, that `replace_envelope` refuses a `sent` message, and that the relay still refuses unlisted paths.

## Stage 3

**Estimate: 0.25**

- Goal: Send in a connected copy saves first, then delivers.
- Dependencies: Stage 2.
- Expected changes:
  - The Messages pages of a connected loopback copy carry `data-local-source` and `data-local-token`, with `openpgp_loader.js` and `browser_signing.js` (for challenge signing) when not already loaded.
  - `private_message_compose.js`, connected mode:
    1. `send_keys` with a 10 s limit, else the local `recipient_keys` with `reencrypt`;
    2. `prepareEnvelope` gains an option to take key lists;
    3. local POST with `delivery`;
    4. `send` (only if not `reencrypt`).
  - The attempt keeps its message ID, as today.
  - `private_message_conversation.js` shows **Sending to zenmemes.com…** on a waiting message, then sent, or **Not sent yet · Send now**, reusing `showStatus` with Details. Send now re-encrypts first when flagged.
- Verification approach:
  - `tests/browser/local_message_send.mjs`, two instances as in `local_message_pull.mjs`. Send "hi" and check it arrives on the source with the same ID and time. Block the relay, send "hi 2" and check it shows Not sent yet across a reload. Unblock, press Send now, and check it is sent once.
  - Screenshots at 390 and 1100.

## Stage 4

**Estimate: 0.20**

- Goal: Connect and Pull catch up, and earlier messages are handled.
- Dependencies: Stage 3.
- Expected changes:
  - `runConnect` gets a new first stage, `send_waiting`: list waiting messages, oldest first (new relay action `waiting`). For each message marked `reencrypt`: decrypt with your key, run `send_keys`, re-encrypt, then `replace_envelope`; then `send`. The status line reads "Sending 2 waiting messages…", and the summary adds "Sent 2". A failure stops the pass with Details and keeps the rest waiting.
  - `LocalMessagePull` records `sent` for messages from you that arrive in or match the export.
  - **Earlier messages:** your messages with no record after a pull are counted. `/local/` shows "N messages you wrote here aren't on zenmemes.com" with **Send them**, which marks them `waiting` + `reencrypt` and runs `send_waiting`, and **Leave them here**, which marks them `kept_local`. New relay actions `earlier` and `mark_earlier`.
- Verification approach:
  - Browser test continued:
    - Write locally with the relay blocked, then add a new recipient key on the source. Pull sends the message re-encrypted, and the new key decrypts it.
    - A message saved before the marker is listed, and Send them delivers it.
    - Leave them here stops the prompt.
    - Pull afterwards adds 0 new.
  - PHP test for the pull's `sent` backfill.

## Stage 5

**Estimate: 0.10**

- Goal: docs and the real replay.
- Dependencies: Stage 4.
- Expected changes:
  - Concepts: *Messages pull* becomes pull and send (`local_development_import.md`); a new *local message delivery* concept.
  - Step 4 summary.
- Verification approach:
  - Smoke set plus the cycle's tests; `local_message_pull.mjs`, `key_handoff.mjs` and `local_development.py` still pass.
  - Ilya replies from his local copy; it arrives on zenmemes.com, and Pull adds 0 new.

## Concepts Touched

- [Local development import](../../concepts/local_development_import.md): changed.
- New *local message delivery*.
- [Key handoff](../../concepts/key_handoff.md): reused.

## Study Checkpoint

2026-11-28T18:55Z; scope v2; starting revision `1d98d94b`; R1; P2 standing enrollment. Claude, single exposed rater.

- Step 3 handoff: **0.95 projected total**, up from 0.90. Reason: planning showed the composer stage needs page wiring on Messages (source, token and signing scripts), worth 0.05 more. Not hours or measured labor; no approval to advance.
