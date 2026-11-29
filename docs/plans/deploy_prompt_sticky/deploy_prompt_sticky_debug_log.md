# Debug log: v3/deploy_prompt_sticky

## 2026-11-29 UTC — closeout (one-shot)

Claude · 2026-11-29 UTC · Model: claude-opus-5-5

- Necessary/useful instructions: AGENTS.md (one-shot default, tests, feedback trailers), CONTRIBUTING.md first-paint rule (drove the head-script reveal instead of a script-only one), docs/agents/backlog_to_pr.md claims section, the previous one-shot record (attach_image_reason) as a worked example.
- Redundant/unnecessary instructions: No supported findings.
- Missing or unclear: zenmemes.com still has no backlog claims thread (`/backlog/claims.txt`), so the `claim:` reply went in the source thread. The first Quill write hit curl exit 35 (PF-20261129-B06); `--resume` with key options is refused, the bare `--resume` command worked.
- Friction: a browser assertion in deploy_prompt.mjs failed on main for a reason unrelated to the button (Chicago's nav wraps at 1100 px in the fixture).
