# retraction_script_test_harness Railspike debug log

## 2026-12-02 UTC — one-shot closeout

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*

### Necessary/useful instructions

- Host `AGENTS.md`, "Tests": named the command set (`./v3 test --smoke ...`) used to verify this fix. Retain.
- Implementation standards, "replay the reported failure": rerunning the failing test before and after the change is the acceptance evidence. Retain.

### Redundant/unnecessary instructions

- No supported findings.

### Inapplicable instructions

- UI, theme, navigation-icon, migration and deployment checks: the change is limited to tests.

### Uncertain assessments

- `one_shot.md` requires a planning commit before implementation; the user's explicit one-commit-per-test instruction was read as replacing it. The instructions name only a no-commit override, so this reading is a judgment call.
