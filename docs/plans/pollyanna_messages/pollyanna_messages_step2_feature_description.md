> **Feature plan:** [Step 1](./pollyanna_messages_step1_solution_assessment.md) · [Step 2](./pollyanna_messages_step2_feature_description.md) · [Step 3](./pollyanna_messages_step3_development_plan.md) · [Step 4](./pollyanna_messages_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/pollyanna_messages` ([ledger](../effort_ledger/pollyanna_messages.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.65** (Step 1: 0.55)
Status: approved 2026-12-30 ("approved step 2")
Feedback item: none found in `docs/feedback/items/`
Storage changes: none planned. Any read-model table, column or index is a stop-and-ask.

# Step 2: Feature Description — Pollyanna messages

Approved direction: Step 1 Option A as revised (approved 2026-12-30, commit `5ee2e52`).

## Problem

A message written on a Pollyanna site cannot be posted on a v3 site without losing its signature. v3 accepts only its own record format.

## Concepts touched

- Pollyanna message: proposed new concept. A clearsigned OpenPGP text with an optional footer added by the Pollyanna server.
- [Signed post bundle](../../concepts/signed_post_bundle.md): extended with a second accepted form.
- [Public key publication](../../concepts/public_key_publication.md): extended; a key can arrive by paste.
- [Staged submission](../../concepts/staged_submission.md): prior art for holding a submission; reuse decided in Step 3.
- [Ported thread](../../concepts/ported_thread.md): prior art for a post the server writes around text from another site; not changed.
- [Shared composer](../../concepts/shared_composer.md): changed.

## User stories

- As a Pollyanna author, I want to paste my signed message into a v3 site so that it appears as my post with my signature intact.
- As a Pollyanna author, I want to paste my public key the same way so that the site can check my messages.
- As a reader, I want a Pollyanna post to look like any other post so that I do not have to learn a second format.
- As a reader who checks things, I want the original signed text and footer under details so that I can verify the post myself.
- As an operator, I want a Pollyanna key to follow the same approval rules as any key so that the import path is not a way around approval.

## Core requirements

- The composer and the post API accept a clearsigned Pollyanna message and a Pollyanna public key block by paste, from anyone, with no sign-in.
- The exact pasted bytes are kept in the record. The post that readers see is made from the signed text: the first line is the title, the rest is the body.
- A message is checked against its key before it becomes a post. A message whose key is not on the site is held, not refused, and becomes a post when the key arrives. A message with a bad signature is refused with the reason.
- The footer lines (`Cookie`, `Received`, `Client` and others) are kept as headers. Readers see them only under details. Repeated footer lines are kept once.
- A key's first post creates a v3 identity. Its username comes from the key's user ID. The identity starts unapproved and follows the usual approval rules.

## Delivery scope

- Work type: application change, plus the concept entry and a reference note.
- Out of scope: key lookup on another site (Option B), whole-site import (Option C), Pollyanna replies (`>>`), votes and hashtags-as-labels, and Quill commands.

## Completion boundary

- Normal entry: the New thread composer, and the post API.
- End-to-end outcome: paste a key, paste a message, and the thread page shows the post under the key's identity with a checked signature; details show the original text and footer.
- Recovery: a held message says what key it waits for (the 16-character key ID). A refused paste says why and keeps the text in the form.
- Release: merged, deployed, and the sample message from the request posted on zenmemes.com with its real key.

## Known user or environment

Ilya posts from an iPhone to zenmemes.com (DreamHost). The check uses that host's `gpg`. Evidence needed there: the real sample and its real key verify after deploy. The workspace test (`gpg` 2.4.4, stand-in 512-bit key) does not prove this.

## Risks

- **The host's `gpg` refuses small RSA keys.** Impact: nothing verifies. Earliest validation: Ilya runs one `gpg --verify` on the host, or pastes the real key here, before Step 3. Mitigation: a named `gpg` option for weak keys, limited to this path.
- **The signature covers the Pollyanna text, not the v3 record around it.** Impact: the title and headers are server-written, as with ported posts. Mitigation: keep the exact bytes and show them under details, so anyone can recheck.
- **Weak keys become approvable identities.** A 512-bit RSA key can be forged with modest effort. Impact: an approved Pollyanna identity is weaker than a v3 one. Mitigation: show the key type on the identity; whether such a key can become an operator is a Step 3 question.
- **Held messages collect without limit.** Mitigation: a count and age limit, as held ports have.

## Shared component inventory

- `Write/LocalWriteService` (`createSignedPost`, `createPortedThread`, `linkIdentity`): extend; the Pollyanna path ends in the same post writer. No second writer.
- `Write/SignedPostIdentity`, `Write/SignedPostBundleValidator`: extend to resolve an identity from a pasted key.
- `Security/OpenPgpSignatureVerifier`, `OpenPgpKeyInspector`, `SignatureCheckCache`: extend the verifier to check a clearsigned text; reuse the inspector and cache unchanged.
- `Write/StagedSubmissionStore` and `Port/HeldPortStore`: one of these holds waiting messages; Step 3 picks. No third store unless neither fits, with the reason recorded.
- `Canonical/CanonicalPathResolver`, `records/public-keys/`: reuse for key storage.
- `Canonical/PostRecordParser`: extend for the kept footer headers.
- Composer templates and the post details view: reuse; no new page.
- `/api/` route list and `docs/reference/agent_api.md`: extend.

## Simple user flow

1. A person opens New thread and pastes a Pollyanna public key block. The site stores the key.
2. The person pastes a Pollyanna signed message.
3. The site checks the signature and shows the new thread.
4. A reader opens details and sees the original signed text and footer.
5. If step 1 is skipped, the site holds the message and names the key it waits for. When the key is pasted, the thread appears.

## Success criteria

- The sample message and its key produce one thread whose signature status is "checked".
- The kept bytes match the pasted bytes exactly.
- A message with one changed character is refused.
- A message without its key is held, then posted when the key arrives, with no second paste of the message.
- The new identity is unapproved until approved by the usual means.
- No read-model schema change.

## Assumptions to confirm

1. "A held message is visible only to operators until its key arrives."
2. "A Pollyanna key becomes a v3 identity on its first post."

## Effort snapshot

`v3/pollyanna_messages` · Step 2 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.65** (Step 1: 0.55) · scope v2 unchanged; the rise is new understanding: the post needs a server-written record around the signed text, and the verifier needs a clearsigned mode · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
