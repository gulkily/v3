# theme_menu_stays_open debug log

## 2026-12-24T08:10Z — one-shot closeout
Attribution: Claude Opus 5.5 (claude-opus-5-5)

**Necessary/useful instructions**
- `AGENTS.md`, affected shared consumers: grepping the tests for the theme button found three Playwright scripts that would have broken on the next run. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Friction**
- Those three scripts already fail on `origin/main` in this workspace before their theme steps, so the edits to them could only be checked by reading.
