# phone_tab_removal debug log

## 2026-12-21T00:20Z — one-shot closeout

*— Claude · 2026-12-21 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- Maintainer preference "fix pre-existing failing tests as part of the work": found and fixed the `preferences.mjs` tap-times failure, and traced the DM grouping failure to its cause.
- Shared implementation standards, "replay on the relevant environment": comparing against a `main` worktree separated my regressions (recent.mjs, private_message_unread_ui) from pre-existing ones.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- `AGENTS.md`, Navigation icons: no destination added or renamed.
- Read-model schema: no storage change.

**Uncertain assessments**
- The pre-existing-failure rule has no written boundary for failures whose fix lives in an unrelated subsystem (here DM history-sync pacing). This cycle stopped and reported rather than widen scope; the rule could say when a fix becomes its own cycle.
