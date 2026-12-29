# theme_menu_flag debug log

## 2026-12-28 — one-shot closeout
Attribution: Claude Opus 5.6 (claude-opus-5-6)

**Necessary/useful instructions**
- `AGENTS.md`, "affected shared consumers": checking who uses `theme_toggle.js` found that Preferences, `/themes/` and Exit stop working without the menu. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- `CONTRIBUTING.md`, "Feature flag presentation order": does not mention that a flag which changes every page's markup should join the saved-page check in `FrontController`.
