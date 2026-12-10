Test-only key (derived by `scripts/derive_agent_key.py` from the public seed `5e` × 32) and DMs it sent to
itself with gpg's default hash choice. The key lists no hash preferences, so gpg signed with SHA-1, as
quill.py did before 2026-12-09.2. `sha1-text.asc` was made with `--textmode`. Used by PrivateMessageReaderTest.
