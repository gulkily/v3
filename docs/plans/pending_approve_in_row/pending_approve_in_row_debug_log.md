# Debug log: v3/pending_approve_in_row

## 2026-12-02 UTC — closeout (one-shot)

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md (one-shot default, tests, UI copy, error messages, feedback trailers), Railspike one_shot.md, CONTRIBUTING.md error messages and diagnostics, the maintainer's standing rule to fix tests that fail on the base commit.
- Essential: the error-message rule (closed, copyable Details naming the step; every step has a time limit) shaped the row error and the per-step limits; the predecessor record explained why rows stay in place.
- Missing or unclear: no shared Details/Copy component exists, so the shape was copied from local_message_pull.js; worth a shared helper later. The browser tests need `npm install` (no lockfile), which isn't mentioned near the test commands.
- Friction: a string replacement meant for one function also hit the profile approval form; caught only by a different browser test. Two related browser tests were already failing on main, which hid that regression until they were fixed.
