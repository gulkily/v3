> **Feature plan:** [Step 1](./pollyanna_messages_step1_solution_assessment.md) · [Step 2](./pollyanna_messages_step2_feature_description.md) · [Step 3](./pollyanna_messages_step3_development_plan.md) · [Step 4](./pollyanna_messages_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/pollyanna_messages` ([ledger](./effort_ledger/pollyanna_messages.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.45**
Status: awaiting approval
Feedback item: none found in `docs/feedback/items/`

# Step 1: Solution Assessment — Pollyanna messages

## Original Query

Hi Claude, I would like for ZenMemes to accept Pollyanna-style messages. They look like this:

[A clearsigned OpenPGP message: `-----BEGIN PGP SIGNED MESSAGE-----`, `Hash: SHA256`, a title line, a `source:` line and body text, a `-----BEGIN PGP SIGNATURE-----` block, then a `-- ` separator and a footer with `Cookie: B55DAB0B0617634B`, `Received: 1734651713`, `Client: B7F410756C7146CE`, each line appearing twice.]

I guess this is also incomplete without the public key(s), but you can probably fetch the public key by client ID or cookie ID?

## Understood Intent

A message written on a Pollyanna site can be posted on a v3 site as it is, and still show who signed it.

## What the sample shows

- The signature names its key: key ID `299BC5962B7ADE7C`, made 2024-12-19 23:41:53 UTC, the same second as `Received`.
- `Cookie` and `Client` are not key IDs. Pollyanna's server adds them after the signature (`store_new_comment.php`): a browser cookie value and a browser fingerprint hash. They cannot find the key. The key ID in the signature can: Pollyanna keeps each public key as its own text item and serves an author page at `/author/<KEYID>/`.
- The signature is about 512 bits of RSA. v3 keys are ed25519, and v3 checks detached signatures with `gpg` against a 40-character fingerprint. Whether today's `gpg` accepts this key size and a clearsigned message is not tested yet.
- v3 identities are full fingerprints. Pollyanna uses the 16-character key ID. The full fingerprint is known only when the key is in hand.

## Problem Statement

v3 accepts only its own record format, so a Pollyanna message cannot be posted without losing its signature.

## Concepts touched

- Post record and write path (`Write/LocalWriteService`, `Write/StagedSubmissionStore`): changed in every option.
- Signature check (`Security/OpenPgpSignatureVerifier`): extended in every option.
- [Ported thread](../concepts/ported_thread.md): prior art for posts that started on another site; not changed.
- [Instance content import](../concepts/instance_content_import.md): extended in Option C only.

## Option A — Accept one pasted message

**Estimate: 0.45**

Storage changes: none planned. If the byline needs a new read-model field, that is a stop-and-ask.

The compose form and the post API accept a clearsigned Pollyanna message. v3 keeps the exact bytes as a file in the record, makes a post from the signed text (first line is the title), and shows the footer under Details. The post is marked "signature not checked" until its key is known. A member can paste the public key block the same way; the check then runs and the mark changes.

- Pro: follows "accommodate first, verify later"; nothing is turned away.
- Pro: no outward requests.
- Con: someone has to supply each key.
- Uncertainty: `gpg` and 512-bit RSA keys.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option B — Option A, plus key lookup on a named Pollyanna site

**Estimate: 0.80**

Storage changes: none planned for the read model; one new setting for the site address.

As Option A. In addition, the operator names a Pollyanna site. When a message arrives with an unknown key ID, v3 asks that site for the key, stores it and runs the check.

- Pro: answers the question in the request; no manual key step.
- Pro: fits the principle that an instance looks outward only where its operator points it.
- Con: Pollyanna has no documented key address for programs; the lookup reads an author page or item file and can break.
- Con: `ilyagulko.com` answered 401 from this workspace, so the lookup needs testing against a real site.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — Import a whole Pollyanna site

**Estimate: 1.40**

Storage changes: unknown; likely needed for replies, votes and labels.

Tools → Import takes a Pollyanna site's text archive: all messages, keys, replies (`>>` links) and hashtags.

- Pro: the first real step toward syncing Pollyanna and v3.
- Con: above one cycle; needs an epic. Reply and vote mapping are open design questions.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option A first, as a complete vertical slice: paste the sample, see it as a post, paste its key, see it verified. Option B follows as its own cycle once A shows whether `gpg` accepts these keys. Option C waits for an epic.

## Open questions

1. "Do messages arrive one at a time, or as a whole Pollyanna site?"
2. "Which Pollyanna site holds the keys for these messages?"
3. "Is a Pollyanna key a v3 identity that can be approved, or only a byline?"
4. "Does the Cookie / Received / Client footer stay visible to readers?"
5. "Who can post a Pollyanna message: anyone, or approved members?"

## Effort snapshot

`v3/pollyanna_messages` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.45** for Option A (B 0.80, C 1.40; alternatives, not summed) · scope v1 from `16a5feb` · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
