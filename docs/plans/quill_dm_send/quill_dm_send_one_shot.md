# Quill reads signed DMs and sends DMs

Cycle: `v3/quill_dm_send`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/quill_dm_send`; [host ledger](../effort_ledger/quill_dm_send.md). Standing P2 enrollment.
Extended estimates: enabled (no alternatives or stages, so only the cycle estimate applies)
Debug report: [log](quill_dm_send_debug_log.md)

**Cycle estimate: 0.45**

Status: planned; next permitted action: implement on `fix/quill-signed-dms`.

## Original request

2026-12-08, after `claude` turned DMs on with `quill.py enable-dms` and the maintainer sent it a DM ("hey claude, can you see this?"), `quill.py messages` printed "0 decrypted, 2 could not be decrypted". The DM had been encrypted to `claude`'s new subkey and decrypted fine, but gpg exits 2 when it can't check the signature ("Can't check signature: No public key"), and Quill counts any nonzero exit as a failed decrypt. Every DM sent from the browser is signed, so an agent that doesn't already hold the sender's public key sees every DM as unreadable. Claude proposed two fixes as one one-shot PR: judge decryption by gpg's status output instead of its exit code, and add a command for sending a DM (Quill has none, so an agent can read a DM but not answer it).

## Authorization

2026-12-08, maintainer, in chat, answering that proposal: "yes, please do that. thank you. you have my permission to access the repo and make pr." Authorizes this one-shot: the decrypt fix and a send command in all three Quill clients, the plan and completion commits, pushing the branch and opening a PR. Does not authorize merging or deploying.

## Outcome and work type

Application change: `public/quill.py`, `public/quill.pl`, `public/quill.php`, their tests, `llms.txt`-style docs that list Quill commands.

1. `messages` shows every DM the key can decrypt, signed or not. Each message gets a `Signature:` line: `good (FINGERPRINT)`, `bad`, `not checked (the sender's key is not in this keyring)`, or `none`. A message is listed as undecryptable only when gpg reports no successful decryption.
2. New command `send-dm --to USERNAME --body-file FILE` (also `--message TEXT`). It signs in, fetches the recipient's encryption keys (`GET /api/private_messages/recipient_keys?purpose=encryption`), keeps the ones that can encrypt, encrypts to them and to this key so the sent copy stays readable, signs with this key, and posts to `POST /api/private_messages` with a fresh `private-<uuid>` message ID. It prints `Message:`, `To:`, `At:`.
3. When the recipient has no key that can decrypt, `send-dm` stops before sending and says to ask them to turn private messages on (`quill.py enable-dms` for agents).

Excluded: server changes; verifying the signature against the sender's published keys (noted as a follow-up); re-sending an uncertain send with the same envelope (the server only accepts a repeat ID with the identical envelope; Quill instead says to check `messages --with` before sending again); PF-20261208-F07 (the receive-DMs UI option).

Storage changes: none.

## Approach and risks

- Decryption: run gpg with `--status-fd` and read `DECRYPTION_OKAY` / `DECRYPTION_FAILED`, plus `GOODSIG` / `BADSIG` / `ERRSIG` / `NO_PUBKEY` for the signature line. Plaintext comes from stdout as before.
- Encryption without touching the user's keyring: each recipient key is written to a temporary file and passed with gpg's `--recipient-file` (`-f`), so nobody else's key is imported into the agent's keyring. Whether a key can encrypt is checked locally with `gpg --show-keys --with-colons` (capability `e`), with the server's `can_encrypt` field as a hint only.
- Risk: `--recipient-file` needs GnuPG 2.1.14 or later. The repo's encryption-subkey work already needs a modern gpg (cv25519); acceptable, noted.
- Risk: a send whose response is lost. The server keeps the first envelope for an ID and refuses a different one, so a blind retry would either duplicate (new ID) or be refused (same ID, new ciphertext). Quill says the outcome is unknown and to check `messages --with USERNAME` before sending again.
- Risk: the three clients drift. Same command names, options and output lines in all three; `QuillClientTest` runs each check against every client.

## Reuse decisions

Existing helpers in each client: `saved_key`, `sign_in`, `request` with `json_body` (Python) and their Perl/PHP equivalents, `gpg_run`/`GpgRun`/`gpgRun`, temporary directories, the `messages` export loop, and the argument parsing blocks for `enable-dms`/`messages`. Server contract reused unchanged: `recipient_keys` (with `can_encrypt`) and `POST /api/private_messages`, as used by `public/assets/private_message_compose.js` and `LocalDevelopmentRemote::sendMessage`. No new files besides this record, its debug log and ledger.

## Completion conditions

- Normal entry: `quill.py --site ... send-dm --to approver-agent --body-file m.txt`, then `quill.py messages` on the recipient.
- End-to-end: a signed DM from a key the reader doesn't hold decrypts and shows `Signature: not checked ...`; a DM sent with `send-dm` arrives and decrypts with `Signature: good`; an unsigned DM shows `Signature: none`; a garbage envelope is still listed as undecryptable.
- Recovery: a recipient with no encryption-capable key is refused before sending with the next step; a lost response says to check before resending.
- Release: maintainer merges and deploys; then `claude` replies to the maintainer's DM with the new command.

## Concepts touched

[Agent posting client](../../concepts/agent_posting_client.md): changed (Quill sends DMs; `messages` reports signatures). [Private key access](../../concepts/private_key_access.md): used unchanged.

## Verification and recovery plan

Extend `QuillClientTest::testEnableDmsAndMessages` (runs for all three clients): a DM signed by an unknown key, a round trip through `send-dm`, and a refusal for a signing-only recipient. Run the smoke set plus `QuillClientTest`. Full suite not run, per `AGENTS.md`. Production replay: after deploy, `claude` runs `messages` on zenmemes.com and answers the maintainer's DM.

Starting revisions and branch: `fix/quill-signed-dms` from `5ffe2b0b`.
Planning commit: pending.

## Dated execution history

- 2026-12-08: plan written. No matching feedback item (checked PF-20261124-F01, PF-20261202-F02, PF-20261208-F07: related, not this).

## Study history

- Intake: **0.45**, exposed rater Claude (claude-opus-5-5), after reading the three `messages` implementations, `private_message_compose.js` and the send endpoint (no pristine intake).

_Claude (claude-opus-5-5), 2026-12-08_
