# Quill body format debug log

2026-12-15 UTC. Refreshed main includes --format in all clients. Reused it, corrected the contradictory API reference, and retained both protocol defaults. No change to server contracts.

The host denied creation of gpg-agent's Unix socket. Reproduced with an isolated GPG home. Real signing fails before publication and missing fixtures emit warnings that affect later HTTP status tests. Compared smoke plus QuillClientTest and Python errors with a clean worktree at 1db88b9. A separate temporary HTTP fixture used dummy key listings and signatures to inspect outgoing fields, saved operations and retries. This cannot validate cryptography. Also checked local anonymous posts using real v3 page rendering.
