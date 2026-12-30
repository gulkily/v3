# cli_help_search debug log

## 2026-12-31T00:10Z — one-shot closeout
Attribution: Claude (claude-fable-5-2)

**Necessary/useful instructions**
- `scripts/README.md` and `ScriptsIndexTest`: the index is already complete and tested, which made it usable as the source of descriptions without a second list. Retain.
- `AGENTS.md`, tests: smoke plus the changed classes kept the run near a minute. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- Nothing says which tests read `docs/reference/v3_cli.md`; a name search found three (`PlatformDocs*`, `MarkdownPipeTableTest`). A line in the reference naming them would save the search.
