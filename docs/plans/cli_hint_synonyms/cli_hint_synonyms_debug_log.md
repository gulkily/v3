# cli_hint_synonyms debug log

## 2026-12-30T23:50Z — one-shot closeout
Attribution: Claude (claude-fable-5-2)

**Necessary/useful instructions**
- `docs/reference/v3_cli.md`, CLI error-handling contract: "add a regression test through the `./v3` dispatcher" pointed at the existing hint test, which the new case sits beside. Retain.
- `AGENTS.md`, reuse: the existing `usage_lines_for_subcommand` was extended instead of a second hint path. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- Four one-shots asked for at once each add a line to the top of `docs/plans/README.md`, so the PRs conflict there when merged in turn. Nothing says where a second, third or fourth entry goes; this batch puts each at a different place in the list.
