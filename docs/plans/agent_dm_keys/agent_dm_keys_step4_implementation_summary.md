> **Feature plan:** [Step 1](./agent_dm_keys_step1_solution_assessment.md) · [Step 2](./agent_dm_keys_step2_feature_description.md) · [Step 3](./agent_dm_keys_step3_development_plan.md) · [Step 4](./agent_dm_keys_step4_implementation_summary.md)

Debug mode: enabled (inherited from Step 3)
Effort study: railspike-effort / v3/agent_dm_keys; [ledger](../effort_ledger/agent_dm_keys.md); standing P2 enrollment
Extended estimates: enabled
Status: in progress; Stages 1–2 done
Planning gate: Step 1 `2558ffa0`, Step 2 `80dbfe2e` (revised and re-approved in a later commit), Step 3 approval commit on `plans/agent-dm-keys`. Started on Ilya's spoken "go ahead and start", 2026-12-08.

**Step 4 entry projection: 1.50** (reaffirms Step 3)

## Stage 1 - DMs skip signing-only keys; shared failure details

**Original estimate: 0.20** (unchanged)

- Changes:
  - `public/assets/private_messages.js`: keys that can't encrypt (OpenPGP.js `getEncryptionKey` fails) are skipped on both sides; the send fails only when the recipient has no usable key, with "@user can't receive private messages yet…" and `details` (step, recipient, key count, skipped key IDs, next step).
  - `public/assets/failure_details.js` (new): the shared Details disclosure with Copy, extracted from `local_message_pull.js`, which now uses it.
  - `private_message_compose.js` shows Details under its feedback; `private_message_conversation.js` shows them under a "Not sent" message. Scripts load it before `private_messages.js` on the three pages that use DMs.
- Verification:
  - `./v3 test PrivateMessageEnvelopeTest`: 3 passed, including a replay of the reported error ("Could not find valid encryption key packet in key 6003728c59281e14") with a signing-only key on each side, and a recipient with only signing keys.
  - `./v3 test --smoke PrivateMessageEnvelopeTest PrivateMessageComposerTest PrivateMessagePageControllerTest`: 517 passed.
  - Not run: Playwright browser tests (`local_message_pull.mjs`, conversation pages); a real-browser check comes in Stage 7.
- Notes:
  - Key objects without `getEncryptionKey` (test doubles) count as usable.
  - A sender whose own keys are all signing-only still sends; they just can't read their own copy until they turn DMs on.
  - Retrospective stage work: 0.20.

## Stage 2 - Know before typing whether a recipient can receive DMs

**Original estimate: 0.15** (unchanged)

- Changes:
  - `OpenPgpKeyInspector::canEncrypt()` reads gpg's key capabilities ("E" on the pub line); null when gpg can't read the key.
  - `/api/private_messages/recipient_keys?purpose=encryption` adds `can_encrypt` to each key row.
  - `ForumPrivateMessages.receivability(token)` returns can / can't (no key with private access, or keys that only sign) / unknown.
  - The composer shows a notice with Details on load when the recipient can't receive DMs; an unknown answer shows nothing and never blocks sending.
- Verification:
  - `OpenPgpKeyInspectorTest`: new case with generated keys, signing-only (false), with cv25519 subkey (true), garbage (null).
  - `PrivateMessageComposerTest`: new `private_message_receivability.cjs` covers both notice causes, a recipient who can receive, and an unknown answer.
  - `./v3 test --smoke` plus the DM tests above, `PrivateMessageApiRoutingTest`, `LocalMessageSendTest`: 529 passed.
  - Not covered: no direct API test for `can_encrypt` (one line over the tested inspector); a real-browser check comes in Stage 7.
- Notes:
  - The check runs gpg once per recipient key on each composer load. Fine at current key counts; worth caching if a user ever has many keys.
  - A connected local copy still checks against its own server, not the source.
  - Retrospective stage work: 0.15.
