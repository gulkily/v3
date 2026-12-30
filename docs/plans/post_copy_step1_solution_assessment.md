> **Feature plan:** [Step 1](./post_copy_step1_solution_assessment.md) · [Step 2](./post_copy_step2_feature_description.md) · [Step 3](./post_copy_step3_development_plan.md) · [Step 4](./post_copy_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/post_copy` ([ledger](./effort_ledger/post_copy.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.35**
Status: awaiting approval
Feedback item: none found for this request in `docs/feedback/items/`. Related: PF-20261130-F01 (Copy in post file windows, done), PF-20261224-F09 (Copy for the public key on a key's post, untriaged).

# Step 1: Solution Assessment — Post copy

## Original Query

Please write a Step 1 for having a "copy" feature that lets me copy an entire post or comment as one text item. It should include:

- the text
- the signature
- the public key

All in one text block. It doesn't need anything else like votes or replies.

## What exists now

- A post is three files: the record (`records/posts/<id>.txt`, headers and body), its detached signature (the same path plus `.asc`) and the author's key (`records/public-keys/openpgp-<fingerprint>.asc`).
- The post details page (`/posts/<id>`) links all three. Each opens in a file window with its own Copy link (`public/assets/file_windows.js`). Copying a whole post takes three copies and a manual join.
- The signature covers the whole record, headers included, not the body alone.
- The copy kept on the device for offline reading holds posts and public keys, not signatures.

## Problem Statement

A post cannot be copied with its proof in one action.

## The block (all options)

Three parts, in this order, with nothing added:

1. The record, byte for byte as signed (headers, blank line, body).
2. The signature (`-----BEGIN PGP SIGNATURE-----` block).
3. The public key (`-----BEGIN PGP PUBLIC KEY BLOCK-----` block).

The two `BEGIN` lines are the separators. A post with no signature gives the record alone. A retracted post gives nothing. A post the viewer cannot read cannot be copied.

## Concepts touched

- [Source history links](../concepts/source_history_links.md): read by every option; not changed.
- [Post presentation](../concepts/post_presentation.md): one control added in Options B and C.
- [Layer setting](../concepts/layer_setting.md): decides where the control shows; see open question 3.
- Candidate concept: post copy block (Options B and C).

## Option A — Copy all on the details page

**Estimate: 0.15**

Storage changes: none.

The post details page gets one Copy control beside the Source, Signature and Public key rows. The browser fetches the three files the page already links and joins them.

- Pro: smallest change; reuses the file window code and its Copy/Copied behavior.
- Con: two taps from the post (open details, then Copy).
- Con: needs JavaScript; no address an agent can fetch.
- Con: the join rule lives only in browser code.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option B — A text address for the block, and Copy on every post

**Estimate: 0.35**

Storage changes: none.

The server builds the block at one text address per post (for example `/posts/<id>.txt`). Every post and comment gets a Copy control that copies that text. The details page gets the same control.

- Pro: one tap on the post itself.
- Pro: one join rule, on the server, with a test that the copied parts verify with `gpg`.
- Pro: works without JavaScript (the control is a link to the text) and for agents (fetch the address).
- Con: Copy needs the network, because signatures are not on the device. Offline, the control explains this in Details.
- Con: one more control on each post.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — Option B, plus paste the block into another v3 site

**Estimate: 0.75**

Storage changes: none planned. A stop-and-ask if the receiving site needs to record where the post came from.

As Option B. In addition, the compose form and the post API accept a pasted block: the site checks the signature against the key in the block and stores the post with its original signature.

- Pro: a post moves between sites with its proof.
- Pro: shares the paste path planned in `pollyanna_messages`.
- Con: more than was asked. Open design questions: thread placement of a pasted reply, and identity approval for a key the site has not seen.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option B, as a complete vertical slice: tap Copy on any post or comment, paste, and see the record, signature and key in one block that verifies. Option C follows as its own cycle after `pollyanna_messages` settles the paste path.

## Open questions

1. "Is 'the text' the whole record with its headers, or the body only?" Recommended: the whole record. The signature does not verify against the body alone.
2. "Is a post with no signature copied as text only?" Recommended: yes.
3. "Does Copy show on every post for everyone, or only in the advanced layer?"
4. "Is the block for reading and checking only, for now?" Option B says yes; Option C says no.

## Risks

- Exact bytes. The signature fails if a line ending or the final newline changes during copy and paste. Step 2 must state the rule for where the record ends.
- A body line that begins with `-----BEGIN PGP` would confuse a reader of the block. Rare; Step 2 names the handling.

## Effort snapshot

`v3/post_copy` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.35** for Option B (A 0.15, C 0.75; alternatives, not summed) · scope v1 from `010df75` · reference R1 · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
