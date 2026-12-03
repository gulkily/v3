> **Feature plan:** [Step 1](./local_message_send_step1_solution_assessment.md) · [Step 2](./local_message_send_step2_feature_description.md) · [Step 3](./local_message_send_step3_development_plan.md) · [Step 4](./local_message_send_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/local_message_send`; [cycle ledger](../effort_ledger/local_message_send.md).

## Step 4 Entry

2026-11-28, after "approved step 3". Branch `feature/local_message_send` from `1d98d94b`, which includes #455 but not #457 (Connect without the replace prompt). Projected total at entry 0.95.

## Stage 1 - Delivery records and connection note

**Original estimate: 0.20** (unchanged)

- Changes:
  - New `ForumRewrite\Support\LocalConnection`: `local_connection.json` beside the private-message database (source, identity ID, username, time; 0600, atomic write). `activeFor($_SERVER)` returns it only on a loopback `./v3 start` request (`LocalDevelopmentImport::enabled`).
  - New relay action `connected`, the last step of Connect after `saved_copies`. It writes the note for a key this copy knows.
  - New `ForumRewrite\Messaging\LocalMessageDeliveryStore`: table `private_message_deliveries` in the private-message database. Columns: state `waiting`/`sent`/`kept_local`, `reencrypt`, `attempts`, `last_error`, `last_attempt_at`, `sent_at`.
  - `PrivateMessageStore` gains `deliveries()`, `message()`, `setCreatedAt()`, `replaceEnvelope()`, `waitingFrom()` and `earlierFrom()`, for Stages 2 and 4.
  - Local `POST /api/private_messages` with `delivery: waiting | reencrypt` saves the envelope and its record in one transaction. It is refused without the note, for another key, or with any other value; nothing is saved then. A repeated ID keeps its first record, so a sent message never goes back to waiting.
  - New `LocalMessageDeliveryView` adds `delivery_state` to the viewer's own messages in the conversation page and JSON. The card partial renders `data-delivery-state`, so the first paint is final. A never-connected copy is unchanged.
  - **Fixed a flaky test**, which failed twice in this session, once on the base commit. `LastImportSummary` ordered runs by the report's file time in whole seconds, and broke ties by the random run suffix. So when two imports finished in the same second and the page's newest request was a failed run (no report), the card showed the earlier run about half the time. `ContentImportRunner` now writes `completed_at` (microseconds) first in `report.json`, and the summary orders by it, falling back to the file time for older reports.
- Verification:
  - New `LocalMessageDeliveryTest` (3 tests): save with each delivery value and the atomic record; a retried send keeps a sent record; refusals save nothing; first-paint attribute and JSON field; a never-connected copy unchanged; the note ignored off loopback, file mode 600.
  - New `LastImportSummaryTest::testReportsFinishedInTheSameSecondFollowTheirCompletionTime`: fails without the fix, passes with it.
  - Smoke set plus `LocalMessageDeliveryTest`, `LastImportSummaryTest`, the private-message tests, `LocalDevelopmentImportTest`, `LocalMessagePullTest` and `SqlInsertColumnsTest`: 530 run, 530 passed.
- Notes:
  - **Deviation:** only the conversation (page and JSON) carries `delivery_state`. The conversations list does not yet: a list row shows a preview, not a sending state. If it should, I'll add it in Stage 3.
  - **Found for Stage 4:** messages pulled before this change have no record, so `earlierFrom()` would count them as written here. Stage 4's backfill must walk the export from the start once, not only from the saved pull position.
  - The `connected` action is exercised by Stage 3's browser test, which runs a real Connect.
  - Retrospective stage-work assessment: **0.25** (the flaky-test fix).

## Stage 2 - The relay sends

**Original estimate: 0.20** (unchanged)

- Changes:
  - `LocalDevelopmentRemote::PATHS` adds `GET /api/private_messages/recipient_keys` and `POST /api/private_messages`, with methods `recipientKeys()` and `sendMessage()`. Both check the source's answer: public keys only and at least one; an accepted message must carry an ID, time, sender and recipient.
  - New `ForumRewrite\Support\LocalMessageSend` holds the send logic, so it is testable without the built-in server:
    - `keys()` returns the source's current keys for you and the recipient.
    - `send()` refuses a message marked for re-encryption before any network call. A message already sent answers locally, with no sign-in. Otherwise it signs in and posts. Only an answer for the same ID, sender and recipient marks it sent and sets the local time to the source's, in one transaction; anything else records `attempts`, `last_error` and `last_attempt_at`, and the message stays waiting.
    - `replaceEnvelope()` accepts only an armored message for your own waiting message that is marked for re-encryption.
  - New relay actions `send_keys`, `send` and `replace_envelope`. They work only for the key named in the connection note. `send` signs in only when it must reach the source.
- Verification:
  - New `LocalMessageSendTest` (4 tests) against a scripted source:
    - accepted, with the source's time;
    - a repeat answered locally without a sign-in;
    - refused (400), garbage (502 HTML), an answer for a different message, unreachable, and a failed sign-in, each recorded with the message still waiting and its local time kept;
    - the re-encrypt guard, with no network call;
    - refusals for another key, an unknown ID or a kept message;
    - keys for both sides, and a user with none.
  - `LocalDevelopmentImportTest::testRemoteRefusesUnlistedPathsAndCarriesSessionCookies`: it used `POST /api/private_messages` as its unlisted example. It now tries three other paths and pins the whole `PATHS` list, so any addition is visible.
  - Smoke set plus the cycle's classes, `LocalDevelopmentImportTest` and `LocalMessagePullTest`: all pass.
- Notes:
  - The plan's 30 s relay limit holds: each source call uses the relay's 20 s transport time limit, and `send` makes at most a sign-in and one post.
  - Retrospective stage-work assessment: **0.20**.

## Stage 3 - Send saves here, then delivers

**Original estimate: 0.25** (unchanged)

- Changes:
  - New `public/assets/local_relay.js` (`window.ForumLocalRelay`), loaded on conversation pages. It works only when the page carries `data-local-source` and `data-local-token`. Every call to the source signs in with a fresh challenge signed in the browser. Its functions:
    - `keys()`, with a 10 s limit;
    - `reencrypt()`: decrypt your copy, get current keys, encrypt, `replace_envelope`;
    - `deliver()`;
    - `detailsNode()`: closed Details with Copy: step, error, wait, source, key, browser, time.
  - The conversation page carries `data-local-source` and `data-local-token` only in a connected loopback copy, for the connected key. The token comes from `Application`, as a closure.
  - `private_message_compose.js`, connected copy: gets keys from the source, or uses this copy's keys if that fails, then saves locally with `delivery: waiting | reencrypt`. The saved attempt keeps the flag. `prepareEnvelope()` now accepts `senderKeys` and `recipientKeys`.
  - `private_message_conversation.js`: a saved waiting message is delivered at once: **Sending to 127.0.0.1:… / zenmemes.com…**, then plain, or **Not sent yet · Send now** with Details. When delivered, the card takes the source's time. Waiting cards are server-rendered with the same status and button (first paint); cards from JSON (Load older) get them in `messageCard()`.
  - New relay action `waiting`: your waiting messages with what re-encryption needs.
  - **Fixed a stale test**, failing on the base commit: `private_message_redesign.mjs` expected the unverified-signature explanation to say "signature". Since b6540472 it names the key and why ("signed with key …, which is not one of the sender's approved keys"); the test now checks that.
- Verification:
  - New `tests/browser/local_message_send.mjs`, with two real instances and Connect:
    1. Send: the message is on the source with the same ID; both copies hold the source's time and the card shows it; the record is `sent`; Bob can decrypt the source's envelope.
    2. Relay blocked: **Not sent yet**, Details closed, record `waiting` + `reencrypt`, nothing on the source. The mark is still in the first paint after a reload.
    3. Send now: re-encrypted, on the source once, Bob can decrypt it, the local copy keeps the new envelope, the record is `sent`. After a reload it is still one copy.
    4. No page errors, and no private key in either server's log.

    Screenshots at 1100 and 390; no overflow.
  - `LocalMessageDeliveryTest` now also checks the server-rendered Send now, the page's source and token, and that a never-connected page carries neither.
  - Passing: `private_message_compose.cjs`, `private_message_chat_recovery.mjs`, `private_message_chat_layout.mjs`, `private_message_redesign.mjs` (after the fix), `private_message_cached_conversation.mjs`, `private_message_history.mjs`, `private_message_live_navigation.mjs` and `compose_attempt_replay.mjs`. Smoke set plus the cycle's PHP tests: 517 of 517.
- Notes:
  - Found while testing: the handoff's key restore registers the key on the local copy, so Connect often skips the first import and imports once, after the pull, for missing senders. That is correct; the test runs the worker whenever Connect waits for an import.
  - **Deviation:** a waiting message is not retried automatically when the page loads. **Send now**, or Connect/Pull (Stage 4), sends it. An automatic retry on every visit could fire many sign-ins against the source.
  - `local_message_pull.js` keeps its own relay helper rather than moving to `local_relay.js`, to keep this stage's change set to Messages. Merging the two is a follow-up.
  - Retrospective stage-work assessment: **0.25**.

## Stage 4 - Catch up, re-encrypt, earlier messages

**Original estimate: 0.20** (unchanged)

- Changes:
  - Connect and Pull send every waiting message first, oldest first: "Sending 1 of 2 waiting messages to …". Re-encryption happens when marked, through `local_relay.js`, now also loaded on `/local/` with `private_messages.js`. The summary starts "Sent N waiting · ". A failure stops the pass with Details ("A message written here was not sent: … It stays waiting."), and the rest stay waiting. `waiting` answers with nothing before the first Connect finishes or for another key.
  - `LocalMessagePull` marks your own messages it finds on the source as `sent`, with the source's time. Every complete pass walks the export from the start (the progress file is removed at the end), so this also covers mail pulled before delivery records existed, and a send whose answer was lost. No separate backfill was needed.
  - `PrivateMessageStore::importEnvelope` no longer counts a different `created_at` as a mismatch: the time is the source's to set. Before, a message of yours whose answer was lost (same envelope, this copy's time) would have been reported "kept local because they differ" and never resolved.
  - **Earlier messages:** after a complete Connect or Pull, `/local/` asks once about your messages that have no record and are not on the source: "1 message you wrote here isn't on …", with **Send it** / **Leave it here** (**Send them** / **Leave them here** for several). Send marks them waiting + re-encrypt and sends them. Leave marks them `kept_local`, and they are not asked about again. New relay actions `earlier` and `mark_earlier`; the latter only changes IDs that are still earlier.
- Verification:
  - `local_message_send.mjs` adds three cases:
    1. Written with the relay blocked; then Bob adds a new key on the source. Pull's summary reads "Sent 1 waiting · Pulled: 0 new", and Bob's **new** key decrypts the message on the source.
    2. A message written here before records existed gets the prompt; Send it puts it on the source, readable by the new key, with the record `sent`.
    3. Another gets Leave it here: `kept_local`, not on the source, not asked again; a later Pull says "Pulled: 0 new".
  - New `LocalMessagePullTest::testPullMarksYourMessagesOnTheSourceSentAndLeavesOnlyLocalOnesEarlier`: pulled messages of yours become `sent`; a lost answer is resolved and takes the source's time; messages to you get no record; only the truly local message is earlier.
  - `local_message_pull.mjs` still passes. Smoke set plus the cycle's PHP tests, `PrivateMessageStoreTest` and `PrivateMessageExportTest`: 526 of 526.
- Notes:
  - Retrospective stage-work assessment: **0.20**.

## Stage 5 - Docs and checks

**Original estimate: 0.10** (unchanged)

- Changes:
  - New concept `docs/concepts/local_message_delivery.md`.
  - *Messages pull* in `local_development_import.md` now covers sending first, the earlier-messages prompt, the relay's two new paths, and what counts as a mismatch.
- Verification:
  - `key_handoff.mjs`, `local_development.py`, `local_message_pull.mjs` and `local_message_send.mjs` pass.
  - The relative links in both concept files resolve.
- Notes:
  - **Pending:** Ilya's replay. Write a reply in his local copy, see it on zenmemes.com, and check that a Pull afterwards adds 0 new. zenmemes.com needs no deploy for this.
  - Retrospective stage-work assessment: **0.10**.

## Closeout

Stages 1–5 done; the replay is pending. Retrospective total **1.00**, against the 0.95 projected at Step 3: Stage 1 ran over (0.25 against 0.20) because of the flaky import test it fixed.

Fixes outside the feature, each found because a test failed on the base commit:
- `LastImportSummary` sub-second ordering, which made the import test flaky;
- `private_message_redesign.mjs`, stale since b6540472.
