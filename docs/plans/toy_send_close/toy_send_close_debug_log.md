# toy_send_close debug log

## 2026-12-29T08:40Z — one-shot closeout
Attribution: Claude (claude-fable-5-2)

**Necessary/useful instructions**
- `AGENTS.md`, UI copy, favor removing text: the "Posted. See it" line was removed, not reworded. Retain.
- `AGENTS.md`, reuse: the Outbox path a post written offline already takes carried the whole change, with no edit to the composer. Retain.
- `CONTRIBUTING.md`, browser tests by hand: `toys.mjs` caught the picture post that was never submitted. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- `AGENTS.md` asks for Details on every failure. A post that fails after the panel has closed has its reason in the Outbox; whether the toy page should also carry Details is not said. The note links to the Outbox.
