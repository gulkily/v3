# Debug log: v3/post_menu_second_tap

## 2026-11-29 UTC — closeout (one-shot)

Claude · 2026-11-29 UTC · Model: claude-opus-5-5

- Necessary/useful instructions: docs/agents/backlog_to_pr.md (no `Claims:` line means the branch/PR search is the only guard), AGENTS.md one-shot default, the item's triage note (it named the cause), the deploy_prompt_sticky record as a worked example.
- Redundant/unnecessary instructions: No supported findings.
- Missing or unclear: no rule for a pre-existing failure found in a nearby test that the change does not touch and that would take its own cycle to fix (fix it now, or record it and ask). Recorded and raised with the maintainer. `npm ci` fails because the repo has no package-lock.json; `npm install --no-save --no-package-lock` installs the pinned playwright-core.
- Friction: reply_full_card.mjs has been failing since at least 2026-11-08, for different reasons at different times.
