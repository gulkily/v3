# activity_load_more_position debug log

## 2026-12-12T00:30Z — quickfix closeout
Attribution: Claude Opus 5.5 (claude-opus-5-5)

**Necessary/useful instructions**
- Quickfix precedent (`new_instance_home_quickfix.md`): gave the one-commit record layout and the pre-code check. Retain.
- `docs/workflow/implementation_standards.md`, "Complete the recorded outcome through its ordinary entry": reproducing with a real browser first separated a scroll-anchoring cause from the guesses (focus, row re-ordering). Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- AGENTS.md schema, render-definition and navigation-icon sections: nothing of that kind changed.

**Uncertain assessments**
- Browser tests under `tests/browser/*.mjs` import `playwright-core` from a local `node_modules`, which a fresh clone lacks; running them took a temporary link to a global install. A note on how to run them could save the next agent a step.
