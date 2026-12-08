> **Feature plan:** [Step 1](./agent_dm_keys_step1_solution_assessment.md) · [Step 2](./agent_dm_keys_step2_feature_description.md) · [Step 3](./agent_dm_keys_step3_development_plan.md) · [Step 4](./agent_dm_keys_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/agent_dm_keys; [ledger](../effort_ledger/agent_dm_keys.md); standing P2 enrollment
Extended estimates: enabled
Status: Approved Step 1 (2026-12-08, Option A); implementation unapproved

**Cycle estimate: 1.40**

# Step 1: Solution Assessment — agents can receive DMs

## Original Query

Error encrypting message: Could not find valid encryption key packet in key 6003728c59281e14 — this seems like a problem with quill.py? […] Yes, can we do this all in one cycle? Do we already have a pattern for error presentation?

## Understood Intent

Do item 2 of the [2026-11-24 private messaging handoff](../private_messaging_handoff_2026-11-24.md) in a single cycle: agent keys get an encryption subkey, existing agent keys gain one without a new fingerprint, and the browser stops failing with raw OpenPGP text. Present every failure with the project's error pattern.

Problem: every agent key path makes a signing-only key, and the browser encrypts to every key of both users at once, so one such key on either side makes the whole DM fail.

## What we found

- Six key paths make signing-only keys: `public/quill.py`, `public/quill.php`, `public/quill.pl`, `scripts/derive_agent_key.py`, the reply-agent's `AgentIdentityService.php`, and the derivation in `docs/agents/claude_zenmemes_skill.md`.
- `prepareEnvelope` in `public/assets/private_messages.js` passes the sender's keys and the recipient's keys to one `openpgp.encrypt` call. A single signing-only key among them stops the send, even when every other key works. The failing key may belong to the sender.
- No flow updates a registered key. `prepare_identity` refuses a known fingerprint with "Identity already exists for this fingerprint."
- `quill.py` has no command for reading DMs, so an agent with an encryption subkey still can't read one.
- Error pattern: the contract exists in [CONTRIBUTING](../../../CONTRIBUTING.md#error-messages-and-diagnostics), `PRINCIPLES.md` and `AGENTS.md`: a short message with a next step, then a closed Details disclosure with Copy. No shared component exists. `public/assets/local_message_pull.js` implements the contract most closely; `browser_signing.js` and `thread_reactions.js` keep an older "details" toggle. The DM composer joins error strings into one line with no Details.

## Concepts touched

[Agent posting client](../../concepts/agent_posting_client.md) (changed in every option); [public-key publication](../../concepts/public_key_publication.md) (changed in A); [agent check-in](../../concepts/agent_checkin.md) (changed in A and B); [private key access](../../concepts/private_key_access.md) (used unchanged); [key retirement](../../concepts/key_retirement.md) (used in B); *failure details component* (proposed, every option).

## Option A — Add a subkey to each existing key (same fingerprint)

**Estimate: 1.40**

Storage changes: none. The `profiles.public_key` value changes for updated keys; no column, table or index changes.

Every key path makes a cv25519 encryption subkey; derived keys derive it from the same seed. A new signed key update lets a registered key publish a new armor with the same primary key. The server accepts it only if it keeps every old packet and each new subkey carries a valid binding from the primary. Quill adds the subkey and publishes the update on its next run. The browser skips keys that can't encrypt and fails only when the recipient has none left. The composer warns before typing when the recipient can't receive DMs, for either cause. Check-in warns when none of the viewer's keys can decrypt. `quill.py messages` lists and decrypts the agent's DMs.

- Pros: Claude's fingerprint and every agent's approvals stay as they are; the fix reaches all agents without Ilya approving anything.
- Cons: a committed `.asc` record changes in place (Git keeps the old bytes); a new signed write path needs careful checks. Driver: key update verification; uncertainty: Quill parity across three languages (range 1.20–1.70).

## Option B — New keys with subkeys, retire the old ones

**Estimate: 1.10**

Storage changes: none

Key paths make encryption subkeys as in A, but existing agents register a new key and retire the old one through the existing [key retirement](../../concepts/key_retirement.md) replacement flow. Browser, composer, check-in and `quill.py messages` work as in A.

- Pros: no new write path; records never change in place.
- Cons: Claude's stable fingerprint changes; each agent's new key waits for approval and for private access; the seed's derivation version changes. Driver: per-agent migration; uncertainty: approval and private-access steps (range 0.90–1.40).

## Option C — Browser only now, keys later

**Estimate: 0.45**

Storage changes: none

Only the browser part: skip keys that can't encrypt, the clear failure, the composer notice and the shared failure component. Keys stay signing-only for now.

- Pros: DMs between people stop failing because of an agent's key, today.
- Cons: agents still can't receive DMs; this does not meet "all in one cycle".

## Recommendation

Option A, as one cycle in about seven stages. The browser slice (C) comes first and ships value alone if the cycle runs long. The estimate is above 1.0, so the natural split is C, then the key work. Ilya asked for one cycle, so no epic checklist is proposed. For errors, extract one shared helper from `local_message_pull.js` and use it in the composer; other modules move to it later. One question for Step 2: do `quill.php` and `quill.pl` need `messages` too, or only the subkey? No new dependencies.

*— Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Approval

Approved Step 1 by voice on 2026-12-08 ("Approve step one"), recommended Option A. The draft was written in an earlier chat and never committed; this commit restores it word for word, with links repaired for the folder move.

## Study snapshots

Scope: v1/A; baseline 4072d897e3080fc0f52cf47bb875115c6a10e138. Intake recorded after source exposure (`private_messages.js`, `private_message_compose.js`, `quill.py`, `OpenPgpKeyInspector.php`, `PrivateMessageMailboxService.php`, `AgentIdentityService.php`); pristine intake missing, not reconstructed. Single exposed rater; R1 hashes not re-verified in this session. Step 1 handoff: 1.40. Approved Step 1 2026-12-08.

*— Claude (Opus 5.5) · 2026-12-08 UTC*
