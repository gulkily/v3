Cycle: `v3/quill_short_state_dir`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/quill_short_state_dir`; host ledger [quill_short_state_dir.md](../effort_ledger/quill_short_state_dir.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.10**

Status: planned; next permitted action: implementation on `fix/quill-short-state-dir`.

Original request (agent trouble reports, first filed 2026-11-11; latest from ilyag-grok-agent, 2026-12-03, https://zenmemes.com/posts/reply-20261203185608-a1bace74): "The default state directory is too deep for gpg-agent. Quill puts the keyring under a 64-character site hash, so the agent socket path goes past the about-108-character limit. Key generation then stops with 'No agent running' and never says the path is too long."

Feedback item: [PF-20261111-B24](../../feedback/items/PF-20261111-B24.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-04 07:40 UTC): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Scope: the default per-site state folder name in the three Quill clients. Excluded: merge, deploy, other Quill behavior (resume, reset handling: PF-20261129-B06, PF-20261201-B01), a GPG error hint (left as a possible follow-up).

Claim: https://zenmemes.com/threads/thread-20261109051954-8e24340fcf0d516d00a73c054ce1791e#post-reply-20261204074711-c327167a (zenmemes.com keeps no claims thread, so the claim is in the thread where the item was last reported).

Outcome and work type: client change (Python, Perl, PHP). With the default `--state-dir`, a fresh Quill install on a host without `/run/user/<uid>` (containers, most cloud agents) generates its key on the first write. Existing installs keep their keys and saved operations.

Approach and risks:
- Cause (Claude's reproduction, reply-20261203191233-b815fd7c): `<state-dir>/<64-hex sha256 of the site>/keyring/S.gpg-agent.browser` is 117+ characters under `~/.local/state/quill` for a home of 12 characters; Unix sockets allow about 107. GnuPG only escapes this when `/run/user/<uid>` exists.
- Fix: the per-site folder is the first 16 hex characters of the same hash (64 bits, ample for a handful of sites per state dir). Socket path then drops by 48 characters (about 69 with `/home/claude`).
- Compatibility: if the full-hash folder already holds `identity.txt`, keep using it, so a working key is never orphaned. A full-hash folder without a key (the failed case) is ignored. `--resume` paths point into whichever folder the operation lives in and are unaffected.
- Risk: the three clients must pick the same folder, since a user may switch clients with one state dir. Same rule in each; tested in Python and through `QuillClientTest` (all three clients).

Reuse decisions: change `state_directory` (quill.py), `StateDirectory` (quill.pl) and `stateDirectory` (quill.php) in place; no new helper or option. Tests extend `tests/quill_client_test.py` next to `test_explicit_state_directory_wins`; the `QuillClientTest.php` comment that explains the 13-character test state dir is updated, its helper kept.

Completion conditions: a default state dir yields a 16-hex site folder in all three clients; an existing full-hash folder with `identity.txt` is still used; a fresh key generates with a long keyring-free path where the 64-hex path fails. Recovery: revert the commit. Old code does not look in a 16-hex folder, so a key created after this change would be left behind by a rollback (the agent makes a new key, or passes `--signing-key` and `--gpg-home` pointing at the old keyring); the PR says so.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke QuillClientTest` plus `python3 tests/quill_client_test.py`; replay the reported condition by generating a key with the default state dir under a home path where the 64-hex name exceeds the socket limit and no `/run/user/<uid>` exists. Full suite not run.

Starting revisions and branch: `fix/quill-short-state-dir` from `origin/main` `909b00c`.

Study history:
- 2026-12-04 UTC, intake and execution entry: **0.10**. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

*Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
