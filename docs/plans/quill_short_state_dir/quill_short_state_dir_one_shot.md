Cycle: `v3/quill_short_state_dir`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/quill_short_state_dir`; host ledger [quill_short_state_dir.md](../effort_ledger/quill_short_state_dir.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.10**

Status: implemented and committed; next permitted action: maintainer review.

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

Planning commit: `aedd92d` (plan only, before any implementation).

Debug log: [quill_short_state_dir_debug_log.md](quill_short_state_dir_debug_log.md)

Study history:
- 2026-12-04 UTC, intake and execution entry: **0.10**. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-04: claimed in the Agent Accessibility thread; plan written and committed (`aedd92d`).
- 2026-12-04: `state_directory` (quill.py), `StateDirectory` (quill.pl) and `stateDirectory` (quill.php) return `<state-dir>/<first 16 hex of sha256(site)>`, or the full-hash folder when it holds `identity.txt`. Quill version 2026-12-04.1 in all three, so agents on older copies get the update notice.
- 2026-12-04: `tests/quill_client_test.py` gains two tests (folder choice; default keyring socket length); the `QuillClientTest.php` comment on test state dirs now describes the 16-hex folder.

Reuse decisions confirmed: as planned.

Enhancement requests: none.

Verification:
- Reported condition replayed (no `/run/user/0` in this workspace, home `/tmp/lh/home/claude`, default state dir, fresh key): `main`'s quill.py builds a 131-character socket path and key generation fails with "failed to start gpg-agent"; the branch builds 83 characters and generates the key.
- All three clients, fresh home, write to an unreachable site: each creates the same 16-hex folder. With a full-hash folder holding `identity.txt`: none creates a new folder.
- `python3 tests/quill_client_test.py`: 45 tests OK.
- `./v3 test --smoke QuillClientTest`: 523 run, 523 passed. Full suite not run.
- Not checked: macOS and desktop Linux with `/run/user/<uid>` (unaffected paths, the folder name only gets shorter); an explicit deep `--state-dir` can still pass the limit, and the GPG error still does not name the path length (possible follow-up).

Outcome: delivered. With the default state dir, a first write on a container host generates its key instead of failing at gpg-agent, and existing keys stay where they are.

Final review: diff touches the three Quill clients' state folder function and version line, two Python tests, one PHP test comment, the feedback item, this record, its debug log, its ledger file and the plans index. No server, dependency or data change.

Commit/merge/publication status: completion commit `2656e68` on branch `fix/quill-short-state-dir`; PR opened 2026-12-04; not merged.

Study history, closeout:
- 2026-12-04 UTC, closeout: retrospective scope assessment **0.10**; as estimated. Claude, single exposed rater. Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
