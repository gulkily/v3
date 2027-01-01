# hashtag_first_line_title debug log

## 2027-01-01T08:10Z — one-shot closeout
Attribution: Claude (claude-opus-5-5)

**Necessary/useful instructions**
- `docs/workflow/implementation_standards.md`, "Inspect existing implementations": found the three browser copies of the title rule and ThreadLabels' hashtag-line test, so titles and self-tags share one definition. Retain.
- Daily task rule "If a test fails even on main, fix it": the smoke set had a year-rollover failure that would have blocked a clean report. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- AGENTS.md Render definitions, Navigation icons and read-model schema: titles are computed at render time in ThreadTitle, not in a definition or a stored column.

**Uncertain assessments**
- `./v3 feedback claim` can't pass a signing key to Quill, and zenmemes.com keeps no claims thread, so the claim went out as its own thread, following earlier runs.
