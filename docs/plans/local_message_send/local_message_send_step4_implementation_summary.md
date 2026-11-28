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
