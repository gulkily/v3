# Debug log: v3/ochre_board_sort_align

## 2026-12-03 UTC — closeout (one-shot)

*Claude · 2026-12-03 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md (one-shot, tests, feedback notes), docs/agents/backlog_to_pr.md, thread_to_pr.md step 4a, Railspike one_shot.md.
- Essential: the diagnosis already in the thread (reply-20261201191523-0403d1db) named the mechanism and the one-line fix.
- Missing or unclear: the bug is font-metric dependent and this workspace has no Verdana, so Ochre measured fine with the installed fonts. A local `@font-face` named Verdana on DejaVu Sans with Verdana's vertical metrics reproduced it (1.2px drop). Browser tests here import `playwright-core`, which is not resolvable from the repo in this workspace; a symlink outside the repo was needed.
- Process slip: the first measurement run edited `site.css` before the planning commit; it was reverted and recorded in the plan before committing it.
- Friction: none beyond that.
