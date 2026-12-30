# backlog_search debug log

## 2026-12-30T08:30Z — one-shot closeout
Attribution: Claude (claude-opus-5-5)

**Necessary/useful instructions**
- `AGENTS.md`, reuse: the board search form (`.board-toolbar`, `.board-toolbar__search`) is already styled by every theme, so the page needed only two spacing rules. Retain.
- `CONTRIBUTING.md`, UI verification across themes: `backlog.mjs`'s screenshots showed the Midnight button wrapping and the Word97 shadow touching the Sort row, which the PHP tests could not. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- `tests/browser/*.mjs` import `playwright-core`, which this workspace has only outside the repository; running them needed a local, ignored `node_modules/playwright-core` link. The browser test docs could say where the package is expected to come from.
