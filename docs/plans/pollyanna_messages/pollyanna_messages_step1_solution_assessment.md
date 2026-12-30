> **Feature plan:** [Step 1](./pollyanna_messages_step1_solution_assessment.md) · [Step 2](./pollyanna_messages_step2_feature_description.md) · [Step 3](./pollyanna_messages_step3_development_plan.md) · [Step 4](./pollyanna_messages_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/pollyanna_messages` ([ledger](../effort_ledger/pollyanna_messages.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.55** (revised 2026-12-30; first 0.45)
Status: approved 2026-12-30 ("approved step 1"), Option A as revised
Feedback item: none found in `docs/feedback/items/`

# Step 1: Solution Assessment — Pollyanna messages

## Original Query

Hi Claude, I would like for ZenMemes to accept Pollyanna-style messages. They look like this:

[A clearsigned OpenPGP message: `-----BEGIN PGP SIGNED MESSAGE-----`, `Hash: SHA256`, a title line, a `source:` line and body text, a `-----BEGIN PGP SIGNATURE-----` block, then a `-- ` separator and a footer with `Cookie: B55DAB0B0617634B`, `Received: 1734651713`, `Client: B7F410756C7146CE`, each line appearing twice.]

I guess this is also incomplete without the public key(s), but you can probably fetch the public key by client ID or cookie ID?

## Understood Intent

A message written on a Pollyanna site can be posted on a v3 site as it is, and still show who signed it.

## Revised Direction (2026-12-30)

The maintainer answered the open questions and chose Option A as the direction:

- Messages arrive one at a time to start with.
- Keys are usually on the server the message came from. The message does not say which server that is.
- A Pollyanna key is probably a v3 identity that can be approved, with the first post as its bootstrap. Not final.
- The footer is kept and treated like other headers: not shown unless a reader looks for details.
- Anyone can post a Pollyanna message. The identity follows the same approval rules as any other. Nothing happens with a message until its public key is available.
- Public keys are posted the same way, by paste.
- On key size: "I think it has to be cajoled into accepting it."

Option A below is revised to match. Options B and C are unchanged.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## What the sample shows

- The signature names its key: key ID `299BC5962B7ADE7C`, made 2024-12-19 23:41:53 UTC, the same second as `Received`.
- `Cookie` and `Client` are not key IDs. Pollyanna's server adds them after the signature (`store_new_comment.php`): a browser cookie value and a browser fingerprint hash. They cannot find the key. The key ID in the signature can: Pollyanna keeps each public key as its own text item and serves an author page at `/author/<KEYID>/`.
- The signature is about 512 bits of RSA. v3 keys are ed25519, and v3 checks detached signatures with `gpg` against a 40-character fingerprint. Tested 2026-12-30 with a stand-in: a 512-bit RSA key and clearsigned message made with OpenPGP.js 2.6.2, with a Pollyanna footer after the signature. `gpg` 2.4.4 imported the key and reported a good signature with no extra options. Not tested: the sample's own key (not in hand), and the `gpg` version on the production host.
- v3 identities are full fingerprints. Pollyanna uses the 16-character key ID. The full fingerprint is known only when the key is in hand.

## Problem Statement

v3 accepts only its own record format, so a Pollyanna message cannot be posted without losing its signature.

## Concepts touched

- Post record and write path (`Write/LocalWriteService`, `Write/StagedSubmissionStore`): changed in every option.
- Signature check (`Security/OpenPgpSignatureVerifier`): extended in every option.
- [Ported thread](../../concepts/ported_thread.md): prior art for posts that started on another site; not changed.
- [Instance content import](../../concepts/instance_content_import.md): extended in Option C only.

## Option A — Accept one pasted message (revised)

**Estimate: 0.55** (first 0.45; revised for the identity bootstrap)

Storage changes: none planned. If the byline or identity needs a new read-model field, that is a stop-and-ask.

The compose form and the post API accept a clearsigned Pollyanna message, and a Pollyanna public key block, by paste. Anyone can paste either. v3 keeps the exact bytes in the record. A message whose key is on the site is checked and becomes a post: the first line is the title, and the footer lines are kept as headers that readers see only under details. A message whose key is not on the site yet is held, not refused, and becomes a post when the key arrives. The key's first post bootstraps a v3 identity under the usual approval rules.

- Pro: nothing is turned away; nothing unverified is shown as signed.
- Pro: no outward requests.
- Con: someone has to supply each key.
- Open: identity bootstrap from a Pollyanna key is "probably", not final. The username comes from the key's user ID.
- Open: "held until the key arrives" is my reading of "you need the public key to be available to do anything".

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option B — Option A, plus key lookup on a named Pollyanna site

**Estimate: 0.80**

Storage changes: none planned for the read model; one new setting for the site address.

As Option A. In addition, the operator names a Pollyanna site. When a message arrives with an unknown key ID, v3 asks that site for the key, stores it and runs the check.

- Pro: answers the question in the request; no manual key step.
- Pro: fits the principle that an instance looks outward only where its operator points it.
- Con: Pollyanna has no documented key address for programs; the lookup reads an author page or item file and can break.
- Con: `ilyagulko.com` answered 401 from this workspace, so the lookup needs testing against a real site.
- Note (2026-12-30): the message does not name its server, so the lookup would try the named site and can miss.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — Import a whole Pollyanna site

**Estimate: 1.40**

Storage changes: unknown; likely needed for replies, votes and labels.

Tools → Import takes a Pollyanna site's text archive: all messages, keys, replies (`>>` links) and hashtags.

- Pro: the first real step toward syncing Pollyanna and v3.
- Con: above one cycle; needs an epic. Reply and vote mapping are open design questions.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option A as revised, as a complete vertical slice: paste the key, paste the sample, see it as a signed post from a new identity. Option B follows as its own cycle. Option C waits for an epic.

## Open questions

1. "Is a held message visible to anyone before its key arrives?"
2. "Does a Pollyanna key become a v3 identity on its first post, final answer?"

Answered 2026-12-30: see Revised Direction.

## Effort snapshot

`v3/pollyanna_messages` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.45** for Option A (B 0.80, C 1.40; alternatives, not summed) · scope v1 from `16a5feb` · reference R1 · measured time unknown.

`v3/pollyanna_messages` · Step 1 revision · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.55** for Option A as revised (was 0.45) · scope v2: adds public key paste, hold-until-key and identity bootstrap; the `gpg` uncertainty is lower after the stand-in test · reference R1.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
