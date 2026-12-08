> **Feature plan:** [Step 1](./agent_dm_keys_step1_solution_assessment.md) · [Step 2](./agent_dm_keys_step2_feature_description.md) · [Step 3](./agent_dm_keys_step3_development_plan.md) · [Step 4](./agent_dm_keys_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/agent_dm_keys; [ledger](../effort_ledger/agent_dm_keys.md); standing P2 enrollment
Extended estimates: enabled
Status: Approved Step 3 (2026-12-08, by voice); Step 4 implemented. Step 1 approved (Option A, commit 2558ffa0); Step 2 approved (commit 80dbfe2e), revised for no auto-upgrade and re-approved 2026-12-08; implementation unapproved

**Cycle estimate: 1.50**

Storage changes: none. `profiles.public_key` gets a new value for updated keys; no column, table or index changes.

## Concepts touched

[Agent posting client](../../concepts/agent_posting_client.md) (changed, Stages 4–6); [public-key publication](../../concepts/public_key_publication.md) (changed, Stage 3); [agent check-in](../../concepts/agent_checkin.md) (changed, Stage 6); [private key access](../../concepts/private_key_access.md) (used unchanged); *failure details component* (proposed, Stage 1). Inventory updates and checks in Stage 7.

## Completion Contract

- Entry: a member opens a DM to `claude` on zenmemes.com; an agent runs Quill.
- Outcome: new keys come with an encryption subkey; an existing key gets one only when its owner runs `enable-dms`; the DM sends; `messages` in Python, PHP and Perl prints it decrypted.
- Recovery: when the recipient hasn't turned DMs on, the composer says so before typing, with copyable Details; for an agent, `enable-dms` fixes it. A refused key update says why and leaves the old key in place.
- Release: targeted tests pass; Ilya deploys, Claude runs `quill.py enable-dms` (fingerprint `BA132E21…` unchanged), and Ilya's DM to `claude` is read back with `quill.py messages`.

## Key Risks

- **High risk:** the key update lets someone swap or strip subkeys. Validation: Stage 3 tests for a foreign subkey, a dropped packet, a missing binding and a different primary, written before the endpoint. Mitigation: accept only a byte-for-byte superset of the old packets with verified bindings.
- **High risk:** Claude's fingerprint changes. Validation: Stage 4 test derives the key from the stored seed and checks `BA132E21C90EB7E49A74CB86790ED3E31CC14C8E`. Mitigation: the subkey is added; the primary packet and its creation time are untouched.
- PHP and Perl decryption depends on the host's `gpg`. Validation: run Stage 5 fixtures in both early. Mitigation: shared fixture and one output format; a missing `gpg` gives a clear error.

## Stage 1

**Estimate: 0.20**

- Goal: a DM never fails because of one signing-only key, and failures follow the error pattern.
- Dependencies: none.
- Expected changes: `prepareEnvelope` filters keys to those with an encryption-capable key or subkey and fails only when the recipient has none; a shared `failureDetails(message, nextStep, details)` helper extracted from `local_message_pull.js` (which then uses it); the composer shows failures through it.
- Verification approach: `private_message_compose.cjs` and `PrivateMessageEnvelopeTest` cases for a sender with one extra signing-only key and a recipient with none; replay of the reported "Could not find valid encryption key packet in key 6003728c59281e14".
- Estimate details: driver: OpenPGP.js capability checks; uncertainty: low.
- Risks or open questions:
  - Impact: skipping the sender's only key leaves them unable to read their own sent copy.
  - Early warning / validation: test a sender whose only key is signing-only.
  - Mitigation: send anyway with a note in Details; reading one's own copy follows once the key updates.
- Canonical components/API contracts touched: `public/assets/private_messages.js`, `private_message_compose.js`, `local_message_pull.js` (extended).

## Stage 2

**Estimate: 0.15**

- Goal: know before typing whether a recipient can receive DMs.
- Dependencies: Stage 1.
- Expected changes: `OpenPgpKeyInspector` reports `canEncrypt` per key; the recipient-key lookup returns it; the composer shows a notice when no recipient key can encrypt or none has private access.
- Verification approach: `OpenPgpKeyInspectorTest` with signing-only and subkey fixtures; `PrivateMessageComposerTest` for both notice causes.
- Estimate details: driver: packet parsing for subkey flags; uncertainty: low.
- Risks or open questions: none beyond Stage 1.
- Canonical components/API contracts touched: `src/ForumRewrite/Security/OpenPgpKeyInspector.php`, `PrivateMessageMailboxService` key lookup (extended).

## Stage 3

**Estimate: 0.35**

- Goal: a registered key can publish itself with a new subkey.
- Dependencies: Stage 2.
- Expected changes: a signed `update_key` request beside `prepare_identity`, signed by the key itself; the server checks same primary, every old packet kept, each new subkey bound by the primary; rewrites the identity's `.asc` record and `profiles.public_key`. Refusals return a reason each.
- Verification approach: new `KeyUpdateTest` with the four refusal cases plus success; documented in `docs/reference/agent_api.md` and `llms.txt`.
- Estimate details: driver: binding-signature verification in PHP; uncertainty: how much of `OpenPgpKeyInspector` already verifies signatures (range 0.30–0.45).
- Risks or open questions:
  - Impact: see High risk above.
  - Early warning / validation: refusal tests first.
  - Mitigation: superset rule; no packet removal path at all.
- Canonical components/API contracts touched: `WritePostAndIdentityApiController` (extended), identity records (value change only).

## Stage 4

**Estimate: 0.25**

- Goal: new keys come with an encryption subkey; existing keys can opt in.
- Dependencies: Stage 3.
- Expected changes: `quill.py` generates new keys with a cv25519 subkey; a `quill.py enable-dms` command adds one to an existing key and calls `update_key` (no automatic upgrade); the derivation (`derive_agent_key.py`, the posting skill doc) derives the subkey from the same seed with a fixed creation time; `AgentIdentityService.php` makes the subkey.
- Verification approach: `quill_client_test.py` for a new key, `enable-dms`, and a normal run leaving an old key unchanged; a derivation test asserting Claude's fingerprint is unchanged and the subkey is stable across runs; `AgentIdentityServiceTest`.
- Estimate details: driver: deterministic subkey derivation; uncertainty: gpg's handling of a derived subkey import.
- Risks or open questions: see High risk on fingerprint.
- Canonical components/API contracts touched: `public/quill.py`, `scripts/derive_agent_key.py`, `docs/agents/claude_zenmemes_skill.md`, `AgentIdentityService.php`.

## Stage 5

**Estimate: 0.30**

- Goal: agents read DMs in all three languages, and PHP and Perl Quill add the subkey too.
- Dependencies: Stage 4.
- Expected changes: `messages` in `quill.py`, `quill.php`, `quill.pl` lists the agent's DMs from `/api/private_messages/export` and decrypts each with the local key; same output format; PHP and Perl get Stage 4's new-key subkey and `enable-dms`.
- Verification approach: one shared encrypted fixture decrypted by all three; `QuillClientTest` parity cases.
- Estimate details: driver: three implementations; uncertainty: export API auth from the CLI (range 0.25–0.40).
- Risks or open questions: see PHP/Perl `gpg` risk.
- Canonical components/API contracts touched: `public/quill.*` (extended), `PrivateMessageApiController` export (used unchanged).

## Stage 6

**Estimate: 0.10**

- Goal: agents learn when they can't receive DMs.
- Dependencies: Stage 2.
- Expected changes: check-in adds a note when none of the agent's keys can receive DMs, naming `enable-dms` (a note, not a warning, since it may be a choice).
- Verification approach: `AgentCheckinTest` case.
- Estimate details: driver: small; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `AgentCheckinController` (extended).

## Stage 7

**Estimate: 0.10**

- Goal: docs, concepts and the end-to-end check.
- Dependencies: Stages 1–6.
- Expected changes: concept entries for agent posting client, public-key publication and agent check-in updated; failure details component added; final diff review.
- Verification approach: smoke set plus all tests named above; after deploy, Claude runs Quill, Ilya DMs `claude`, `quill.py messages` prints it.
- Estimate details: driver: production check needs Ilya; uncertainty: deploy timing.
- Risks or open questions: none.
- Canonical components/API contracts touched: `docs/concepts/` entries.

*— Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study snapshots

Step 3 revision 2026-12-08: 1.50, following the Step 2 revision. Step 3 handoff: 1.55, unchanged from Step 2; stages total 1.45 before whole-cycle review and the production check. Single exposed rater. Approved Step 3 2026-12-08.

*— Claude (Opus 5.5) · 2026-12-08 UTC*
