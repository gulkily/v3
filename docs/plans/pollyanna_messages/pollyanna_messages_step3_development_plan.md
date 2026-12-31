> **Feature plan:** [Step 1](./pollyanna_messages_step1_solution_assessment.md) · [Step 2](./pollyanna_messages_step2_feature_description.md) · [Step 3](./pollyanna_messages_step3_development_plan.md) · [Step 4](./pollyanna_messages_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/pollyanna_messages` ([ledger](../effort_ledger/pollyanna_messages.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.70** (Step 2: 0.65; Step 1: 0.55)
Status: approved 2026-12-31 UTC ("approved step 3")
Feedback item: none found in `docs/feedback/items/`
Storage changes: none in the read model. Two additions outside it: a new canonical file beside a post record (the original signed bytes), and a private hold folder beside the staged-post store. Any read-model table, column or index is a stop-and-ask.

# Step 3: Development Plan — Pollyanna messages

Approved Step 2 commit: `bb7831e`.

## Concepts touched

- Pollyanna message: new entry `docs/concepts/pollyanna_message.md` (Stage 7).
- Signed post bundle, public key publication, shared composer, ported thread, staged submission: entries updated where behavior changes (Stage 7).

## Completion Contract

- Normal entry: New thread composer; `POST /api/create_pollyanna_post`.
- End-to-end outcome: paste a key, paste a message, see a thread under the key's identity with a checked signature; details show the original text and footer.
- Recovery: a held message names the key ID it waits for; a refused paste gives the reason with Details and keeps the text in the form; a repeated paste returns the same post.
- Deployment check: the sample message from the request and its real key verify on zenmemes.com (Stage 8).
- Release: merged, deployed, Stage 8 passed, flag on.

## Key Risks

- **High risk:** the post record is server-written, so a bug could show a post as signed when it is not. Validation: Stage 3 tests a changed character, a wrong key and a missing key. Mitigation: the post is written only after the check passes, in the same lock.
- The signature status shown on a post comes from a detached `.asc` today. If the Pollyanna status cannot be derived without a read-model field, Stage 4 stops and asks.
- The host's `gpg` may refuse 512-bit RSA keys. Validation: Stage 8, or earlier if the real key is supplied. Mitigation: one named `gpg` option on this path only.
- A 512-bit key can be forged. Mitigation in this cycle: the identity shows its key type and size. Whether such a key can be an operator is not decided here.

## Stage 1

**Estimate: 0.10**

- Goal: read and check a Pollyanna message in isolation.
- Dependencies: none.
- Expected changes: new `Canonical/PollyannaMessage` with `parse(string $bytes): self` giving the signed text, key ID, signature time, title, body and footer headers (repeats kept once). `OpenPgpSignatureVerifier::verifyClearsigned(string $publicKey, string $message, string $expectedFingerprint): array`, returning the same status shape as `verifyDetached`. Test fixtures: a stand-in 512-bit key and message.
- Verification approach: unit tests for good, changed, wrong-key, dash-escaped lines, CRLF, repeated footer, no footer.
- Estimate details: driver: clearsign edge cases; uncertainty: low.
- Risks or open questions:
  - Impact: `gpg` output for clearsigned text differs from the signed bytes (dash escapes, trailing space).
  - Early warning / validation: fixture tests.
  - Mitigation: take the text from `gpg`'s own output, not from our parser.
- Canonical components/API contracts touched: `Security/OpenPgpSignatureVerifier` (extended), `SignatureCheckCache` (reused).

## Stage 2

**Estimate: 0.05**

- Goal: a pasted Pollyanna public key becomes a stored key and an unapproved identity.
- Dependencies: Stage 1.
- Expected changes: feature flag `pollyanna_messages`, default off. New route `POST /api/create_pollyanna_post` with one field, `text`. A public key block goes to the existing `LocalWriteService::linkIdentity`. A key already on the site returns its identity, not an error.
- Verification approach: controller test: new key, repeated key, non-key text, flag off.
- Estimate details: driver: reuse of `linkIdentity`; uncertainty: its bootstrap anchor when no post exists yet.
- Risks or open questions:
  - Impact: `linkIdentity` needs a bootstrap post.
  - Early warning / validation: read `resolveBootstrapAnchor` first.
  - Mitigation: use the same anchor the browser path uses.
- Canonical components/API contracts touched: `Write/LocalWriteService::linkIdentity`, `OpenPgpKeyInspector`, `Http/ApiRouteCatalog`, `FeatureFlagRegistry`.

## Stage 3

**Estimate: 0.15**

- Goal: a pasted message whose key is on the site becomes a thread.
- Dependencies: Stages 1 and 2.
- Expected changes: `LocalWriteService::createPollyannaPost(string $bytes): array`. It checks the signature, then writes a post record with the identity as author, the signature time as `Created-At`, the first line as `Subject`, and the footer as `Pollyanna-*` headers. The exact bytes go in a file beside the record. The post ID is derived from the bytes, so a repeat returns the same post. `PostRecordParser` accepts the new headers.
- Verification approach: tests for good message, changed character (refused, reason given), wrong key, repeat, retired key.
- Estimate details: driver: the write transaction and replay rule; uncertainty: medium.
- Risks or open questions:
  - Impact: see the high risk above.
  - Early warning / validation: refusal tests run before any UI work.
  - Mitigation: one code path writes; it cannot be reached without a passed check.
- Canonical components/API contracts touched: `LocalWriteService` (`createPortedThread` as the pattern), `SignedPostTransaction`, `CanonicalPathResolver`, `PostRecordParser`.

## Stage 4

**Estimate: 0.15**

- Goal: readers see a checked signature, and can find the original text.
- Dependencies: Stage 3.
- Expected changes: the signature status for a Pollyanna post comes from the kept bytes. Post details show the kept bytes and the footer headers. The identity page shows key type and size. Rebuilds give the same result.
- Verification approach: thread page and post details tests; a rebuild test.
- Estimate details: driver: where signature status is derived; uncertainty: high until read.
- Risks or open questions:
  - Impact: status may need storage.
  - Early warning / validation: read the status derivation first.
  - Mitigation: stop and ask before any schema change.
- Canonical components/API contracts touched: read-model builders (existing fields only), `templates/pages/post.php`, `SignatureCheckCache`.

## Stage 5

**Estimate: 0.10**

- Goal: a message without its key is held, then posted when the key arrives.
- Dependencies: Stages 2 and 3.
- Expected changes: a hold store shaped like `Port/HeldPortStore`, keyed by key ID. `StagedSubmissionStore` does not fit: it is keyed by post ID and author identity, and a held message has neither. Limits: 200 held, 30 days. The key path from Stage 2 releases matching messages. Operators see held messages on the existing staged page.
- Verification approach: hold, release, limit, expiry, and a held message with a bad signature (refused at release, reason recorded).
- Estimate details: driver: release inside the key write; uncertainty: low.
- Risks or open questions:
  - Impact: a release fails after the key is stored.
  - Early warning / validation: test a failing release.
  - Mitigation: the key stays; the message stays held with its error.
- Canonical components/API contracts touched: `Port/HeldPortStore` (pattern), staged page controller.

## Stage 6

**Estimate: 0.10**

- Goal: the New thread composer takes the paste.
- Dependencies: Stages 2, 3 and 5.
- Expected changes: when the body is a Pollyanna message or key block, the composer sends it to the new route. The server does the same for a plain form post, so it works without JavaScript. No new controls and no new help text. Results: the thread, or a held notice with the key ID, or an error with Details.
- Verification approach: browser check in Gloss and one pixel theme, with and without JavaScript; iPhone-width check.
- Estimate details: driver: shared composer paths; uncertainty: medium.
- Risks or open questions:
  - Impact: ordinary posts that quote a PGP block get caught.
  - Early warning / validation: test a post that mentions the marker mid-text.
  - Mitigation: match only when the block is the whole body.
- Canonical components/API contracts touched: shared composer, `templates/pages/compose_thread.php`, failure details component.

## Stage 7

**Estimate: 0.05**

- Goal: the feature is documented.
- Dependencies: Stages 1 to 6.
- Expected changes: `docs/concepts/pollyanna_message.md`, `docs/specs/pollyanna_message_v1.md`, `docs/reference/agent_api.md`, `/llms.txt` text, concept entries listed above.
- Verification approach: link check; `LlmsTxt` and route catalog tests.
- Estimate details: driver: several small files; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `Http/LlmsTxtRenderer`, `Http/ApiRouteCatalog`.

## Stage 8

**Estimate: 0.05**

- Goal: prove it on zenmemes.com.
- Dependencies: Stage 7 merged and deployed; the real key for `299BC5962B7ADE7C` from Ilya.
- Expected changes: none expected. If the host's `gpg` refuses the key, one named option on this path, with a test.
- Verification approach: paste the real key and the sample from the request on zenmemes.com; confirm the thread, the checked status and the details. Then turn the flag on.
- Estimate details: driver: host access; uncertainty: the host's `gpg` version.
- Risks or open questions:
  - Impact: the real key cannot be found.
  - Early warning / validation: ask for it now.
  - Mitigation: accept a new message signed on a live Pollyanna site as evidence, and record the sample as unverified.
- Canonical components/API contracts touched: none.

## Effort snapshot

`v3/pollyanna_messages` · Step 3 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **0.70** (Step 2: 0.65) · scope v2 unchanged; the rise is the status derivation in Stage 4 and the separate hold store · stage work: 0.10, 0.05, 0.15, 0.15, 0.10, 0.10, 0.05, 0.05 (not summed) · reference R1 · measured time unknown.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
