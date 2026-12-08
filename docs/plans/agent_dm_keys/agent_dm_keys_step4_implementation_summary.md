> **Feature plan:** [Step 1](./agent_dm_keys_step1_solution_assessment.md) · [Step 2](./agent_dm_keys_step2_feature_description.md) · [Step 3](./agent_dm_keys_step3_development_plan.md) · [Step 4](./agent_dm_keys_step4_implementation_summary.md)

Debug mode: enabled (inherited from Step 3)
Effort study: railspike-effort / v3/agent_dm_keys; [ledger](../effort_ledger/agent_dm_keys.md); standing P2 enrollment
Extended estimates: enabled
Status: in progress; Stage 1 done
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
