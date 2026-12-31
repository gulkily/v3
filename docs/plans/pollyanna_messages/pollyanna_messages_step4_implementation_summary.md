> **Feature plan:** [Step 1](./pollyanna_messages_step1_solution_assessment.md) · [Step 2](./pollyanna_messages_step2_feature_description.md) · [Step 3](./pollyanna_messages_step3_development_plan.md) · [Step 4](./pollyanna_messages_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/pollyanna_messages` ([ledger](../effort_ledger/pollyanna_messages.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.70** (Step 4 entry, reaffirmed from Step 3)
Feedback item: none found in `docs/feedback/items/`
Storage changes: none in the read model.

# Step 4: Implementation Summary — Pollyanna messages

Planning commits: Step 1 `5ee2e52`, Step 2 `bb7831e`, Step 3 `e6dfcb8`. Branch `feat/pollyanna-messages`.

## Stage 1 - Read and check a message

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `Canonical/PollyannaMessage`: reads a clearsigned message into signed text, signature block, key ID, signing time, title, body and footer (repeated lines kept once).
  - `OpenPgpSignatureVerifier::verifyClearsigned`: checks the parsed text against the signature block through the existing detached check. This differs from the plan's "take the text from gpg's output": gpg verifies exactly the text we show, so no second text source exists.
  - Fixtures in `tests/fixtures/pollyanna/`: stand-in 512-bit RSA keys and messages made with OpenPGP.js 2.6.2.
- Verification: `./v3 test PollyannaMessageTest`: 6 passed (good, changed text, wrong key, dash escapes, CRLF, repeated footer, no footer, whole-block matching). The sample from the request parses to key ID `299BC5962B7ADE7C`; its signature is not checked, because the key is not in hand.
- Notes: gpg 2.4.4 in this workspace accepts the 512-bit key with no extra option.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## Stages 2, 3 and 5 - Key paste, message to thread, hold

**Original estimates: 0.05 (Stage 2), 0.15 (Stage 3), 0.10 (Stage 5)**
**Retrospective: 0.05, 0.20, 0.10**

One commit covers three stages. They share one method chain in `LocalWriteService` (`acceptPollyannaText` → key or message → hold or release), and splitting it by hunk would have left commits that do not run. This is a departure from one commit per stage.

- Changes:
  - Flag `FORUM_POLLYANNA_MESSAGES_ENABLED` (Authoring group, default off).
  - Route `POST /api/create_pollyanna_post`, one field `text`; listed in `ApiRouteCatalog`.
  - Key: `acceptPollyannaKey` reuses `linkIdentity` with its automatic bootstrap anchor. The identity is unapproved and named from the key's user ID. A key already on the site returns its identity.
  - Message: `createPollyannaPost` verifies first, then writes the record, in the write lock. Post ID and `Created-At` come from the signed bytes and signing time; a repeat returns the same post. Footer lines become `Pollyanna-*` headers.
  - **Changed from the plan:** the original bytes are stored as the record's `.asc` file, not as a new kind of file. Retraction, history purge, source links, export and the details page already handle `.asc`, so nothing else had to learn a new file.
  - `ReactionSignature::status` recognizes a clearsigned `.asc` beside a post, checks it, and requires the record's subject and body to be the signed text (`PollyannaMessage::matchesRecord`). Every reader of signatures goes through this function.
  - Hold: `Write/HeldPollyannaStore` (200 messages, 30 days), released by the key path; a failed release stays held with its reason. Operators see and discard held messages on `/staged/`.
- Reuse decisions: `linkIdentity`, `publicKeyForIdentity`, `KeyRetirement::assertActive`, `RecordReceipt`, `commitCanonicalWrite`, `synchronizePostDerivedState` reused unchanged. New store explained in its class comment: `StagedSubmissionStore` is keyed by post ID and author.
- Verification: `./v3 test PollyannaPostApiTest HeldPollyannaStoreTest StagedPageTest FeatureFlagEvaluatorTest`: all passed. Covered: flag off, new key, repeated key (CRLF), good message (CRLF), exact stored bytes, footer once, `verified` status, repeat, changed text refused with reason, forged record `invalid`, hold, wrong key does not release, release, rebuild with verified attribution on, operator sees and discards, member cannot.
- Notes:
  - The first post is not the identity's bootstrap. The identity gets the standard automatic anchor, as browser keys do. The maintainer's "first post is the bootstrap?" is still open.
  - A message whose text the site's text rules would change (for example emoji where emoji are off) is refused with the reason, not held.
  - Hashtags in a Pollyanna message do not become labels in this cycle.
  - The `.received` receipt for an old message is not covered by a test; the fixtures are signed now.
  - `Staged (N)` on Unread does not count held Pollyanna messages.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## Stage 4 - Checked signature and original text for readers

**Original estimate: 0.15**
**Retrospective: 0.05**

- Changes:
  - No read-model change was needed. The stop-and-ask did not trigger. Storing the message as `.asc` means the post details page already shows a Signature link to the original text and footer, and a Public key link.
  - `OpenPgpKeyInspector::keyType` reads the key type and size from the key packet. A profile's technical details show it ("RSA 512", "Ed25519").
- Verification: `./v3 test PollyannaMessageTest` (7 passed, includes `keyType`). Probed by hand on a test server: post details, the `.asc` source page, the profile page and the thread page. The thread page shows no footer and no armor.
- Notes: the details page shows the Signature link without a status word, as it does for every signed post. No "checked" label was added. The status is `verified` through `ReactionSignature::status`, and with verified attribution on the post counts as its author's.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## Stage 6 - New thread composer

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `/compose/thread` (form post): a body that is one whole message or key block goes to `acceptPollyannaText`. A posted message redirects to its thread. A key shows "Key stored: <name>." A held message shows "Waiting for public key <ID>." A refusal shows the reason and keeps the text in the form.
  - `browser_signing.js`: `isPollyannaPaste` lets such a form submit as typed, so the browser's own key does not sign it. The form carries `data-pollyanna-messages="1"` only while the flag is on.
  - No new controls or help text. Three short notices were added.
- Verification:
  - `./v3 test PollyannaPostApiTest` (form tests, no JavaScript): passed.
  - Real browser (Chrome, Playwright, plain theme), JavaScript on, 1280 and 375 wide: key paste shows the notice; message paste lands on the thread; no page errors. This run caught a wrong length in the key-block match, fixed before commit. The script is not in the repository.
  - Not done: the pixel-art theme check named in the plan, and a physical iPhone.
- Notes: only the New thread composer takes the paste. A reply form signs it as an ordinary reply.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## Stage 7 - Documentation

**Original estimate: 0.05**
**Retrospective: 0.05**

- Changes: `docs/concepts/pollyanna_message.md`, `docs/specs/pollyanna_message_v1.md`, a section in `docs/reference/agent_api.md`, a line in `docs/reference/openpgp.md`, a section in `docs/specs/canonical_post_record_v1.md`, a flag-dependent line in `/llms.txt`, and the plan index.
- Verification: `./v3 test LlmsTxtRendererTest ApiRouteCatalogTest PlatformDocsCatalogTest`: passed. Source paths in the concept entry resolve.
- Notes: the concept entries for signed post bundle, public key publication and shared composer were not edited; the new entry links to the code they describe.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
